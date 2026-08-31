import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { RegisterForm } from "@/components/auth/register-form"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"

const push = vi.fn()

vi.mock("next/navigation", () => ({
  useRouter: () => ({ push }),
  useSearchParams: () => new URLSearchParams(),
}))

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      auth: { ...actual.apiClient.auth, register: vi.fn() },
    },
  }
})

describe("RegisterForm", () => {
  it("blocks submission when the passwords don't match", async () => {
    const { apiClient } = await import("@/lib/api-client")
    const user = userEvent.setup()
    renderWithProviders(<RegisterForm />)

    await user.type(screen.getByLabelText("Full name"), "Jane Doe")
    await user.type(screen.getByLabelText("Password"), "password123")
    await user.type(screen.getByLabelText("Confirm password"), "password124")
    await user.click(screen.getByRole("button", { name: "Create account" }))
    await wait()

    expect(screen.getByText(/passwords do not match/i)).toBeInTheDocument()
    expect(apiClient.auth.register).not.toHaveBeenCalled()
  })

  it("submits valid input and redirects on success", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.auth.register).mockResolvedValue({
      id: 1,
      name: "Jane Doe",
      email: "jane@digiconnect.dev",
      email_verified: false,
      current_organization_id: null,
      created_at: new Date().toISOString(),
    })

    const user = userEvent.setup()
    renderWithProviders(<RegisterForm />)

    await user.type(screen.getByLabelText("Full name"), "Jane Doe")
    await user.type(screen.getByLabelText("Email"), "jane@digiconnect.dev")
    await user.type(screen.getByLabelText("Password"), "password123")
    await user.type(screen.getByLabelText("Confirm password"), "password123")
    await user.click(screen.getByRole("button", { name: "Create account" }))
    await wait()

    expect(vi.mocked(apiClient.auth.register).mock.calls[0][0]).toEqual({
      name: "Jane Doe",
      email: "jane@digiconnect.dev",
      password: "password123",
      password_confirmation: "password123",
    })
    expect(push).toHaveBeenCalledWith("/dashboard")
  })
})
