"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import { apiClient, type PaginatedMeta, type TaskStatus } from "@/lib/api-client"

export function tasksQueryKey(websiteId: string, params?: { status?: TaskStatus; page?: number }) {
  return ["websites", websiteId, "tasks", params ?? {}] as const
}

export function useTasks(websiteId: string | undefined, params?: { status?: TaskStatus; page?: number }) {
  return useQuery({
    queryKey: tasksQueryKey(websiteId ?? "", params),
    queryFn: async () => {
      const { data, meta } = await apiClient.websites.tasks.list(websiteId!, params)
      return { tasks: data, meta: meta as unknown as PaginatedMeta }
    },
    enabled: websiteId !== undefined,
  })
}

export function useUpdateTaskStatus(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ taskId, status }: { taskId: string; status: TaskStatus }) =>
      apiClient.websites.tasks.updateStatus(websiteId, taskId, status),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "tasks"] }),
  })
}

export function useConvertOpportunityToTask(websiteId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (opportunityId: string) => apiClient.websites.opportunities.convertToTask(websiteId, opportunityId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ["websites", websiteId, "tasks"] }),
  })
}
