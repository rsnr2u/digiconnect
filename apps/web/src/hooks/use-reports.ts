"use client"

import { useQuery } from "@tanstack/react-query"

import { apiClient } from "@/lib/api-client"

export function overviewReportQueryKey(websiteId: string) {
  return ["websites", websiteId, "reports", "overview"] as const
}

export function useOverviewReport(websiteId: string | undefined) {
  return useQuery({
    queryKey: overviewReportQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.reports.overview(websiteId!),
    enabled: websiteId !== undefined,
  })
}

export function seoReportQueryKey(websiteId: string) {
  return ["websites", websiteId, "reports", "seo"] as const
}

export function useSeoReport(websiteId: string | undefined) {
  return useQuery({
    queryKey: seoReportQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.reports.seo(websiteId!),
    enabled: websiteId !== undefined,
  })
}

export function aiVisibilityReportQueryKey(websiteId: string) {
  return ["websites", websiteId, "reports", "ai-visibility"] as const
}

export function useAiVisibilityReport(websiteId: string | undefined) {
  return useQuery({
    queryKey: aiVisibilityReportQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.reports.aiVisibility(websiteId!),
    enabled: websiteId !== undefined,
  })
}
