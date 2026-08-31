import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { WebsiteInternalLinksTable } from "@/components/websites/website-internal-links-table"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { InternalLinkOpportunity } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        internalLinks: {
          ...actual.apiClient.websites.internalLinks,
          list: vi.fn(),
          updateStatus: vi.fn(),
        },
      },
    },
  }
})

const SUGGESTION: InternalLinkOpportunity = {
  id: "link1",
  website_id: "w1",
  crawl_run_id: "c1",
  source_url: "https://acme.com/blog/guide",
  target_url: "https://acme.com/services",
  anchor_text: "Web Development Services",
  relevance_score: 0.4,
  reason: "Shares topical terms (development, web) with Web Development Services.",
  status: "open",
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("WebsiteInternalLinksTable", () => {
  it("shows a speaking empty state when there are no suggestions yet", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.internalLinks.list).mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 },
    })

    renderWithProviders(<WebsiteInternalLinksTable websiteId="w1" />)
    await wait()

    expect(screen.getByText(/run a crawl to discover/i)).toBeInTheDocument()
  })

  it("renders a suggestion with its anchor text and relevance", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.internalLinks.list).mockResolvedValue({
      data: [SUGGESTION],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })

    renderWithProviders(<WebsiteInternalLinksTable websiteId="w1" />)
    await wait()

    expect(screen.getByText("Web Development Services")).toBeInTheDocument()
    expect(screen.getByText("40%")).toBeInTheDocument()
  })

  it("accepts a suggestion", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.internalLinks.list).mockResolvedValue({
      data: [SUGGESTION],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })
    vi.mocked(apiClient.websites.internalLinks.updateStatus).mockResolvedValue({ ...SUGGESTION, status: "accepted" })

    const user = userEvent.setup()
    renderWithProviders(<WebsiteInternalLinksTable websiteId="w1" />)
    await wait()

    const comboboxes = screen.getAllByRole("combobox")
    await user.click(comboboxes[comboboxes.length - 1]) // the row's own status select, after the filter
    await user.click(await screen.findByRole("option", { name: "Accepted" }))
    await wait()

    expect(apiClient.websites.internalLinks.updateStatus).toHaveBeenCalledWith("w1", "link1", "accepted")
  })
})
