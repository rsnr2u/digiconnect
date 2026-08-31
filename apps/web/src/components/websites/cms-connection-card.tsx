"use client"

import { AlertCircle, CheckCircle2, Loader2, Plug, RefreshCw, Trash2 } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { CmsConnectionDialog } from "@/components/websites/cms-connection-dialog"
import { useCmsConnections, useDeleteCmsConnection, useTestCmsConnection } from "@/hooks/use-cms"
import { ApiRequestError, type CmsConnectionStatus, type Website } from "@/lib/api-client"

const STATUS_LABELS: Record<CmsConnectionStatus, string> = {
  pending: "Not tested yet",
  connected: "Connected",
  error: "Connection error",
}

/**
 * One website's WordPress connection (spec §25) -- "connect" is only
 * ever proven by an actual "test connection" call, never inferred from
 * credentials having been saved (CLAUDE.md "never claim an integration
 * works without actually testing it").
 */
export function CmsConnectionCard({ website }: { website: Website }) {
  const { data: connections, isLoading } = useCmsConnections(website.id)
  const testConnection = useTestCmsConnection(website.id)
  const deleteConnection = useDeleteCmsConnection(website.id)
  const connection = connections?.[0]

  const testError = testConnection.error instanceof ApiRequestError ? testConnection.error.message : null

  return (
    <Card>
      <CardHeader className="flex-row items-start justify-between gap-4 space-y-0">
        <div>
          <CardTitle>{website.name}</CardTitle>
          <CardDescription>{website.domain}</CardDescription>
        </div>
        {connection && <StatusBadge status={connection.status} />}
      </CardHeader>
      <CardContent className="space-y-4">
        {testError && (
          <Alert variant="destructive">
            <AlertCircle />
            <AlertTitle>Test failed</AlertTitle>
            <AlertDescription>{testError}</AlertDescription>
          </Alert>
        )}

        {isLoading ? (
          <div className="flex justify-center py-4">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : connection ? (
          <div className="space-y-3">
            <p className="text-sm text-muted-foreground">{connection.site_url}</p>
            {connection.status === "error" && connection.last_error && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Last test failed</AlertTitle>
                <AlertDescription>{connection.last_error}</AlertDescription>
              </Alert>
            )}
            {connection.status === "connected" && connection.last_tested_at && (
              <div className="flex items-center gap-1.5 text-sm text-muted-foreground">
                <CheckCircle2 className="size-3.5 text-primary" />
                Last verified {new Date(connection.last_tested_at).toLocaleString()}
              </div>
            )}
            <div className="flex flex-wrap items-center gap-2">
              <Button size="sm" variant="outline" onClick={() => testConnection.mutate(connection.id)} disabled={testConnection.isPending}>
                {testConnection.isPending ? <Loader2 className="animate-spin" /> : <RefreshCw />}
                Test connection
              </Button>
              <CmsConnectionDialog
                websiteId={website.id}
                connection={connection}
                trigger={<Button size="sm" variant="outline">Edit credentials</Button>}
              />
              <Button
                size="sm"
                variant="ghost"
                className="text-destructive hover:text-destructive"
                onClick={() => deleteConnection.mutate(connection.id)}
                disabled={deleteConnection.isPending}
              >
                <Trash2 /> Disconnect
              </Button>
            </div>
          </div>
        ) : (
          <div className="space-y-3">
            <p className="text-sm text-muted-foreground">Not connected to WordPress yet.</p>
            <CmsConnectionDialog
              websiteId={website.id}
              trigger={
                <Button size="sm">
                  <Plug /> Connect WordPress
                </Button>
              }
            />
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function StatusBadge({ status }: { status: CmsConnectionStatus }) {
  const variant = status === "connected" ? "default" : status === "error" ? "destructive" : "secondary"

  return <Badge variant={variant}>{STATUS_LABELS[status]}</Badge>
}
