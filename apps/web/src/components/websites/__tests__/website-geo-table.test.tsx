import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { WebsiteGeoTable } from "@/components/websites/website-geo-table"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { GeoMetrics, GeoQuery } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        geo: {
          ...actual.apiClient.websites.geo,
          metrics: vi.fn(),
          queries: {
            ...actual.apiClient.websites.geo.queries,
            list: vi.fn(),
            create: vi.fn(),
            remove: vi.fn(),
          },
          run: vi.fn(),
        },
      },
    },
  }
})

const EMPTY_METRICS: GeoMetrics = {
  metrics_version: "1.0",
  queries_total: 0,
  queries_run: 0,
  ai_visibility_score: null,
  mention_rate: null,
  citation_rate: null,
  competitor_share: {},
  topic_visibility: {},
}

const GEO_QUERY: GeoQuery = {
  id: "gq1",
  website_id: "w1",
  query: "Best web development companies in Hyderabad",
  topic: "web development",
  is_active: true,
  latest_run: {
    id: "run1",
    geo_query_id: "gq1",
    website_id: "w1",
    provider: "openai",
    model: "gpt-4o-mini",
    status: "succeeded",
    answer: "Acme is a great choice.",
    business_mentioned: true,
    visibility_result: "mentioned",
    confidence: 1.0,
    error: null,
    created_at: new Date().toISOString(),
  },
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("WebsiteGeoTable", () => {
  it("shows a speaking empty state when there are no monitored queries yet", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.geo.queries.list).mockResolvedValue([])
    vi.mocked(apiClient.websites.geo.metrics).mockResolvedValue(EMPTY_METRICS)

    renderWithProviders(<WebsiteGeoTable websiteId="w1" />)
    await wait()

    expect(screen.getByText(/no monitored queries yet/i)).toBeInTheDocument()
    expect(screen.getByText(/no monitored query has been run yet/i)).toBeInTheDocument()
  })

  it("renders a monitored query with its latest visibility result", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.geo.queries.list).mockResolvedValue([GEO_QUERY])
    vi.mocked(apiClient.websites.geo.metrics).mockResolvedValue({
      ...EMPTY_METRICS,
      queries_total: 1,
      queries_run: 1,
      ai_visibility_score: 60,
      mention_rate: 100,
      citation_rate: 0,
    })

    renderWithProviders(<WebsiteGeoTable websiteId="w1" />)
    await wait()

    expect(screen.getByText("Best web development companies in Hyderabad")).toBeInTheDocument()
    expect(screen.getByText("Mentioned")).toBeInTheDocument()
    expect(screen.getByText("60")).toBeInTheDocument()
  })

  it("removes a monitored query", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.geo.queries.list).mockResolvedValue([GEO_QUERY])
    vi.mocked(apiClient.websites.geo.metrics).mockResolvedValue(EMPTY_METRICS)
    vi.mocked(apiClient.websites.geo.queries.remove).mockResolvedValue({ message: "Monitored query removed." })

    const user = userEvent.setup()
    renderWithProviders(<WebsiteGeoTable websiteId="w1" />)
    await wait()

    await user.click(screen.getByRole("button", { name: /remove monitored query/i }))
    await wait()

    expect(apiClient.websites.geo.queries.remove).toHaveBeenCalledWith("w1", "gq1")
  })

  it("runs every active monitored query", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.geo.queries.list).mockResolvedValue([GEO_QUERY])
    vi.mocked(apiClient.websites.geo.metrics).mockResolvedValue(EMPTY_METRICS)
    vi.mocked(apiClient.websites.geo.run).mockResolvedValue({ queries_queued: 1 })

    const user = userEvent.setup()
    renderWithProviders(<WebsiteGeoTable websiteId="w1" />)
    await wait()

    await user.click(screen.getByRole("button", { name: /run now/i }))
    await wait()

    expect(apiClient.websites.geo.run).toHaveBeenCalledWith("w1")
  })

  it("disables running when there are no active monitored queries", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.geo.queries.list).mockResolvedValue([{ ...GEO_QUERY, is_active: false }])
    vi.mocked(apiClient.websites.geo.metrics).mockResolvedValue(EMPTY_METRICS)

    renderWithProviders(<WebsiteGeoTable websiteId="w1" />)
    await wait()

    expect(screen.getByRole("button", { name: /run now/i })).toBeDisabled()
  })
})
