<?php

namespace App\Domain\Settings\Mail;

use LogicException;
use SensitiveParameter;

/** One outgoing mailbox: the saved settings of a tenant, or the ones typed in the form being tested. */
final class SmtpSettings
{
    public const ENCRYPTION_NONE = 'none';

    public const ENCRYPTION_STARTTLS = 'starttls';

    public const ENCRYPTION_SSL = 'ssl';

    public const ENCRYPTIONS = [self::ENCRYPTION_NONE, self::ENCRYPTION_STARTTLS, self::ENCRYPTION_SSL];

    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $encryption,
        public readonly ?string $username,
        #[SensitiveParameter] public readonly ?string $password,
        public readonly string $fromAddress,
        public readonly string $fromName,
        public readonly bool $passwordUnreadable = false,
    ) {}

    /** A keyed hash of everything above: "are these the same settings?" without keeping them. */
    public function fingerprint(): string
    {
        return hash_hmac('sha256', serialize([
            $this->host, $this->port, $this->encryption, $this->username, $this->password, $this->fromAddress, $this->fromName,
        ]), (string) config('app.key'));
    }

    /** What a dump shows: never the password. */
    public function __debugInfo(): array
    {
        return ['host' => $this->host, 'port' => $this->port, 'encryption' => $this->encryption, 'username' => $this->username, 'password' => '***'];
    }

    public function __serialize(): array
    {
        throw new LogicException('Mail settings are read when they are used; they are never serialized.');
    }
}
