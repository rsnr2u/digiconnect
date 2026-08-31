"use client"

import { AlertCircle, Loader2 } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { useCancelSubscription, useSubscription } from "@/hooks/use-billing"
import { ApiRequestError, type SubscriptionStatus, type UsageMetric } from "@/lib/api-client"

const STATUS_VARIANT: Record<SubscriptionStatus, "default" | "secondary" | "destructive"> = {
  active: "default",
  incomplete: "secondary",
  past_due: "destructive",
  canceled: "destructive",
}

const STATUS_LABEL: Record<SubscriptionStatus, string> = {
  active: "Active",
  incomplete: "Incomplete",
  past_due: "Past Due",
  canceled: "Canceled",
}

/** spec §38's "Organization Plan / AI Credits Used / Limit" dashboard example, generalized to every plan-limited resource (spec §39). */
export function SubscriptionCard({ organizationId, isOwner }: { organizationId: string; isOwner: boolean }) {
  const { data, isLoading } = useSubscription(organizationId)
  const cancelSubscription = useCancelSubscription(organizationId)
  const cancelError = cancelSubscription.error instanceof ApiRequestError ? cancelSubscription.error.message : null

  if (isLoading || !data) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>Current Plan</CardTitle>
        </CardHeader>
        <CardContent className="flex justify-center py-10">
          {isLoading && <Loader2 className="size-4 animate-spin text-muted-foreground" />}
        </CardContent>
      </Card>
    )
  }

  const { subscription, usage } = data

  return (
    <Card>
      <CardHeader className="flex-row items-start justify-between gap-4 space-y-0">
        <div>
          <CardTitle>{subscription.plan.name} Plan</CardTitle>
          <CardDescription>{subscription.plan.description}</CardDescription>
        </div>
        <Badge variant={STATUS_VARIANT[subscription.status]}>{STATUS_LABEL[subscription.status]}</Badge>
      </CardHeader>
      <CardContent className="space-y-4">
        {cancelError && (
          <Alert variant="destructive">
            <AlertCircle />
            <AlertTitle>Couldn&apos;t cancel</AlertTitle>
            <AlertDescription>{cancelError}</AlertDescription>
          </Alert>
        )}

        {subscription.cancel_at_period_end && (
          <Alert>
            <AlertCircle />
            <AlertTitle>Cancellation scheduled</AlertTitle>
            <AlertDescription>
              This plan will not renew{subscription.current_period_end && ` after ${new Date(subscription.current_period_end).toLocaleDateString()}`}.
            </AlertDescription>
          </Alert>
        )}

        <div className="grid gap-4 sm:grid-cols-3">
          <UsageStat label="Websites" metric={usage.websites} />
          <UsageStat label="Team members" metric={usage.team_members} />
          <UsageStat label="AI credits (this month)" metric={usage.ai_credits} />
        </div>

        {isOwner && subscription.status !== "canceled" && !subscription.cancel_at_period_end && (
          <Button
            size="sm"
            variant="outline"
            className="text-destructive hover:text-destructive"
            onClick={() => cancelSubscription.mutate()}
            disabled={cancelSubscription.isPending}
          >
            {cancelSubscription.isPending && <Loader2 className="animate-spin" />}
            Cancel plan
          </Button>
        )}
      </CardContent>
    </Card>
  )
}

function UsageStat({ label, metric }: { label: string; metric: UsageMetric }) {
  return (
    <div className="space-y-1">
      <div className="text-xs text-muted-foreground">{label}</div>
      <div className="text-sm font-medium tabular-nums">
        {metric.used} {metric.limit !== null ? `/ ${metric.limit}` : "· Unlimited"}
      </div>
    </div>
  )
}
