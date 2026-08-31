import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { WebsiteTasksTable } from "@/components/websites/website-tasks-table"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { Task } from "@/lib/api-client"

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        tasks: { list: vi.fn(), updateStatus: vi.fn() },
      },
    },
  }
})

const TASK: Task = {
  id: "task1",
  website_id: "w1",
  opportunity_id: "opp1",
  type: "create_schema",
  title: "Add structured data site-wide",
  description: "2 of 3 crawled pages have no schema.org structured data.",
  status: "recommended",
  allowed_status_transitions: ["queued", "dismissed"],
  assigned_to: null,
  completed_at: null,
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("WebsiteTasksTable", () => {
  it("shows a speaking empty state when there are no tasks yet", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.tasks.list).mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 },
    })

    renderWithProviders(<WebsiteTasksTable websiteId="w1" />)
    await wait()

    expect(screen.getByText(/convert an opportunity into a task/i)).toBeInTheDocument()
  })

  it("renders a converted task with its type", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.tasks.list).mockResolvedValue({
      data: [TASK],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })

    renderWithProviders(<WebsiteTasksTable websiteId="w1" />)
    await wait()

    expect(screen.getByText("Add structured data site-wide")).toBeInTheDocument()
    expect(screen.getByText("Create Schema")).toBeInTheDocument()
  })

  it("moves a task through its real, server-given lifecycle -- not a fabricated one", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.tasks.list).mockResolvedValue({
      data: [TASK],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })
    vi.mocked(apiClient.websites.tasks.updateStatus).mockResolvedValue({ ...TASK, status: "queued", allowed_status_transitions: ["in_progress", "dismissed"] })

    const user = userEvent.setup()
    renderWithProviders(<WebsiteTasksTable websiteId="w1" />)
    await wait()

    const comboboxes = screen.getAllByRole("combobox")
    await user.click(comboboxes[comboboxes.length - 1]) // the row's own status select, after the status filter
    await user.click(await screen.findByRole("option", { name: "Queued" }))
    await wait()

    expect(apiClient.websites.tasks.updateStatus).toHaveBeenCalledWith("w1", "task1", "queued")
  })

  it("shows a terminal status as a plain badge, not an editable dropdown a user could re-open", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.tasks.list).mockResolvedValue({
      data: [{ ...TASK, status: "completed", allowed_status_transitions: [] }],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })

    renderWithProviders(<WebsiteTasksTable websiteId="w1" />)
    await wait()

    expect(screen.getByText("Completed")).toBeInTheDocument()
    // Only the status *filter* combobox remains -- no editable select for the row itself.
    expect(screen.getAllByRole("combobox")).toHaveLength(1)
  })
})
