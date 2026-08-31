<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Models\OrganizationInvitation;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitationAcceptController extends Controller
{
    /**
     * Accepting requires being authenticated first (spec §2/§6): if the
     * invitee doesn't have an account yet, the frontend sends them to
     * register/log in with the invitation's email pre-filled, then calls
     * this once they're signed in.
     */
    public function __invoke(Request $request, string $token): JsonResponse
    {
        $invitation = OrganizationInvitation::where('token', $token)->first();

        if ($invitation === null || $invitation->isAccepted() || $invitation->isExpired()) {
            throw ValidationException::withMessages([
                'token' => 'This invitation is invalid or has expired.',
            ]);
        }

        $user = $request->user();

        if (Str::lower($user->email) !== Str::lower($invitation->email)) {
            throw ValidationException::withMessages([
                'token' => 'This invitation was sent to a different email address.',
            ]);
        }

        $organization = DB::transaction(function () use ($invitation, $user) {
            $invitation->organization->members()->syncWithoutDetaching([
                $user->id => ['role' => $invitation->role],
            ]);

            $invitation->forceFill(['accepted_at' => now()])->save();

            if ($user->current_organization_id === null) {
                $user->forceFill(['current_organization_id' => $invitation->organization_id])->save();
            }

            return $invitation->organization;
        });

        $organization->my_role = $invitation->role;

        return ApiResponse::success(new OrganizationResource($organization));
    }
}
