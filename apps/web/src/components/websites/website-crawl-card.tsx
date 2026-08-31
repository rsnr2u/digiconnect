"use client"

import { AlertCircle, CheckCircle2, Loader2, RefreshCw } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { useCrawlRun, useStartCrawl } from "@/hooks/use-websites"
import { ApiRequestError, type CrawlStatus, type Website } from "@/lib/api-client"

const STATUS_LABELS: Record<CrawlStatus, string> = {
  queued: "Queued",
  running: "Running",
  completed: "Completed",
  failed: "Failed",
}

export function WebsiteCrawlCard({ website }: { website: Website }) {
  const { data: crawlRun, isLoading } = useCrawlRun(website.id)
  const startCrawl = useStartCrawl(website.id)

  const canCrawl = website.status !== "created" && website.status !== "verification_pending"
  const inProgress = crawlRun?.status === "queued" || crawlRun?.status === "running"
  const startError = startCrawl.error instanceof ApiRequestError ? startCrawl.error.message : null

  return (
    <Card>
      <CardHeader>
        <CardTitle>Crawl</CardTitle>
        <CardDescription>
          {canCrawl
            ? "Discover pages, check robots.txt/sitemap.xml, and capture SEO signals per page."
            : "Verify this website's ownership before it can be crawled."}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {startError && (
          <Alert variant="destructive">
            <AlertCircle />
            <AlertTitle>Couldn&apos;t start the crawl</AlertTitle>
            <AlertDescription>{startError}</AlertDescription>
          </Alert>
        )}

        {isLoading ? (
          <div className="flex justify-center py-6">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : crawlRun ? (
          <div className="space-y-3">
            <div className="flex items-center gap-2">
              <CrawlStatusBadge status={crawlRun.status} />
              {crawlRun.pages_crawled !== null && (
                <span className="text-sm text-muted-foreground">
                  {crawlRun.pages_crawled} page{crawlRun.pages_crawled === 1 ? "" : "s"} crawled
                  {crawlRun.pages_discovered !== null && crawlRun.pages_discovered > crawlRun.pages_crawled
                    ? ` of ${crawlRun.pages_discovered} discovered`
                    : ""}
                </span>
              )}
            </div>

            {crawlRun.status === "failed" && crawlRun.error && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>The crawl failed</AlertTitle>
                <AlertDescription>{crawlRun.error}</AlertDescription>
              </Alert>
            )}

            {crawlRun.status === "completed" && (
              <div className="flex items-center gap-1.5 text-sm text-muted-foreground">
                <CheckCircle2 className="size-3.5 text-primary" />
                {crawlRun.finished_at && `Finished ${new Date(crawlRun.finished_at).toLocaleString()}`}
                {crawlRun.robots_txt_found !== null && (
                  <span>
                    {" "}
                    · robots.txt {crawlRun.robots_txt_found ? "found" : "not found"}
                    {crawlRun.robots_blocked_count ? `, ${crawlRun.robots_blocked_count} URL(s) disallowed` : ""}
                  </span>
                )}
              </div>
            )}
          </div>
        ) : (
          <p className="text-sm text-muted-foreground">This website hasn&apos;t been crawled yet.</p>
        )}

        <Button
          onClick={() => startCrawl.mutate(undefined)}
          disabled={!canCrawl || inProgress || startCrawl.isPending}
        >
          {inProgress ? (
            <>
              <Loader2 className="animate-spin" /> Crawling…
            </>
          ) : (
            <>
              <RefreshCw /> {crawlRun ? "Recrawl" : "Start crawl"}
            </>
          )}
        </Button>
      </CardContent>
    </Card>
  )
}

function CrawlStatusBadge({ status }: { status: CrawlStatus }) {
  const variant = status === "completed" ? "default" : status === "failed" ? "destructive" : "secondary"

  return <Badge variant={variant}>{STATUS_LABELS[status]}</Badge>
}
