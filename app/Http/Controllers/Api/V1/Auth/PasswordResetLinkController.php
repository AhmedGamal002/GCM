<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * Same reasoning as LoginController: one API endpoint for both the web
 * panel and (later) the mobile app, instead of a classic form post.
 */
class PasswordResetLinkController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        // The answer is the same whether or not the address belongs to an account (and whether the link was sent or
        // held back by the broker's own per-user throttle): "no such user" / "please wait" would tell a stranger
        // which emails are registered.
        Password::broker('users')->sendResetLink($request->only('email'), $this->send(...));

        return response()->json(['message' => __(Password::RESET_LINK_SENT)]);
    }

    /**
     * What the broker does itself when it is given no callback, except that an e-mail that can't go out (mail server
     * down or set up wrong) is reported instead of thrown: only a registered address gets this far, so a 500 here
     * would tell it apart from an unknown one.
     */
    private function send(User $user, #[\SensitiveParameter] string $token): void
    {
        try {
            $user->sendPasswordResetNotification($token);
        } catch (Throwable $e) {
            report($e);

            // Nobody received this token, so it must not hold back the next try (the broker's 60 seconds). Only this
            // one: while a slow mail server kept us waiting, another request may have sent a newer link.
            $broker = Password::broker('users');
            if ($broker->tokenExists($user, $token)) {
                $broker->deleteToken($user);
            }

            return;
        }

        event(new PasswordResetLinkSent($user));
    }
}
