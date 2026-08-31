import { screen } from "@testing-library/react"
import { describe, expect, it, vi } from "vitest"

import { PlanComparison } from "@/components/billing/plan-comparison"
import { renderWithProviders } from "@/test/render"
import type { Plan } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      organizations: {
        ...actual.apiClient.organizations,
        subscription: { checkout: vi.fn() },
      },
    },
  }
})

const PLANS: Plan[] = [
  {
    id: "p1",
    slug: "starter",
    name: "Starter",
    description: "1 website",
    price_cents: null,
    billing_interval: null,
    sort_order: 1,
    features: [{ key: "ai_content", name: "AI Content Engine", is_enabled: false, limit_value: null }],
  },
  {
    id: "p2",
    slug: "growth",
    name: "Growth",
    description: "Multiple websites",
    price_cents: null,
    billing_interval: null,
    sort_order: 2,
    features: [{ key: "ai_content", name: "AI Content Engine", is_enabled: true, limit_value: null }],
  },
]

describe("PlanComparison", () => {
  it("marks the organization's current plan and doesn't offer to switch to it", () => {
    renderWithProviders(<PlanComparison plans={PLANS} currentPlanSlug="starter" organizationId="org1" isOwner={true} />)

    expect(screen.getByText("Current plan")).toBeInTheDocument()
    expect(screen.queryByRole("button", { name: /switch to starter/i })).not.toBeInTheDocument()
    expect(screen.getByRole("button", { name: /switch to growth/i })).toBeInTheDocument()
  })

  it("hides switch-plan buttons from a non-owner", () => {
    renderWithProviders(<PlanComparison plans={PLANS} currentPlanSlug="starter" organizationId="org1" isOwner={false} />)

    expect(screen.queryByRole("button", { name: /switch to growth/i })).not.toBeInTheDocument()
  })

  it("shows a disabled feature struck through instead of hiding it", () => {
    renderWithProviders(<PlanComparison plans={PLANS} currentPlanSlug="growth" organizationId="org1" isOwner={true} />)

    const disabledFeature = screen.getByText("AI Content Engine", { selector: '.line-through' })
    expect(disabledFeature).toBeInTheDocument()
  })
})
