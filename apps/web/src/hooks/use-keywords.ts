"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import {
  apiClient,
  type KeywordGroup,
  type KeywordInput,
  type KeywordRankingInput,
  type KeywordStatus,
  type PaginatedMeta,
} from "@/lib/api-client"

export function keywordsQueryKey(
  websiteId: string,
  params?: { group?: KeywordGroup; status?: KeywordStatus; search?: string; page?: number }
) {
  return ["websites", websiteId, "keywords", params ?? {}] as const
}

export function useKeywords(
  websiteId: string | undefined,
  params?: { group?: KeywordGroup; status?: KeywordStatus; search?: string; page?: number }
) {
  return useQuery({
    queryKey: keywordsQueryKey(websiteId ?? "", params),
    queryFn: async () => {
      const { data, meta } = await apiClient.websites.keywords.list(websiteId!, params)
      return { keywords: data, meta: meta as unknown as PaginatedMeta }
    },
    enabled: websiteId !== undefined,
  })
}

export function useCreateKeyword(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (data: KeywordInput) => apiClient.websites.keywords.create(websiteId, data),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "keywords"] }),
  })
}

export function useDeleteKeyword(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (keywordId: string) => apiClient.websites.keywords.remove(websiteId, keywordId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "keywords"] }),
  })
}

export function useLogKeywordRanking(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ keywordId, data }: { keywordId: string; data: KeywordRankingInput }) =>
      apiClient.websites.keywords.logRanking(websiteId, keywordId, data),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "keywords"] }),
  })
}
