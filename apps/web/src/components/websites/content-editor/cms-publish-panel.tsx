"use client"

import Link from "next/link"
import { AlertCircle, CloudUpload, ExternalLink, Loader2, Rocket } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { useCmsConnections, useCmsPublications, usePublishToCms } from "@/hooks/use-cms"
import { ApiRequestError, type CmsPublicationStatus, type ContentDocument } from "@/lib/api-client"

const STATUS_VARIANT: Record<CmsPublicationStatus, "default" | "secondary" | "destructive"> = {
  pending: "secondary",
  succeeded: "default",
  failed: "destructive",
}

/**
 * spec §25's "create post / update post / publish post / upload
 * featured image" from the editor's side -- only reachable once the
 * document is Approved (or already Published) and the website has a
 * working CMS connection, both enforced server-side too
 * (`CmsPublicationController`/`PublishContentToCmsJob`), this is just
 * the UI reflecting what will actually be accepted (CLAUDE.md "display
 * is not a gate").
 */
export function CmsPublishPanel({ websiteId, document }: { websiteId: string; document: ContentDocument }) {
  const { data: connections } = useCmsConnections(websiteId)
  const { data: publications } = useCmsPublications(websiteId, document.id)
  const publish = usePublishToCms(websiteId, document.id)

  const connection = connections?.[0]
  const canPush = document.status === "approved" || document.status === "published"
  const latest = publications?.[0]
  const publishError = publish.error instanceof ApiRequestError ? publish.error.message : null

  if (!connection) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>Publish to WordPress</CardTitle>
        </CardHeader>
        <CardContent className="space-y-3 text-sm">
          <p className="text-muted-foreground">
            No CMS connected for this website yet.
          </p>
          <Button size="sm" variant="outline" render={<Link href="/dashboard/integrations" />}>
            Connect WordPress
          </Button>
        </CardContent>
      </Card>
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Publish to WordPress</CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        {publishError && (
          <Alert variant="destructive">
            <AlertCircle />
            <AlertTitle>Couldn&apos;t push this document</AlertTitle>
            <AlertDescription>{publishError}</AlertDescription>
          </Alert>
        )}

        {!canPush && (
          <p className="text-sm text-muted-foreground">
            Approve this document before pushing it to {connection.site_url}.
          </p>
        )}

        {latest && (
          <div className="space-y-1 text-sm">
            <div className="flex items-center gap-2">
              <Badge variant={STATUS_VARIANT[latest.status]} className="capitalize">
                {latest.status}
              </Badge>
              <span className="text-muted-foreground capitalize">{latest.action}</span>
              {latest.status === "pending" && <Loader2 className="size-3.5 animate-spin text-muted-foreground" />}
            </div>
            {latest.status === "failed" && latest.error && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Last push failed</AlertTitle>
                <AlertDescription>{latest.error}</AlertDescription>
              </Alert>
            )}
            {latest.status === "succeeded" && latest.remote_url && (
              <a
                href={latest.remote_url}
                target="_blank"
                rel="noreferrer"
                className="inline-flex items-center gap-1 text-primary hover:underline"
              >
                View on WordPress <ExternalLink className="size-3.5" />
              </a>
            )}
          </div>
        )}

        <div className="flex flex-wrap gap-2">
          <Button
            size="sm"
            variant="outline"
            disabled={!canPush || publish.isPending}
            onClick={() => publish.mutate({ cmsConnectionId: connection.id, action: "push" })}
          >
            {publish.isPending ? <Loader2 className="animate-spin" /> : <CloudUpload />}
            Push as draft
          </Button>
          <Button
            size="sm"
            disabled={!canPush || publish.isPending}
            onClick={() => publish.mutate({ cmsConnectionId: connection.id, action: "publish" })}
          >
            <Rocket /> Publish live
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}
