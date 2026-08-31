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
import { useCreateContentBrief } from "@/hooks/use-content"
import { ApiRequestError } from "@/lib/api-client"

/**
 * spec §15's pipeline starts at "Keyword" -- the keyword/search-intent
 * tracking module itself (spec §19) is Phase 8, so a strategist typing a
 * target keyword by hand here is the normal starting point for now, same
 * as real content-ops practice regardless of tooling.
 */
export function CreateContentBriefDialog({ websiteId, trigger }: { websiteId: string; trigger: React.ReactElement }) {
  const [open, setOpen] = React.useState(false)
  const [primaryKeyword, setPrimaryKeyword] = React.useState("")
  const [secondaryKeywords, setSecondaryKeywords] = React.useState("")
  const [instructions, setInstructions] = React.useState("")
  const createBrief = useCreateContentBrief(websiteId)

  function reset() {
    setPrimaryKeyword("")
    setSecondaryKeywords("")
    setInstructions("")
    createBrief.reset()
  }

  function onSubmit(event: React.FormEvent) {
    event.preventDefault()

    createBrief.mutate(
      {
        primary_keyword: primaryKeyword,
        secondary_keywords: secondaryKeywords
          .split(",")
          .map((k) => k.trim())
          .filter(Boolean),
        additional_instructions: instructions || undefined,
      },
      { onSuccess: () => { setOpen(false); reset() } }
    )
  }

  const formError =
    createBrief.error instanceof ApiRequestError ? createBrief.error.message : null

  return (
    <Dialog open={open} onOpenChange={(next) => { setOpen(next); if (!next) reset() }}>
      <DialogTrigger render={trigger} />
      <DialogContent className="sm:max-w-lg">
        <form onSubmit={onSubmit}>
          <DialogHeader>
            <DialogTitle>Generate a content brief</DialogTitle>
            <DialogDescription>
              DIGICONNECT&apos;s Content Agent turns a target keyword into a full SEO content brief
              (spec §15) -- title, meta, headings, questions to answer, and more.
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-4 py-4">
            {formError && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Couldn&apos;t generate a brief</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            )}
            <div className="space-y-2">
              <Label htmlFor="primary_keyword">Primary keyword</Label>
              <Input
                id="primary_keyword"
                required
                placeholder="e.g. web design hyderabad"
                value={primaryKeyword}
                onChange={(e) => setPrimaryKeyword(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="secondary_keywords">Secondary keywords</Label>
              <Input
                id="secondary_keywords"
                placeholder="comma-separated, optional"
                value={secondaryKeywords}
                onChange={(e) => setSecondaryKeywords(e.target.value)}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="instructions">Additional instructions</Label>
              <Textarea
                id="instructions"
                placeholder="Anything specific this brief should account for, optional"
                value={instructions}
                onChange={(e) => setInstructions(e.target.value)}
              />
            </div>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={createBrief.isPending || !primaryKeyword.trim()}>
              {createBrief.isPending && <Loader2 className="animate-spin" />}
              Generate brief
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
