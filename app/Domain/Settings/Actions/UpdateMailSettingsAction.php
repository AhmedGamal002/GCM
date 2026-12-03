<?php

namespace App\Domain\Settings\Actions;

use App\Models\TenantMailSetting;
use App\Models\User;

/**
 * Saves the tenant's mailbox; from then on its e-mail goes out with it. The password: a typed one replaces the saved one, a blank one keeps it — unless the
 * server changed or the login was removed, then the saved one is dropped (never sent to another server).
 */
class UpdateMailSettingsAction
{
    /** @param  array<string, mixed>  $data  UpdateMailSettingsRequest::validated() */
    public function execute(array $data, User $actor): TenantMailSetting
    {
        $settings = TenantMailSetting::current();
        $hostBefore = $settings->host;

        $settings->fill($data);
        $settings->enabled = true;

        if (blank($settings->username)) {
            $settings->replacePassword(null);
        } elseif (filled($data['password'] ?? null)) {
            $settings->replacePassword($data['password']);
        } elseif ($settings->host !== $hostBefore) {
            $settings->replacePassword(null);
        }

        $settings->updated_by = $actor->id;
        $settings->save();

        return $settings;
    }
}
