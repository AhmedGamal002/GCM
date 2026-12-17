<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Users\Actions\StoreUserImages;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user()->load('tenant');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status,
            'roles' => $user->getRoleNames(),
            'tenant' => [
                'id' => $user->tenant->id,
                'name' => $user->tenant->name,
            ],
            // The account's own saved signature and stamp (private, behind the Gate-checked download route — like
            // UserResource): the staff trip form offers the saved signature and shows the saved stamp the trip will
            // carry (TripSignatures, PH03 rows 13/14). Null when none.
            'signature_url' => $this->imageUrl($user, 'signature'),
            'stamp_url' => $this->imageUrl($user, 'stamp'),
        ]);
    }

    private function imageUrl($user, string $type): ?string
    {
        return $user->{StoreUserImages::COLUMNS[$type]}
            ? route('api.users.images.download', ['user' => $user->id, 'type' => $type])
            : null;
    }
}
