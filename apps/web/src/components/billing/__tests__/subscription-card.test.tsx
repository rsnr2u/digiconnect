import { screen } from "@testing-library/react"
import { describe, expect, it, vi } from "vitest"

import { SubscriptionCard } from "@/components/billing/subscription-card"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { SubscriptionOverview } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      organizations: {
        ...actual.apiClient.organizations,
        subscription: { show: vi.fn(), checkout: vi.fn(), cancel: vi.fn() },
      },
    },
  }
})

const BASE_OVERVIEW: SubscriptionOverview = {
  subscription: {
    id: "s1",
    status: "active",
    provider: null,
    current_period_start: null,
    current_period_end: null,
    cancel_at_period_end: false,
    canceled_at: null,
    plan: {
      id: "p1",
      slug: "starter",
      name: "Starter",
      description: "1 website, basic audit, limited AI, keyword tracking.",
      price_cents: null,
      billing_interval: null,
      sort_order: 1,
      features: [],
    },
    created_at: new Date().toISOString(),
  },
  usage: {
    websites: { used: 1, limit: 1 },
    team_members: { used: 1, limit: 3 },
    ai_credits: { used: 12, limit: 50 },
  },
}

describe("SubscriptionCard", () => {
  it("shows the plan name and real usage numbers, not fabricated ones", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.organizations.subscription.show).mockResolvedValue(BASE_OVERVIEW)

    renderWithProviders(<SubscriptionCard organizationId="org1" isOwner={true} />)
    await wait()

    expect(screen.getByText("Starter Plan")).toBeInTheDocument()
    expect(screen.getByText("1 / 1")).toBeInTheDocument()
    expect(screen.getByText("12 / 50")).toBeInTheDocument()
  })

  it("shows unlimited instead of a fake number when a limit is null", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.organizations.subscription.show).mockResolvedValue({
      ...BASE_OVERVIEW,
      usage: { ...BASE_OVERVIEW.usage, websites: { used: 4, limit: null } },
    })

    renderWithProviders(<SubscriptionCard organizationId="org1" isOwner={true} />)
    await wait()

    expect(screen.getByText("4 · Unlimited")).toBeInTheDocument()
  })

  it("hides the cancel button from a non-owner", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.organizations.subscription.show).mockResolvedValue(BASE_OVERVIEW)

    renderWithProviders(<SubscriptionCard organizationId="org1" isOwner={false} />)
    await wait()

    expect(screen.queryByRole("button", { name: /cancel plan/i })).not.toBeInTheDocument()
  })
})
