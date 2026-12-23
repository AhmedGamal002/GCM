<?php

namespace App\Domain\Settings\Support;

use App\Concerns\BelongsToTenant;
use App\Models\TenantSetting;

/**
 * A per-tenant setting the system admin changes on the General Settings page (2026-12-22): how long a sign-in on the
 * website lasts, in hours, counted from the sign-in itself (SignInWindow). The verification code stays accepted for the
 * same time. Not set = SESSION_LIFETIME (`session.sign_in_minutes`).
 *
 * Takes the tenant's id rather than the bound tenant: the sign-in is checked before EnsureTenant binds it. A singleton, so
 * the setting is read once per request.
 */
class GeneralSettings
{
    public const SIGN_IN_HOURS = 'sign_in_hours';

    public const MIN_HOURS = 1;

    /** One week. The session itself is kept at least this long (config/session.php), or a longer setting would do nothing. */
    public const MAX_HOURS = 168;

    /** @var array<int, array<string, string|null>> */
    private array $stored = [];

    /** What the page shows: whole hours, the server's default rounded up when nothing was saved. */
    public function signInHours(int $tenantId): int
    {
        return max(self::MIN_HOURS, (int) ceil($this->signInMinutes($tenantId) / 60));
    }

    public function signInMinutes(int $tenantId): int
    {
        $hours = $this->value($tenantId, self::SIGN_IN_HOURS);

        return is_numeric($hours)
            ? min(self::MAX_HOURS, max(self::MIN_HOURS, (int) $hours)) * 60
            : (int) config('session.sign_in_minutes');
    }

    /** Forget what was read — called after the settings are saved. */
    public function refresh(): void
    {
        $this->stored = [];
    }

    private function value(int $tenantId, string $key): ?string
    {
        $this->stored[$tenantId] ??= TenantSetting::withoutGlobalScope(BelongsToTenant::class)
            ->where('tenant_id', $tenantId)
            ->where('key', self::SIGN_IN_HOURS)
            ->pluck('value', 'key')
            ->all();

        return $this->stored[$tenantId][$key] ?? null;
    }
}
