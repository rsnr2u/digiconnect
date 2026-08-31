import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { WebsiteOpportunitiesTable } from "@/components/websites/website-opportunities-table"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { Opportunity } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        opportunities: {
          ...actual.apiClient.websites.opportunities,
          list: vi.fn(),
          updateStatus: vi.fn(),
          convertToTask: vi.fn(),
        },
      },
    },
  }
})

const OPPORTUNITY: Opportunity = {
  id: "opp1",
  website_id: "w1",
  crawl_run_id: "c1",
  crawled_page_id: null,
  competitor_id: null,
  type: "schema_opportunity",
  title: "Add structured data site-wide",
  description: "2 of 3 crawled pages have no schema.org structured data.",
  evidence: ["https://acme.com/"],
  priority: "medium",
  impact: "medium",
  difficulty: "medium",
  estimated_effort: "medium",
  recommended_action: "Add relevant schema.org markup.",
  status: "open",
  page_url: null,
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("WebsiteOpportunitiesTable", () => {
  it("shows a speaking empty state when there are no opportunities yet", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.opportunities.list).mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 },
    })

    renderWithProviders(<WebsiteOpportunitiesTable websiteId="w1" />)
    await wait()

    expect(screen.getByText(/run an analysis to discover/i)).toBeInTheDocument()
  })

  it("renders a discovered opportunity with its priority and recommended action", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.opportunities.list).mockResolvedValue({
      data: [OPPORTUNITY],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })

    renderWithProviders(<WebsiteOpportunitiesTable websiteId="w1" />)
    await wait()

    expect(screen.getByText("Add structured data site-wide")).toBeInTheDocument()
    expect(screen.getByText(/Add relevant schema.org markup/)).toBeInTheDocument()
  })

  it("updates an opportunity's status", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.opportunities.list).mockResolvedValue({
      data: [OPPORTUNITY],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })
    vi.mocked(apiClient.websites.opportunities.updateStatus).mockResolvedValue({ ...OPPORTUNITY, status: "resolved" })

    const user = userEvent.setup()
    renderWithProviders(<WebsiteOpportunitiesTable websiteId="w1" />)
    await wait()

    const comboboxes = screen.getAllByRole("combobox")
    await user.click(comboboxes[comboboxes.length - 1]) // the row's own status select, after the type/status filters
    await user.click(await screen.findByRole("option", { name: "Resolved" }))
    await wait()

    expect(apiClient.websites.opportunities.updateStatus).toHaveBeenCalledWith("w1", "opp1", "resolved")
  })

  it("converts an opportunity into a task and marks it done instead of allowing a silent duplicate", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.opportunities.list).mockResolvedValue({
      data: [OPPORTUNITY],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })
    vi.mocked(apiClient.websites.opportunities.convertToTask).mockResolvedValue({
      id: "task1",
      website_id: "w1",
      opportunity_id: "opp1",
      type: "create_schema",
      title: OPPORTUNITY.title,
      description: OPPORTUNITY.description,
      status: "recommended",
      allowed_status_transitions: ["queued", "dismissed"],
      assigned_to: null,
      completed_at: null,
      created_at: new Date().toISOString(),
      updated_at: new Date().toISOString(),
    })

    const user = userEvent.setup()
    renderWithProviders(<WebsiteOpportunitiesTable websiteId="w1" />)
    await wait()

    await user.click(screen.getByRole("button", { name: /convert to task/i }))
    await wait()

    expect(apiClient.websites.opportunities.convertToTask).toHaveBeenCalledWith("w1", "opp1")
    expect(screen.getByText("Task created")).toBeInTheDocument()
    expect(screen.queryByRole("button", { name: /convert to task/i })).not.toBeInTheDocument()
  })
})
