<?php

namespace App\Domain\Trips\Support;

use App\Models\Project;
use App\Models\User;

/**
 * Whose saved signature stands for the client when a trip is completed without the client's approval (PH03 row 18,
 * 2026-12-10 — revises decision د4): the project's representative (`projects.representative_id`, a client account),
 * if it isn't deactivated and has a saved signature. Their stamp goes with it (none if they have none). With no such
 * account, GCM staff upload an image of the client's signature as before.
 *
 * The one rule for it: TripSignatures::forCompletion() takes it, and the staff form asks it
 * (GET /trips/options/client-signature) to show whose signature will be used.
 */
final class ProjectRepresentativeSignature
{
    public static function for(?Project $project): ?User
    {
        $representative = $project?->representative;

        if ($representative === null
            || $representative->status === 'deactivated'
            || ! $representative->isClient()
            || $representative->signature_image === null) {
            return null;
        }

        return $representative;
    }
}
