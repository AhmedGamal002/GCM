<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Support\GeneralSettings;
use App\Models\TenantSetting;

class UpdateGeneralSettingsAction
{
    public function __construct(private readonly GeneralSettings $settings) {}

    /**
     * @param  array{sign_in_hours: int|string}  $data
     */
    public function execute(array $data): void
    {
        TenantSetting::updateOrCreate(['key' => GeneralSettings::SIGN_IN_HOURS], ['value' => (string) (int) $data['sign_in_hours']]);
        $this->settings->refresh();
    }
}
