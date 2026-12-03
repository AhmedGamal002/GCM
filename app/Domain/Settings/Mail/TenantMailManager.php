<?php

namespace App\Domain\Settings\Mail;

use App\Concerns\BelongsToTenant;
use App\Models\TenantMailSetting;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;

/**
 * THE one place that decides which mailer an e-mail goes out with. It replaces Laravel's mail manager
 * (AppServiceProvider), so every `Mail::to(...)`, mail notification and queued mailable passes here — a new e-mail has
 * nothing to do to follow the tenant's settings.
 *
 *  - no mailer named → the mailer of the current tenant (MailTenant), or the server's default when there is none;
 *  - that mailer is named `tenant:{id}`. A queued mailable keeps the NAME, so its settings are read when the job runs;
 *  - the settings row is read for every e-mail, so a running worker follows a change at once. The connection is reused
 *    only while the settings stay the same;
 *  - never saved → the server's own .env mailer, exactly as before. Saved but failing → the
 *    failure is thrown, like any mail failure: never a quiet second try through another sender.
 */
class TenantMailManager extends MailManager
{
    /** @var array<int, array{key: string, mailer: Mailer}> */
    private array $tenantMailers = [];

    public function mailer($name = null)
    {
        if (! $name && ($tenantId = $this->app->make(MailTenant::class)->currentId()) !== null) {
            return $this->forTenant($tenantId);
        }

        if (is_string($name) && preg_match('/\Atenant:(\d+)\z/', $name, $match)) {
            return $this->forTenant((int) $match[1]);
        }

        return parent::mailer($name);
    }

    public function forTenant(int $tenantId): Mailer
    {
        $settings = TenantMailSetting::query()->withoutGlobalScope(BelongsToTenant::class)
            ->where('tenant_id', $tenantId)->where('enabled', true)->first()?->smtp();

        $default = $settings === null ? $this->serverDefault() : null;
        $key = $settings?->fingerprint() ?? 'default:'.spl_object_id($default);
        $cached = $this->tenantMailers[$tenantId] ?? null;

        if ($cached !== null && $cached['key'] === $key) {
            return $cached['mailer'];
        }

        $mailer = $settings !== null
            ? $this->forSettings($settings, (float) config('mail_settings.timeout'), "tenant:{$tenantId}")
            : $this->wrap("tenant:{$tenantId}", $default->getSymfonyTransport(), (array) $this->getConfig($this->getDefaultDriver()));

        $this->tenantMailers[$tenantId] = ['key' => $key, 'mailer' => $mailer];

        return $mailer;
    }

    /** A mailer with exactly these settings — the tenant's saved ones, or the form's when it is being tested. */
    public function forSettings(SmtpSettings $settings, float $timeout, string $name = 'tenant-test'): Mailer
    {
        return $this->wrap(
            $name,
            new TenantSmtpTransport($settings, $this->app->make(MailHostGuard::class), $timeout),
            ['from' => ['address' => $settings->fromAddress, 'name' => $settings->fromName]],
        );
    }

    /** The server's own mailer (.env). */
    public function serverDefault(): Mailer
    {
        return parent::mailer($this->getDefaultDriver());
    }

    /** Whether the server's own mailer really delivers (a `log` or `array` one only keeps the message). */
    public function serverDefaultDelivers(): bool
    {
        $config = (array) $this->getConfig($this->getDefaultDriver());

        return ! in_array($config['transport'] ?? null, ['log', 'array', null], true);
    }

    public function forgetMailers()
    {
        $this->tenantMailers = [];

        return parent::forgetMailers();
    }

    private function wrap(string $name, $transport, array $config): Mailer
    {
        $mailer = new Mailer($name, $this->app['view'], $transport, $this->app['events']);

        if ($this->app->bound('queue')) {
            $mailer->setQueue($this->app['queue']);
        }

        foreach (['from', 'reply_to', 'to', 'return_path'] as $type) {
            $this->setGlobalAddress($mailer, $config, $type);
        }

        return $mailer;
    }
}
