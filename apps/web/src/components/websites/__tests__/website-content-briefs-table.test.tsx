import { screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it, vi } from "vitest"

import { WebsiteContentBriefsTable } from "@/components/websites/website-content-briefs-table"
import { renderWithProviders } from "@/test/render"
import { wait } from "@/test/utils"
import type { ContentBrief, ContentDocument } from "@/lib/api-client"

const push = vi.fn()

vi.mock("next/navigation", () => ({
  useRouter: () => ({ push }),
}))

vi.mock("@/lib/api-client", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/lib/api-client")>()
  return {
    ...actual,
    apiClient: {
      ...actual.apiClient,
      websites: {
        ...actual.apiClient.websites,
        contentBriefs: {
          ...actual.apiClient.websites.contentBriefs,
          list: vi.fn(),
          create: vi.fn(),
        },
        contentDocuments: {
          ...actual.apiClient.websites.contentDocuments,
          create: vi.fn(),
        },
      },
    },
  }
})

const READY_BRIEF: ContentBrief = {
  id: "brief1",
  website_id: "w1",
  content_project_id: null,
  primary_keyword: "web design hyderabad",
  secondary_keywords: [],
  additional_instructions: null,
  search_intent: "commercial",
  target_audience: "small businesses",
  suggested_title: "Web Design in Hyderabad",
  meta_title: "Web Design Hyderabad",
  meta_description: "desc",
  h1: "Web Design in Hyderabad",
  heading_structure: [],
  questions_to_answer: [],
  entities: [],
  internal_links: [],
  external_references: [],
  cta: "Get a quote",
  schema_recommendation: "LocalBusiness",
  status: "ready",
  error: null,
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

const DOCUMENT: ContentDocument = {
  id: "doc1",
  website_id: "w1",
  content_project_id: null,
  content_brief_id: "brief1",
  title: null,
  slug: null,
  meta_title: null,
  meta_description: null,
  body: null,
  featured_image_url: null,
  status: "generating",
  allowed_status_transitions: [],
  error: null,
  seo_score: null,
  keyword_usage: null,
  heading_analysis: null,
  model: null,
  prompt_version: null,
  reviewed_by: null,
  reviewed_at: null,
  approved_by: null,
  approved_at: null,
  published_at: null,
  created_at: new Date().toISOString(),
  updated_at: new Date().toISOString(),
}

describe("WebsiteContentBriefsTable", () => {
  it("shows a speaking empty state when there are no briefs yet", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.contentBriefs.list).mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 },
    })

    renderWithProviders(<WebsiteContentBriefsTable websiteId="w1" />)
    await wait()

    expect(screen.getByText(/generate one from a target keyword/i)).toBeInTheDocument()
  })

  it("renders a ready brief with its suggested title", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.contentBriefs.list).mockResolvedValue({
      data: [READY_BRIEF],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })

    renderWithProviders(<WebsiteContentBriefsTable websiteId="w1" />)
    await wait()

    expect(screen.getByText("web design hyderabad")).toBeInTheDocument()
    expect(screen.getByText("Web Design in Hyderabad")).toBeInTheDocument()
  })

  it("generates a draft from a ready brief and navigates to its editor", async () => {
    const { apiClient } = await import("@/lib/api-client")
    vi.mocked(apiClient.websites.contentBriefs.list).mockResolvedValue({
      data: [READY_BRIEF],
      meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 },
    })
    vi.mocked(apiClient.websites.contentDocuments.create).mockResolvedValue(DOCUMENT)

    const user = userEvent.setup()
    renderWithProviders(<WebsiteContentBriefsTable websiteId="w1" />)
    await wait()

    await user.click(screen.getByRole("button", { name: /generate draft/i }))
    await wait()

    expect(apiClient.websites.contentDocuments.create).toHaveBeenCalledWith("w1", "brief1")
    expect(push).toHaveBeenCalledWith("/dashboard/websites/w1/content/doc1")
  })
})
