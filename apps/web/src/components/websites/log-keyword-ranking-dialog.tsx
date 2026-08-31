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
import { useLogKeywordRanking } from "@/hooks/use-keywords"
import { ApiRequestError } from "@/lib/api-client"

/**
 * Manual ranking entry only (spec §19's "current rank/previous rank") --
 * automated SERP checking needs a real, ToS-compliant data provider this
 * project doesn't integrate yet. See docs/keyword-competitor-engine.md.
 */
export function LogKeywordRankingDialog({
  websiteId,
  keywordId,
  keywordLabel,
  trigger,
}: {
  websiteId: string
  keywordId: string
  keywordLabel: string
  trigger: React.ReactElement
}) {
  const [open, setOpen] = React.useState(false)
  const [rank, setRank] = React.useState("")
  const [source, setSource] = React.useState("")
  const logRanking = useLogKeywordRanking(websiteId)

  function reset() {
    setRank("")
    setSource("")
    logRanking.reset()
  }

  function onSubmit(event: React.FormEvent) {
    event.preventDefault()

    logRanking.mutate(
      { keywordId, data: { source, rank: rank ? Number(rank) : undefined } },
      { onSuccess: () => { setOpen(false); reset() } }
    )
  }

  const formError = logRanking.error instanceof ApiRequestError ? logRanking.error.message : null

  return (
    <Dialog open={open} onOpenChange={(next) => { setOpen(next); if (!next) reset() }}>
      <DialogTrigger render={trigger} />
      <DialogContent className="sm:max-w-sm">
        <form onSubmit={onSubmit}>
          <DialogHeader>
            <DialogTitle>Log a ranking</DialogTitle>
            <DialogDescription>Record where &quot;{keywordLabel}&quot; ranks, from a check you ran yourself.</DialogDescription>
          </DialogHeader>
          <div className="space-y-4 py-4">
            {formError && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Couldn&apos;t log ranking</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            )}
            <div className="space-y-2">
              <Label htmlFor="rank">Position (blank = not found)</Label>
              <Input id="rank" type="number" min={1} value={rank} onChange={(e) => setRank(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="source">Source</Label>
              <Input
                id="source"
                required
                placeholder="e.g. manual Google search, Search Console"
                value={source}
                onChange={(e) => setSource(e.target.value)}
              />
            </div>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={logRanking.isPending || !source.trim()}>
              {logRanking.isPending && <Loader2 className="animate-spin" />}
              Log ranking
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
