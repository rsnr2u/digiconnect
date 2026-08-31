"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import {
  apiClient,
  type ContentBriefInput,
  type ContentBriefStatus,
  type ContentDocumentStatus,
  type ContentDocumentUpdateInput,
  type InternalLinkStatus,
  type PaginatedMeta,
} from "@/lib/api-client"

export function contentBriefsQueryKey(websiteId: string, params?: { status?: ContentBriefStatus; page?: number }) {
  return ["websites", websiteId, "content-briefs", params ?? {}] as const
}

export function useContentBriefs(websiteId: string | undefined, params?: { status?: ContentBriefStatus; page?: number }) {
  return useQuery({
    queryKey: contentBriefsQueryKey(websiteId ?? "", params),
    queryFn: async () => {
      const { data, meta } = await apiClient.websites.contentBriefs.list(websiteId!, params)
      return { briefs: data, meta: meta as unknown as PaginatedMeta }
    },
    enabled: websiteId !== undefined,
    // Polls while any brief on this page is still generating, same
    // "stop on its own once finished" shape as useCrawlRun.
    refetchInterval: (query) =>
      query.state.data?.briefs.some((brief) => brief.status === "generating") ? 2000 : false,
  })
}

export function contentBriefQueryKey(websiteId: string, contentBriefId: string) {
  return ["websites", websiteId, "content-briefs", contentBriefId] as const
}

/** Polls while a brief is still generating -- same shape as useCrawlRun. */
export function useContentBrief(websiteId: string | undefined, contentBriefId: string | undefined) {
  return useQuery({
    queryKey: contentBriefQueryKey(websiteId ?? "", contentBriefId ?? ""),
    queryFn: () => apiClient.websites.contentBriefs.show(websiteId!, contentBriefId!),
    enabled: websiteId !== undefined && contentBriefId !== undefined,
    refetchInterval: (query) => (query.state.data?.status === "generating" ? 2000 : false),
  })
}

export function useCreateContentBrief(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (data: ContentBriefInput) => apiClient.websites.contentBriefs.create(websiteId, data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "content-briefs"] })
    },
  })
}

export function contentDocumentsQueryKey(
  websiteId: string,
  params?: { status?: ContentDocumentStatus; search?: string; page?: number }
) {
  return ["websites", websiteId, "content-documents", params ?? {}] as const
}

export function useContentDocuments(
  websiteId: string | undefined,
  params?: { status?: ContentDocumentStatus; search?: string; page?: number }
) {
  return useQuery({
    queryKey: contentDocumentsQueryKey(websiteId ?? "", params),
    queryFn: async () => {
      const { data, meta } = await apiClient.websites.contentDocuments.list(websiteId!, params)
      return { documents: data, meta: meta as unknown as PaginatedMeta }
    },
    enabled: websiteId !== undefined,
    refetchInterval: (query) =>
      query.state.data?.documents.some((document) => document.status === "generating") ? 2000 : false,
  })
}

export function contentDocumentQueryKey(websiteId: string, contentDocumentId: string) {
  return ["websites", websiteId, "content-documents", contentDocumentId] as const
}

export function useContentDocument(websiteId: string | undefined, contentDocumentId: string | undefined) {
  return useQuery({
    queryKey: contentDocumentQueryKey(websiteId ?? "", contentDocumentId ?? ""),
    queryFn: () => apiClient.websites.contentDocuments.show(websiteId!, contentDocumentId!),
    enabled: websiteId !== undefined && contentDocumentId !== undefined,
    refetchInterval: (query) => (query.state.data?.status === "generating" ? 2000 : false),
  })
}

export function useCreateContentDocument(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (contentBriefId: string) => apiClient.websites.contentDocuments.create(websiteId, contentBriefId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "content-documents"] })
    },
  })
}

export function useUpdateContentDocument(websiteId: string, contentDocumentId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (data: ContentDocumentUpdateInput) =>
      apiClient.websites.contentDocuments.update(websiteId, contentDocumentId, data),
    onSuccess: (document) => {
      queryClient.setQueryData(contentDocumentQueryKey(websiteId, contentDocumentId), document)
      queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "content-documents"] })
    },
  })
}

export function useUpdateContentDocumentStatus(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ contentDocumentId, status }: { contentDocumentId: string; status: ContentDocumentStatus }) =>
      apiClient.websites.contentDocuments.updateStatus(websiteId, contentDocumentId, status),
    onSuccess: (document) => {
      queryClient.setQueryData(contentDocumentQueryKey(websiteId, document.id), document)
      queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "content-documents"] })
    },
  })
}

export function internalLinksQueryKey(websiteId: string, params?: { status?: InternalLinkStatus; page?: number }) {
  return ["websites", websiteId, "internal-links", params ?? {}] as const
}

export function useInternalLinks(websiteId: string | undefined, params?: { status?: InternalLinkStatus; page?: number }) {
  return useQuery({
    queryKey: internalLinksQueryKey(websiteId ?? "", params),
    queryFn: async () => {
      const { data, meta } = await apiClient.websites.internalLinks.list(websiteId!, params)
      return { links: data, meta: meta as unknown as PaginatedMeta }
    },
    enabled: websiteId !== undefined,
  })
}

export function useUpdateInternalLinkStatus(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ internalLinkId, status }: { internalLinkId: string; status: InternalLinkStatus }) =>
      apiClient.websites.internalLinks.updateStatus(websiteId, internalLinkId, status),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "internal-links"] })
    },
  })
}

export function aiUsageQueryKey(organizationId: string) {
  return ["organizations", organizationId, "ai-usage"] as const
}

export function useAiUsage(organizationId: string | undefined) {
  return useQuery({
    queryKey: aiUsageQueryKey(organizationId ?? ""),
    queryFn: () => apiClient.organizations.aiUsage.show(organizationId!),
    enabled: organizationId !== undefined,
  })
}
