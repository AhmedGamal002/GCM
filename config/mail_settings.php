<?php

/*
 * The per-tenant e-mail settings (General Settings page, system admin) — see App\Domain\Settings\Mail.
 * Nothing here is a secret; the mailbox itself is stored per tenant in `tenant_mail_settings`.
 */
return [

    // The only ports the settings accept: the usual mail ones, so the page can't be used to knock on other services.
    'ports' => [25, 465, 587, 2525],

    // A mail server on a loopback / private address is refused everywhere except on a developer's machine and in the
    // tests (where the fake SMTP server lives). Deliberately not its own .env switch.
    'allow_private_hosts' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),

    // Seconds to wait for the mail server, for real e-mails and for the "send test e-mail" button.
    'timeout' => 20,
    'test_timeout' => 8,

    // "Send test e-mail" presses allowed: per admin per minute, and per tenant per hour.
    'tests_per_minute' => 5,
    'tests_per_hour' => 30,

    // Quick fill — host, port and encryption only. Checked against the providers' own help pages on 2026-12-02:
    //   Hostinger      hostinger.com/support/1575756 (465 SSL, or 587 STARTTLS)
    //   Google         knowledge.workspace.google.com "Send email from a printer, scanner, or app" (587 TLS, or 465 SSL)
    //   Microsoft 365  learn.microsoft.com "How to set up a … application to send email" (587 STARTTLS; 465 not supported)
    //   Zoho           zoho.com/mail/help/zoho-smtp.html (own domain: smtppro.zoho.com 465 SSL, or 587 TLS)
    // `hidden` keeps a provider out of the list (its hint and texts stay ready): drop the flag to offer it again.
    'presets' => [
        'hostinger' => ['label' => 'Hostinger', 'host' => 'smtp.hostinger.com', 'port' => 465, 'encryption' => 'ssl'],
        'google' => ['label' => 'Google Workspace / Gmail', 'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'starttls'],
        'microsoft' => ['label' => 'Microsoft 365', 'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'starttls', 'hidden' => true],
        'zoho' => ['label' => 'Zoho Mail', 'host' => 'smtppro.zoho.com', 'port' => 465, 'encryption' => 'ssl'],
    ],
];
