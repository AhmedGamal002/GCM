<?php

namespace App\Domain\Users\Actions;

use App\Domain\OwnerStatus\OwnerCascade;
use App\Domain\OwnerStatus\OwnerGuard;
use App\Domain\Users\Exceptions\CannotDeactivateSystemAdminException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * FRD V01.14 (changed from V01.09): "(انشاء / تعديل / تعطيل) الحسابات
 * مسؤولية (مدير النظام / مدخل البيانات)" — data_entry may now deactivate
 * and reactivate accounts too, not just move them to/from on_vacation.
 * The one line that never moved between versions: "للنظام مدير واحد
 * فقط... ولا يمكن تعطيله" — the tenant's system_admin itself stays
 * untouchable by anyone, including another system_admin trying to
 * deactivate themselves. The Policy already gates the request to
 * (system_admin / data_entry); this is the second check that holds even
 * if the action is called directly.
 *
 * An account that is off stays off while its client company / contractor is
 * off (OwnerGuard), and a status chosen here is the account's own from now
 * on: reactivating its owner no longer changes it.
 */
class UpdateUserStatusAction
{
    public function execute(User $user, string $status, User $actor): User
    {
        // Second line of defence behind UserPolicy::updateStatus — holds for any caller.
        if ($actor->is($user)) {
            throw new AuthorizationException(__('You cannot change the status of your own account — ask the System Admin or Data Entry.'));
        }

        if ($status === 'deactivated' && $user->hasRole('system_admin')) {
            throw new CannotDeactivateSystemAdminException;
        }

        return DB::transaction(function () use ($user, $status, $actor) {
            OwnerGuard::assertMayReactivate($user, 'status', $status);

            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $user->status = $status;
            $user->{OwnerCascade::COLUMN} = null;
            $user->updated_by = $actor->id;
            $user->save();

            // Mobile (bearer) sessions end now; web sessions end on the account's next
            // request (EnsureTenant).
            if ($status === 'deactivated') {
                $user->tokens()->delete();
            }

            return $user;
        });
    }
}
