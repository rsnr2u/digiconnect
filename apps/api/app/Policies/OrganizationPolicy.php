<?php

namespace App\Policies;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;

/**
 * Tenant-isolation and role-based authorization for organizations (spec
 * §6: "Never allow a user from Organization A to access Organization B's
 * data. Implement authorization at API and database-query levels."). This
 * is the API-level half; controllers additionally scope every query to
 * the organizations the acting user actually belongs to.
 */
class OrganizationPolicy
{
    /**
     * Listing organizations is always allowed -- the query itself scopes
     * to the user's own memberships (OrganizationController::index), so
     * there's nothing tenant-sensitive being authorized here.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    /**
     * Any authenticated user can create an organization (spec §2 step 2)
     * -- they become its Owner (OrganizationController::store).
     */
    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->hasAtLeastRoleIn($organization, OrganizationRole::Admin);
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $user->hasAtLeastRoleIn($organization, OrganizationRole::Owner);
    }

    public function viewMembers(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    public function inviteMember(User $user, Organization $organization): bool
    {
        return $user->hasAtLeastRoleIn($organization, OrganizationRole::Admin);
    }

    /**
     * Admins can change most members' roles, but never their own, never
     * another Admin's, and never assign/revoke Owner -- only an Owner can
     * do any of those. This stops an Admin from promoting themselves (or
     * an ally) to Owner, or demoting a peer Admin out of the way.
     */
    public function updateMemberRole(User $user, Organization $organization, User $target, OrganizationRole $newRole): bool
    {
        $actorRole = $user->roleIn($organization);
        $targetRole = $target->roleIn($organization);

        if ($actorRole === null || $targetRole === null) {
            return false;
        }

        if ($actorRole === OrganizationRole::Owner) {
            return $target->isNot($user);
        }

        if ($actorRole !== OrganizationRole::Admin) {
            return false;
        }

        return $targetRole->level() > OrganizationRole::Admin->level()
            && $newRole->level() > OrganizationRole::Admin->level();
    }

    /**
     * Same shape as updateMemberRole: Admins can remove Managers/Members/
     * Viewers, but never an Owner, another Admin, or themselves. Owners
     * can remove anyone except themselves if they're the only Owner left
     * (checked in the controller, which has the full member list).
     */
    public function removeMember(User $user, Organization $organization, User $target): bool
    {
        $actorRole = $user->roleIn($organization);
        $targetRole = $target->roleIn($organization);

        if ($actorRole === null || $targetRole === null) {
            return false;
        }

        if ($target->is($user)) {
            return false;
        }

        if ($actorRole === OrganizationRole::Owner) {
            return true;
        }

        return $actorRole === OrganizationRole::Admin
            && $targetRole->level() > OrganizationRole::Admin->level();
    }

    public function leave(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    /**
     * Starting checkout or canceling a subscription (spec §39) commits
     * the organization to a real recurring charge -- Owner-only, the
     * same threshold as deleting the organization itself, not Admin+
     * like most other management actions.
     */
    public function manageBilling(User $user, Organization $organization): bool
    {
        return $user->hasAtLeastRoleIn($organization, OrganizationRole::Owner);
    }

    /** Audit history (CLAUDE.md "audit trail on every write") is sensitive visibility, same Admin+ threshold as inviting a member. */
    public function viewAuditLogs(User $user, Organization $organization): bool
    {
        return $user->hasAtLeastRoleIn($organization, OrganizationRole::Admin);
    }
}
