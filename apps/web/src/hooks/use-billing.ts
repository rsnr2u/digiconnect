"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import { apiClient } from "@/lib/api-client"

export const plansQueryKey = ["plans"] as const

export function usePlans() {
  return useQuery({
    queryKey: plansQueryKey,
    queryFn: apiClient.plans.list,
  })
}

export function subscriptionQueryKey(organizationId: string) {
  return ["organizations", organizationId, "subscription"] as const
}

export function useSubscription(organizationId: string | undefined) {
  return useQuery({
    queryKey: subscriptionQueryKey(organizationId ?? ""),
    queryFn: () => apiClient.organizations.subscription.show(organizationId!),
    enabled: organizationId !== undefined,
  })
}

export function useStartCheckout(organizationId: string) {
  return useMutation({
    mutationFn: (planSlug: string) => apiClient.organizations.subscription.checkout(organizationId, planSlug),
  })
}

export function useCancelSubscription(organizationId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: () => apiClient.organizations.subscription.cancel(organizationId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: subscriptionQueryKey(organizationId) }),
  })
}
