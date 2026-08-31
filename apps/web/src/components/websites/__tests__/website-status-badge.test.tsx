import { render, screen } from "@testing-library/react"
import { describe, expect, it } from "vitest"

import { WEBSITE_STATUS_ORDER, WebsiteStatusBadge } from "@/components/websites/website-status-badge"

describe("WebsiteStatusBadge", () => {
  it("renders a human-readable label for each lifecycle status", () => {
    render(<WebsiteStatusBadge status="verification_pending" />)

    expect(screen.getByText("Verification pending")).toBeInTheDocument()
  })

  it("matches spec §7's lifecycle order: created -> verification_pending -> verified -> crawling -> analyzing -> ready", () => {
    expect(WEBSITE_STATUS_ORDER).toEqual([
      "created",
      "verification_pending",
      "verified",
      "crawling",
      "analyzing",
      "ready",
    ])
  })
})
