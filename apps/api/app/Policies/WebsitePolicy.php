<?php

namespace App\Policies;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Models\Website;

/**
 * Tenant isolation and role-based authorization for websites (spec §6/§7),
 * same shape as OrganizationPolicy: query-level scoping in the controller
 * plus this policy as the API-level check. Manager+ can create/edit/manage
 * verification (a website is a working asset, not just organization
 * metadata); Admin+ is required to delete one, matching how destructive
 * organization actions are also reserved above Manager.
 */
class WebsitePolicy
{
    public function view(User $user, Website $website): bool
    {
        return $user->belongsToOrganization($website->organization);
    }

    public function create(User $user, Organization $organization): bool
    {
        return $user->hasAtLeastRoleIn($organization, OrganizationRole::Manager);
    }

    public function update(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    public function delete(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Admin);
    }

    public function manageVerification(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /**
     * Starting a crawl makes real outbound requests to a customer's live
     * site (spec §9) -- same threshold as verification, not open to
     * every viewer.
     */
    public function crawl(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /** Same threshold as crawl -- re-running analysis also costs a real intelligence-service call. */
    public function analyze(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /** Changing an opportunity's status (spec §12) is a working decision about the site, same threshold as editing it. */
    public function manageOpportunities(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /**
     * Generating content costs real AI credits (spec §38) and edits a
     * customer-facing asset -- same Manager+ threshold as crawl/analyze,
     * not open to every viewer.
     */
    public function manageContent(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /** Same threshold as manageOpportunities -- accepting/dismissing a link suggestion is a working decision, not a cost-incurring one, but still an editorial one. */
    public function manageInternalLinks(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /** Tracking a keyword is a working decision about the site (spec §19), same threshold as editing it. */
    public function manageKeywords(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /** Adding a competitor triggers a real outbound crawl of a third-party site (spec §20) -- same threshold as starting the tenant's own crawl. */
    public function manageCompetitors(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /** Tracking/running a GEO monitored query (spec §21) costs a real AI credit and edits a working asset -- same Manager+ threshold as content generation. */
    public function manageGeo(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /**
     * Connecting/testing/disconnecting a CMS integration (spec §25)
     * stores a real credential and can make real outbound calls to a
     * customer's live site -- same Manager+ threshold as crawl/competitor
     * analysis, not open to every viewer.
     */
    public function manageCms(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }

    /** Converting an opportunity into a task or updating a task's status (spec §30) is a working decision, same Manager+ threshold as opportunities themselves. */
    public function manageTasks(User $user, Website $website): bool
    {
        return $user->hasAtLeastRoleIn($website->organization, OrganizationRole::Manager);
    }
}
