import { Suspense } from "react"

import { LoginForm } from "@/components/auth/login-form"
import { AuthFormSkeleton } from "@/components/auth/auth-form-skeleton"

export const metadata = {
  title: "Sign in | DIGICONNECT",
}

export default function LoginPage() {
  return (
    <Suspense fallback={<AuthFormSkeleton />}>
      <LoginForm />
    </Suspense>
  )
}
