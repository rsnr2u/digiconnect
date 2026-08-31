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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { useCreateKeyword } from "@/hooks/use-keywords"
import { ApiRequestError, type KeywordGroup } from "@/lib/api-client"

const GROUPS: { value: KeywordGroup; label: string }[] = [
  { value: "primary", label: "Primary" },
  { value: "secondary", label: "Secondary" },
  { value: "branded", label: "Branded" },
  { value: "local", label: "Local" },
  { value: "commercial", label: "Commercial" },
  { value: "informational", label: "Informational" },
  { value: "transactional", label: "Transactional" },
]

export function CreateKeywordDialog({ websiteId, trigger }: { websiteId: string; trigger: React.ReactElement }) {
  const [open, setOpen] = React.useState(false)
  const [keyword, setKeyword] = React.useState("")
  const [group, setGroup] = React.useState<KeywordGroup>("primary")
  const [country, setCountry] = React.useState("")
  const [location, setLocation] = React.useState("")
  const createKeyword = useCreateKeyword(websiteId)

  function reset() {
    setKeyword("")
    setGroup("primary")
    setCountry("")
    setLocation("")
    createKeyword.reset()
  }

  function onSubmit(event: React.FormEvent) {
    event.preventDefault()

    createKeyword.mutate(
      {
        keyword,
        group,
        country: country || undefined,
        location: location || undefined,
      },
      { onSuccess: () => { setOpen(false); reset() } }
    )
  }

  const formError =
    createKeyword.error instanceof ApiRequestError ? createKeyword.error.message : null

  return (
    <Dialog open={open} onOpenChange={(next) => { setOpen(next); if (!next) reset() }}>
      <DialogTrigger render={trigger} />
      <DialogContent className="sm:max-w-md">
        <form onSubmit={onSubmit}>
          <DialogHeader>
            <DialogTitle>Track a keyword</DialogTitle>
            <DialogDescription>Add a keyword to track for this website (spec §19).</DialogDescription>
          </DialogHeader>
          <div className="space-y-4 py-4">
            {formError && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Couldn&apos;t add keyword</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            )}
            <div className="space-y-2">
              <Label htmlFor="keyword">Keyword</Label>
              <Input id="keyword" required value={keyword} onChange={(e) => setKeyword(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label>Group</Label>
              <Select value={group} onValueChange={(v) => setGroup(v as KeywordGroup)}>
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {GROUPS.map((g) => (
                    <SelectItem key={g.value} value={g.value}>
                      {g.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div className="space-y-2">
                <Label htmlFor="country">Country</Label>
                <Input id="country" placeholder="e.g. IN" maxLength={2} value={country} onChange={(e) => setCountry(e.target.value.toUpperCase())} />
              </div>
              <div className="space-y-2">
                <Label htmlFor="location">Location</Label>
                <Input id="location" placeholder="e.g. Hyderabad" value={location} onChange={(e) => setLocation(e.target.value)} />
              </div>
            </div>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={createKeyword.isPending || !keyword.trim()}>
              {createKeyword.isPending && <Loader2 className="animate-spin" />}
              Add keyword
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
