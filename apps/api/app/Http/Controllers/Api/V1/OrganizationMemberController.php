<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\UpdateMemberRoleRequest;
use App\Http\Resources\OrganizationMemberResource;
use App\Models\Organization;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrganizationMemberController extends Controller
{
    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('viewMembers', $organization);

        $members = $organization->members()->orderBy('name')->get();

        return ApiResponse::success(OrganizationMemberResource::collection($members));
    }

    public function update(UpdateMemberRoleRequest $request, Organization $organization, User $member, AuditLogService $auditLog): JsonResponse
    {
        $newRole = OrganizationRole::from($request->validated('role'));

        $this->authorize('updateMemberRole', [$organization, $member, $newRole]);

        if ($this->isLastOwner($organization, $member) && $newRole !== OrganizationRole::Owner) {
            throw ValidationException::withMessages([
                'role' => 'This organization must have at least one Owner. Promote another member to Owner first.',
            ]);
        }

        $previousRole = $member->roleIn($organization);
        $organization->members()->updateExistingPivot($member->id, ['role' => $newRole]);

        $auditLog->record(
            'organization_member.role_updated',
            actor: $request->user(),
            organization: $organization,
            auditable: $member,
            before: ['role' => $previousRole?->value],
            after: ['role' => $newRole->value],
            ip: $request->ip(),
        );

        $updated = $organization->members()->where('users.id', $member->id)->firstOrFail();

        return ApiResponse::success(new OrganizationMemberResource($updated));
    }

    public function destroy(Request $request, Organization $organization, User $member, AuditLogService $auditLog): JsonResponse
    {
        $this->authorize('removeMember', [$organization, $member]);

        if ($this->isLastOwner($organization, $member)) {
            throw ValidationException::withMessages([
                'member' => 'This organization must have at least one Owner. Promote another member to Owner before removing this one.',
            ]);
        }

        $removedRole = $member->roleIn($organization);
        $organization->members()->detach($member->id);

        $auditLog->record(
            'organization_member.removed',
            actor: $request->user(),
            organization: $organization,
            auditable: $member,
            before: ['role' => $removedRole?->value],
            ip: $request->ip(),
        );

        if ($member->current_organization_id === $organization->id) {
            $this->reassignCurrentOrganization($member);
        }

        return ApiResponse::success(['message' => 'Member removed.']);
    }

    public function leave(Request $request, Organization $organization): JsonResponse
    {
        $user = $request->user();
        $this->authorize('leave', $organization);

        if ($this->isLastOwner($organization, $user)) {
            throw ValidationException::withMessages([
                'organization' => 'You are the last Owner. Promote another member to Owner before leaving.',
            ]);
        }

        $organization->members()->detach($user->id);

        if ($user->current_organization_id === $organization->id) {
            $this->reassignCurrentOrganization($user);
        }

        return ApiResponse::success(['message' => 'Left organization.']);
    }

    private function isLastOwner(Organization $organization, User $member): bool
    {
        if ($member->roleIn($organization) !== OrganizationRole::Owner) {
            return false;
        }

        return $organization->members()
            ->wherePivot('role', OrganizationRole::Owner->value)
            ->count() <= 1;
    }

    private function reassignCurrentOrganization(User $user): void
    {
        $next = $user->organizations()->orderBy('name')->first();

        $user->forceFill(['current_organization_id' => $next?->id])->save();
    }
}
