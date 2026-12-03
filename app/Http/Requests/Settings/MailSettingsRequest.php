<?php

namespace App\Http\Requests\Settings;

use App\Domain\Settings\Mail\SmtpSettings;
use App\Models\TenantMailSetting;
use App\Models\TenantSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * What saving the e-mail settings and testing them have in common: the same fields, and the same rule about the
 * password — left blank it means the saved one, and the saved one only ever goes to the server it was saved for.
 */
abstract class MailSettingsRequest extends FormRequest
{
    private ?TenantMailSetting $saved = null;

    public function authorize(): bool
    {
        return $this->user()?->can('update', TenantSetting::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('host'))) {
            $this->merge(['host' => strtolower(rtrim(trim($this->input('host')), '.')) ?: null]);
        }
    }

    public function rules(): array
    {
        // No control character anywhere: these end up in e-mail headers and in the conversation with the server.
        $plain = 'not_regex:/[\x00-\x1F\x7F]/';

        return [
            'host' => ['required', 'string', 'max:253', 'regex:/\A[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*\z/'],
            'port' => ['required', 'integer', Rule::in(config('mail_settings.ports'))],
            'encryption' => ['required', 'string', Rule::in(SmtpSettings::ENCRYPTIONS)],
            'username' => ['nullable', 'string', 'max:255', $plain],
            'password' => ['nullable', 'string', 'max:255', $plain],
            'from_address' => ['required', 'string', 'max:255', 'email:rfc,filter', $plain],
            'from_name' => ['required', 'string', 'max:100', $plain],
        ];
    }

    public function messages(): array
    {
        return [
            'host.regex' => __('Enter the server name only, for example smtp.example.com.'),
            'from_name.not_regex' => __('This field contains characters that are not allowed.'),
            'from_address.not_regex' => __('This field contains characters that are not allowed.'),
            'username.not_regex' => __('This field contains characters that are not allowed.'),
            'password.not_regex' => __('This field contains characters that are not allowed.'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Nothing to log in with, or a password was typed: no saved password is involved.
            if (blank($this->input('username')) || filled($this->input('password'))) {
                return;
            }

            if (! $this->saved()->hasPassword()) {
                $validator->errors()->add('password', __('Enter the password.'));
            } elseif ($this->saved()->host !== $this->input('host')) {
                $validator->errors()->add('password', __('The server name changed, so type the password again. The saved password is only used with the server it was saved for.'));
            }
        });
    }

    protected function saved(): TenantMailSetting
    {
        return $this->saved ??= TenantMailSetting::current();
    }
}
