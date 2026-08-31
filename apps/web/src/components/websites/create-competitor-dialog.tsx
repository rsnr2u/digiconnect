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
import { useCreateCompetitor } from "@/hooks/use-competitors"
import { ApiRequestError } from "@/lib/api-client"

/** Manual entry only (spec §20: "Later support discovery"). */
export function CreateCompetitorDialog({ websiteId, trigger }: { websiteId: string; trigger: React.ReactElement }) {
  const [open, setOpen] = React.useState(false)
  const [name, setName] = React.useState("")
  const [url, setUrl] = React.useState("")
  const createCompetitor = useCreateCompetitor(websiteId)

  function reset() {
    setName("")
    setUrl("")
    createCompetitor.reset()
  }

  function onSubmit(event: React.FormEvent) {
    event.preventDefault()

    createCompetitor.mutate({ name, url }, { onSuccess: () => { setOpen(false); reset() } })
  }

  const formError = createCompetitor.error instanceof ApiRequestError ? createCompetitor.error.message : null

  return (
    <Dialog open={open} onOpenChange={(next) => { setOpen(next); if (!next) reset() }}>
      <DialogTrigger render={trigger} />
      <DialogContent className="sm:max-w-md">
        <form onSubmit={onSubmit}>
          <DialogHeader>
            <DialogTitle>Add a competitor</DialogTitle>
            <DialogDescription>
              DIGICONNECT will crawl their public site to compare content coverage (spec §20).
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-4 py-4">
            {formError && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Couldn&apos;t add competitor</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            )}
            <div className="space-y-2">
              <Label htmlFor="name">Name</Label>
              <Input id="name" required value={name} onChange={(e) => setName(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="url">Website URL</Label>
              <Input id="url" required type="url" placeholder="https://competitor.com" value={url} onChange={(e) => setUrl(e.target.value)} />
            </div>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={createCompetitor.isPending || !name.trim() || !url.trim()}>
              {createCompetitor.isPending && <Loader2 className="animate-spin" />}
              Add competitor
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
