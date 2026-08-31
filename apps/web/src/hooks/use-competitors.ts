"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import { apiClient, type CompetitorInput } from "@/lib/api-client"

export function competitorsQueryKey(websiteId: string) {
  return ["websites", websiteId, "competitors"] as const
}

export function useCompetitors(websiteId: string | undefined) {
  return useQuery({
    queryKey: competitorsQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.competitors.list(websiteId!),
    enabled: websiteId !== undefined,
  })
}

export function useCreateCompetitor(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (data: CompetitorInput) => apiClient.websites.competitors.create(websiteId, data),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: competitorsQueryKey(websiteId) }),
  })
}

export function useDeleteCompetitor(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (competitorId: string) => apiClient.websites.competitors.remove(websiteId, competitorId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: competitorsQueryKey(websiteId) }),
  })
}

export function useAnalyzeCompetitor(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (competitorId: string) => apiClient.websites.competitors.analyze(websiteId, competitorId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: competitorsQueryKey(websiteId) })
      // A gap analysis lands as `competitor_gap` opportunities.
      queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "opportunities"] })
    },
  })
}
