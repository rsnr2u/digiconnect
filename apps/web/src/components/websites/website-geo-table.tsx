"use client"

import * as React from "react"
import { Loader2, Play, PlusCircle, Trash2 } from "lucide-react"

import { Alert, AlertDescription } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { CreateGeoQueryDialog } from "@/components/websites/create-geo-query-dialog"
import { useDeleteGeoQuery, useGeoMetrics, useGeoQueries, useRunGeoQueries } from "@/hooks/use-geo"
import { ApiRequestError, type GeoVisibilityResult } from "@/lib/api-client"

function visibilityVariant(result: GeoVisibilityResult | null): "default" | "secondary" | "outline" {
  if (result === "mentioned") return "default"
  if (result === "cited") return "secondary"
  return "outline"
}

function visibilityLabel(result: GeoVisibilityResult | null): string {
  if (result === "mentioned") return "Mentioned"
  if (result === "cited") return "Cited only"
  if (result === "not_mentioned") return "Not mentioned"
  return "Not yet run"
}

/**
 * GEO module (spec §21): monitored queries + their latest AI-answer
 * result, plus the deterministic AI Visibility Score / Mention Rate /
 * Citation Rate metrics computed from stored results (GeoMetricsService).
 * "Run now" dispatches a real AI call per active query (spec §38 cost-
 * controlled) -- see docs/geo-aeo-engine.md.
 */
export function WebsiteGeoTable({ websiteId }: { websiteId: string }) {
  const { data: queries, isLoading: queriesLoading } = useGeoQueries(websiteId)
  const { data: metrics, isLoading: metricsLoading } = useGeoMetrics(websiteId)
  const deleteQuery = useDeleteGeoQuery(websiteId)
  const runQueries = useRunGeoQueries(websiteId)

  const runError = runQueries.error instanceof ApiRequestError ? runQueries.error.message : null
  const activeCount = (queries ?? []).filter((q) => q.is_active).length

  return (
    <Card>
      <CardHeader className="flex-row items-center justify-between">
        <div>
          <CardTitle>GEO -- AI Visibility</CardTitle>
          <CardDescription>
            How visible this business is in AI-generated answers (spec §21) -- not an official Google metric.
          </CardDescription>
        </div>
        <div className="flex items-center gap-2">
          <Button
            size="sm"
            variant="outline"
            disabled={runQueries.isPending || activeCount === 0}
            onClick={() => runQueries.mutate()}
          >
            {runQueries.isPending ? <Loader2 className="animate-spin" /> : <Play />}
            Run now
          </Button>
          <CreateGeoQueryDialog
            websiteId={websiteId}
            trigger={
              <Button size="sm">
                <PlusCircle /> Add query
              </Button>
            }
          />
        </div>
      </CardHeader>
      <CardContent className="space-y-4">
        {runError && (
          <Alert variant="destructive">
            <AlertDescription>{runError}</AlertDescription>
          </Alert>
        )}

        {metricsLoading ? (
          <div className="flex justify-center py-4">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : !metrics || metrics.queries_run === 0 ? (
          <p className="text-sm text-muted-foreground">
            No monitored query has been run yet -- add a query and click &quot;Run now&quot; to measure AI visibility.
          </p>
        ) : (
          <div className="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
            <div className="flex flex-col gap-0.5">
              <span className="text-xs text-muted-foreground">AI Visibility Score</span>
              <span className="text-sm font-medium tabular-nums">{metrics.ai_visibility_score}</span>
            </div>
            <div className="flex flex-col gap-0.5">
              <span className="text-xs text-muted-foreground">Mention Rate</span>
              <span className="text-sm font-medium tabular-nums">{metrics.mention_rate}%</span>
            </div>
            <div className="flex flex-col gap-0.5">
              <span className="text-xs text-muted-foreground">Citation Rate</span>
              <span className="text-sm font-medium tabular-nums">{metrics.citation_rate}%</span>
            </div>
          </div>
        )}

        {queriesLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : !queries || queries.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            No monitored queries yet -- add one to start tracking AI visibility.
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Query</TableHead>
                <TableHead>Latest result</TableHead>
                <TableHead>Confidence</TableHead>
                <TableHead className="text-right">Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {queries.map((geoQuery) => (
                <TableRow key={geoQuery.id}>
                  <TableCell className="max-w-md">
                    <div className="font-medium">{geoQuery.query}</div>
                    {geoQuery.topic && <div className="text-xs text-muted-foreground">{geoQuery.topic}</div>}
                  </TableCell>
                  <TableCell>
                    <Badge variant={visibilityVariant(geoQuery.latest_run?.visibility_result ?? null)}>
                      {visibilityLabel(geoQuery.latest_run?.visibility_result ?? null)}
                    </Badge>
                    {geoQuery.latest_run?.status === "unavailable" && (
                      <div className="mt-1 text-xs text-muted-foreground italic">AI unavailable</div>
                    )}
                  </TableCell>
                  <TableCell className="text-sm text-muted-foreground tabular-nums">
                    {geoQuery.latest_run?.confidence ?? "—"}
                  </TableCell>
                  <TableCell className="text-right">
                    <Button
                      size="icon-sm"
                      variant="ghost"
                      aria-label="Remove monitored query"
                      onClick={() => deleteQuery.mutate(geoQuery.id)}
                    >
                      <Trash2 />
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
      </CardContent>
    </Card>
  )
}
