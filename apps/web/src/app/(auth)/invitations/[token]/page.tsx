import { InvitationAcceptCard } from "@/components/auth/invitation-accept-card"

export const metadata = {
  title: "Accept invitation | DIGICONNECT",
}

export default async function AcceptInvitationPage({
  params,
}: {
  params: Promise<{ token: string }>
}) {
  const { token } = await params

  return <InvitationAcceptCard token={token} />
}
