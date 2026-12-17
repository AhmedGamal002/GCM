<?php

namespace App\Domain\Trips\Support;

use App\Models\Trip;
use App\Models\TripEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * The signature and stamp snapshots a trip carries for its documents (8.1):
 *
 *  - the client's (decision د6): taken when a client account approves —
 *    its saved signature, or one drawn at that moment (saved to the account
 *    too only if it asks), and the stamp of THAT account (empty if none);
 *  - the client's when the trip completes without them (decision د4, as
 *    revised by PH03 rows 18 and 15): the saved signature and stamp of the
 *    client's CHOSEN representative (`client_approver_id`; with nobody
 *    chosen, the project's representative), unless GCM staff upload an
 *    image of the signature (and optionally of the stamp) at the completing
 *    step — required when that person has no saved signature. A snapshot on
 *    the trip, never put on any client account;
 *  - GCM's representative (decision د5, as revised by PH03 row 15): the
 *    CHOSEN one (`gcm_approver_id`; with nobody chosen, whoever completes
 *    the trip) — their saved signature, or one drawn / uploaded now, with
 *    their saved stamp or one uploaded now. "Keep it on my profile" only
 *    ever writes to the acting user's own account, so it counts only when
 *    they are the one signing.
 *
 * Who the two people are is TripSigners. `gcm_signer_id` keeps whose
 * signature it is (the documents print their name and phone) and
 * `completed_by` who really completed the trip; the history gets its own
 * row whenever the two differ.
 *
 * Everything is copied into the trip's own files (TripFiles), so later
 * changes on an account don't touch an approved trip.
 */
final class TripSignatures
{
    /**
     * The approving client account's snapshot.
     *
     * The stamp: one uploaded on the approval page (the FRD form's optional stamp file — this trip only),
     * else the account's own (د6), else none.
     *
     * @param  array{signature?: ?UploadedFile, use_saved_signature?: bool, save_signature?: bool, stamp?: ?UploadedFile}  $input
     */
    public static function fromClientApproval(Trip $trip, User $client, array $input, TripFiles $files): void
    {
        self::signerSignature($trip, $client, $input['signature'] ?? null, (bool) ($input['use_saved_signature'] ?? false), (bool) ($input['save_signature'] ?? false), 'client_signature_path', 'signature', $files);

        if (($input['stamp'] ?? null) instanceof UploadedFile) {
            $files->put($trip, 'client_stamp_path', $input['stamp'], 'stamp');
        } else {
            self::copyStamp($trip, $client, 'client_stamp_path', $files);
        }

        $trip->client_signer_name = $client->name;
    }

    /**
     * The completing step (final approval, rejecting the objection, creating a completed trip): the client's
     * signature when the trip has none — one the client gave by approving is never replaced —, then GCM's
     * representative's.
     *
     * @param  array{client_signature?: ?UploadedFile, client_stamp?: ?UploadedFile, client_signer_name?: ?string,
     *               gcm_signature?: ?UploadedFile, gcm_stamp?: ?UploadedFile, use_saved_gcm_signature?: bool, save_gcm_signature?: bool}  $input
     */
    public static function forCompletion(Trip $trip, User $staff, array $input, TripFiles $files): void
    {
        if (! $trip->hasClientSignature()) {
            self::forClient($trip, $staff, $input, $files);
        }

        self::forGcm($trip, $staff, $input, $files);
    }

    private static function forClient(Trip $trip, User $staff, array $input, TripFiles $files): void
    {
        $project = $trip->project()->first();
        $chosen = TripSigners::chosenClient($trip);
        $upload = $input['client_signature'] ?? null;
        $stamp = $input['client_stamp'] ?? null;

        if ($upload !== null) {
            $files->put($trip, 'client_signature_path', $upload, 'client_signature');

            // A typed name says the image is someone else's (a person with no account): the chosen one's stamp stays out.
            $typed = self::cleanName($input['client_signer_name'] ?? null);

            if ($stamp !== null) {
                $files->put($trip, 'client_stamp_path', $stamp, 'client_stamp');
            } elseif ($typed === null && $chosen !== null && TripSigners::clientImagesUsable($chosen, $project)) {
                self::copyStamp($trip, $chosen, 'client_stamp_path', $files);
            }

            $trip->client_signer_name = $typed ?? $chosen?->name;
            $event = TripEvent::CLIENT_SIGNATURE_UPLOADED;
        } elseif (($signer = TripSigners::clientWithSavedSignature($chosen, $project)) !== null) {
            $files->copy($trip, 'client_signature_path', $signer->signature_image);

            if ($stamp !== null) {
                $files->put($trip, 'client_stamp_path', $stamp, 'client_stamp');
            } else {
                self::copyStamp($trip, $signer, 'client_stamp_path', $files);
            }

            $trip->client_signer_name = $signer->name;
            $event = (int) $signer->id === (int) $project->representative_id
                ? TripEvent::CLIENT_SIGNATURE_FROM_REPRESENTATIVE
                : TripEvent::CLIENT_SIGNATURE_FROM_CHOSEN;
        } else {
            return; // TripCompletionRequirements asks for the upload
        }

        $trip->save();

        TripHistory::record($trip, $event, $staff, ['reason' => $trip->client_signer_name]);
    }

    private static function forGcm(Trip $trip, User $staff, array $input, TripFiles $files): void
    {
        $signer = TripSigners::gcm($trip, $staff);
        $own = $signer->is($staff);
        $given = $input['gcm_signature'] ?? null;

        self::signerSignature($trip, $signer, $given, (bool) ($input['use_saved_gcm_signature'] ?? false), $own && ($input['save_gcm_signature'] ?? false), 'gcm_signature_path', 'gcm_signature', $files,
            $own ? null : __('A signature is required: :name has no saved signature, so sign in the box or upload an image.', ['name' => $signer->name]));

        if (($input['gcm_stamp'] ?? null) !== null) {
            $files->put($trip, 'gcm_stamp_path', $input['gcm_stamp'], 'gcm_stamp');
        } else {
            self::copyStamp($trip, $signer, 'gcm_stamp_path', $files);
        }

        $trip->gcm_signer_id = $signer->id;
        $trip->save();

        // The completing event already names who did it; this one says whose signature they put on the trip.
        if (! $own) {
            TripHistory::record($trip, $given === null ? TripEvent::GCM_SIGNATURE_FROM_CHOSEN : TripEvent::GCM_SIGNATURE_ADDED_FOR, $staff, [
                'reason' => $signer->name,
            ]);
        }
    }

    /** The signer's signature: their saved one, or the one given now (kept on their profile too when asked). */
    private static function signerSignature(Trip $trip, User $signer, ?UploadedFile $drawn, bool $useSaved, bool $saveToProfile, string $column, string $field, TripFiles $files, ?string $missing = null): void
    {
        if ($drawn !== null) {
            $files->put($trip, $column, $drawn, $field);

            // "Save my signature" (د5 / د6): it also becomes the account's saved signature — the same
            // place StoreUserImages keeps it; the old one goes only once the action has committed.
            if ($saveToProfile && $signer->canHaveSignatureStamp()) {
                $old = $signer->signature_image;
                $signer->signature_image = $files->storeOutside($drawn, 'user-signatures/'.$signer->id);
                $signer->save();

                if ($old !== null) {
                    $files->deleteAfterCommit($old);
                }
            }

            return;
        }

        if ($useSaved && $signer->signature_image !== null) {
            $files->copy($trip, $column, $signer->signature_image);

            return;
        }

        throw ValidationException::withMessages([
            $field => $missing ?? __('A signature is required: use your saved signature or sign now.'),
        ]);
    }

    private static function copyStamp(Trip $trip, User $signer, string $column, TripFiles $files): void
    {
        if ($signer->stamp_image !== null) {
            $files->copy($trip, $column, $signer->stamp_image);
        } else {
            $files->clear($trip, $column);
        }
    }

    private static function cleanName(?string $name): ?string
    {
        $name = trim(strip_tags((string) $name));

        return $name === '' ? null : mb_substr($name, 0, 255);
    }
}
