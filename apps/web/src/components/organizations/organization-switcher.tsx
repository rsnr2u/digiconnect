"use client"

import * as React from "react"
import { ChevronsUpDown, Plus } from "lucide-react"

import { CreateOrganizationDialog } from "@/components/organizations/create-organization-dialog"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import {
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
} from "@/components/ui/sidebar"
import { useCurrentUser } from "@/hooks/use-auth"
import { useOrganizations, useSwitchOrganization } from "@/hooks/use-organizations"

export function OrganizationSwitcher() {
  const { data: currentUser } = useCurrentUser()
  const { data: organizations = [] } = useOrganizations()
  const switchOrganization = useSwitchOrganization()

  const current = organizations.find(
    (org) => org.id === currentUser?.user.current_organization_id
  )

  if (organizations.length === 0) {
    return (
      <CreateOrganizationDialog
        trigger={
          <SidebarMenuButton>
            <Plus />
            <span>Create workspace</span>
          </SidebarMenuButton>
        }
      />
    )
  }

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <DropdownMenu>
          <DropdownMenuTrigger
            render={
              <SidebarMenuButton size="lg">
                <div className="flex min-w-0 flex-1 flex-col leading-none">
                  <span className="truncate font-medium">
                    {current?.name ?? "Select workspace"}
                  </span>
                  {current?.my_role && (
                    <span className="truncate text-xs text-muted-foreground capitalize">
                      {current.my_role}
                    </span>
                  )}
                </div>
                <ChevronsUpDown className="ml-auto" />
              </SidebarMenuButton>
            }
          />
          <DropdownMenuContent align="start" className="w-64">
            <DropdownMenuLabel>Workspaces</DropdownMenuLabel>
            {organizations.map((org) => (
              <DropdownMenuItem
                key={org.id}
                onClick={() => {
                  if (org.id !== current?.id) switchOrganization.mutate(org.id)
                }}
              >
                <span className="truncate">{org.name}</span>
                {org.id === current?.id && (
                  <span className="ml-auto text-xs text-muted-foreground">Current</span>
                )}
              </DropdownMenuItem>
            ))}
            <DropdownMenuSeparator />
            <CreateOrganizationDialog
              trigger={
                <DropdownMenuItem onSelect={(event) => event.preventDefault()}>
                  <Plus />
                  New workspace
                </DropdownMenuItem>
              }
            />
          </DropdownMenuContent>
        </DropdownMenu>
      </SidebarMenuItem>
    </SidebarMenu>
  )
}
