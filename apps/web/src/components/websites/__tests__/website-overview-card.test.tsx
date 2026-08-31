import { screen } from "@testing-library/react"
import { describe, expect, it, vi } from "vitest"

import { WebsiteOverviewCard } from "@/components/websites/website-overview-card"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { OverviewReport } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        reports: { ...actual.apiClient.websites.reports, overview: vi.fn() },
      },
    },
  }
})

const BASE_REPORT: OverviewReport = {
  growth_score: 78,
  score_version: "1.1",
  subscores: [],
  opportunities_by_priority: { critical: 2, high: 1, medium: 0, low: 0 },
  top_opportunities: [],
  keyword_visibility: { keywords_tracked: 5, keywords_with_ranking: 2, average_rank: 8.5 },
  organic_traffic: {
    available: false,
    reason: "Requires a Google Search Console connection (spec §24), which is not built yet.",
    organic_clicks: null,
    impressions: null,
    average_position: null,
  },
  geo_metrics: {
    metrics_version: "1.0",
    queries_total: 0,
    queries_run: 0,
    ai_visibility_score: null,
    mention_rate: null,
    citation_rate: null,
    competitor_share: {},
    topic_visibility: {},
  },
  recent_actions: [{ type: "content_published", label: 'Published "Web Design Guide"', occurred_at: new Date().toISOString() }],
}

describe("WebsiteOverviewCard", () => {
  it("shows organic traffic as not connected instead of fabricating a number", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.reports.overview).mockResolvedValue(BASE_REPORT)

    renderWithProviders(<WebsiteOverviewCard websiteId="w1" />)
    await wait()

    expect(screen.getByText("Not connected")).toBeInTheDocument()
  })

  it("shows open opportunity counts by priority", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.reports.overview).mockResolvedValue(BASE_REPORT)

    renderWithProviders(<WebsiteOverviewCard websiteId="w1" />)
    await wait()

    expect(screen.getByText("2 Critical")).toBeInTheDocument()
    expect(screen.getByText("1 High")).toBeInTheDocument()
  })

  it("lists a real recent action instead of a placeholder", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.reports.overview).mockResolvedValue(BASE_REPORT)

    renderWithProviders(<WebsiteOverviewCard websiteId="w1" />)
    await wait()

    expect(screen.getByText('Published "Web Design Guide"')).toBeInTheDocument()
  })

  it("shows AI visibility from GEO metrics when available", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.reports.overview).mockResolvedValue({
      ...BASE_REPORT,
      geo_metrics: { ...BASE_REPORT.geo_metrics, queries_run: 1, ai_visibility_score: 64.5 },
    })

    renderWithProviders(<WebsiteOverviewCard websiteId="w1" />)
    await wait()

    expect(screen.getByText("64.5%")).toBeInTheDocument()
  })
})
