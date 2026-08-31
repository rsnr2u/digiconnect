import { screen, within } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { beforeEach, describe, expect, it, vi } from "vitest"

import { CreateWebsiteDialog } from "@/components/websites/create-website-dialog"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: { ...actual.apiClient.websites, create: vi.fn() },
    },
  }
})

describe("CreateWebsiteDialog", () => {
  // The mocked `apiClient.websites.create` is shared module-scope state
  // across every test in this file (Vitest's `vi.mock` factory runs
  // once) -- without clearing its call history between tests, a later
  // test's `not.toHaveBeenCalled()` would see an earlier test's already-
  // recorded call and fail for the wrong reason.
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it("shows a validation error instead of submitting when the URL is missing", async () => {
    const { apiClient } = await import("@/lib/api-client")
    const user = userEvent.setup()
    renderWithProviders(<CreateWebsiteDialog trigger={<button>Add website</button>} />)

    await user.click(screen.getByRole("button", { name: "Add website" }))
    const dialog = within(screen.getByRole("dialog"))
    await user.type(dialog.getByLabelText("Website name"), "Acme Site")
    await user.click(dialog.getByRole("button", { name: "Add website" }))
    await wait()

    expect(dialog.getByText(/enter a url/i)).toBeInTheDocument()
    expect(apiClient.websites.create).not.toHaveBeenCalled()
  })

  it("derives the request payload from the form and closes on success", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.create).mockResolvedValue({
      id: "w1",
      organization_id: "o1",
      name: "Acme Site",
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
      status: "created",
      created_at: new Date().toISOString(),
      updated_at: new Date().toISOString(),
    })

    const user = userEvent.setup()
    renderWithProviders(<CreateWebsiteDialog trigger={<button>Add website</button>} />)

    await user.click(screen.getByRole("button", { name: "Add website" }))
    const dialog = within(screen.getByRole("dialog"))
    await user.type(dialog.getByLabelText("Website name"), "Acme Site")
    await user.type(dialog.getByLabelText("URL"), "https://acme.com")
    await user.type(dialog.getByLabelText("Target countries"), "us, gb")
    await user.click(dialog.getByRole("button", { name: "Add website" }))
    await wait()

    expect(vi.mocked(apiClient.websites.create).mock.calls[0][0]).toMatchObject({
      name: "Acme Site",
      url: "https://acme.com",
      target_countries: ["US", "GB"],
    })
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument()
  })

  it("rejects a non-2-letter country code before ever calling the API", async () => {
    const { apiClient } = await import("@/lib/api-client")
    const user = userEvent.setup()
    renderWithProviders(<CreateWebsiteDialog trigger={<button>Add website</button>} />)

    await user.click(screen.getByRole("button", { name: "Add website" }))
    const dialog = within(screen.getByRole("dialog"))
    await user.type(dialog.getByLabelText("Website name"), "Acme Site")
    await user.type(dialog.getByLabelText("URL"), "https://acme.com")
    await user.type(dialog.getByLabelText("Target countries"), "United States")
    await user.click(dialog.getByRole("button", { name: "Add website" }))
    await wait()

    expect(dialog.getByText(/2-letter country codes/i)).toBeInTheDocument()
    expect(apiClient.websites.create).not.toHaveBeenCalled()
  })

  it("surfaces a server-side field error on the field it actually came from, not just a generic banner", async () => {
    const { apiClient, ApiRequestError } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.create).mockRejectedValue(
      new ApiRequestError("The given data was invalid.", "VALIDATION_ERROR", 422, {
        "target_countries.0": ["Selected target_countries.0 is invalid."],
      })
    )

    const user = userEvent.setup()
    renderWithProviders(<CreateWebsiteDialog trigger={<button>Add website</button>} />)

    await user.click(screen.getByRole("button", { name: "Add website" }))
    const dialog = within(screen.getByRole("dialog"))
    await user.type(dialog.getByLabelText("Website name"), "Acme Site")
    await user.type(dialog.getByLabelText("URL"), "https://acme.com")
    // "zz" is syntactically a 2-letter code (passes the client-side
    // refine, which only checks shape) but not a real country -- this
    // exercises the server-error mapping path specifically, distinct
    // from the client-side refine covered by the test above.
    await user.type(dialog.getByLabelText("Target countries"), "zz")
    await user.click(dialog.getByRole("button", { name: "Add website" }))
    await wait()

    expect(dialog.getByText(/is invalid/i)).toBeInTheDocument()
  })
})
