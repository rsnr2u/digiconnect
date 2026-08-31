"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import { apiClient, type OrganizationRole } from "@/lib/api-client"
import { authQueryKey } from "@/hooks/use-auth"

export const organizationsQueryKey = ["organizations"] as const

export function organizationMembersQueryKey(organizationId: string) {
  return ["organizations", organizationId, "members"] as const
}

export function organizationInvitationsQueryKey(organizationId: string) {
  return ["organizations", organizationId, "invitations"] as const
}

export function useOrganizations() {
  return useQuery({
    queryKey: organizationsQueryKey,
    queryFn: apiClient.organizations.list,
  })
}

export function useCreateOrganization() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: apiClient.organizations.create,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: organizationsQueryKey })
      // Creating an org may set it as the user's current_organization_id
      // (first org only -- see apps/api's OrganizationController::store).
      queryClient.invalidateQueries({ queryKey: authQueryKey })
    },
  })
}

export function useSwitchOrganization() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: apiClient.organizations.switch,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: authQueryKey })
      queryClient.invalidateQueries({ queryKey: organizationsQueryKey })
    },
  })
}

export function useOrganizationMembers(organizationId: string | undefined) {
  return useQuery({
    queryKey: organizationMembersQueryKey(organizationId ?? ""),
    queryFn: () => apiClient.organizations.members.list(organizationId!),
    enabled: organizationId !== undefined,
  })
}

export function useUpdateMemberRole(organizationId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ userId, role }: { userId: number; role: OrganizationRole }) =>
      apiClient.organizations.members.updateRole(organizationId, userId, role),
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: organizationMembersQueryKey(organizationId) }),
  })
}

export function useRemoveMember(organizationId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (userId: number) => apiClient.organizations.members.remove(organizationId, userId),
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: organizationMembersQueryKey(organizationId) }),
  })
}

export function useOrganizationInvitations(organizationId: string | undefined) {
  return useQuery({
    queryKey: organizationInvitationsQueryKey(organizationId ?? ""),
    queryFn: () => apiClient.organizations.invitations.list(organizationId!),
    enabled: organizationId !== undefined,
  })
}

export function useInviteMember(organizationId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (data: { email: string; role: OrganizationRole }) =>
      apiClient.organizations.invitations.create(organizationId, data),
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: organizationInvitationsQueryKey(organizationId) }),
  })
}

export function useRevokeInvitation(organizationId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (invitationId: string) =>
      apiClient.organizations.invitations.revoke(organizationId, invitationId),
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: organizationInvitationsQueryKey(organizationId) }),
  })
}
