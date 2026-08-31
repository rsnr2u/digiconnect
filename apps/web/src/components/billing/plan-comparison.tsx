"use client"

import { AlertCircle, Check, Loader2, Minus } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { useStartCheckout } from "@/hooks/use-billing"
import { ApiRequestError, type Plan } from "@/lib/api-client"

function featureLine(feature: Plan["features"][number]): string {
  if (!feature.is_enabled) return feature.name
  if (feature.limit_value === null) return `${feature.name} (unlimited)`
  return `${feature.name} (${feature.limit_value})`
}

/** spec §39's three plans -- "Do not hard-code plan limits throughout the application" means this comparison reads real feature_limits data, not a hand-maintained pricing table. */
export function PlanComparison({
  plans,
  currentPlanSlug,
  organizationId,
  isOwner,
}: {
  plans: Plan[]
  currentPlanSlug: string
  organizationId: string
  isOwner: boolean
}) {
  const startCheckout = useStartCheckout(organizationId)
  const checkoutError = startCheckout.error instanceof ApiRequestError ? startCheckout.error.message : null

  function upgrade(slug: string) {
    startCheckout.mutate(slug, {
      onSuccess: (result) => {
        window.location.href = result.checkout_url
      },
    })
  }

  return (
    <div className="space-y-4">
      {checkoutError && (
        <Alert variant="destructive">
          <AlertCircle />
          <AlertTitle>Couldn&apos;t start checkout</AlertTitle>
          <AlertDescription>{checkoutError}</AlertDescription>
        </Alert>
      )}

      <div className="grid gap-4 md:grid-cols-3">
        {plans.map((plan) => {
          const isCurrent = plan.slug === currentPlanSlug

          return (
            <Card key={plan.id} className={isCurrent ? "ring-2 ring-primary" : undefined}>
              <CardHeader>
                <div className="flex items-center justify-between gap-2">
                  <CardTitle>{plan.name}</CardTitle>
                  {isCurrent && <Badge>Current plan</Badge>}
                </div>
                <CardDescription>{plan.description}</CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <ul className="space-y-1.5 text-sm">
                  {plan.features.map((feature) => (
                    <li key={feature.key} className="flex items-center gap-2">
                      {feature.is_enabled ? (
                        <Check className="size-3.5 shrink-0 text-primary" />
                      ) : (
                        <Minus className="size-3.5 shrink-0 text-muted-foreground" />
                      )}
                      <span className={feature.is_enabled ? undefined : "text-muted-foreground line-through"}>
                        {featureLine(feature)}
                      </span>
                    </li>
                  ))}
                </ul>

                {isOwner && !isCurrent && (
                  <Button
                    size="sm"
                    className="w-full"
                    onClick={() => upgrade(plan.slug)}
                    disabled={startCheckout.isPending}
                  >
                    {startCheckout.isPending && <Loader2 className="animate-spin" />}
                    Switch to {plan.name}
                  </Button>
                )}
              </CardContent>
            </Card>
          )
        })}
      </div>
    </div>
  )
}
