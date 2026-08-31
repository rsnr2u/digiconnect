"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import {
  apiClient,
  type CrawlOptions,
  type FindingCategory,
  type FindingSeverity,
  type OpportunityStatus,
  type OpportunityType,
  type PaginatedMeta,
  type VerificationMethod,
  type WebsiteInput,
} from "@/lib/api-client"

export const websitesQueryKey = ["websites"] as const

export function websiteQueryKey(websiteId: string) {
  return ["websites", websiteId] as const
}

export function websiteVerificationQueryKey(websiteId: string) {
  return ["websites", websiteId, "verification"] as const
}

export function useWebsites(options?: { enabled?: boolean }) {
  return useQuery({
    queryKey: websitesQueryKey,
    queryFn: apiClient.websites.list,
    enabled: options?.enabled ?? true,
  })
}

export function useWebsite(websiteId: string | undefined) {
  return useQuery({
    queryKey: websiteQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.show(websiteId!),
    enabled: websiteId !== undefined,
    // Polls while a crawl/analysis is in flight (chained: Crawling ->
    // Analyzing -> Ready) so the status badge and dependent sections
    // (crawl card, score, findings) update live without a manual reload.
    refetchInterval: (query) => {
      const status = query.state.data?.status
      return status === "crawling" || status === "analyzing" ? 2000 : false
    },
  })
}

export function useCreateWebsite() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: apiClient.websites.create,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: websitesQueryKey }),
  })
}

export function useUpdateWebsite(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (data: WebsiteInput) => apiClient.websites.update(websiteId, data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: websitesQueryKey })
      queryClient.invalidateQueries({ queryKey: websiteQueryKey(websiteId) })
    },
  })
}

export function useDeleteWebsite() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: apiClient.websites.remove,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: websitesQueryKey }),
  })
}

export function useWebsiteVerification(websiteId: string | undefined) {
  return useQuery({
    queryKey: websiteVerificationQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.verification.show(websiteId!),
    enabled: websiteId !== undefined,
    retry: false,
  })
}

export function useStartWebsiteVerification(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (method: VerificationMethod) => apiClient.websites.verification.start(websiteId, method),
    onSuccess: (verification) => {
      queryClient.setQueryData(websiteVerificationQueryKey(websiteId), verification)
      queryClient.invalidateQueries({ queryKey: websiteQueryKey(websiteId) })
      queryClient.invalidateQueries({ queryKey: websitesQueryKey })
    },
  })
}

export function useCheckWebsiteVerification(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: () => apiClient.websites.verification.check(websiteId),
    onSuccess: (verification) => {
      queryClient.setQueryData(websiteVerificationQueryKey(websiteId), verification)
      queryClient.invalidateQueries({ queryKey: websiteQueryKey(websiteId) })
      queryClient.invalidateQueries({ queryKey: websitesQueryKey })
    },
  })
}

export function crawlRunQueryKey(websiteId: string) {
  return ["websites", websiteId, "crawl"] as const
}

/**
 * Polls while a crawl is in flight (spec §40 Phase 4 "crawl status") --
 * stops on its own once the run lands on a finished status, so nothing
 * polls forever after the crawl is done.
 */
export function useCrawlRun(websiteId: string | undefined) {
  return useQuery({
    queryKey: crawlRunQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.crawl.show(websiteId!),
    enabled: websiteId !== undefined,
    retry: false,
    refetchInterval: (query) => {
      const status = query.state.data?.status
      return status === "queued" || status === "running" ? 2000 : false
    },
  })
}

export function useStartCrawl(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (options?: CrawlOptions) => apiClient.websites.crawl.start(websiteId, options),
    onSuccess: (crawlRun) => {
      queryClient.setQueryData(crawlRunQueryKey(websiteId), crawlRun)
      queryClient.invalidateQueries({ queryKey: websiteQueryKey(websiteId) })
      queryClient.invalidateQueries({ queryKey: websitesQueryKey })
    },
  })
}

export function crawledPagesQueryKey(
  websiteId: string,
  params?: { indexable_only?: boolean; search?: string; page?: number }
) {
  return ["websites", websiteId, "pages", params ?? {}] as const
}

export function useCrawledPages(
  websiteId: string | undefined,
  params?: { indexable_only?: boolean; search?: string; page?: number }
) {
  return useQuery({
    queryKey: crawledPagesQueryKey(websiteId ?? "", params),
    queryFn: async () => {
      const { data, meta } = await apiClient.websites.pages.list(websiteId!, params)
      return { pages: data, meta: meta as unknown as PaginatedMeta }
    },
    enabled: websiteId !== undefined,
  })
}

export function seoScoreQueryKey(websiteId: string) {
  return ["websites", websiteId, "analysis"] as const
}

export function useSeoScore(websiteId: string | undefined) {
  return useQuery({
    queryKey: seoScoreQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.analysis.show(websiteId!),
    enabled: websiteId !== undefined,
    retry: false,
  })
}

export function useStartAnalysis(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: () => apiClient.websites.analysis.start(websiteId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: websiteQueryKey(websiteId) })
    },
  })
}

export function seoFindingsQueryKey(
  websiteId: string,
  params?: { category?: FindingCategory; severity?: FindingSeverity; search?: string; page?: number }
) {
  return ["websites", websiteId, "findings", params ?? {}] as const
}

export function useSeoFindings(
  websiteId: string | undefined,
  params?: { category?: FindingCategory; severity?: FindingSeverity; search?: string; page?: number }
) {
  return useQuery({
    queryKey: seoFindingsQueryKey(websiteId ?? "", params),
    queryFn: async () => {
      const { data, meta } = await apiClient.websites.findings.list(websiteId!, params)
      return { findings: data, meta: meta as unknown as PaginatedMeta }
    },
    enabled: websiteId !== undefined,
  })
}

export function opportunitiesQueryKey(
  websiteId: string,
  params?: { type?: OpportunityType; status?: OpportunityStatus; search?: string; page?: number }
) {
  return ["websites", websiteId, "opportunities", params ?? {}] as const
}

export function useOpportunities(
  websiteId: string | undefined,
  params?: { type?: OpportunityType; status?: OpportunityStatus; search?: string; page?: number }
) {
  return useQuery({
    queryKey: opportunitiesQueryKey(websiteId ?? "", params),
    queryFn: async () => {
      const { data, meta } = await apiClient.websites.opportunities.list(websiteId!, params)
      return { opportunities: data, meta: meta as unknown as PaginatedMeta }
    },
    enabled: websiteId !== undefined,
  })
}

export function useUpdateOpportunityStatus(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ opportunityId, status }: { opportunityId: string; status: OpportunityStatus }) =>
      apiClient.websites.opportunities.updateStatus(websiteId, opportunityId, status),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "opportunities"] })
    },
  })
}
