<?php

namespace App\Http\Requests\Settings;

use App\Domain\Settings\Mail\SmtpSettings;

/** The "send test e-mail" button: the form as it is now, saved or not, plus where to send. */
class TestMailSettingsRequest extends MailSettingsRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'test_to' => ['required', 'string', 'max:255', 'email:rfc,filter'],
        ];
    }

    public function settings(): SmtpSettings
    {
        $data = $this->validated();
        $hasLogin = filled($data['username'] ?? null);
        $useSaved = $hasLogin && blank($data['password'] ?? null);

        return new SmtpSettings(
            host: $data['host'],
            port: (int) $data['port'],
            encryption: $data['encryption'],
            username: $hasLogin ? $data['username'] : null,
            password: ! $hasLogin ? null : ($useSaved ? $this->saved()->storedPassword() : $data['password']),
            fromAddress: $data['from_address'],
            fromName: $data['from_name'],
            passwordUnreadable: $useSaved && $this->saved()->storedPassword() === null,
        );
    }
}
