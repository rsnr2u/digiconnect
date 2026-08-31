"use client"

import * as React from "react"
import { AlertCircle, Loader2 } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { useCreateCmsConnection, useUpdateCmsConnection } from "@/hooks/use-cms"
import { ApiRequestError, type CmsConnection } from "@/lib/api-client"

/**
 * Connect (spec §25 "connect WordPress") and reconnect/rotate-credentials
 * share one form -- a reconnect is just a create against the same
 * (website, provider) pair (`CmsConnectionController::store`'s
 * `updateOrCreate`), an edit is a full credential replace. Either way the
 * user pastes a WordPress Application Password, not an OAuth token --
 * see `WordPressPublisher`'s docblock for why.
 */
export function CmsConnectionDialog({
  websiteId,
  connection,
  trigger,
}: {
  websiteId: string
  connection?: CmsConnection
  trigger: React.ReactElement
}) {
  const [open, setOpen] = React.useState(false)
  const [siteUrl, setSiteUrl] = React.useState(connection?.site_url ?? "")
  const [username, setUsername] = React.useState(connection?.username ?? "")
  const [applicationPassword, setApplicationPassword] = React.useState("")
  const createConnection = useCreateCmsConnection(websiteId)
  const updateConnection = useUpdateCmsConnection(websiteId)
  const mutation = connection ? updateConnection : createConnection

  function reset() {
    setSiteUrl(connection?.site_url ?? "")
    setUsername(connection?.username ?? "")
    setApplicationPassword("")
    mutation.reset()
  }

  function onSubmit(event: React.FormEvent) {
    event.preventDefault()

    const data = { site_url: siteUrl, username, application_password: applicationPassword }
    const onSuccess = () => { setOpen(false); reset() }

    if (connection) {
      updateConnection.mutate({ cmsConnectionId: connection.id, data }, { onSuccess })
    } else {
      createConnection.mutate({ provider: "wordpress", ...data }, { onSuccess })
    }
  }

  const formError = mutation.error instanceof ApiRequestError ? mutation.error.message : null

  return (
    <Dialog open={open} onOpenChange={(next) => { setOpen(next); if (!next) reset() }}>
      <DialogTrigger render={trigger} />
      <DialogContent className="sm:max-w-md">
        <form onSubmit={onSubmit}>
          <DialogHeader>
            <DialogTitle>{connection ? "Update WordPress credentials" : "Connect WordPress"}</DialogTitle>
            <DialogDescription>
              Uses a WordPress Application Password (WordPress 5.6+: your profile page → Application
              Passwords), not your login password -- it can be revoked from WordPress at any time without
              changing your account credentials.
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-4 py-4">
            {formError && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Couldn&apos;t save this connection</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            )}
            <div className="space-y-2">
              <Label htmlFor="cms-site-url">WordPress site URL</Label>
              <Input
                id="cms-site-url"
                type="url"
                required
                placeholder="https://your-site.com"
                value={siteUrl}
                onChange={(e) => setSiteUrl(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="cms-username">Username</Label>
              <Input id="cms-username" required value={username} onChange={(e) => setUsername(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="cms-app-password">Application password</Label>
              <Input
                id="cms-app-password"
                type="password"
                required
                autoComplete="off"
                placeholder="xxxx xxxx xxxx xxxx xxxx xxxx"
                value={applicationPassword}
                onChange={(e) => setApplicationPassword(e.target.value)}
              />
            </div>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={mutation.isPending || !siteUrl.trim() || !username.trim() || !applicationPassword.trim()}>
              {mutation.isPending && <Loader2 className="animate-spin" />}
              {connection ? "Save" : "Connect"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
