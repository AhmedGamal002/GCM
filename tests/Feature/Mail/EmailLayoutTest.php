<?php

namespace Tests\Feature\Mail;

use App\Domain\Otp\Mail\OtpCodeMail;
use App\Domain\Reports\Sustainability\Mail\MonthlyReportReminderMail;
use App\Domain\Settings\Mail\MailSettingsTestMail;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Every e-mail goes out in our layout with the GCM logo embedded in the message (not linked), and the "forgot
 * password" one is ours too — it used to be Laravel's stock template, with APP_NAME and an English-only body.
 */
class EmailLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance('tenant', Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']));
    }

    /** @return list<Email> */
    private function sent(): array
    {
        return array_map(
            fn ($sent) => $sent->getOriginalMessage(),
            iterator_to_array(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())
        );
    }

    private function assertBranded(Email $email): void
    {
        $html = $email->getHtmlBody();
        $logo = collect($email->getAttachments())->first(fn ($part) => $part->getDisposition() === 'inline');

        $this->assertNotNull($logo, 'the logo is embedded in the message');
        $this->assertSame('image/png', $logo->getMediaType().'/'.$logo->getMediaSubtype());
        $this->assertStringContainsString('src="cid:'.$logo->getContentId().'"', $html);
        $this->assertStringContainsString('GLOBAL CLEAR MISSION', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_the_password_reset_email_is_ours_with_the_logo(): void
    {
        User::factory()->create(['name' => 'Forgetful', 'email' => 'forgot@gcm.test']);
        $this->forgetTenant();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'forgot@gcm.test'])->assertOk();

        $this->assertCount(1, $sent = $this->sent());
        $this->assertSame('forgot@gcm.test', $sent[0]->getTo()[0]->getAddress());
        $this->assertSame('Reset your password — GLOBAL CLEAR MISSION', $sent[0]->getSubject());
        $this->assertBranded($sent[0]);
        $html = $sent[0]->getHtmlBody();
        $this->assertStringContainsString('Hello Forgetful,', $html);
        $this->assertStringContainsString(url('/reset-password/'), $html);
        $this->assertStringContainsString('email=forgot%40gcm.test', $html);
        $this->assertStringContainsString('valid for 60 minutes', $html);
    }

    public function test_the_password_reset_email_follows_the_language_of_the_request(): void
    {
        User::factory()->create(['email' => 'forgot@gcm.test']);
        $this->forgetTenant();

        $this->withSession(['locale' => 'ar'])->withHeader('Referer', config('app.url'))
            ->postJson('/api/v1/auth/forgot-password', ['email' => 'forgot@gcm.test'])->assertOk();

        $email = $this->sent()[0];
        $this->assertSame('إعادة تعيين كلمة المرور — الرسالة الواضحة العالمية', $email->getSubject());
        $this->assertStringContainsString('dir="rtl"', $email->getHtmlBody());
        $this->assertStringContainsString('الرابط صالح لمدة 60 دقيقة', $email->getHtmlBody());
    }

    public function test_every_system_email_carries_the_logo(): void
    {
        $user = User::factory()->create();

        Mail::to('a@example.com')->send(new OtpCodeMail($user, '123456', 10));
        Mail::to('a@example.com')->send(new MonthlyReportReminderMail($user, 'November 2026', 3, url('/app/reports')));
        Mail::to('a@example.com')->send(new MailSettingsTestMail);

        $this->assertCount(3, $sent = $this->sent());
        foreach ($sent as $email) {
            $this->assertBranded($email);
        }
    }

    /** The forgot-password request comes from somebody who isn't signed in: no tenant is bound. */
    private function forgetTenant(): void
    {
        app()->forgetInstance('tenant');
    }
}
