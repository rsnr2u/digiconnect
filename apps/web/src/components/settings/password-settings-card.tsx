"use client"

import { zodResolver } from "@hookform/resolvers/zod"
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
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form"
import { Input } from "@/components/ui/input"
import { useUpdatePassword } from "@/hooks/use-auth"
import { ApiRequestError } from "@/lib/api-client"
import { updatePasswordSchema, type UpdatePasswordValues } from "@/lib/validations/auth"

export function PasswordSettingsCard() {
  const updatePassword = useUpdatePassword()

  const form = useForm<UpdatePasswordValues>({
    resolver: zodResolver(updatePasswordSchema),
    defaultValues: { currentPassword: "", password: "", passwordConfirmation: "" },
  })

  function onSubmit(values: UpdatePasswordValues) {
    updatePassword.mutate(
      {
        current_password: values.currentPassword,
        password: values.password,
        password_confirmation: values.passwordConfirmation,
      },
      {
        onSuccess: () => form.reset(),
        onError: (error) => {
          if (error instanceof ApiRequestError) {
            const message = error.fieldError("current_password")
            if (message) form.setError("currentPassword", { message })
          }
        },
      }
    )
  }

  const formError =
    updatePassword.error instanceof ApiRequestError && !updatePassword.error.fieldError("current_password")
      ? updatePassword.error.message
      : null

  return (
    <Card>
      <CardHeader>
        <CardTitle>Password</CardTitle>
        <CardDescription>Change your account password.</CardDescription>
      </CardHeader>
      <Form {...form}>
        <form onSubmit={form.handleSubmit(onSubmit)}>
          <CardContent className="space-y-4">
            {formError && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Couldn&apos;t update password</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            )}
            {updatePassword.isSuccess && (
              <Alert>
                <CheckCircle2 />
                <AlertTitle>Password updated</AlertTitle>
              </Alert>
            )}
            <FormField
              control={form.control}
              name="currentPassword"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Current password</FormLabel>
                  <FormControl>
                    <Input type="password" autoComplete="current-password" {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />
            <FormField
              control={form.control}
              name="password"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>New password</FormLabel>
                  <FormControl>
                    <Input type="password" autoComplete="new-password" {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />
            <FormField
              control={form.control}
              name="passwordConfirmation"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Confirm new password</FormLabel>
                  <FormControl>
                    <Input type="password" autoComplete="new-password" {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />
          </CardContent>
          <CardFooter>
            <Button type="submit" disabled={updatePassword.isPending}>
              {updatePassword.isPending ? "Updating…" : "Update password"}
            </Button>
          </CardFooter>
        </form>
      </Form>
    </Card>
  )
}
