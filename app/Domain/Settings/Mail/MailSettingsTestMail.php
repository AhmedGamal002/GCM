<?php

namespace App\Domain\Settings\Mail;

use App\Support\Brand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The "send test e-mail" message of the General Settings page. */
class MailSettingsTestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Test e-mail — :app', ['app' => Brand::name()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.mail-settings-test');
    }
}
