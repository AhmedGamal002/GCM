<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Super Admin is signed out after `session.sign_in_minutes` (SESSION_LIFETIME) without using the panel — what the
 * session's own lifetime did until it was raised to a week for the tenants' "sign-in duration" setting, which is not his.
 */
class EndIdlePlatformSession
{
    private const KEY = 'platform_used_at';

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('platform');
        $limit = (int) config('session.sign_in_minutes') * 60;

        // "Remember me" on the Super Admin's own login page keeps its meaning: that cookie would sign him in again anyway.
        $remembered = (bool) $request->cookies->get($guard->getRecallerName());

        if (! $remembered && $guard->check() && now()->getTimestamp() - (int) $request->session()->get(self::KEY, now()->getTimestamp()) >= $limit) {
            $guard->logout();
            $request->session()->forget(self::KEY);
            $request->session()->regenerate();

            return redirect()->route('platform.login');
        }

        $response = $next($request);

        // Also after the sign-in itself, so an old time never ends a new one.
        if ($guard->check()) {
            $request->session()->put(self::KEY, now()->getTimestamp());
        }

        return $response;
    }
}
