"use client"

import * as React from "react"
import { useRouter } from "next/navigation"
import { Loader2, Trash2 } from "lucide-react"

import { Button } from "@/components/ui/button"
import { useDeleteWebsite } from "@/hooks/use-websites"
import { ApiRequestError } from "@/lib/api-client"

export function DeleteWebsiteButton({ websiteId, websiteName }: { websiteId: string; websiteName: string }) {
  const router = useRouter()
  const [confirming, setConfirming] = React.useState(false)
  const deleteWebsite = useDeleteWebsite()

  if (!confirming) {
    return (
      <Button variant="outline" size="sm" onClick={() => setConfirming(true)}>
        <Trash2 /> Delete
      </Button>
    )
  }

  const error = deleteWebsite.error instanceof ApiRequestError ? deleteWebsite.error.message : null

  return (
    <div className="flex items-center gap-2">
      {error && <span className="text-sm text-destructive">{error}</span>}
      <span className="text-sm text-muted-foreground">Delete {websiteName}?</span>
      <Button variant="outline" size="sm" onClick={() => setConfirming(false)}>
        Cancel
      </Button>
      <Button
        variant="destructive"
        size="sm"
        disabled={deleteWebsite.isPending}
        onClick={() =>
          deleteWebsite.mutate(websiteId, {
            onSuccess: () => router.push("/dashboard/websites"),
          })
        }
      >
        {deleteWebsite.isPending ? <Loader2 className="animate-spin" /> : <Trash2 />}
        Confirm delete
      </Button>
    </div>
  )
}
