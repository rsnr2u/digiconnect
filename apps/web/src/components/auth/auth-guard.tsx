"use client"

import * as React from "react"
import { usePathname, useRouter } from "next/navigation"
import { Loader2 } from "lucide-react"

import { useCurrentUser } from "@/hooks/use-auth"

/**
 * proxy.ts already redirects away when there's no session cookie at all
 * (a fast, UX-only check -- see its comment), but that cookie can exist
 * and still be stale/expired. This is the real check: a live 401 from the
 * API sends the user back to sign in, same as proxy.ts would have.
 */
export function AuthGuard({ children }: { children: React.ReactNode }) {
  const router = useRouter()
  const pathname = usePathname()
  const { isLoading, isError } = useCurrentUser()

  React.useEffect(() => {
    if (isError) {
      router.replace(`/login?redirect=${encodeURIComponent(pathname)}`)
    }
  }, [isError, pathname, router])

  if (isLoading || isError) {
    return (
      <div className="flex min-h-svh flex-1 items-center justify-center">
        <Loader2 className="size-6 animate-spin text-muted-foreground" />
      </div>
    )
  }

  return <>{children}</>
}
