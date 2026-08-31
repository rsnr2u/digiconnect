"use client"

import { useParams } from "next/navigation"
import Link from "next/link"
import { ArrowLeft, Loader2, Pencil } from "lucide-react"

import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { DeleteWebsiteButton } from "@/components/websites/delete-website-button"
import { EditWebsiteDialog } from "@/components/websites/edit-website-dialog"
import { WebsiteCompetitorsTable } from "@/components/websites/website-competitors-table"
import { WebsiteContentBriefsTable } from "@/components/websites/website-content-briefs-table"
import { WebsiteContentDocumentsTable } from "@/components/websites/website-content-documents-table"
import { WebsiteCrawlCard } from "@/components/websites/website-crawl-card"
import { WebsiteFindingsTable } from "@/components/websites/website-findings-table"
import { WebsiteGeoTable } from "@/components/websites/website-geo-table"
import { WebsiteInternalLinksTable } from "@/components/websites/website-internal-links-table"
import { WebsiteKeywordsTable } from "@/components/websites/website-keywords-table"
import { WebsiteOpportunitiesTable } from "@/components/websites/website-opportunities-table"
import { WebsiteOverviewCard } from "@/components/websites/website-overview-card"
import { WebsitePagesTable } from "@/components/websites/website-pages-table"
import { WebsiteScoreCard } from "@/components/websites/website-score-card"
import { WebsiteStatusBadge } from "@/components/websites/website-status-badge"
import { WebsiteTasksTable } from "@/components/websites/website-tasks-table"
import { WebsiteVerificationCard } from "@/components/websites/website-verification-card"
import { useWebsite } from "@/hooks/use-websites"

export default function WebsiteDashboardPage() {
  const { websiteId } = useParams<{ websiteId: string }>()
  const { data: website, isLoading, isError } = useWebsite(websiteId)

  if (isLoading) {
    return (
      <div className="flex flex-1 items-center justify-center">
        <Loader2 className="size-5 animate-spin text-muted-foreground" />
      </div>
    )
  }

  if (isError || !website) {
    return (
      <div className="flex flex-1 flex-col items-center justify-center gap-3 text-center">
        <p className="text-sm text-muted-foreground">
          This website doesn&apos;t exist, or you don&apos;t have access to it.
        </p>
        <Button variant="outline" size="sm" render={<Link href="/dashboard/websites" />}>
          <ArrowLeft /> Back to websites
        </Button>
      </div>
    )
  }

  return (
    <div className="flex flex-1 flex-col gap-6">
      <div>
        <Link
          href="/dashboard/websites"
          className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
        >
          <ArrowLeft className="size-3.5" /> Websites
        </Link>
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-semibold tracking-tight">{website.name}</h1>
            <WebsiteStatusBadge status={website.status} />
          </div>
          <div className="flex items-center gap-2">
            <EditWebsiteDialog
              website={website}
              trigger={
                <Button variant="outline" size="sm">
                  <Pencil /> Edit
                </Button>
              }
            />
            <DeleteWebsiteButton websiteId={website.id} websiteName={website.name} />
          </div>
        </div>
        <a
          href={website.url}
          target="_blank"
          rel="noreferrer"
          className="text-sm text-muted-foreground hover:underline"
        >
          {website.domain}
        </a>
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <div className="lg:col-span-2">
          <WebsiteOverviewCard websiteId={website.id} />
        </div>

        <WebsiteVerificationCard website={website} />
        <WebsiteCrawlCard website={website} />

        <div className="lg:col-span-2">
          <WebsiteScoreCard website={website} />
        </div>

        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>Business profile</CardTitle>
          </CardHeader>
          <CardContent className="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
            <Field label="Business name" value={website.business_name} />
            <Field label="Industry" value={website.industry} />
            <Field label="Business type" value={website.business_type} />
            <Field label="CMS" value={website.cms} />
            <Field label="Target countries" value={website.target_countries.join(", ")} span />
            <Field label="Target cities" value={website.target_cities.join(", ")} span />
            <Field label="Target languages" value={website.target_languages.join(", ")} span />
            <Field label="Target audience" value={website.target_audience} span />
            <Field label="Main services" value={website.main_services.join(", ")} span />
            <Field label="Competitors" value={website.competitors.join(", ")} span />
            <Field label="Address" value={website.address} span />
            <Field label="Phone" value={website.phone} />
            <Field
              label="Opening hours"
              value={Object.entries(website.opening_hours)
                .map(([day, hours]) => `${day}: ${hours}`)
                .join(", ")}
              span
            />
            <Field label="Service areas" value={website.service_areas.join(", ")} span />
            <Field label="Description" value={website.business_description} span />
          </CardContent>
        </Card>

        <div className="lg:col-span-2">
          <WebsiteGeoTable websiteId={website.id} />
        </div>

        <div className="lg:col-span-2">
          <WebsiteOpportunitiesTable websiteId={website.id} />
        </div>

        <div className="lg:col-span-2">
          <WebsiteTasksTable websiteId={website.id} />
        </div>

        <WebsiteKeywordsTable websiteId={website.id} />
        <WebsiteCompetitorsTable websiteId={website.id} />

        <div className="lg:col-span-2">
          <WebsiteContentBriefsTable websiteId={website.id} />
        </div>

        <div className="lg:col-span-2">
          <WebsiteContentDocumentsTable websiteId={website.id} />
        </div>

        <div className="lg:col-span-2">
          <WebsiteInternalLinksTable websiteId={website.id} />
        </div>

        <div className="lg:col-span-2">
          <WebsiteFindingsTable websiteId={website.id} />
        </div>

        <div className="lg:col-span-2">
          <WebsitePagesTable websiteId={website.id} />
        </div>
      </div>
    </div>
  )
}

function Field({ label, value, span }: { label: string; value: string | null | undefined; span?: boolean }) {
  return (
    <div className={span ? "col-span-2" : undefined}>
      <div className="text-xs text-muted-foreground">{label}</div>
      <div className={value ? undefined : "text-muted-foreground italic"}>{value || "Not set"}</div>
    </div>
  )
}
