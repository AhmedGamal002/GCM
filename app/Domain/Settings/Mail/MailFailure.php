<?php

namespace App\Domain\Settings\Mail;

use Symfony\Component\Mailer\Exception\TransportException;
use Throwable;

/**
 * An e-mail that could not be sent, reduced to ONE known reason. The exception's own text is for the log (the server's
 * name and answer code, never the login); what a person reads is message(), in their language.
 */
class MailFailure extends TransportException
{
    public const SENT = 'sent'; // not a failure: the code a successful test is kept with

    public const AUTH = 'auth';

    public const APP_PASSWORD = 'app_password';

    public const SMTP_LOGIN_OFF = 'smtp_login_off';

    public const HOST_NOT_FOUND = 'host_not_found';

    public const HOST_BLOCKED = 'host_blocked';

    public const CONNECT = 'connect';

    public const ENCRYPTION = 'encryption';

    public const CERTIFICATE = 'certificate';

    public const SENDER = 'sender';

    public const RECIPIENT = 'recipient';

    public const REJECTED = 'rejected';

    public const TEMPORARY = 'temporary';

    public const PASSWORD_UNREADABLE = 'password_unreadable';

    public const UNKNOWN = 'unknown';

    public const STAGE_CONNECT = 'connect';

    public const STAGE_EHLO = 'ehlo';

    public const STAGE_STARTTLS = 'starttls';

    public const STAGE_AUTH = 'auth';

    public const STAGE_SENDER = 'mail_from';

    public const STAGE_RECIPIENT = 'rcpt_to';

    public const STAGE_DATA = 'data';

    public string $reason = self::UNKNOWN;

    public static function of(string $reason, string $server): self
    {
        $failure = new self("E-mail not sent through {$server}: {$reason}.");
        $failure->reason = $reason;

        return $failure;
    }

    /** What the transport threw, at which step of the conversation. Nothing of the original is kept but its answer code. */
    public static function from(Throwable $e, SmtpSettings $settings, string $stage): self
    {
        $reason = self::classify($e, $stage);
        $code = (int) $e->getCode();

        $failure = new self("E-mail not sent through {$settings->host}:{$settings->port}: {$reason} (step: {$stage}, answer: ".($code ?: 'none').').', $code);
        $failure->reason = $reason;

        return $failure;
    }

    private static function classify(Throwable $e, string $stage): string
    {
        $text = $e->getMessage();
        $code = (int) $e->getCode();

        // Reasons a provider spells out, at whatever step it does so.
        if (preg_match('/5\.7\.139|5\.7\.30|SmtpClientAuthentication is disabled|Basic authentication is (not supported|disabled)/i', $text)) {
            return self::SMTP_LOGIN_OFF;
        }
        if (preg_match('/application-specific password|app(-| )password/i', $text)) {
            return self::APP_PASSWORD;
        }
        if (preg_match('/certificate|did not match expected CN/i', $text)) {
            return self::CERTIFICATE;
        }
        if (preg_match('/getaddrinfo|php_network_getaddresses/i', $text)) {
            return self::HOST_NOT_FOUND;
        }

        return match ($stage) {
            self::STAGE_CONNECT => self::atConnect($text, $code),
            self::STAGE_EHLO, self::STAGE_STARTTLS => match (true) {
                str_contains($text, 'TLS') => self::ENCRYPTION,
                $stage === self::STAGE_STARTTLS => self::ENCRYPTION,
                default => self::byCode($code),
            },
            self::STAGE_AUTH => match (true) {
                $code === 538, str_contains($text, 'Must issue a STARTTLS') => self::ENCRYPTION,
                $code === 421, $code === 454 => self::TEMPORARY,
                $code === 0 => self::CONNECT,
                default => self::AUTH,
            },
            self::STAGE_SENDER => match (true) {
                (bool) preg_match('/STARTTLS|TLS (is )?required|encrypt/i', $text) => self::ENCRYPTION,
                in_array($code, [530, 535], true), (bool) preg_match('/authentication required|not authenticated/i', $text) => self::AUTH,
                $code >= 400 && $code < 500 => self::TEMPORARY,
                $code === 0 => self::CONNECT,
                default => self::SENDER,
            },
            // Many servers only judge the sender once they know the recipient.
            self::STAGE_RECIPIENT => match (true) {
                $code === 0 => self::CONNECT,
                in_array($code, [530, 535], true), (bool) preg_match('/authentication required|not authenticated/i', $text) => self::AUTH,
                (bool) preg_match('/sender|not owned by/i', $text) => self::SENDER,
                $code >= 400 && $code < 500 => self::TEMPORARY,
                default => self::RECIPIENT,
            },
            self::STAGE_DATA => match (true) {
                (bool) preg_match('/SendAsDenied|5\.7\.60|send as|sender/i', $text) => self::SENDER,
                default => self::byCode($code),
            },
            default => self::byCode($code),
        };
    }

    private static function atConnect(string $text, int $code): string
    {
        if (str_starts_with($text, 'Connection could not be established')) {
            return preg_match('/SSL operation failed|SSL: |crypto/', $text) ? self::ENCRYPTION : self::CONNECT;
        }

        // Reached, but it never greeted us: a server that expects an encrypted connection waits in silence, or hangs up.
        return $code === 0 ? self::ENCRYPTION : self::byCode($code);
    }

    private static function byCode(int $code): string
    {
        return match (true) {
            $code >= 400 && $code < 500 => self::TEMPORARY,
            $code >= 500 => self::REJECTED,
            default => self::CONNECT,
        };
    }

    /** The sentence for the reader — never the server's own words. */
    public static function message(string $reason): string
    {
        return match ($reason) {
            self::SENT => __('The test e-mail was sent. Check the inbox (and the spam folder).'),
            self::AUTH => __('The mail server refused the login. Check the username and the password.'),
            self::APP_PASSWORD => __('The mail provider asks for an app password: create one in the mailbox account and type it here instead of the normal password.'),
            self::SMTP_LOGIN_OFF => __('The mail provider has username and password sending turned off for this mailbox. Its administrator has to allow "SMTP AUTH" first, or another mailbox has to be used.'),
            self::HOST_NOT_FOUND => __('The mail server was not found. Check the server name.'),
            self::HOST_BLOCKED => __('This server address is not allowed: it belongs to an internal network.'),
            self::CONNECT => __('Could not connect to the mail server. Check the server name and the port; the hosting may also be blocking this port.'),
            self::ENCRYPTION => __('The encryption does not match what the server expects on this port. Usually: SSL/TLS with port 465, STARTTLS with port 587.'),
            self::CERTIFICATE => __("The server's security certificate is not valid for this name. Check the server name with the mail provider."),
            self::SENDER => __('The mail server refused the sender e-mail. It usually has to be the same address as the mailbox.'),
            self::RECIPIENT => __('The mail server refused the recipient e-mail. Check the address.'),
            self::REJECTED => __('The mail server accepted the login but refused the message. Ask the mail provider about the mailbox limits.'),
            self::TEMPORARY => __('The mail server asked to try again later. Wait a few minutes and test again.'),
            self::PASSWORD_UNREADABLE => __('The saved password can no longer be read. Type it again and save.'),
            default => __('The test e-mail could not be sent. Review the settings and try again.'),
        };
    }
}
