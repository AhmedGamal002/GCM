<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Domain\Settings\Mail\SmtpSettings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

/**
 * The tenant's own outgoing mailbox. Read through App\Domain\Settings\Mail\TenantMailManager when sending; never
 * returned as is — MailSettingsController decides what the API shows, and the password is never part of it.
 */
class TenantMailSetting extends Model
{
    use BelongsToTenant;

    /**
     * Not here: the password and `enabled` — UpdateMailSettingsAction alone sets them. `enabled` goes on with the first
     * save; nothing in the system turns it off (DEPLOYMENT.md has the server command that does, for emergencies).
     */
    protected $fillable = ['host', 'port', 'encryption', 'username', 'from_address', 'from_name'];

    protected $hidden = ['password', 'last_test_key'];

    protected $attributes = ['enabled' => false];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'port' => 'integer',
            'password' => 'encrypted',
            'last_test_at' => 'datetime',
            'last_test_ok' => 'boolean',
        ];
    }

    /** The current tenant's row (an unsaved one when it has none yet). */
    public static function current(): self
    {
        return static::query()->first() ?? new self;
    }

    /** Whether a password is stored — asked without decrypting it. */
    public function hasPassword(): bool
    {
        return filled($this->getRawOriginal('password'));
    }

    /**
     * The stored password, or null when there is none — or when it can't be read any more (the server's APP_KEY was
     * replaced): the admin then types it again.
     */
    public function storedPassword(): ?string
    {
        try {
            return $this->password;
        } catch (DecryptException) {
            return null;
        }
    }

    public function replacePassword(#[SensitiveParameter] ?string $password): void
    {
        // Eloquent compares a new encrypted value with the old one by decrypting both; an old one that can't be read any
        // more would stop the save that replaces it.
        if ($this->hasPassword() && $this->storedPassword() === null) {
            $this->original['password'] = $password === null ? '' : null;
        }

        $this->password = $password;
    }

    public function smtp(): SmtpSettings
    {
        $password = $this->storedPassword();

        return new SmtpSettings(
            host: (string) $this->host,
            port: (int) $this->port,
            encryption: (string) $this->encryption,
            username: $this->username,
            password: $password,
            fromAddress: (string) $this->from_address,
            fromName: (string) $this->from_name,
            passwordUnreadable: $this->hasPassword() && $password === null,
        );
    }
}
