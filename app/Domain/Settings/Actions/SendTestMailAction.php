<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Mail\MailFailure;
use App\Domain\Settings\Mail\MailSettingsTestMail;
use App\Domain\Settings\Mail\SmtpSettings;
use App\Domain\Settings\Mail\TenantMailManager;
use App\Models\TenantMailSetting;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one test e-mail at once (no queue, short timeout) and keeps when and how it ended on the tenant's row.
 */
class SendTestMailAction
{
    public function __construct(private readonly TenantMailManager $mail) {}

    public function execute(SmtpSettings $settings, string $to): TenantMailSetting
    {
        $code = $this->attempt($settings, $to);

        $row = TenantMailSetting::current();
        $row->forceFill([
            'last_test_at' => now(),
            'last_test_ok' => $code === MailFailure::SENT,
            'last_test_code' => $code,
            'last_test_to' => $to,
            'last_test_key' => $settings->fingerprint(),
        ])->save();

        return $row;
    }

    private function attempt(SmtpSettings $settings, string $to): string
    {
        try {
            $this->mail->forSettings($settings, (float) config('mail_settings.test_timeout'))
                ->to($to)->send((new MailSettingsTestMail)->locale(app()->getLocale()));

            return MailFailure::SENT;
        } catch (MailFailure $e) {
            Log::warning('Test e-mail failed: '.$e->getMessage());

            return $e->reason;
        } catch (Throwable $e) {
            report($e);

            return MailFailure::UNKNOWN;
        }
    }
}
