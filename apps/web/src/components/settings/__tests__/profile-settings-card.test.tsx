import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { ProfileSettingsCard } from "@/components/settings/profile-settings-card"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      auth: {
        ...actual.apiClient.auth,
        me: vi.fn(),
        updateProfile: vi.fn(),
      },
    },
  }
})

const CURRENT_USER = {
  user: {
    id: 1,
    name: "Jane Doe",
    email: "jane@digiconnect.dev",
    email_verified: true,
    current_organization_id: "o1",
    created_at: new Date().toISOString(),
  },
  organizations: [],
}

describe("ProfileSettingsCard", () => {
  it("points a taken-email 422 at the email field instead of only a generic banner", async () => {
    const { apiClient, ApiRequestError } = await import("@/lib/api-client")
    vi.mocked(apiClient.auth.me).mockResolvedValue(CURRENT_USER)
    vi.mocked(apiClient.auth.updateProfile).mockRejectedValue(
      new ApiRequestError("The given data was invalid.", "VALIDATION_ERROR", 422, {
        email: ["The email has already been taken."],
      })
    )

    const user = userEvent.setup()
    renderWithProviders(<ProfileSettingsCard />)
    await wait()

    // Not an exact "Email" match -- the label also carries a "Verified"
    // status badge as part of its accessible name.
    const emailInput = await screen.findByLabelText(/email/i)
    await user.clear(emailInput)
    await user.type(emailInput, "taken@digiconnect.dev")
    await user.click(screen.getByRole("button", { name: /save changes/i }))
    await wait()

    expect(screen.getByText(/already been taken/i)).toBeInTheDocument()
    // Not also duplicated as a second, generic banner.
    expect(screen.queryByText(/couldn.t update profile/i)).not.toBeInTheDocument()
  })
})
