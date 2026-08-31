"use client"

import { Loader2 } from "lucide-react"

import { Badge } from "@/components/ui/badge"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { useAiVisibilityReport } from "@/hooks/use-reports"
import type { GeoVisibilityResult } from "@/lib/api-client"

const VISIBILITY_LABELS: Record<GeoVisibilityResult, string> = {
  mentioned: "Mentioned",
  cited: "Cited",
  not_mentioned: "Not mentioned",
}

function visibilityVariant(result: GeoVisibilityResult): "default" | "secondary" | "outline" {
  if (result === "mentioned") return "default"
  if (result === "cited") return "secondary"
  return "outline"
}

/** spec §26 "AI Visibility Report" -- builds directly on Phase 9's GEO data (see docs/geo-aeo-engine.md). */
export function AiVisibilityReportView({ websiteId }: { websiteId: string }) {
  const { data: report, isLoading } = useAiVisibilityReport(websiteId)

  if (isLoading || !report) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>AI Visibility Report</CardTitle>
        </CardHeader>
        <CardContent className="flex justify-center py-10">
          {isLoading && <Loader2 className="size-4 animate-spin text-muted-foreground" />}
        </CardContent>
      </Card>
    )
  }

  if (report.query_performance.length === 0) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>AI Visibility Report</CardTitle>
        </CardHeader>
        <CardContent>
          <p className="text-sm text-muted-foreground">
            No monitored GEO queries have been run yet -- add one from this website&apos;s GEO section.
          </p>
        </CardContent>
      </Card>
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>AI Visibility Report</CardTitle>
        <CardDescription>
          AI Visibility Score {report.metrics.ai_visibility_score ?? "—"}
          {report.metrics.ai_visibility_score !== null && "%"} · Mention rate {report.metrics.mention_rate ?? "—"}
          {report.metrics.mention_rate !== null && "%"} · Citation rate {report.metrics.citation_rate ?? "—"}
          {report.metrics.citation_rate !== null && "%"}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-6">
        <div>
          <h3 className="mb-2 text-sm font-medium">Query performance</h3>
          <div className="overflow-x-auto">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Query</TableHead>
                  <TableHead>Topic</TableHead>
                  <TableHead className="text-right">Runs</TableHead>
                  <TableHead className="text-right">Mention rate</TableHead>
                  <TableHead>Latest result</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {report.query_performance.map((q) => (
                  <TableRow key={q.id}>
                    <TableCell className="max-w-xs truncate">{q.query}</TableCell>
                    <TableCell className="text-muted-foreground">{q.topic ?? "—"}</TableCell>
                    <TableCell className="text-right tabular-nums">{q.runs_count}</TableCell>
                    <TableCell className="text-right tabular-nums">{q.mention_rate !== null ? `${q.mention_rate}%` : "—"}</TableCell>
                    <TableCell>
                      {q.latest_visibility_result ? (
                        <Badge variant={visibilityVariant(q.latest_visibility_result)}>
                          {VISIBILITY_LABELS[q.latest_visibility_result]}
                        </Badge>
                      ) : (
                        <span className="text-muted-foreground">—</span>
                      )}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        </div>

        {Object.keys(report.metrics.competitor_share).length > 0 && (
          <div>
            <h3 className="mb-2 text-sm font-medium">Competitor share of mentions</h3>
            <div className="flex flex-wrap gap-2">
              {Object.entries(report.metrics.competitor_share).map(([name, share]) => (
                <Badge key={name} variant="outline">
                  {name}: {share}%
                </Badge>
              ))}
            </div>
          </div>
        )}

        {report.visibility_trend.length > 0 && (
          <div>
            <h3 className="mb-2 text-sm font-medium">Visibility trend</h3>
            <div className="flex flex-wrap gap-1.5" role="list" aria-label="Mention status per run, oldest to newest">
              {report.visibility_trend.map((point, i) => (
                <span
                  key={i}
                  role="listitem"
                  title={`${new Date(point.occurred_at).toLocaleDateString()} · ${point.query} · ${point.mentioned ? "Mentioned" : "Not mentioned"}`}
                  className={`size-3 rounded-full ${point.mentioned ? "bg-primary" : "bg-muted ring-1 ring-border"}`}
                />
              ))}
            </div>
            <p className="mt-1.5 text-xs text-muted-foreground">
              Oldest to newest, left to right -- {report.visibility_trend.filter((p) => p.mentioned).length} of{" "}
              {report.visibility_trend.length} runs mentioned the business. Hover a dot for details.
            </p>
          </div>
        )}

        {report.citations.recent.length > 0 && (
          <div>
            <h3 className="mb-2 text-sm font-medium">Recent citations</h3>
            <ul className="space-y-1 text-sm">
              {report.citations.recent.map((citation, i) => (
                <li key={i} className="flex items-center justify-between gap-4 text-muted-foreground">
                  <span className="text-foreground">{citation.domain}</span>
                  <span className="text-xs">{new Date(citation.occurred_at).toLocaleDateString()}</span>
                </li>
              ))}
            </ul>
          </div>
        )}
      </CardContent>
    </Card>
  )
}
