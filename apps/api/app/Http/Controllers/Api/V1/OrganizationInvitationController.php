<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrganizationRole;
use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\InviteMemberRequest;
use App\Http\Resources\OrganizationInvitationResource;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Notifications\OrganizationInvitationNotification;
use App\Services\Billing\FeatureService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrganizationInvitationController extends Controller
{
    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('inviteMember', $organization);

        $invitations = $organization->pendingInvitations()->with('inviter')->latest()->get();

        return ApiResponse::success(OrganizationInvitationResource::collection($invitations));
    }

    public function store(InviteMemberRequest $request, Organization $organization, FeatureService $features): JsonResponse
    {
        $validated = $request->validated();
        $role = OrganizationRole::from($validated['role']);

        $alreadyMember = $organization->members()
            ->whereRaw('lower(email) = ?', [Str::lower($validated['email'])])
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages([
                'email' => 'This person is already a member of the organization.',
            ]);
        }

        $isReinvite = $organization->pendingInvitations()
            ->whereRaw('lower(email) = ?', [Str::lower($validated['email'])])
            ->exists();

        // Re-inviting an already-pending email doesn't add a new seat --
        // only check the plan's seat limit for a genuinely new invitee.
        if (! $isReinvite) {
            try {
                $features->assertCanInviteMember($organization);
            } catch (PlanLimitExceededException $e) {
                return ApiResponse::error('PLAN_LIMIT_EXCEEDED', $e->getMessage(), status: 402);
            }
        }

        // Re-inviting the same email replaces the pending invite (fresh
        // token/expiry) rather than piling up rows -- the unique index on
        // (organization_id, email) would reject a second insert anyway.
        $invitation = $organization->invitations()->updateOrCreate(
            ['email' => Str::lower($validated['email'])],
            [
                'role' => $role,
                'token' => Str::random(64),
                'invited_by' => $request->user()->id,
                'accepted_at' => null,
                'expires_at' => now()->addDays(7),
            ]
        );

        Notification::route('mail', $invitation->email)->notify(new OrganizationInvitationNotification(
            organizationName: $organization->name,
            inviterName: $request->user()->name,
            role: $role,
            token: $invitation->token,
            expiresAt: $invitation->expires_at,
        ));

        return ApiResponse::success(new OrganizationInvitationResource($invitation->load('inviter')), status: 201);
    }

    public function destroy(Request $request, Organization $organization, OrganizationInvitation $invitation): JsonResponse
    {
        $this->authorize('inviteMember', $organization);

        if ($invitation->organization_id !== $organization->id) {
            abort(404);
        }

        $invitation->delete();

        return ApiResponse::success(['message' => 'Invitation revoked.']);
    }
}
