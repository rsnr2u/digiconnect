import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { WebsiteCompetitorsTable } from "@/components/websites/website-competitors-table"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { Competitor } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        competitors: {
          ...actual.apiClient.websites.competitors,
          list: vi.fn(),
          create: vi.fn(),
          remove: vi.fn(),
          analyze: vi.fn(),
        },
      },
    },
  }
})

const COMPETITOR: Competitor = {
  id: "comp1",
  website_id: "w1",
  name: "Rival Co",
  domain: "rival.com",
  url: "https://rival.com",
  notes: null,
  status: "active",
  pages_crawled: 12,
  last_crawled_at: null,
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("WebsiteCompetitorsTable", () => {
  it("shows a speaking empty state when there are no competitors yet", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.competitors.list).mockResolvedValue([])

    renderWithProviders(<WebsiteCompetitorsTable websiteId="w1" />)
    await wait()

    expect(screen.getByText(/no competitors added yet/i)).toBeInTheDocument()
  })

  it("renders a competitor with its crawled page count", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.competitors.list).mockResolvedValue([COMPETITOR])

    renderWithProviders(<WebsiteCompetitorsTable websiteId="w1" />)
    await wait()

    expect(screen.getByText("Rival Co")).toBeInTheDocument()
    expect(screen.getByText("12")).toBeInTheDocument()
  })

  it("triggers a gap analysis", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.competitors.list).mockResolvedValue([COMPETITOR])
    vi.mocked(apiClient.websites.competitors.analyze).mockResolvedValue(COMPETITOR)

    const user = userEvent.setup()
    renderWithProviders(<WebsiteCompetitorsTable websiteId="w1" />)
    await wait()

    await user.click(screen.getByRole("button", { name: /analyze/i }))
    await wait()

    expect(apiClient.websites.competitors.analyze).toHaveBeenCalledWith("w1", "comp1")
  })
})
