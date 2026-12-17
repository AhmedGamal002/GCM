<?php

namespace App\Domain\Trips\Quota;

use App\Models\Trip;

/**
 * Which trips hold their PO quota — the one place to change it.
 *
 * Decision ج1 as revised again (2026-12-13, client request; earlier "every
 * trip that is not cancelled", then "when the client approves it"): a trip is
 * deducted only when it is COMPLETED — whichever way it gets there (GCM's
 * final approval after the client's, or without them, rejecting the client's
 * objection, or created completed). So a trip awaiting the client, rejected
 * by them or merely approved by them holds nothing; a completed one holds one
 * consumption; cancelling gives it back ("as if it never was", FRD).
 */
final class TripConsumesQuota
{
    public const STATUSES = [Trip::STATUS_COMPLETED];

    public static function status(string $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }

    public static function trip(Trip $trip): bool
    {
        return self::status($trip->status);
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return self::STATUSES;
    }
}
