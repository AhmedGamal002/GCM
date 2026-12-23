<?php

namespace App\Http\Requests\Settings;

use App\Domain\Settings\Support\GeneralSettings;
use App\Models\TenantSetting;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGeneralSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', TenantSetting::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'sign_in_hours' => ['required', 'integer', 'min:'.GeneralSettings::MIN_HOURS, 'max:'.GeneralSettings::MAX_HOURS],
        ];
    }
}
