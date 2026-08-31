import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { LoginForm } from "@/components/auth/login-form"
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
      auth: { ...actual.apiClient.auth, login: vi.fn() },
    },
  }
})

describe("LoginForm", () => {
  it("shows a validation error instead of submitting when the email is missing", async () => {
    const { apiClient } = await import("@/lib/api-client")
    const user = userEvent.setup()
    renderWithProviders(<LoginForm />)

    await user.type(screen.getByLabelText("Password"), "secret")
    await user.click(screen.getByRole("button", { name: "Sign in" }))
    await wait()

    expect(screen.getByText(/enter a valid email/i)).toBeInTheDocument()
    expect(apiClient.auth.login).not.toHaveBeenCalled()
  })

  it("submits valid credentials and redirects on success", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.auth.login).mockResolvedValue({
      id: 1,
      name: "Founder",
      email: "founder@digiconnect.dev",
      email_verified: true,
      current_organization_id: null,
      created_at: new Date().toISOString(),
    })

    const user = userEvent.setup()
    renderWithProviders(<LoginForm />)

    await user.type(screen.getByLabelText("Email"), "founder@digiconnect.dev")
    await user.type(screen.getByLabelText("Password"), "secret123")
    await user.click(screen.getByRole("button", { name: "Sign in" }))
    await wait()

    expect(vi.mocked(apiClient.auth.login).mock.calls[0][0]).toEqual({
      email: "founder@digiconnect.dev",
      password: "secret123",
    })
    expect(push).toHaveBeenCalledWith("/dashboard")
  })
})
