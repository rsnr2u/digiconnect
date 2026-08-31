"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import { apiClient, type GeoQueryInput } from "@/lib/api-client"

export function geoQueriesQueryKey(websiteId: string) {
  return ["websites", websiteId, "geo", "queries"] as const
}

export function geoMetricsQueryKey(websiteId: string) {
  return ["websites", websiteId, "geo", "metrics"] as const
}

export function useGeoQueries(websiteId: string | undefined) {
  return useQuery({
    queryKey: geoQueriesQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.geo.queries.list(websiteId!),
    enabled: websiteId !== undefined,
  })
}

export function useGeoMetrics(websiteId: string | undefined) {
  return useQuery({
    queryKey: geoMetricsQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.geo.metrics(websiteId!),
    enabled: websiteId !== undefined,
  })
}

export function useCreateGeoQuery(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (data: GeoQueryInput) => apiClient.websites.geo.queries.create(websiteId, data),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: geoQueriesQueryKey(websiteId) }),
  })
}

export function useDeleteGeoQuery(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (geoQueryId: string) => apiClient.websites.geo.queries.remove(websiteId, geoQueryId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: geoQueriesQueryKey(websiteId) }),
  })
}

export function useRunGeoQueries(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: () => apiClient.websites.geo.run(websiteId),
    onSuccess: () => {
      // The run is async (a Horizon job per query) -- refetch shortly
      // after to pick up results once they land, same "invalidate and
      // let polling/refetch catch up" shape as crawl/analysis triggers.
      queryClient.invalidateQueries({ queryKey: geoQueriesQueryKey(websiteId) })
      queryClient.invalidateQueries({ queryKey: geoMetricsQueryKey(websiteId) })
    },
  })
}
