<?php

namespace App\Support;

use App\Domain\Settings\Support\GeneralSettings;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * How long a sign-in on the website lasts: the hours the system admin set (GeneralSettings, SESSION_LIFETIME until then)
 * counted from the sign-in itself, whatever is done meanwhile (product owner, 2026-12-21). A change applies at once, to
 * those already signed in too. EnsureTenant ends it; the pages warn ten minutes before (resources/js/gcm-session.js).
 * The mobile tokens have their own fixed life (sanctum.expiration).
 */
final class SignInWindow
{
    private const KEY = 'signed_in_at';

    /**
     * Listens to Login. A login that came from an old "remember me" cookie (they were valid for a year) doesn't start a new
     * window: it is stamped as already over, so the user signs in with the password.
     */
    public static function start(Login $event): void
    {
        if ($event->guard === 'web' && request()->hasSession()) {
            request()->session()->put(self::KEY, $event->remember ? 0 : now()->getTimestamp());
        }
    }

    /** Seconds until the signed-in user of the website is signed out (0 = over); null for a guest or a token. */
    public static function secondsLeft(Request $request): ?int
    {
        if (! $request->hasSession() || ! Auth::guard('web')->check()) {
            return null;
        }

        // A session opened before this rule existed: its window starts now.
        if (! $request->session()->has(self::KEY)) {
            $request->session()->put(self::KEY, now()->getTimestamp());
        }

        $minutes = app(GeneralSettings::class)->signInMinutes((int) Auth::guard('web')->user()->tenant_id);

        return max(0, (int) $request->session()->get(self::KEY) + $minutes * 60 - now()->getTimestamp());
    }
}
