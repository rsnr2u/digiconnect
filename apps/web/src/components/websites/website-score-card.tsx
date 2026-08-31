"use client"

import * as React from "react"
import { useQueryClient } from "@tanstack/react-query"
import { Loader2, RefreshCw } from "lucide-react"

import { Alert, AlertDescription } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import {
  seoFindingsQueryKey,
  seoScoreQueryKey,
  useSeoScore,
  useStartAnalysis,
} from "@/hooks/use-websites"
import { ApiRequestError, type Website } from "@/lib/api-client"

function scoreColorClass(value: number): string {
  if (value >= 80) return "text-primary"
  if (value >= 50) return "text-amber-600 dark:text-amber-400"
  return "text-destructive"
}

export function WebsiteScoreCard({ website }: { website: Website }) {
  const { data: score, isLoading } = useSeoScore(website.id)
  const startAnalysis = useStartAnalysis(website.id)
  const queryClient = useQueryClient()

  // Analysis is chained after a crawl (spec §10) -- when the website
  // transitions to Ready, the score behind it just changed, so refetch
  // rather than show a stale one.
  const previousStatus = React.useRef(website.status)
  React.useEffect(() => {
    if (previousStatus.current !== "ready" && website.status === "ready") {
      queryClient.invalidateQueries({ queryKey: seoScoreQueryKey(website.id) })
      queryClient.invalidateQueries({ queryKey: seoFindingsQueryKey(website.id) })
    }
    previousStatus.current = website.status
  }, [website.status, website.id, queryClient])

  const startError =
    startAnalysis.error instanceof ApiRequestError ? startAnalysis.error.message : null

  if (website.status === "analyzing") {
    return (
      <Card>
        <CardHeader>
          <CardTitle>DIGICONNECT Growth Score</CardTitle>
        </CardHeader>
        <CardContent className="flex items-center gap-2 py-10 text-sm text-muted-foreground">
          <Loader2 className="size-4 animate-spin" /> Analyzing the latest crawl…
        </CardContent>
      </Card>
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>DIGICONNECT Growth Score</CardTitle>
        <CardDescription>
          DIGICONNECT&apos;s own scoring system, not an official Google metric.
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {startError && (
          <Alert variant="destructive">
            <AlertDescription>{startError}</AlertDescription>
          </Alert>
        )}

        {isLoading ? (
          <div className="flex justify-center py-6">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : !score ? (
          <p className="text-sm text-muted-foreground">
            This website hasn&apos;t been analyzed yet -- run a crawl to get a score.
          </p>
        ) : (
          <>
            <div className="flex items-baseline gap-2">
              {score.growth_score !== null ? (
                <span className={`text-4xl font-semibold tabular-nums ${scoreColorClass(score.growth_score)}`}>
                  {Math.round(score.growth_score)}
                </span>
              ) : (
                <span className="text-2xl font-medium text-muted-foreground">Not available</span>
              )}
              <span className="text-xs text-muted-foreground">score v{score.score_version}</span>
            </div>

            <div className="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
              {score.subscores.map((subscore) => (
                <div key={subscore.key} className="flex flex-col gap-0.5">
                  <span className="text-xs text-muted-foreground">{subscore.label}</span>
                  {subscore.available && subscore.value !== null ? (
                    <span className={`text-sm font-medium tabular-nums ${scoreColorClass(subscore.value)}`}>
                      {Math.round(subscore.value)}
                    </span>
                  ) : (
                    <span className="text-sm text-muted-foreground italic">Not yet available</span>
                  )}
                </div>
              ))}
            </div>
          </>
        )}

        {website.status === "ready" || website.status === "verified" ? (
          <Button
            variant="outline"
            size="sm"
            onClick={() => startAnalysis.mutate()}
            disabled={startAnalysis.isPending}
          >
            <RefreshCw /> {startAnalysis.isPending ? "Starting…" : "Re-analyze"}
          </Button>
        ) : null}
      </CardContent>
    </Card>
  )
}
