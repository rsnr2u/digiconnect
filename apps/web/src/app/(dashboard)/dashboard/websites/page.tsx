"use client"

import Link from "next/link"
import { Building2, Globe, Loader2, Plus } from "lucide-react"

import { CreateOrganizationDialog } from "@/components/organizations/create-organization-dialog"
import { Button } from "@/components/ui/button"
import { Card, CardContent } from "@/components/ui/card"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { CreateWebsiteDialog } from "@/components/websites/create-website-dialog"
import { WebsiteStatusBadge } from "@/components/websites/website-status-badge"
import { useOrganizations } from "@/hooks/use-organizations"
import { useWebsites } from "@/hooks/use-websites"

export default function WebsitesPage() {
  const { data: organizations = [], isLoading: isLoadingOrganizations } = useOrganizations()
  const { data: websites = [], isLoading: isLoadingWebsites } = useWebsites({
    enabled: organizations.length > 0,
  })

  if (isLoadingOrganizations) {
    return null
  }

  if (organizations.length === 0) {
    return (
      <div className="flex flex-1 flex-col gap-6">
        <PageHeader />
        <Card className="border-dashed">
          <CardContent className="flex flex-col items-center gap-3 py-16 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-muted">
              <Building2 className="size-6 text-muted-foreground" />
            </div>
            <div className="space-y-1">
              <h2 className="text-lg font-semibold">Create a workspace first</h2>
              <p className="max-w-md text-sm text-muted-foreground">
                Websites belong to a workspace. Create one to start adding websites.
              </p>
            </div>
            <CreateOrganizationDialog trigger={<Button className="mt-2">Create workspace</Button>} />
          </CardContent>
        </Card>
      </div>
    )
  }

  return (
    <div className="flex flex-1 flex-col gap-6">
      <PageHeader />

      {isLoadingWebsites ? (
        <div className="flex justify-center py-16">
          <Loader2 className="size-4 animate-spin text-muted-foreground" />
        </div>
      ) : websites.length === 0 ? (
        <Card className="border-dashed">
          <CardContent className="flex flex-col items-center gap-3 py-16 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-muted">
              <Globe className="size-6 text-muted-foreground" />
            </div>
            <div className="space-y-1">
              <h2 className="text-lg font-semibold">No website connected yet</h2>
              <p className="max-w-md text-sm text-muted-foreground">
                Add a website to get a DIGICONNECT Growth Score, SEO/GEO/AEO findings, and
                prioritized AI recommendations.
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
      ) : (
        <Card>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Name</TableHead>
                <TableHead>Domain</TableHead>
                <TableHead>Status</TableHead>
                <TableHead>Added</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {websites.map((website) => (
                <TableRow key={website.id} className="cursor-default">
                  <TableCell className="font-medium">
                    <Link
                      href={`/dashboard/websites/${website.id}`}
                      className="hover:underline"
                    >
                      {website.name}
                    </Link>
                  </TableCell>
                  <TableCell className="text-muted-foreground">{website.domain}</TableCell>
                  <TableCell>
                    <WebsiteStatusBadge status={website.status} />
                  </TableCell>
                  <TableCell className="text-muted-foreground">
                    {new Date(website.created_at).toLocaleDateString()}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Card>
      )}
    </div>
  )
}

function PageHeader() {
  return (
    <div className="flex items-center justify-between gap-4">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">Websites</h1>
        <p className="text-sm text-muted-foreground">
          Connect a website to start crawling, auditing, and tracking its growth.
        </p>
      </div>
      <CreateWebsiteDialog
        trigger={
          <Button>
            <Plus /> Add website
          </Button>
        }
      />
    </div>
  )
}
