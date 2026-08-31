"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useForm } from "react-hook-form"
import { AlertCircle } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import {
  Dialog,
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
import { useCreateOrganization } from "@/hooks/use-organizations"
import { ApiRequestError } from "@/lib/api-client"
import { createOrganizationSchema, type CreateOrganizationValues } from "@/lib/validations/auth"

export function CreateOrganizationDialog({
  trigger,
  onCreated,
}: {
  trigger: React.ReactElement
  onCreated?: (organizationId: string) => void
}) {
  const [open, setOpen] = React.useState(false)
  const createOrganization = useCreateOrganization()

  const form = useForm<CreateOrganizationValues>({
    resolver: zodResolver(createOrganizationSchema),
    defaultValues: { name: "" },
  })

  function onSubmit(values: CreateOrganizationValues) {
    createOrganization.mutate(values.name, {
      onSuccess: (organization) => {
        setOpen(false)
        form.reset()
        onCreated?.(organization.id)
      },
    })
  }

  const formError =
    createOrganization.error instanceof ApiRequestError ? createOrganization.error.message : null

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next)
        if (!next) form.reset()
      }}
    >
      <DialogTrigger render={trigger} />
      <DialogContent>
        <Form {...form}>
          <form onSubmit={form.handleSubmit(onSubmit)}>
            <DialogHeader>
              <DialogTitle>Create a workspace</DialogTitle>
              <DialogDescription>
                A workspace holds your websites, team, and reports.
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-4 py-4">
              {formError && (
                <Alert variant="destructive">
                  <AlertCircle />
                  <AlertTitle>Couldn&apos;t create workspace</AlertTitle>
                  <AlertDescription>{formError}</AlertDescription>
                </Alert>
              )}
              <FormField
                control={form.control}
                name="name"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>Workspace name</FormLabel>
                    <FormControl>
                      <Input autoFocus placeholder="Acme Growth Co" {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
            </div>
            <DialogFooter>
              <Button type="submit" disabled={createOrganization.isPending}>
                {createOrganization.isPending ? "Creating…" : "Create workspace"}
              </Button>
            </DialogFooter>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  )
}
