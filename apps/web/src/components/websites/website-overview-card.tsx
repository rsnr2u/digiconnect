"use client"

import type { ReactNode } from "react"
import Link from "next/link"
import { AlertCircle, ArrowRight, Loader2 } from "lucide-react"

import { Badge } from "@/components/ui/badge"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Button } from "@/components/ui/button"
import { useOverviewReport } from "@/hooks/use-reports"
import type { OpportunityPriority } from "@/lib/api-client"

const PRIORITY_LABELS: Record<OpportunityPriority, string> = {
  critical: "Critical",
  high: "High",
  medium: "Medium",
  low: "Low",
}

function priorityVariant(priority: OpportunityPriority): "destructive" | "secondary" | "outline" {
  if (priority === "critical" || priority === "high") return "destructive"
  if (priority === "medium") return "secondary"
  return "outline"
}

/**
 * spec §26/§28 "Website Overview" -- a compact at-a-glance summary above
 * the detailed drill-down sections already on this page (score/crawl/
 * opportunities/keywords/etc. tables). "Organic clicks/Impressions/
 * Average position" (spec §28) are Google Search Console metrics --
 * honestly marked unavailable rather than fabricated, since Google
 * integrations (spec §24) aren't built yet.
 */
export function WebsiteOverviewCard({ websiteId }: { websiteId: string }) {
  const { data: report, isLoading } = useOverviewReport(websiteId)

  if (isLoading || !report) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>Website Overview</CardTitle>
        </CardHeader>
        <CardContent className="flex justify-center py-10">
          {isLoading && <Loader2 className="size-4 animate-spin text-muted-foreground" />}
        </CardContent>
      </Card>
    )
  }

  const priorities = Object.entries(report.opportunities_by_priority) as [OpportunityPriority, number][]
  const openPrioritiesWithCount = priorities.filter(([, count]) => count > 0)

  return (
    <Card>
      <CardHeader className="flex-row items-center justify-between gap-4 space-y-0">
        <div>
          <CardTitle>Website Overview</CardTitle>
          <CardDescription>Growth score, opportunities, and visibility summary (spec §26/§28)</CardDescription>
        </div>
        <Button size="sm" variant="outline" render={<Link href={`/dashboard/websites/${websiteId}/reports`} />}>
          Full reports <ArrowRight />
        </Button>
      </CardHeader>
      <CardContent className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
        <OverviewStat label="Growth opportunities">
          {openPrioritiesWithCount.length === 0 ? (
            <span className="text-sm text-muted-foreground">None open</span>
          ) : (
            <div className="flex flex-wrap gap-1.5">
              {openPrioritiesWithCount.map(([priority, count]) => (
                <Badge key={priority} variant={priorityVariant(priority)}>
                  {count} {PRIORITY_LABELS[priority]}
                </Badge>
              ))}
            </div>
          )}
        </OverviewStat>

        <OverviewStat label="Keyword visibility">
          <span className="text-sm">
            {report.keyword_visibility.keywords_with_ranking} / {report.keyword_visibility.keywords_tracked} tracked
            keywords have a ranking
            {report.keyword_visibility.average_rank !== null && (
              <> · avg. rank {report.keyword_visibility.average_rank}</>
            )}
          </span>
        </OverviewStat>

        <OverviewStat label="AI visibility">
          {report.geo_metrics.ai_visibility_score !== null ? (
            <span className="text-sm font-medium tabular-nums">{report.geo_metrics.ai_visibility_score}%</span>
          ) : (
            <span className="text-sm text-muted-foreground italic">No GEO queries run yet</span>
          )}
        </OverviewStat>

        <OverviewStat label="Organic traffic (Search Console)">
          <span className="flex items-center gap-1 text-sm text-muted-foreground italic">
            <AlertCircle className="size-3.5 shrink-0" /> Not connected
          </span>
        </OverviewStat>
      </CardContent>

      {report.recent_actions.length > 0 && (
        <CardContent className="border-t pt-4">
          <h3 className="mb-2 text-sm font-medium">Recent actions</h3>
          <ul className="space-y-1.5 text-sm">
            {report.recent_actions.map((action, i) => (
              <li key={i} className="flex items-center justify-between gap-4 text-muted-foreground">
                <span className="text-foreground">{action.label}</span>
                <span className="shrink-0 text-xs">{new Date(action.occurred_at).toLocaleDateString()}</span>
              </li>
            ))}
          </ul>
        </CardContent>
      )}
    </Card>
  )
}

function OverviewStat({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="space-y-1.5">
      <div className="text-xs text-muted-foreground">{label}</div>
      {children}
    </div>
  )
}
