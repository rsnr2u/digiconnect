import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { CmsConnectionCard } from "@/components/websites/cms-connection-card"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { CmsConnection, Website } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        cmsConnections: {
          list: vi.fn(),
          create: vi.fn(),
          update: vi.fn(),
          test: vi.fn(),
          remove: vi.fn(),
        },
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

const BASE_CONNECTION: CmsConnection = {
  id: "c1",
  website_id: "w1",
  provider: "wordpress",
  site_url: "https://acme.com",
  username: "editor",
  status: "pending",
  last_tested_at: null,
  last_error: null,
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("CmsConnectionCard", () => {
  it("offers to connect WordPress when there's no connection yet", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.cmsConnections.list).mockResolvedValue([])

    renderWithProviders(<CmsConnectionCard website={BASE_WEBSITE} />)
    await wait()

    expect(screen.getByRole("button", { name: /connect wordpress/i })).toBeInTheDocument()
  })

  it("tests an existing connection and shows the real result instead of assuming it works", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.cmsConnections.list).mockResolvedValue([BASE_CONNECTION])
    // The mutation's onSuccess also invalidates the list query -- make
    // the refetch return the updated row too, the same as a real API
    // would, so the test reflects real reconciled state rather than a
    // stale mock racing the optimistic cache update.
    vi.mocked(apiClient.websites.cmsConnections.test).mockImplementation(async () => {
      const updated: CmsConnection = { ...BASE_CONNECTION, status: "connected", last_tested_at: new Date().toISOString() }
      vi.mocked(apiClient.websites.cmsConnections.list).mockResolvedValue([updated])
      return updated
    })

    const user = userEvent.setup()
    renderWithProviders(<CmsConnectionCard website={BASE_WEBSITE} />)
    await wait()

    await user.click(screen.getByRole("button", { name: /test connection/i }))
    await wait()

    expect(apiClient.websites.cmsConnections.test).toHaveBeenCalledWith("w1", "c1")
    expect(screen.getByText("Connected")).toBeInTheDocument()
  })

  it("shows the real error message when a test fails, not a fabricated success", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.cmsConnections.list).mockResolvedValue([BASE_CONNECTION])
    vi.mocked(apiClient.websites.cmsConnections.test).mockImplementation(async () => {
      const updated: CmsConnection = { ...BASE_CONNECTION, status: "error", last_error: "Invalid application password." }
      vi.mocked(apiClient.websites.cmsConnections.list).mockResolvedValue([updated])
      return updated
    })

    const user = userEvent.setup()
    renderWithProviders(<CmsConnectionCard website={BASE_WEBSITE} />)
    await wait()

    await user.click(screen.getByRole("button", { name: /test connection/i }))
    await wait()

    expect(screen.getByText("Invalid application password.")).toBeInTheDocument()
  })
})
