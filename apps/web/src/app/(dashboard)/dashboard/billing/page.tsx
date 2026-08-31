"use client"

import { Suspense } from "react"
import { Loader2 } from "lucide-react"

import { BillingContent } from "@/components/billing/billing-content"

export default function BillingPage() {
  return (
    <div className="flex flex-1 flex-col gap-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">Billing</h1>
        <p className="text-sm text-muted-foreground">
          Plan, AI credit usage, and subscription management (spec §39).
        </p>
      </div>
      <Suspense
        fallback={
          <div className="flex justify-center py-16">
            <Loader2 className="size-5 animate-spin text-muted-foreground" />
          </div>
        }
      >
        <BillingContent />
      </Suspense>
    </div>
  )
}
