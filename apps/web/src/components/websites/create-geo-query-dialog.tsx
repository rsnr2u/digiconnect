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
import { Textarea } from "@/components/ui/textarea"
import { useCreateGeoQuery } from "@/hooks/use-geo"
import { ApiRequestError } from "@/lib/api-client"

export function CreateGeoQueryDialog({ websiteId, trigger }: { websiteId: string; trigger: React.ReactElement }) {
  const [open, setOpen] = React.useState(false)
  const [query, setQuery] = React.useState("")
  const [topic, setTopic] = React.useState("")
  const createGeoQuery = useCreateGeoQuery(websiteId)

  function reset() {
    setQuery("")
    setTopic("")
    createGeoQuery.reset()
  }

  function onSubmit(event: React.FormEvent) {
    event.preventDefault()

    createGeoQuery.mutate(
      { query, topic: topic || undefined },
      { onSuccess: () => { setOpen(false); reset() } }
    )
  }

  const formError =
    createGeoQuery.error instanceof ApiRequestError ? createGeoQuery.error.message : null

  return (
    <Dialog open={open} onOpenChange={(next) => { setOpen(next); if (!next) reset() }}>
      <DialogTrigger render={trigger} />
      <DialogContent className="sm:max-w-md">
        <form onSubmit={onSubmit}>
          <DialogHeader>
            <DialogTitle>Track a monitored query</DialogTitle>
            <DialogDescription>
              Ask this exact question to the configured AI provider to measure this business&apos;s visibility in
              AI-generated answers (spec §21).
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-4 py-4">
            {formError && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Couldn&apos;t add query</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            )}
            <div className="space-y-2">
              <Label htmlFor="geo-query">Query</Label>
              <Textarea
                id="geo-query"
                required
                rows={2}
                placeholder="Best web development companies in Hyderabad"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="geo-topic">Topic (optional)</Label>
              <Input
                id="geo-topic"
                placeholder="e.g. web development"
                value={topic}
                onChange={(e) => setTopic(e.target.value)}
              />
            </div>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={createGeoQuery.isPending || !query.trim()}>
              {createGeoQuery.isPending && <Loader2 className="animate-spin" />}
              Add query
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
