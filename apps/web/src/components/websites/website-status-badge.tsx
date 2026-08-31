import { Badge } from "@/components/ui/badge"
import type { WebsiteStatus } from "@/lib/api-client"

const STATUS_LABELS: Record<WebsiteStatus, string> = {
  created: "Created",
  verification_pending: "Verification pending",
  verified: "Verified",
  crawling: "Crawling",
  analyzing: "Analyzing",
  ready: "Ready",
}

// Lifecycle order per spec §7 -- used to render the status as progress,
// not just a label.
export const WEBSITE_STATUS_ORDER: WebsiteStatus[] = [
  "created",
  "verification_pending",
  "verified",
  "crawling",
  "analyzing",
  "ready",
]

export function WebsiteStatusBadge({ status }: { status: WebsiteStatus }) {
  const variant = status === "verified" || status === "ready" ? "default" : "secondary"

  return <Badge variant={variant}>{STATUS_LABELS[status]}</Badge>
}

export function websiteStatusLabel(status: WebsiteStatus): string {
  return STATUS_LABELS[status]
}
