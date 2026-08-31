import { render, screen } from "@testing-library/react"
import { describe, expect, it } from "vitest"
import { Globe } from "lucide-react"

import { EmptyState } from "@/components/layout/empty-state"

describe("EmptyState", () => {
  it("renders the title, description, and phase badge", () => {
    render(
      <EmptyState
        icon={Globe}
        title="No website connected yet"
        description="Add a website to get started."
        phase={3}
      />
    )

    expect(
      screen.getByRole("heading", { name: "No website connected yet" })
    ).toBeInTheDocument()
    expect(
      screen.getByText("Add a website to get started.")
    ).toBeInTheDocument()
    expect(screen.getByText("Planned for Phase 3")).toBeInTheDocument()
  })

  it("omits the phase badge when no phase is given", () => {
    render(
      <EmptyState
        icon={Globe}
        title="Nothing here"
        description="No description needed for this check."
      />
    )

    expect(screen.queryByText(/Planned for Phase/)).not.toBeInTheDocument()
  })
})
