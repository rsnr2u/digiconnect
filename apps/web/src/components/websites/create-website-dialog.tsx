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
import { useCreateWebsite } from "@/hooks/use-websites"
import { ApiRequestError } from "@/lib/api-client"
import {
  applyWebsiteServerErrors,
  toWebsiteInput,
  websiteFormSchema,
  type WebsiteFormValues,
} from "@/lib/validations/websites"

export function CreateWebsiteDialog({ trigger }: { trigger: React.ReactElement }) {
  const [open, setOpen] = React.useState(false)
  const createWebsite = useCreateWebsite()

  const form = useForm<WebsiteFormValues>({
    resolver: zodResolver(websiteFormSchema),
    // Every field gets an explicit value, never left `undefined` -- Base
    // UI warns when an input/select switches between uncontrolled and
    // controlled, which is exactly what happens if a field starts
    // `undefined` and only gets a real value once the user touches it.
    defaultValues: {
      name: "",
      url: "",
      business_name: "",
      industry: "",
      business_description: "",
      business_type: "",
      cms: "",
      target_countries: "",
      target_cities: "",
      target_languages: "",
      target_audience: "",
      main_services: "",
      competitors: "",
      address: "",
      phone: "",
      opening_hours: "",
      service_areas: "",
    },
  })

  function onSubmit(values: WebsiteFormValues) {
    createWebsite.mutate(toWebsiteInput(values), {
      onSuccess: () => {
        setOpen(false)
        form.reset()
      },
      onError: (error) => {
        if (error instanceof ApiRequestError && error.code === "VALIDATION_ERROR") {
          applyWebsiteServerErrors(error, form)
        }
      },
    })
  }

  const formError =
    createWebsite.error instanceof ApiRequestError ? createWebsite.error.message : null

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next)
        if (!next) form.reset()
      }}
    >
      <DialogTrigger render={trigger} />
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
        <Form {...form}>
          <form onSubmit={form.handleSubmit(onSubmit)}>
            <DialogHeader>
              <DialogTitle>Add a website</DialogTitle>
              <DialogDescription>
                Connect a website to start verifying, crawling, and tracking its growth.
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-4 py-4">
              {formError && (
                <Alert variant="destructive">
                  <AlertCircle />
                  <AlertTitle>Couldn&apos;t add website</AlertTitle>
                  <AlertDescription>{formError}</AlertDescription>
                </Alert>
              )}
              <WebsiteFormFields control={form.control} />
            </div>
            <DialogFooter>
              <Button type="submit" disabled={createWebsite.isPending}>
                {createWebsite.isPending ? "Adding…" : "Add website"}
              </Button>
            </DialogFooter>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  )
}
