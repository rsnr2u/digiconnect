import Link from "next/link"
import { Sparkles } from "lucide-react"

import { Button } from "@/components/ui/button"

// A public marketing page is out of scope for Phase 1 (spec §53); this is
// just an entry point into the authenticated app shell being built now.
export default function Home() {
  return (
    <div className="flex min-h-svh flex-1 flex-col items-center justify-center gap-6 p-6 text-center">
      <div className="flex size-12 items-center justify-center rounded-xl bg-primary text-primary-foreground">
        <Sparkles className="size-6" />
      </div>
      <div className="space-y-2">
        <h1 className="text-2xl font-semibold tracking-tight">DIGICONNECT</h1>
        <p className="max-w-md text-sm text-muted-foreground">
          AI-powered SEO + GEO + AEO growth platform. This build is in Phase
          1 (foundation) -- the product experience below is a placeholder
          shell, not the finished app.
        </p>
      </div>
      <div className="flex gap-3">
        <Button render={<Link href="/login" />}>Sign in</Button>
        <Button variant="outline" render={<Link href="/dashboard" />}>
          View dashboard shell
        </Button>
      </div>
    </div>
  )
}
