"use client"

import { zodResolver } from "@hookform/resolvers/zod"
import { useForm } from "react-hook-form"
import { AlertCircle, CheckCircle2 } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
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
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form"
import { Input } from "@/components/ui/input"
import { useCurrentUser, useResendVerification, useUpdateProfile } from "@/hooks/use-auth"
import { ApiRequestError } from "@/lib/api-client"
import { updateProfileSchema, type UpdateProfileValues } from "@/lib/validations/auth"

export function ProfileSettingsCard() {
  const { data } = useCurrentUser()
  const updateProfile = useUpdateProfile()
  const resendVerification = useResendVerification()

  const form = useForm<UpdateProfileValues>({
    resolver: zodResolver(updateProfileSchema),
    values: data ? { name: data.user.name, email: data.user.email } : undefined,
  })

  if (!data) return null

  const formError =
    updateProfile.error instanceof ApiRequestError && !updateProfile.error.fieldError("email")
      ? updateProfile.error.message
      : null

  return (
    <Card>
      <CardHeader>
        <CardTitle>Profile</CardTitle>
        <CardDescription>Your name and email address.</CardDescription>
      </CardHeader>
      <Form {...form}>
        <form
          onSubmit={form.handleSubmit((values) =>
            updateProfile.mutate(values, {
              onError: (error) => {
                if (error instanceof ApiRequestError) {
                  const message = error.fieldError("email")
                  if (message) form.setError("email", { message })
                }
              },
            })
          )}
        >
          <CardContent className="space-y-4">
            {formError && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Couldn&apos;t update profile</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            )}
            {updateProfile.isSuccess && (
              <Alert>
                <CheckCircle2 />
                <AlertTitle>Profile updated</AlertTitle>
              </Alert>
            )}
            <FormField
              control={form.control}
              name="name"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Full name</FormLabel>
                  <FormControl>
                    <Input autoComplete="name" {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />
            <FormField
              control={form.control}
              name="email"
              render={({ field }) => (
                <FormItem>
                  <FormLabel className="flex items-center gap-2">
                    Email
                    {data.user.email_verified ? (
                      <Badge variant="secondary">Verified</Badge>
                    ) : (
                      <Badge variant="outline">Unverified</Badge>
                    )}
                  </FormLabel>
                  <FormControl>
                    <Input type="email" autoComplete="email" {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />
            {!data.user.email_verified && (
              <p className="text-sm text-muted-foreground">
                Check your inbox for a verification link, or{" "}
                <button
                  type="button"
                  className="font-medium text-primary underline-offset-4 hover:underline disabled:opacity-50"
                  disabled={resendVerification.isPending}
                  onClick={() => resendVerification.mutate()}
                >
                  resend it
                </button>
                {resendVerification.isSuccess && " — sent."}
                .
              </p>
            )}
          </CardContent>
          <CardFooter>
            <Button type="submit" disabled={updateProfile.isPending}>
              {updateProfile.isPending ? "Saving…" : "Save changes"}
            </Button>
          </CardFooter>
        </form>
      </Form>
    </Card>
  )
}
