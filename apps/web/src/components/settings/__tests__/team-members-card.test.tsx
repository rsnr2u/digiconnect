import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { beforeEach, describe, expect, it, vi } from "vitest"

import type { OrganizationMember } from "@/lib/api-client"
import { TeamMembersCard } from "@/components/settings/team-members-card"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      auth: { ...actual.apiClient.auth, me: vi.fn() },
      organizations: {
        ...actual.apiClient.organizations,
        members: {
          ...actual.apiClient.organizations.members,
          list: vi.fn(),
          updateRole: vi.fn(),
        },
        invitations: {
          ...actual.apiClient.organizations.invitations,
          list: vi.fn(),
          create: vi.fn(),
        },
      },
    },
  }
})

describe("TeamMembersCard", () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it("points an already-a-member 422 at the invite email field, not just a generic banner", async () => {
    const { apiClient, ApiRequestError } = await import("@/lib/api-client")
    vi.mocked(apiClient.auth.me).mockResolvedValue({
      user: {
        id: 1,
        name: "Jane Doe",
        email: "jane@digiconnect.dev",
        email_verified: true,
        current_organization_id: "o1",
        created_at: new Date().toISOString(),
      },
      organizations: [],
    })
    vi.mocked(apiClient.organizations.members.list).mockResolvedValue([])
    vi.mocked(apiClient.organizations.invitations.list).mockResolvedValue([])
    vi.mocked(apiClient.organizations.invitations.create).mockRejectedValue(
      new ApiRequestError("The given data was invalid.", "VALIDATION_ERROR", 422, {
        email: ["This person is already a member of the organization."],
      })
    )

    const user = userEvent.setup()
    renderWithProviders(<TeamMembersCard organizationId="o1" myRole="owner" />)
    await wait()

    await user.type(screen.getByLabelText("Invite by email"), "existing@digiconnect.dev")
    await user.click(screen.getByRole("button", { name: /^invite$/i }))
    await wait()

    expect(screen.getByText(/already a member/i)).toBeInTheDocument()
    expect(screen.queryByText(/couldn.t send invitation/i)).not.toBeInTheDocument()
  })

  it("surfaces a rejected role change instead of failing silently with no feedback", async () => {
    const { apiClient, ApiRequestError } = await import("@/lib/api-client")
    vi.mocked(apiClient.auth.me).mockResolvedValue({
      user: {
        id: 1,
        name: "Jane Doe",
        email: "jane@digiconnect.dev",
        email_verified: true,
        current_organization_id: "o1",
        created_at: new Date().toISOString(),
      },
      organizations: [],
    })
    const member: OrganizationMember = {
      id: 2,
      name: "Alex Manager",
      email: "alex@digiconnect.dev",
      role: "manager",
      joined_at: new Date().toISOString(),
    }
    vi.mocked(apiClient.organizations.members.list).mockResolvedValue([member])
    vi.mocked(apiClient.organizations.invitations.list).mockResolvedValue([])
    vi.mocked(apiClient.organizations.members.updateRole).mockRejectedValue(
      new ApiRequestError(
        "This organization must have at least one Owner. Promote another member to Owner first.",
        "VALIDATION_ERROR",
        422,
        { role: ["This organization must have at least one Owner. Promote another member to Owner first."] }
      )
    )

    const user = userEvent.setup()
    renderWithProviders(<TeamMembersCard organizationId="o1" myRole="owner" />)
    await wait()

    const roleSelects = screen.getAllByRole("combobox")
    await user.click(roleSelects[roleSelects.length - 1])
    await user.click(await screen.findByRole("option", { name: "Viewer" }))
    await wait()

    expect(screen.getByText(/at least one owner/i)).toBeInTheDocument()
  })
})
