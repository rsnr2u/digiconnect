import { ResetPasswordForm } from "@/components/auth/reset-password-form"

export const metadata = {
  title: "Set new password | DIGICONNECT",
}

export default async function ResetPasswordPage({
  searchParams,
}: {
  searchParams: Promise<{ token?: string; email?: string }>
}) {
  const { token = "", email = "" } = await searchParams

  return <ResetPasswordForm token={token} email={email} />
}
