"use client"

import { Loader2 } from "lucide-react"

import { OrganizationSettingsCard } from "@/components/settings/organization-settings-card"
import { PasswordSettingsCard } from "@/components/settings/password-settings-card"
import { ProfileSettingsCard } from "@/components/settings/profile-settings-card"
import { TeamMembersCard } from "@/components/settings/team-members-card"
import { useCurrentUser } from "@/hooks/use-auth"
import { useOrganizations } from "@/hooks/use-organizations"

export function SettingsContent() {
  const { data: currentUser } = useCurrentUser()
  const { data: organizations = [], isLoading } = useOrganizations()

  const currentOrganization = organizations.find(
    (org) => org.id === currentUser?.user.current_organization_id
  )

  return (
    <div className="grid gap-6 lg:grid-cols-2">
      <div className="space-y-6">
        <ProfileSettingsCard />
        <PasswordSettingsCard />
      </div>
      <div className="space-y-6">
        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : (
          currentOrganization && (
            <>
              <OrganizationSettingsCard organization={currentOrganization} />
              {currentOrganization.my_role && (
                <TeamMembersCard
                  organizationId={currentOrganization.id}
                  myRole={currentOrganization.my_role}
                />
              )}
            </>
          )
        )}
      </div>
    </div>
  )
}
