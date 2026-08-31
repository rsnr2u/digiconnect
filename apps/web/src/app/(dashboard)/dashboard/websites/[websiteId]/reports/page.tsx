"use client"

import { useParams } from "next/navigation"
import Link from "next/link"
import { ArrowLeft, Loader2 } from "lucide-react"

import { Button } from "@/components/ui/button"
import { AiVisibilityReportView } from "@/components/websites/reports/ai-visibility-report-view"
import { SeoReportView } from "@/components/websites/reports/seo-report-view"
import { WebsiteOverviewCard } from "@/components/websites/website-overview-card"
import { useWebsite } from "@/hooks/use-websites"

export default function WebsiteReportsPage() {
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
        <p className="text-sm text-muted-foreground">This website doesn&apos;t exist, or you don&apos;t have access to it.</p>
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
          href={`/dashboard/websites/${website.id}`}
          className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
        >
          <ArrowLeft className="size-3.5" /> {website.name}
        </Link>
        <h1 className="text-2xl font-semibold tracking-tight">Reports</h1>
        <p className="text-sm text-muted-foreground">
          Website Overview, SEO, and AI Visibility reports (spec §26). PDF export and scheduled email reports are
          future work per the spec&apos;s own wording.
        </p>
      </div>

      <WebsiteOverviewCard websiteId={website.id} />
      <SeoReportView websiteId={website.id} />
      <AiVisibilityReportView websiteId={website.id} />
    </div>
  )
}
