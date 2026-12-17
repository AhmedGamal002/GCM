<?php

namespace App\Domain\Trips\Support;

use App\Models\Project;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Whose signature and stamp a completed trip carries (PH03 row 15, product owner 2026-12-14 — revises د5): the two
 * people CHOSEN on the trip — `gcm_approver_id` for GCM and `client_approver_id` for the client — whoever submits
 * the form. With nobody chosen: GCM's is the staff member completing the trip, the client's is the project's
 * representative (ProjectRepresentativeSignature, row 18).
 *
 * The one place that answers "may this person be chosen" and "may their saved images be used / shown": the form's
 * lists and signature preview (TripOptionController), the save (TripInput) and the completing step (TripSignatures)
 * all ask here. UserPolicy is untouched — the preview shows an account's images only while that account is a choice
 * of the form, not because the viewer may open the account.
 */
final class TripSigners
{
    // ------------------------------------------------------------------ GCM

    /** The accounts `$actor` may choose as GCM's representative (the form's list): active staff he may know about. */
    public static function gcmChoices(User $actor): Builder
    {
        // Data Entry never sees the System Admin's account (User::scopeVisibleTo).
        return User::query()->visibleTo($actor)
            ->where('users.status', 'active')
            ->whereHas('roles', fn (Builder $r) => $r->whereIn('name', TripActors::STAFF_ROLES));
    }

    /** Whether the account can still stand for GCM on a trip it is already on: an active System Admin / Data Entry. */
    public static function canSignForGcm(?User $user): bool
    {
        return $user !== null && $user->status === 'active' && TripActors::isStaff($user);
    }

    /**
     * A choice of `$actor` is valid when it is in his list — or when it is the person the trip already has (a System
     * Admin who put himself on the trip stays on it when Data Entry completes it).
     */
    public static function assertGcmChoice(?User $user, User $actor, bool $alreadyOnTrip): void
    {
        $valid = $user !== null && ($alreadyOnTrip ? self::canSignForGcm($user) : self::gcmChoices($actor)->whereKey($user->id)->exists());

        if (! $valid) {
            throw ValidationException::withMessages([
                'gcm_approver_id' => __('GCM\'s representative must be an active system admin or data entry account from the list.'),
            ]);
        }
    }

    /** Who signs for GCM when `$actor` completes `$trip`. */
    public static function gcm(Trip $trip, User $actor): User
    {
        if ($trip->gcm_approver_id === null || (int) $trip->gcm_approver_id === (int) $actor->id) {
            return $actor;
        }

        $chosen = User::find($trip->gcm_approver_id);
        self::assertGcmChoice($chosen, $actor, alreadyOnTrip: true);

        return $chosen;
    }

    // --------------------------------------------------------------- client

    /** The client's chosen representative of `$trip` (null = none chosen). */
    public static function chosenClient(Trip $trip): ?User
    {
        return $trip->client_approver_id === null ? null : User::find($trip->client_approver_id);
    }

    /**
     * Who signs for the client with a SAVED signature when the trip completes without them — null when an image has to
     * be uploaded: the chosen person, else the project's representative.
     */
    public static function clientWithSavedSignature(?User $chosen, Project $project): ?User
    {
        if ($chosen === null) {
            return ProjectRepresentativeSignature::for($project);
        }

        return $chosen->signature_image !== null && self::clientImagesUsable($chosen, $project) ? $chosen : null;
    }

    /**
     * Whether a client account's saved images may go on a trip of the project: an account of the client that sees the
     * project and isn't deactivated (on vacation is fine, as for the project's representative).
     */
    public static function clientImagesUsable(User $user, Project $project): bool
    {
        return $user->isClient() && $user->status !== 'deactivated' && $project->isVisibleTo($user);
    }

    // ------------------------------------------------------ the form's preview

    /**
     * The person whose saved signature the form shows for GCM: the one asked for, if `$actor` may choose them (or
     * they are already on the open trip being edited), else himself.
     */
    public static function gcmForPreview(User $actor, ?User $asked, ?Trip $editing): User
    {
        if ($asked === null || $asked->is($actor)) {
            return $actor;
        }

        self::assertGcmChoice($asked, $actor, alreadyOnTrip: self::awaitsSignatures($editing) && (int) $editing->gcm_approver_id === (int) $asked->id);

        return $asked;
    }

    /** The same for the client: the person asked for — one of the project's list, or the one already on the open trip —, else the project's representative (null = none with a saved signature). */
    public static function clientForPreview(Project $project, ?User $asked, ?Trip $editing): ?User
    {
        if ($asked === null) {
            return ProjectRepresentativeSignature::for($project);
        }

        $onTrip = self::awaitsSignatures($editing)
            && (int) $editing->client_approver_id === (int) $asked->id
            && (int) $editing->project_id === (int) $project->id;

        if (! $onTrip && ! app(ClientApproverResolver::class)->canApproveFor($asked, $project)) {
            throw ValidationException::withMessages([
                'client_approver_id' => __('The default client approver must be an active account of the client that sees the project.'),
            ]);
        }

        return $asked;
    }

    /** A trip that can still be completed — a completed or cancelled one has nobody left to sign for. */
    private static function awaitsSignatures(?Trip $trip): bool
    {
        return $trip !== null && in_array($trip->status, [
            Trip::STATUS_AWAITING_CLIENT_APPROVAL, Trip::STATUS_CLIENT_APPROVED, Trip::STATUS_CLIENT_ISSUE,
        ], true);
    }
}
