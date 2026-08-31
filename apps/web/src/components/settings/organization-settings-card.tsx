"use client"

import * as React from "react"
import { useRouter } from "next/navigation"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { useForm } from "react-hook-form"
import { AlertCircle, CheckCircle2 } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog"
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form"
import { Input } from "@/components/ui/input"
import { authQueryKey } from "@/hooks/use-auth"
import { organizationsQueryKey } from "@/hooks/use-organizations"
import { apiClient, ApiRequestError, type Organization } from "@/lib/api-client"
import { createOrganizationSchema, type CreateOrganizationValues } from "@/lib/validations/auth"

export function OrganizationSettingsCard({ organization }: { organization: Organization }) {
  const queryClient = useQueryClient()
  const isOwner = organization.my_role === "owner"
  const canRename = isOwner || organization.my_role === "admin"

  const form = useForm<CreateOrganizationValues>({
    resolver: zodResolver(createOrganizationSchema),
    values: { name: organization.name },
  })

  const rename = useMutation({
    mutationFn: (values: CreateOrganizationValues) =>
      apiClient.organizations.update(organization.id, values.name),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: organizationsQueryKey }),
  })

  const formError = rename.error instanceof ApiRequestError ? rename.error.message : null

  return (
    <Card>
      <CardHeader>
        <CardTitle>Workspace</CardTitle>
        <CardDescription>Settings for {organization.name}.</CardDescription>
      </CardHeader>
      <Form {...form}>
        <form onSubmit={form.handleSubmit((values) => rename.mutate(values))}>
          <CardContent className="space-y-4">
            {formError && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Couldn&apos;t rename workspace</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            )}
            {rename.isSuccess && (
              <Alert>
                <CheckCircle2 />
                <AlertTitle>Workspace renamed</AlertTitle>
              </Alert>
            )}
            <FormField
              control={form.control}
              name="name"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Workspace name</FormLabel>
                  <FormControl>
                    <Input disabled={!canRename} {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />
          </CardContent>
          <CardFooter className="flex items-center justify-between">
            {canRename && (
              <Button type="submit" disabled={rename.isPending}>
                {rename.isPending ? "Saving…" : "Save"}
              </Button>
            )}
            {isOwner && <DeleteOrganizationDialog organization={organization} />}
          </CardFooter>
        </form>
      </Form>
    </Card>
  )
}

function DeleteOrganizationDialog({ organization }: { organization: Organization }) {
  const router = useRouter()
  const queryClient = useQueryClient()
  const [confirmName, setConfirmName] = React.useState("")

  const remove = useMutation({
    mutationFn: () => apiClient.organizations.remove(organization.id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: organizationsQueryKey })
      queryClient.invalidateQueries({ queryKey: authQueryKey })
      router.push("/dashboard")
    },
  })

  return (
    <Dialog onOpenChange={(open) => !open && setConfirmName("")}>
      <DialogTrigger render={<Button type="button" variant="destructive" />}>
        Delete workspace
      </DialogTrigger>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Delete {organization.name}?</DialogTitle>
          <DialogDescription>
            This removes the workspace and everyone&apos;s access to it. This
            cannot be undone. Type the workspace name to confirm.
          </DialogDescription>
        </DialogHeader>
        <Input
          value={confirmName}
          onChange={(event) => setConfirmName(event.target.value)}
          placeholder={organization.name}
        />
        {remove.error instanceof ApiRequestError && (
          <p className="text-sm text-destructive">{remove.error.message}</p>
        )}
        <DialogFooter>
          <DialogClose render={<Button variant="outline" />}>Cancel</DialogClose>
          <Button
            variant="destructive"
            disabled={confirmName !== organization.name || remove.isPending}
            onClick={() => remove.mutate()}
          >
            {remove.isPending ? "Deleting…" : "Delete workspace"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
