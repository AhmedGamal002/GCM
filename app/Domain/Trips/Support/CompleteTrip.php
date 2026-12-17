<?php

namespace App\Domain\Trips\Support;

use App\Domain\Trips\Documents\TripDocumentNumber;
use App\Domain\Trips\Quota\TripQuota;
use App\Models\Trip;
use App\Models\User;

/**
 * The one way a trip reaches `completed`, whichever path leads there (the
 * final approval — after the client's approval or without it —, rejecting
 * the client's objection, or creating a trip that needs no client approval):
 *
 *  1. the signatures: when the trip has no client's one, the chosen client
 *     representative's saved signature or one uploaded by staff (د4, PH03
 *     rows 18 and 15), then that of GCM's chosen representative (د5 as
 *     revised by row 15) — TripSignatures;
 *  2. the completion requirements (TripCompletionRequirements) — nothing
 *     completes without them;
 *  3. the status, who completed it and when;
 *  4. the PO deduction (TripQuota::settle(), ج1 as revised: a trip is deducted when it is completed);
 *  5. the containers move (TripAssetMovement, ج3);
 *  6. the number of its generated documents is reserved (TripDocumentNumber, د2) — at completion rather than
 *     when a document is first opened, so the trips summary report shows DN-/M- for every completed trip.
 *
 * Runs inside the caller's transaction, on the locked row.
 */
final class CompleteTrip
{
    /**
     * @param  array<string, mixed>  $completion  the signature input (see TripSignatures::forCompletion())
     */
    public static function run(Trip $trip, User $actor, array $completion, TripFiles $files): void
    {
        TripSignatures::forCompletion($trip, $actor, $completion, $files);
        TripCompletionRequirements::assertMet($trip);

        $trip->status = Trip::STATUS_COMPLETED;
        $trip->completed_by = $actor->id; // who really did it — whose signature it carries is gcm_signer_id
        $trip->completed_at = now();
        $trip->updated_by = $actor->id;
        $trip->save();

        app(TripQuota::class)->settle($trip, $actor);
        TripAssetMovement::apply($trip, $actor);
        TripDocumentNumber::reserve($trip);
    }
}
