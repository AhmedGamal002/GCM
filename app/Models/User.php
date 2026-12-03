<?php

namespace App\Models;

use App\Casts\SanitizedRichText;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Concerns\BelongsToTenant;
use App\Concerns\TurnsOffWithOwner;
use App\Domain\Settings\Mail\MailTenant;
use App\Domain\Users\Actions\RevokeUserSessions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
  use BelongsToTenant, HasApiTokens, HasFactory, HasRoles, Notifiable, TurnsOffWithOwner;

  /** FRD §1.4 — the two roles that belong to a client company. */
  public const CLIENT_ROLES = ['client_project_manager', 'client_project_auditor'];

  /** FRD §1.4 — the role of a contractor company's account. */
  public const CONTRACTOR_ROLE = 'contractor_user';

  /** The accounts a contractor's own account may see (FRD §6.1.1): its drivers and its contractor users. */
  public const CONTRACTOR_VISIBLE_ROLES = ['driver', 'contractor_user'];

  protected $guard_name = 'web';

  /**
   * The attributes that are mass assignable.
   *
   * tenant_id is deliberately excluded — it is only ever set via
   * BelongsToTenant's auto-stamp or explicit server-side code, never
   * via mass assignment from request input.
   *
   * @var array<int, string>
   */
  protected $fillable = [
    'name',
    'email',
    'phone',
    'photo',
    'password',
    'status',
    'additional_data',
    'affiliation',
    'contractor_id',
  ];

  /**
   * The attributes that should be hidden for serialization.
   *
   * @var array<int, string>
   */
  protected $hidden = [
    'password',
    'remember_token',
  ];

  /**
   * Get the attributes that should be cast.
   *
   * @return array<string, string>
   */
  protected function casts(): array
  {
    return [
      'additional_data' => SanitizedRichText::class,
      'email_verified_at' => 'datetime',
      'password' => 'hashed',
      'all_projects' => 'boolean',
    ];
  }

  /**
   * `code` is the FRD's "الرقم التعريفي" — a random, non-guessable
   * identifier distinct from the raw db `id`, unique per tenant.
   * Deliberately not in $fillable: it's never settable via mass
   * assignment, only here.
   */
  protected static function booted(): void
  {
    static::creating(function (User $user) {
      if (is_null($user->code)) {
        do {
            $candidate = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (static::where('code', $candidate)->exists());

        $user->code = $candidate;
      }
    });

    // A new password (self-service change, admin edit, reset link) ends the account's other sessions, tokens and
    // "remember me" cookies — one hook so no path that sets a password can forget to.
    static::saved(function (User $user) {
      if (! $user->wasRecentlyCreated && $user->wasChanged('password')) {
        RevokeUserSessions::execute($user);
      }
    });
  }

  /**
   * The "forgot password" link: asked for by somebody who isn't signed in, so no tenant is bound — it goes out with
   * the mail settings of the account's own tenant.
   */
  public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
  {
    app(MailTenant::class)->run((int) $this->tenant_id, fn () => parent::sendPasswordResetNotification($token));
  }

  public function driver(): HasOne
  {
    return $this->hasOne(Driver::class);
  }

  /** The client company a client account belongs to (null for everyone else). */
  public function company(): BelongsTo
  {
    return $this->belongsTo(Company::class);
  }

  /** The contractor a contractor-supplied driver belongs to (null for everyone else). */
  public function contractor(): BelongsTo
  {
    return $this->belongsTo(Contractor::class);
  }

  /** The projects a client account was assigned to (only used when all_projects is false). */
  public function projects(): BelongsToMany
  {
    return $this->belongsToMany(Project::class);
  }

  /**
   * The FRD list's "اسم الجهة التابع لها": the operating company (the
   * tenant) for GCM staff and GCM's own drivers, the client company for a
   * client account, the contractor for a contractor-supplied driver.
   */
  public function entityName(): ?string
  {
    return match ($this->affiliation) {
      'gcm' => $this->tenant?->name,
      'client' => $this->company?->name,
      'contractor' => $this->contractor?->name,
      default => null,
    };
  }

  /**
   * Accounts an actor is not allowed to know about:
   *  - data_entry never sees the tenant's system_admin;
   *  - a contractor's own account (FRD §6) sees only its contractor's drivers
   *    and contractor users — never GCM staff, clients or another contractor.
   * Everyone else sees every account of the tenant (the auditor included —
   * FRD V01.14: view/export on every page).
   */
  public function scopeVisibleTo(Builder $query, User $actor): Builder
  {
    if ($actor->hasRole('data_entry') && ! $actor->hasRole('system_admin')) {
      $query->whereDoesntHave('roles', fn ($r) => $r->where('name', 'system_admin'));
    }

    if ($actor->isContractorUser()) {
      if ($actor->contractor_id === null) {
        $query->whereRaw('0 = 1');
      } else {
        $query->where('users.contractor_id', $actor->contractor_id)
          ->whereHas('roles', fn ($r) => $r->whereIn('name', self::CONTRACTOR_VISIBLE_ROLES));
      }
    }

    return $query;
  }

  /**
   * Whether $actor (a contractor's own account) may open this account:
   * a driver or contractor user of the same contractor.
   */
  public function isInContractorOf(User $actor): bool
  {
    return $actor->contractor_id !== null
      && $this->contractor_id !== null
      && (int) $this->contractor_id === (int) $actor->contractor_id
      && $this->hasAnyRole(self::CONTRACTOR_VISIBLE_ROLES);
  }

  public function isClient(): bool
  {
    return $this->hasAnyRole(self::CLIENT_ROLES);
  }

  /** A contractor company's own account (not a contractor-supplied driver — that one is a driver). */
  public function isContractorUser(): bool
  {
    return $this->hasRole(self::CONTRACTOR_ROLE);
  }

  /**
   * The account's role as people read it, in the interface's language ("مدير النظام", "Contractor User") — never the
   * raw role name (`contractor_user`), which used to show on the dashboard and in the account menu.
   */
  public function roleLabel(): string
  {
    return \App\Support\PdfLabels::of($this->getRoleNames()->first());
  }

  /**
   * Accounts that carry a signature and an operational stamp (both optional):
   * a client company's accounts (FRD §1.4) and — by the client's request, not
   * the FRD — GCM's own staff (system admin / data entry / auditor). Drivers
   * and contractor users have neither.
   */
  public function canHaveSignatureStamp(): bool
  {
    return $this->hasAnyRole([...self::CLIENT_ROLES, 'system_admin', 'data_entry', 'auditor']);
  }

  /**
   * FRD §1.4 — a client account sees the projects of ITS company only:
   * every one of them when it was given "all projects" (current and
   * future), otherwise just the ones it was assigned. Anyone who isn't a
   * client account gets an empty list here (GCM staff aren't limited to a
   * company, so callers don't ask them this question).
   */
  public function accessibleProjects(): Builder
  {
    return Project::query()->visibleTo($this);
  }

  /** FRD: view/edit pages show "Last updated by X — <datetime>". */
  public function updatedBy(): BelongsTo
  {
    return $this->belongsTo(User::class, 'updated_by');
  }

  /**
   * The users list's "Projects" cell (screen and export): a client account's "All projects" or its specific ones;
   * empty for every other account. Reads the eager-loaded `projects` (UserController::filteredQuery).
   *
   * @return list<string>
   */
  public function projectsForList(): array
  {
    if ($this->company_id === null) {
      return [];
    }

    return $this->all_projects ? [__('All projects')] : $this->projects->pluck('name')->values()->all();
  }

  /**
   * Whether the user edits their OWN name and email on the profile page (client requests: the System Admin, then the
   * Data Entry too — client notes PH02, row 78). Every other role's stay admin-managed.
   */
  public function canEditOwnIdentity(): bool
  {
    return $this->hasAnyRole(['system_admin', 'data_entry']);
  }

  /**
   * Every role changes its OWN password from the profile page (the
   * "Security" tab; current password required).
   *
   * The FRD is narrower: V01.09 lets only client/contractor users do it
   * ("غير قابلة للتعديل من قبل المستخدم ولكن من قبل مدير النظام او مدخل
   * البيانات" for GCM staff), and V01.14 adds the auditor and the driver
   * ("لا يملك المراقب تعديل أي بيانات من خلال صفحة الملف الشخصي الا صورته
   * او كلمة المرور" / the driver's edit-account section). The client
   * asked for system_admin and data_entry to be able to change their own
   * password as well, so all GCM roles can — an admin can still set
   * someone else's password from that user's edit page.
   *
   * Name and email stay read-only on the profile page for every role except the System Admin (client request).
   */
  public function canChangeOwnPassword(): bool
  {
    return $this->hasAnyRole(['system_admin', 'data_entry', 'auditor', 'driver', 'client_project_manager', 'client_project_auditor', 'contractor_user']);
  }
}