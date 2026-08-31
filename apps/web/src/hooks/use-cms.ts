"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import { apiClient, type CmsConnectionInput, type CmsPublicationAction } from "@/lib/api-client"

export function cmsConnectionsQueryKey(websiteId: string) {
  return ["websites", websiteId, "cms-connections"] as const
}

export function useCmsConnections(websiteId: string | undefined) {
  return useQuery({
    queryKey: cmsConnectionsQueryKey(websiteId ?? ""),
    queryFn: () => apiClient.websites.cmsConnections.list(websiteId!),
    enabled: websiteId !== undefined,
  })
}

export function useCreateCmsConnection(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (data: CmsConnectionInput) => apiClient.websites.cmsConnections.create(websiteId, data),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: cmsConnectionsQueryKey(websiteId) }),
  })
}

export function useUpdateCmsConnection(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ cmsConnectionId, data }: { cmsConnectionId: string; data: Omit<CmsConnectionInput, "provider"> }) =>
      apiClient.websites.cmsConnections.update(websiteId, cmsConnectionId, data),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: cmsConnectionsQueryKey(websiteId) }),
  })
}

export function useTestCmsConnection(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (cmsConnectionId: string) => apiClient.websites.cmsConnections.test(websiteId, cmsConnectionId),
    onSuccess: (updated) => {
      // Reflect the real tested result immediately -- an invalidate-only
      // refetch would show whatever the list query still has cached
      // until it resolves, which reads as "nothing happened" for a
      // moment (CLAUDE.md "a stale value shown without a staleness
      // marker is worse than a slow one").
      queryClient.setQueryData(
        cmsConnectionsQueryKey(websiteId),
        (connections: typeof updated[] | undefined) =>
          connections?.map((c) => (c.id === updated.id ? updated : c)) ?? [updated]
      )
      queryClient.invalidateQueries({ queryKey: cmsConnectionsQueryKey(websiteId) })
    },
  })
}

export function useDeleteCmsConnection(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (cmsConnectionId: string) => apiClient.websites.cmsConnections.remove(websiteId, cmsConnectionId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: cmsConnectionsQueryKey(websiteId) }),
  })
}

export function cmsPublicationsQueryKey(websiteId: string, contentDocumentId: string) {
  return ["websites", websiteId, "content-documents", contentDocumentId, "cms-publications"] as const
}

/** Polls while the latest publication is still pending -- same "stop on its own" shape as useCrawlRun. */
export function useCmsPublications(websiteId: string | undefined, contentDocumentId: string | undefined) {
  return useQuery({
    queryKey: cmsPublicationsQueryKey(websiteId ?? "", contentDocumentId ?? ""),
    queryFn: () => apiClient.websites.contentDocuments.cmsPublications.list(websiteId!, contentDocumentId!),
    enabled: websiteId !== undefined && contentDocumentId !== undefined,
    refetchInterval: (query) => (query.state.data?.[0]?.status === "pending" ? 2000 : false),
  })
}

export function usePublishToCms(websiteId: string, contentDocumentId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ cmsConnectionId, action }: { cmsConnectionId: string; action: CmsPublicationAction }) =>
      apiClient.websites.contentDocuments.cmsPublications.create(websiteId, contentDocumentId, {
        cms_connection_id: cmsConnectionId,
        action,
      }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: cmsPublicationsQueryKey(websiteId, contentDocumentId) }),
  })
}
