"use client"

import * as React from "react"
import Link from "next/link"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { AlertCircle, Building2, Loader2 } from "lucide-react"

import { Alert, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import { useCurrentUser } from "@/hooks/use-auth"
import { organizationsQueryKey } from "@/hooks/use-organizations"
import { apiClient, ApiRequestError } from "@/lib/api-client"

export function InvitationAcceptCard({ token }: { token: string }) {
  const { data, isLoading: userLoading } = useCurrentUser()
  const queryClient = useQueryClient()
  const redirect = `/invitations/${token}`

  const accept = useMutation({
    mutationFn: () => apiClient.invitations.accept(token),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: organizationsQueryKey }),
  })

  const isAuthenticated = data !== undefined
  const attempted = React.useRef(false)

  React.useEffect(() => {
    if (isAuthenticated && !attempted.current) {
      attempted.current = true
      accept.mutate()
    }
  }, [isAuthenticated, accept])

  if (userLoading) {
    return (
      <Card>
        <CardContent className="flex items-center justify-center gap-2 py-10 text-sm text-muted-foreground">
          <Loader2 className="size-4 animate-spin" />
          Checking your session…
        </CardContent>
      </Card>
    )
  }

  if (!isAuthenticated) {
    return (
      <Card>
        <CardHeader className="items-center text-center">
          <div className="flex size-12 items-center justify-center rounded-full bg-muted">
            <Building2 className="size-6 text-muted-foreground" />
          </div>
          <CardTitle>You&apos;ve been invited</CardTitle>
          <CardDescription>
            Sign in or create an account to accept this invitation.
          </CardDescription>
        </CardHeader>
        <CardFooter className="flex flex-col gap-2">
          <Button className="w-full" render={<Link href={`/login?redirect=${encodeURIComponent(redirect)}`} />}>
            Sign in
          </Button>
          <Button
            variant="outline"
            className="w-full"
            render={<Link href={`/register?redirect=${encodeURIComponent(redirect)}`} />}
          >
            Create an account
          </Button>
        </CardFooter>
      </Card>
    )
  }

  if (accept.isPending || accept.isIdle) {
    return (
      <Card>
        <CardContent className="flex items-center justify-center gap-2 py-10 text-sm text-muted-foreground">
          <Loader2 className="size-4 animate-spin" />
          Accepting invitation…
        </CardContent>
      </Card>
    )
  }

  if (accept.isError) {
    const message =
      accept.error instanceof ApiRequestError
        ? accept.error.fieldError("token") ?? accept.error.message
        : "Something went wrong."

    return (
      <Card>
        <CardHeader>
          <CardTitle>Couldn&apos;t accept invitation</CardTitle>
        </CardHeader>
        <CardContent>
          <Alert variant="destructive">
            <AlertCircle />
            <AlertTitle>{message}</AlertTitle>
          </Alert>
        </CardContent>
        <CardFooter>
          <Button variant="outline" className="w-full" render={<Link href="/dashboard" />}>
            Go to dashboard
          </Button>
        </CardFooter>
      </Card>
    )
  }

  return (
    <Card>
      <CardHeader className="items-center text-center">
        <CardTitle>You&apos;ve joined {accept.data?.name}</CardTitle>
        <CardDescription>You now have access as {accept.data?.my_role}.</CardDescription>
      </CardHeader>
      <CardFooter>
        <Button className="w-full" render={<Link href="/dashboard" />}>
          Go to dashboard
        </Button>
      </CardFooter>
    </Card>
  )
}
