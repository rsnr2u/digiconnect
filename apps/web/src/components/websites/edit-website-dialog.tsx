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
import { Form } from "@/components/ui/form"
import { WebsiteFormFields } from "@/components/websites/website-form-fields"
import { useUpdateWebsite } from "@/hooks/use-websites"
import { ApiRequestError, type Website } from "@/lib/api-client"
import {
  applyWebsiteServerErrors,
  fromWebsiteInput,
  toWebsiteInput,
  websiteFormSchema,
  type WebsiteFormValues,
} from "@/lib/validations/websites"

export function EditWebsiteDialog({
  website,
  trigger,
}: {
  website: Website
  trigger: React.ReactElement
}) {
  const [open, setOpen] = React.useState(false)
  const updateWebsite = useUpdateWebsite(website.id)

  const form = useForm<WebsiteFormValues>({
    resolver: zodResolver(websiteFormSchema),
    defaultValues: fromWebsiteInput(website),
  })

  function onSubmit(values: WebsiteFormValues) {
    updateWebsite.mutate(toWebsiteInput(values), {
      onSuccess: () => setOpen(false),
      onError: (error) => {
        if (error instanceof ApiRequestError && error.code === "VALIDATION_ERROR") {
          applyWebsiteServerErrors(error, form)
        }
      },
    })
  }

  const formError =
    updateWebsite.error instanceof ApiRequestError ? updateWebsite.error.message : null

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next)
        if (next) form.reset(fromWebsiteInput(website))
      }}
    >
      <DialogTrigger render={trigger} />
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
        <Form {...form}>
          <form onSubmit={form.handleSubmit(onSubmit)}>
            <DialogHeader>
              <DialogTitle>Edit website</DialogTitle>
              <DialogDescription>Update {website.name}&apos;s profile.</DialogDescription>
            </DialogHeader>
            <div className="space-y-4 py-4">
              {formError && (
                <Alert variant="destructive">
                  <AlertCircle />
                  <AlertTitle>Couldn&apos;t save changes</AlertTitle>
                  <AlertDescription>{formError}</AlertDescription>
                </Alert>
              )}
              <WebsiteFormFields control={form.control} />
            </div>
            <DialogFooter>
              <Button type="submit" disabled={updateWebsite.isPending}>
                {updateWebsite.isPending ? "Saving…" : "Save changes"}
              </Button>
            </DialogFooter>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  )
}
