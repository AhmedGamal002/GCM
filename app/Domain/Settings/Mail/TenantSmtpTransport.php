<?php

namespace App\Domain\Settings\Mail;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\RawMessage;

/**
 * SMTP with a tenant's own settings. It remembers which step of the conversation it is at, and turns any failure into
 * a MailFailure: what went wrong in one word, and nothing of the login — neither in the message nor in the stack trace
 * (Symfony's own exception is dropped on purpose: its trace holds the commands it was sending).
 */
class TenantSmtpTransport extends EsmtpTransport
{
    private string $stage = MailFailure::STAGE_CONNECT;

    public function __construct(
        private readonly SmtpSettings $settings,
        private readonly MailHostGuard $guard,
        float $timeout,
    ) {
        parent::__construct($settings->host, $settings->port, $settings->encryption === SmtpSettings::ENCRYPTION_SSL);

        $this->socket()->setTimeout($timeout);

        // "none" means none, and STARTTLS must really happen: neither is silently turned into the other.
        $this->setAutoTls($settings->encryption === SmtpSettings::ENCRYPTION_STARTTLS);
        $this->setRequireTls($settings->encryption === SmtpSettings::ENCRYPTION_STARTTLS);

        if (filled($settings->username)) {
            $this->setUsername($settings->username);
            $this->setPassword((string) $settings->password);
        }

        if (filled($domain = config('mail.mailers.smtp.local_domain'))) {
            $this->setLocalDomain($domain);
        }
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        if ($this->settings->passwordUnreadable && filled($this->settings->username)) {
            throw MailFailure::of(MailFailure::PASSWORD_UNREADABLE, $this->settings->host);
        }

        $this->stage = MailFailure::STAGE_CONNECT;

        try {
            return parent::send($message, $envelope);
        } catch (MailFailure $e) {
            throw $e;
        } catch (TransportExceptionInterface $e) {
            $failure = MailFailure::from($e, $this->settings, $this->stage);
        }

        // Thrown out here, not in the catch, so the original is not attached to it.
        throw $failure;
    }

    /**
     * Every connection — the first and any later one — goes to the address the guard approves at that moment, while the
     * server's certificate is still checked against the name the admin typed.
     */
    public function start(): void
    {
        $ip = $this->guard->resolve($this->settings->host);

        $this->socket()->setHost(str_contains($ip, ':') ? "[{$ip}]" : $ip)->setStreamOptions(['ssl' => [
            'peer_name' => $this->settings->host,
            'SNI_enabled' => true,
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
        ]]);

        parent::start();
    }

    public function executeCommand(string $command, array $codes): string
    {
        $this->stage = match (true) {
            str_starts_with($command, 'EHLO '), str_starts_with($command, 'HELO ') => MailFailure::STAGE_EHLO,
            $command === "STARTTLS\r\n" => MailFailure::STAGE_STARTTLS,
            str_starts_with($command, 'AUTH ') => MailFailure::STAGE_AUTH,
            str_starts_with($command, 'MAIL FROM:') => MailFailure::STAGE_SENDER,
            str_starts_with($command, 'RCPT TO:') => MailFailure::STAGE_RECIPIENT,
            $command === "DATA\r\n", $command === "\r\n.\r\n" => MailFailure::STAGE_DATA,
            default => $this->stage,
        };

        // Symfony attaches the conversation so far to the sent message: throw away the part that holds the login.
        if ($this->stage === MailFailure::STAGE_SENDER) {
            $this->socket()->getDebug();
        }

        return parent::executeCommand($command, $codes);
    }

    private function socket(): SocketStream
    {
        $stream = $this->getStream();
        assert($stream instanceof SocketStream);

        return $stream;
    }
}
