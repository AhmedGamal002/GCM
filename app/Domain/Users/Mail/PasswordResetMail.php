<?php

namespace App\Domain\Users\Mail;

use App\Models\User;
use App\Support\Brand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The "forgot password" e-mail, in our own layout and language instead of Laravel's stock template (which carried
 * APP_NAME and an English-only body). Still sent through Laravel's ResetPassword notification —
 * AppServiceProvider hands it this mailable with ResetPassword::toMailUsing — so the broker, its throttle and the
 * tenant's mail settings (User::sendPasswordResetNotification) are unchanged.
 */
class PasswordResetMail extends Mailable
{
    public function __construct(
        public readonly User $user,
        #[\SensitiveParameter] public readonly string $url,
        public readonly int $expiresInMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Reset your password — :app', ['app' => Brand::name()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reset-password');
    }
}
