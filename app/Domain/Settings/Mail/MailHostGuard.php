<?php

namespace App\Domain\Settings\Mail;

/**
 * Where a tenant's mail server may live. The host is typed by a person, so without this the test button (and every
 * e-mail after it) could be pointed at the server's own machine or the network behind it. The check is made on the
 * RESOLVED address, and TenantSmtpTransport then connects to that very address, so a name that resolves to something
 * else a moment later changes nothing.
 */
class MailHostGuard
{
    /**
     * The address to connect to.
     *
     * @throws MailFailure host_not_found | host_blocked
     */
    public function resolve(string $host): string
    {
        $addresses = $this->addresses($host);

        if ($addresses === []) {
            throw MailFailure::of(MailFailure::HOST_NOT_FOUND, $host);
        }

        if (! config('mail_settings.allow_private_hosts')) {
            foreach ($addresses as $address) {
                if (! self::isPublic($address)) {
                    throw MailFailure::of(MailFailure::HOST_BLOCKED, $host);
                }
            }
        }

        return $addresses[0];
    }

    /** @return list<string> */
    protected function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        // gethostbynamel() answers with the operating system's own resolver — IPv4 only, so ask DNS for IPv6 after it.
        $found = @gethostbynamel($host) ?: [];

        if ($found === []) {
            $found = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');
        }

        return array_values(array_filter($found, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false));
    }

    public static function isPublic(string $ip): bool
    {
        // Loopback, private, link-local, carrier-grade NAT, documentation, reserved…
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        $packed = (string) inet_pton($ip);

        if (strlen($packed) === 4) {
            return ord($packed[0]) < 224; // multicast and above
        }

        // IPv6: multicast, and the ranges that carry an IPv4 address inside them (mapped, NAT64, 6to4, Teredo).
        return ord($packed[0]) !== 0xFF
            && ! str_starts_with($packed, str_repeat("\0", 10))
            && ! str_starts_with($packed, "\x00\x64\xff\x9b")
            && ! str_starts_with($packed, "\x20\x02")
            && ! str_starts_with($packed, "\x20\x01\x00\x00");
    }
}
