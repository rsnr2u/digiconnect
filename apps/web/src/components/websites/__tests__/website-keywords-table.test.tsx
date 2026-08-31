import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { WebsiteKeywordsTable } from "@/components/websites/website-keywords-table"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { Keyword } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        keywords: {
          ...actual.apiClient.websites.keywords,
          list: vi.fn(),
          create: vi.fn(),
          remove: vi.fn(),
          logRanking: vi.fn(),
        },
      },
    },
  }
})

const KEYWORD: Keyword = {
  id: "kw1",
  website_id: "w1",
  keyword: "web design hyderabad",
  group: "primary",
  search_intent: "commercial",
  country: "IN",
  language: "en",
  location: "Hyderabad",
  target_url: null,
  volume: null,
  difficulty: null,
  data_source: null,
  notes: null,
  status: "active",
  current_rank: 9,
  previous_rank: 15,
  last_checked_at: new Date().toISOString(),
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("WebsiteKeywordsTable", () => {
  it("shows a speaking empty state when there are no keywords yet", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.keywords.list).mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 },
    })

    renderWithProviders(<WebsiteKeywordsTable websiteId="w1" />)
    await wait()

    expect(screen.getByText(/no keywords tracked yet/i)).toBeInTheDocument()
  })

  it("renders a keyword with its rank improvement", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.keywords.list).mockResolvedValue({
      data: [KEYWORD],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })

    renderWithProviders(<WebsiteKeywordsTable websiteId="w1" />)
    await wait()

    expect(screen.getByText("web design hyderabad")).toBeInTheDocument()
    expect(screen.getByText(/9/)).toBeInTheDocument()
  })

  it("removes a keyword", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.keywords.list).mockResolvedValue({
      data: [KEYWORD],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })
    vi.mocked(apiClient.websites.keywords.remove).mockResolvedValue({ message: "Keyword removed." })

    const user = userEvent.setup()
    renderWithProviders(<WebsiteKeywordsTable websiteId="w1" />)
    await wait()

    await user.click(screen.getByRole("button", { name: /remove keyword/i }))
    await wait()

    expect(apiClient.websites.keywords.remove).toHaveBeenCalledWith("w1", "kw1")
  })
})
