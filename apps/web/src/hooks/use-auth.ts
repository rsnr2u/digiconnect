"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"

import { apiClient, type CurrentUserPayload } from "@/lib/api-client"

export const authQueryKey = ["auth", "user"] as const

/**
 * The single source of truth for "who is signed in and what orgs do they
 * have" -- every auth-dependent component reads this instead of tracking
 * its own copy (spec §1 "one source of truth" applied to client state).
 * A 401 (ApiRequestError) surfaces as `isError`, which callers read as
 * "signed out" rather than a real failure to report.
 */
export function useCurrentUser() {
  return useQuery({
    queryKey: authQueryKey,
    queryFn: apiClient.auth.me,
    retry: false,
    staleTime: 60 * 1000,
  })
}

export function useLogin() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: apiClient.auth.login,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: authQueryKey }),
  })
}

export function useRegister() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: apiClient.auth.register,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: authQueryKey }),
  })
}

export function useLogout() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: apiClient.auth.logout,
    onSuccess: () => {
      queryClient.setQueryData<CurrentUserPayload>(authQueryKey, undefined)
      queryClient.invalidateQueries({ queryKey: authQueryKey })
    },
  })
}

export function useUpdateProfile() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: apiClient.auth.updateProfile,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: authQueryKey }),
  })
}

export function useUpdatePassword() {
  return useMutation({ mutationFn: apiClient.auth.updatePassword })
}

export function useResendVerification() {
  return useMutation({ mutationFn: apiClient.auth.resendVerification })
}
