import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { WebsiteCrawlCard } from "@/components/websites/website-crawl-card"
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
        crawl: { ...actual.apiClient.websites.crawl, show: vi.fn(), start: vi.fn() },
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
  status: "verified",
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("WebsiteCrawlCard", () => {
  it("disables starting a crawl for a website that isn't verified yet", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.crawl.show).mockRejectedValue(new Error("not found"))

    renderWithProviders(<WebsiteCrawlCard website={{ ...BASE_WEBSITE, status: "created" }} />)
    await wait()

    expect(screen.getByRole("button", { name: /start crawl/i })).toBeDisabled()
  })

  it("starts a crawl and shows the queued status", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.crawl.show).mockRejectedValue(new Error("not found"))
    vi.mocked(apiClient.websites.crawl.start).mockResolvedValue({
      id: "run1",
      website_id: "w1",
      status: "queued",
      max_pages: 50,
      max_depth: 3,
      crawl_delay_ms: 500,
      pages_crawled: null,
      pages_discovered: null,
      robots_txt_found: null,
      robots_txt_disallow_count: null,
      robots_blocked_count: null,
      sitemap_urls: [],
      stopped_reason: null,
      started_at: null,
      finished_at: null,
      error: null,
      created_at: new Date().toISOString(),
      updated_at: new Date().toISOString(),
    })

    const user = userEvent.setup()
    renderWithProviders(<WebsiteCrawlCard website={BASE_WEBSITE} />)
    await wait()

    await user.click(screen.getByRole("button", { name: /start crawl/i }))
    await wait()

    expect(apiClient.websites.crawl.start).toHaveBeenCalledWith("w1", undefined)
    expect(screen.getByText("Queued")).toBeInTheDocument()
  })
})
