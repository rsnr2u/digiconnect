import { screen } from "@testing-library/react"
import { describe, expect, it, vi } from "vitest"

import { WebsiteScoreCard } from "@/components/websites/website-score-card"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { Website } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        analysis: { ...actual.apiClient.websites.analysis, show: vi.fn(), start: vi.fn() },
      },
    },
  }
})

const BASE_WEBSITE: Website = {
  id: "w1",
  organization_id: "o1",
  name: "Acme",
  domain: "acme.com",
  url: "https://acme.com",
  business_name: null,
  industry: null,
  business_description: null,
  business_type: null,
  cms: null,
  target_countries: [],
  target_cities: [],
  target_languages: [],
  target_audience: null,
  main_services: [],
  competitors: [],
  address: null,
  phone: null,
  opening_hours: {},
  service_areas: [],
  google_business_profile: null,
  status: "ready",
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("WebsiteScoreCard", () => {
  it("shows an honest 'not analyzed yet' state instead of a fabricated score", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.analysis.show).mockRejectedValue(new Error("not found"))

    renderWithProviders(<WebsiteScoreCard website={BASE_WEBSITE} />)
    await wait()

    expect(screen.getByText(/hasn.t been analyzed yet/i)).toBeInTheDocument()
  })

  it("shows the growth score and marks unavailable subscores instead of a fake number", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.analysis.show).mockResolvedValue({
      id: "s1",
      website_id: "w1",
      crawl_run_id: "c1",
      score_version: "1.0",
      growth_score: 87.4,
      subscores: [
        { key: "technical_seo", label: "Technical SEO", value: 90, available: true },
        { key: "local_seo", label: "Local SEO", value: null, available: false },
      ],
      created_at: new Date().toISOString(),
      updated_at: new Date().toISOString(),
    })

    renderWithProviders(<WebsiteScoreCard website={BASE_WEBSITE} />)
    await wait()

    expect(screen.getByText("87")).toBeInTheDocument()
    expect(screen.getByText("90")).toBeInTheDocument()
    expect(screen.getByText("Not yet available")).toBeInTheDocument()
  })

  it("shows an analyzing state while the website is being analyzed", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.analysis.show).mockRejectedValue(new Error("not found"))

    renderWithProviders(<WebsiteScoreCard website={{ ...BASE_WEBSITE, status: "analyzing" }} />)

    expect(screen.getByText(/Analyzing the latest crawl/i)).toBeInTheDocument()
  })
})
