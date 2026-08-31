"use client"

import Link from "next/link"
import { Building2, Globe, Plus } from "lucide-react"

import { CreateOrganizationDialog } from "@/components/organizations/create-organization-dialog"
import { Button } from "@/components/ui/button"
import { Card, CardContent } from "@/components/ui/card"
import { CreateWebsiteDialog } from "@/components/websites/create-website-dialog"
import { WebsiteStatusBadge } from "@/components/websites/website-status-badge"
import { useCurrentUser } from "@/hooks/use-auth"
import { useOrganizations } from "@/hooks/use-organizations"
import { useWebsites } from "@/hooks/use-websites"

export function DashboardOverview() {
  const { data: currentUser } = useCurrentUser()
  const { data: organizations = [], isLoading: isLoadingOrganizations } = useOrganizations()
  const { data: websites = [], isLoading: isLoadingWebsites } = useWebsites({
    enabled: organizations.length > 0,
  })

  if (isLoadingOrganizations) {
    return null
  }

  if (organizations.length === 0) {
    return (
      <Card className="border-dashed">
        <CardContent className="flex flex-col items-center gap-3 py-16 text-center">
          <div className="flex size-12 items-center justify-center rounded-full bg-muted">
            <Building2 className="size-6 text-muted-foreground" />
          </div>
          <div className="space-y-1">
            <h2 className="text-lg font-semibold">Create your first workspace</h2>
            <p className="max-w-md text-sm text-muted-foreground">
              A workspace holds your websites, team, and reports. You&apos;ll
              add a website next.
            </p>
          </div>
          <CreateOrganizationDialog trigger={<Button className="mt-2">Create workspace</Button>} />
        </CardContent>
      </Card>
    )
  }

  const current = organizations.find(
    (org) => org.id === currentUser?.user.current_organization_id
  )

  if (isLoadingWebsites) {
    return null
  }

  if (websites.length === 0) {
    return (
      <div className="flex flex-1 flex-col gap-6">
        <Card className="border-dashed">
          <CardContent className="flex flex-col items-center gap-3 py-16 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-muted">
              <Globe className="size-6 text-muted-foreground" />
            </div>
            <div className="space-y-1">
              <h2 className="text-lg font-semibold">
                No website connected in {current?.name ?? "this workspace"} yet
              </h2>
              {/*
                A DIGICONNECT Growth Score / SEO findings / AI
                recommendations don't exist until the crawler and analysis
                engines ship (Phase 4/5+) -- naming what a website
                unlocks today (verification) rather than promising
                capabilities that aren't built yet.
              */}
              <p className="max-w-md text-sm text-muted-foreground">
                Add a website to start verifying ownership. Crawling and SEO/GEO/AEO analysis
                land in later phases.
              </p>
            </div>
            <CreateWebsiteDialog
              trigger={
                <Button className="mt-2">
                  <Plus /> Add website
                </Button>
              }
            />
          </CardContent>
        </Card>
      </div>
    )
  }

  return (
    <div className="flex flex-1 flex-col gap-4">
      <div className="flex items-center justify-between">
        <h2 className="text-sm font-medium text-muted-foreground">
          {websites.length} website{websites.length === 1 ? "" : "s"} in {current?.name ?? "this workspace"}
        </h2>
        <Button variant="outline" size="sm" render={<Link href="/dashboard/websites" />}>
          View all
        </Button>
      </div>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {websites.slice(0, 6).map((website) => (
          <Link key={website.id} href={`/dashboard/websites/${website.id}`}>
            <Card className="transition-colors hover:bg-muted/50">
              <CardContent className="flex flex-col gap-2">
                <div className="flex items-center justify-between gap-2">
                  <span className="truncate font-medium">{website.name}</span>
                  <WebsiteStatusBadge status={website.status} />
                </div>
                <span className="truncate text-xs text-muted-foreground">{website.domain}</span>
              </CardContent>
            </Card>
          </Link>
        ))}
      </div>
    </div>
  )
}
