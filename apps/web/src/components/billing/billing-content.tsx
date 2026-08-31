"use client"

import { useSearchParams } from "next/navigation"
import { CheckCircle2, Loader2, XCircle } from "lucide-react"

import { PlanComparison } from "@/components/billing/plan-comparison"
import { SubscriptionCard } from "@/components/billing/subscription-card"
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { useCurrentUser } from "@/hooks/use-auth"
import { usePlans, useSubscription } from "@/hooks/use-billing"
import { useOrganizations } from "@/hooks/use-organizations"

export function BillingContent() {
  const searchParams = useSearchParams()
  const checkoutResult = searchParams.get("checkout")
  const { data: currentUser } = useCurrentUser()
  const { data: organizations = [] } = useOrganizations()
  const currentOrganization = organizations.find((org) => org.id === currentUser?.user.current_organization_id)
  const { data: plans, isLoading: plansLoading } = usePlans()
  const { data: subscriptionData } = useSubscription(currentOrganization?.id)

  if (!currentOrganization) {
    return (
      <div className="flex justify-center py-16">
        <Loader2 className="size-5 animate-spin text-muted-foreground" />
      </div>
    )
  }

  const isOwner = currentOrganization.my_role === "owner"

  return (
    <div className="space-y-6">
      {checkoutResult === "success" && (
        <Alert>
          <CheckCircle2 />
          <AlertTitle>Checkout complete</AlertTitle>
          <AlertDescription>Your plan will update once the payment provider confirms it.</AlertDescription>
        </Alert>
      )}
      {checkoutResult === "cancel" && (
        <Alert variant="destructive">
          <XCircle />
          <AlertTitle>Checkout canceled</AlertTitle>
          <AlertDescription>No changes were made to your plan.</AlertDescription>
        </Alert>
      )}

      <SubscriptionCard organizationId={currentOrganization.id} isOwner={isOwner} />

      <div>
        <h2 className="mb-3 text-lg font-semibold tracking-tight">Plans</h2>
        {plansLoading || !plans || !subscriptionData ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : (
          <PlanComparison
            plans={plans}
            currentPlanSlug={subscriptionData.subscription.plan.slug}
            organizationId={currentOrganization.id}
            isOwner={isOwner}
          />
        )}
      </div>
    </div>
  )
}
