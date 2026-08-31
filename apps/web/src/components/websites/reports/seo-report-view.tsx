"use client"

import { Loader2 } from "lucide-react"

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { useSeoReport } from "@/hooks/use-reports"
import type { FindingCategory } from "@/lib/api-client"

const CATEGORY_LABELS: Record<FindingCategory, string> = {
  technical: "Technical",
  metadata: "Metadata",
  content: "Content",
  headings: "Headings",
  links: "Links",
  images: "Images",
  schema: "Schema",
  aeo: "AEO",
  local_seo: "Local SEO",
}

/**
 * spec §26 "SEO Report" -- a rollup, not a new analysis (see
 * ReportingService's docblock). Presented as a table rather than a
 * chart: 9 finding categories exceeds the point where more color
 * genuinely helps distinguish them (a table communicates the exact
 * counts more honestly than forcing a 9-series chart).
 */
export function SeoReportView({ websiteId }: { websiteId: string }) {
  const { data: report, isLoading } = useSeoReport(websiteId)

  if (isLoading || !report) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>SEO Report</CardTitle>
        </CardHeader>
        <CardContent className="flex justify-center py-10">
          {isLoading && <Loader2 className="size-4 animate-spin text-muted-foreground" />}
        </CardContent>
      </Card>
    )
  }

  if (report.crawl_run_id === null) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>SEO Report</CardTitle>
        </CardHeader>
        <CardContent>
          <p className="text-sm text-muted-foreground">This website hasn&apos;t been crawled yet.</p>
        </CardContent>
      </Card>
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>SEO Report</CardTitle>
        <CardDescription>Technical, content, keyword, internal-link, schema, and competitor findings from the latest crawl.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-6">
        <div>
          <h3 className="mb-2 text-sm font-medium">Findings by category</h3>
          <div className="overflow-x-auto">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Category</TableHead>
                  <TableHead className="text-right">Critical</TableHead>
                  <TableHead className="text-right">High</TableHead>
                  <TableHead className="text-right">Medium</TableHead>
                  <TableHead className="text-right">Low</TableHead>
                  <TableHead className="text-right">Total</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {(Object.keys(CATEGORY_LABELS) as FindingCategory[]).map((category) => {
                  const counts = report.findings_by_category[category]
                  return (
                    <TableRow key={category}>
                      <TableCell className="font-medium">{CATEGORY_LABELS[category]}</TableCell>
                      <TableCell className="text-right tabular-nums">{counts.critical}</TableCell>
                      <TableCell className="text-right tabular-nums">{counts.high}</TableCell>
                      <TableCell className="text-right tabular-nums">{counts.medium}</TableCell>
                      <TableCell className="text-right tabular-nums">{counts.low}</TableCell>
                      <TableCell className="text-right font-medium tabular-nums">{counts.total}</TableCell>
                    </TableRow>
                  )
                })}
              </TableBody>
            </Table>
          </div>
        </div>

        <div className="grid gap-6 sm:grid-cols-3">
          <ReportStat label="Internal links" value={`${report.internal_links.accepted} accepted / ${report.internal_links.total} suggested`} />
          <ReportStat
            label="Keyword findings"
            value={`${report.keyword_findings.keywords_without_ranking} of ${report.keyword_findings.keywords_tracked} tracked keywords have no ranking data`}
          />
          <ReportStat
            label="Competitor gaps"
            value={`${report.competitor_gaps.open} open of ${report.competitor_gaps.total} found across ${report.competitor_gaps.competitors_analyzed} analyzed competitor(s)`}
          />
        </div>
      </CardContent>
    </Card>
  )
}

function ReportStat({ label, value }: { label: string; value: string }) {
  return (
    <div className="space-y-1">
      <div className="text-xs text-muted-foreground">{label}</div>
      <div className="text-sm">{value}</div>
    </div>
  )
}
