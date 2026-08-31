/**
 * Typed API client for the DIGICONNECT Laravel backend.
 *
 * A thin, typed `fetch` wrapper that understands the API's standard
 * response envelope (see docs/api.md and apps/api's ApiResponse helper),
 * plus Sanctum's SPA cookie-auth handshake (see docs/development.md).
 */

export const API_BASE_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1"

// Sanctum's CSRF-cookie route lives outside the /api/v1 prefix.
const API_ROOT_URL = API_BASE_URL.replace(/\/api\/v\d+\/?$/, "")

export interface ApiSuccess<T> {
  success: true
  data: T
  meta: Record<string, unknown>
}

export interface ApiError {
  success: false
  error: {
    code: string
    message: string
    details?: Record<string, unknown>
  }
}

export type ApiResponse<T> = ApiSuccess<T> | ApiError

export class ApiRequestError extends Error {
  constructor(
    message: string,
    public readonly code: string,
    public readonly status: number,
    public readonly details?: Record<string, unknown>
  ) {
    super(message)
    this.name = "ApiRequestError"
  }

  /** The first validation message for a field, if this is a 422. */
  fieldError(field: string): string | undefined {
    const messages = this.details?.[field]
    return Array.isArray(messages) ? String(messages[0]) : undefined
  }
}

function getCookie(name: string): string | null {
  if (typeof document === "undefined") return null

  const match = document.cookie.match(
    new RegExp(`(?:^|; )${name.replace(/[.$?*|{}()[\]\\/+^]/g, "\\$&")}=([^;]*)`)
  )
  return match ? decodeURIComponent(match[1]) : null
}

let csrfCookiePromise: Promise<void> | null = null

/**
 * Sanctum's stateful SPA auth needs an XSRF-TOKEN cookie before any
 * mutating request. Fetched once and cached for the page's lifetime --
 * only re-fetched if the cookie is ever missing (e.g. it expired).
 */
function ensureCsrfCookie(): Promise<void> {
  if (getCookie("XSRF-TOKEN")) return Promise.resolve()

  csrfCookiePromise ??= fetch(`${API_ROOT_URL}/sanctum/csrf-cookie`, {
    credentials: "include",
  })
    .then(() => undefined)
    .finally(() => {
      csrfCookiePromise = null
    })

  return csrfCookiePromise
}

export interface ApiFetchOptions extends Omit<RequestInit, "body"> {
  body?: unknown
}

const SAFE_METHODS = new Set(["GET", "HEAD", "OPTIONS"])

/**
 * Calls the API and returns the full `{ data, meta }` success envelope.
 * Throws ApiRequestError on both transport failures and
 * `{ success: false }` responses so callers can handle one error type.
 */
async function apiRequest<T>(path: string, options: ApiFetchOptions = {}): Promise<ApiSuccess<T>> {
  const { body, headers, method = "GET", ...rest } = options

  if (!SAFE_METHODS.has(method.toUpperCase())) {
    await ensureCsrfCookie()
  }

  const response = await fetch(`${API_BASE_URL}${path}`, {
    ...rest,
    method,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      "X-XSRF-TOKEN": getCookie("XSRF-TOKEN") ?? "",
      ...headers,
    },
    credentials: "include",
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })

  if (response.status === 204) {
    return { success: true, data: undefined as T, meta: {} }
  }

  let payload: ApiResponse<T>
  try {
    payload = await response.json()
  } catch {
    throw new ApiRequestError(
      "The server returned an unreadable response.",
      "INVALID_RESPONSE",
      response.status
    )
  }

  if (!payload.success) {
    throw new ApiRequestError(
      payload.error.message,
      payload.error.code,
      response.status,
      payload.error.details
    )
  }

  return payload
}

/** The common case: just the unwrapped `data`. */
export async function apiFetch<T>(path: string, options: ApiFetchOptions = {}): Promise<T> {
  return (await apiRequest<T>(path, options)).data
}

/** For paginated endpoints, where the caller also needs `meta` (page/total). */
export async function apiFetchWithMeta<T>(
  path: string,
  options: ApiFetchOptions = {}
): Promise<{ data: T; meta: Record<string, unknown> }> {
  const { data, meta } = await apiRequest<T>(path, options)
  return { data, meta }
}

export interface HealthStatus {
  status: "ok"
  service: string
  version: string
  timestamp: string
}

export interface User {
  id: number
  name: string
  email: string
  email_verified: boolean
  current_organization_id: string | null
  created_at: string
}

export type OrganizationRole = "owner" | "admin" | "manager" | "member" | "viewer"

export interface Organization {
  id: string
  name: string
  slug: string
  my_role: OrganizationRole | null
  created_at: string
  updated_at: string
}

export interface OrganizationMember {
  id: number
  name: string
  email: string
  role: OrganizationRole
  joined_at: string
}

export interface OrganizationInvitation {
  id: string
  email: string
  role: OrganizationRole
  invited_by?: { id: number; name: string }
  expires_at: string
  created_at: string
}

export interface CurrentUserPayload {
  user: User
  organizations: Organization[]
}

export type WebsiteStatus =
  | "created"
  | "verification_pending"
  | "verified"
  | "crawling"
  | "analyzing"
  | "ready"

export type VerificationMethod = "meta_tag" | "dns_txt" | "html_file"
export type VerificationStatus = "pending" | "verified" | "failed"
export type WebsiteBusinessType =
  | "ecommerce"
  | "saas"
  | "local_business"
  | "b2b_services"
  | "b2c_services"
  | "marketplace"
  | "publisher"
  | "other"
export type WebsiteCms =
  | "wordpress"
  | "shopify"
  | "webflow"
  | "wix"
  | "custom"
  | "other"
  | "none"

export interface GoogleBusinessProfile {
  name?: string
  place_id?: string
  url?: string
}

export type CrawlStatus = "queued" | "running" | "completed" | "failed"

export interface CrawlRun {
  id: string
  website_id: string
  status: CrawlStatus
  max_pages: number
  max_depth: number
  crawl_delay_ms: number
  pages_crawled: number | null
  pages_discovered: number | null
  robots_txt_found: boolean | null
  robots_txt_disallow_count: number | null
  robots_blocked_count: number | null
  sitemap_urls: string[]
  stopped_reason: string | null
  started_at: string | null
  finished_at: string | null
  error: string | null
  created_at: string
  updated_at: string
}

export interface CrawlOptions {
  max_pages?: number
  max_depth?: number
  crawl_delay_ms?: number
}

export interface CrawledPageLink {
  href: string
  text: string
  is_internal: boolean
  nofollow: boolean
}

export interface CrawledPageImage {
  src: string
  alt: string | null
}

export interface CrawledPage {
  id: string
  crawl_run_id: string
  website_id: string
  url: string
  normalized_url: string
  depth: number
  status_code: number | null
  redirect_chain: string[]
  response_time_ms: number | null
  content_type: string | null
  title: string | null
  meta_description: string | null
  meta_robots: string | null
  x_robots_tag: string | null
  canonical_url: string | null
  headings: Record<string, string[]>
  word_count: number
  images: CrawledPageImage[]
  links: CrawledPageLink[]
  structured_data: Record<string, unknown>[]
  open_graph: Record<string, string>
  hreflang: { lang: string; href: string }[]
  is_indexable: boolean
  error: string | null
  created_at: string
  updated_at: string
}

export interface PaginatedMeta {
  current_page: number
  last_page: number
  total: number
  per_page: number
}

export type FindingCategory =
  | "technical"
  | "metadata"
  | "content"
  | "headings"
  | "links"
  | "images"
  | "schema"
  | "aeo"
  | "local_seo"
export type FindingSeverity = "critical" | "high" | "medium" | "low"

export interface Subscore {
  key: string
  label: string
  value: number | null
  available: boolean
}

export interface SeoScore {
  id: string
  website_id: string
  crawl_run_id: string
  score_version: string
  growth_score: number | null
  subscores: Subscore[]
  created_at: string
  updated_at: string
}

export interface SeoFinding {
  id: string
  website_id: string
  crawl_run_id: string
  crawled_page_id: string | null
  category: FindingCategory
  severity: FindingSeverity
  page_url: string | null
  issue: string
  recommendation: string
  score_impact: number
  created_at: string
}

export type OpportunityType =
  | "missing_page"
  | "weak_page"
  | "keyword_gap"
  | "topic_gap"
  | "content_gap"
  | "internal_link_opportunity"
  | "schema_opportunity"
  | "local_seo_opportunity"
  | "competitor_gap"
  | "ai_visibility_gap"
export type OpportunityPriority = "critical" | "high" | "medium" | "low"
export type OpportunityImpact = "high" | "medium" | "low"
export type OpportunityDifficulty = "easy" | "medium" | "hard"
export type OpportunityEffort = "low" | "medium" | "high"
export type OpportunityStatus = "open" | "in_progress" | "resolved" | "dismissed"

export interface Opportunity {
  id: string
  website_id: string
  crawl_run_id: string
  crawled_page_id: string | null
  competitor_id: string | null
  type: OpportunityType
  title: string
  description: string
  evidence: string[]
  priority: OpportunityPriority
  impact: OpportunityImpact
  difficulty: OpportunityDifficulty
  estimated_effort: OpportunityEffort
  recommended_action: string
  status: OpportunityStatus
  page_url: string | null
  created_at: string
  updated_at: string
}

export type ContentBriefStatus = "generating" | "ready" | "failed"

export interface HeadingPlan {
  level: string
  text: string
}

export interface ContentBrief {
  id: string
  website_id: string
  content_project_id: string | null
  primary_keyword: string
  secondary_keywords: string[]
  additional_instructions: string | null
  search_intent: string | null
  target_audience: string | null
  suggested_title: string | null
  meta_title: string | null
  meta_description: string | null
  h1: string | null
  heading_structure: HeadingPlan[] | null
  questions_to_answer: string[] | null
  entities: string[] | null
  internal_links: string[] | null
  external_references: string[] | null
  cta: string | null
  schema_recommendation: string | null
  status: ContentBriefStatus
  error: string | null
  created_at: string
  updated_at: string
}

export interface ContentBriefInput {
  primary_keyword: string
  secondary_keywords?: string[]
  additional_instructions?: string
  content_project_id?: string
}

export type ContentDocumentStatus = "generating" | "failed" | "draft" | "in_review" | "approved" | "published" | "archived"

export interface ContentKeywordUsage {
  primary_keyword_count: number
  primary_keyword_in_title: boolean
  primary_keyword_in_h1: boolean
  word_count: number
}

export interface ContentDocument {
  id: string
  website_id: string
  content_project_id: string | null
  content_brief_id: string | null
  title: string | null
  slug: string | null
  meta_title: string | null
  meta_description: string | null
  body: string | null
  featured_image_url: string | null
  status: ContentDocumentStatus
  allowed_status_transitions: ContentDocumentStatus[]
  error: string | null
  seo_score: number | null
  keyword_usage: ContentKeywordUsage | null
  heading_analysis: Record<string, number> | null
  model: string | null
  prompt_version: string | null
  reviewed_by: number | null
  reviewed_at: string | null
  approved_by: number | null
  approved_at: string | null
  published_at: string | null
  created_at: string
  updated_at: string
}

export interface ContentDocumentUpdateInput {
  title?: string
  slug?: string
  meta_title?: string | null
  meta_description?: string | null
  body?: string
  featured_image_url?: string | null
}

export type InternalLinkStatus = "open" | "accepted" | "dismissed"

export interface InternalLinkOpportunity {
  id: string
  website_id: string
  crawl_run_id: string
  source_url: string
  target_url: string
  anchor_text: string
  relevance_score: number
  reason: string
  status: InternalLinkStatus
  created_at: string
  updated_at: string
}

// spec §30 "Task / Action System" (Phase 13).
export type TaskType =
  | "analyze_page"
  | "generate_content"
  | "optimize_metadata"
  | "add_internal_link"
  | "create_schema"
  | "create_content_brief"
  | "publish_content"
  | "monitor_keyword"
  | "run_geo_test"
export type TaskStatus = "recommended" | "queued" | "in_progress" | "awaiting_approval" | "completed" | "dismissed" | "failed"

export interface Task {
  id: string
  website_id: string
  opportunity_id: string | null
  type: TaskType
  title: string
  description: string | null
  status: TaskStatus
  allowed_status_transitions: TaskStatus[]
  assigned_to: number | null
  completed_at: string | null
  created_at: string
  updated_at: string
}

export interface AiUsage {
  period: string
  credits_used: number
  credits_limit: number | null
}

export type KeywordGroup = "primary" | "secondary" | "branded" | "local" | "commercial" | "informational" | "transactional"
export type KeywordStatus = "active" | "paused" | "archived"

export interface Keyword {
  id: string
  website_id: string
  keyword: string
  group: KeywordGroup
  search_intent: string | null
  country: string | null
  language: string | null
  location: string | null
  target_url: string | null
  volume: number | null
  difficulty: number | null
  data_source: string | null
  notes: string | null
  status: KeywordStatus
  current_rank: number | null
  previous_rank: number | null
  last_checked_at: string | null
  created_at: string
  updated_at: string
}

export interface KeywordInput {
  keyword: string
  group: KeywordGroup
  search_intent?: string
  country?: string
  language?: string
  location?: string
  target_url?: string
  volume?: number
  difficulty?: number
  data_source?: string
  notes?: string
}

export interface KeywordRanking {
  id: string
  keyword_id: string
  source: string
  rank: number | null
  url_ranking: string | null
  serp_features: string[]
  checked_at: string
  created_at: string
}

export interface KeywordRankingInput {
  source: string
  rank?: number
  url_ranking?: string
  serp_features?: string[]
  checked_at?: string
}

export type CompetitorStatus = "active" | "archived"

export interface Competitor {
  id: string
  website_id: string
  name: string
  domain: string
  url: string
  notes: string | null
  status: CompetitorStatus
  pages_crawled: number | null
  last_crawled_at: string | null
  created_at: string
  updated_at: string
}

export interface CompetitorInput {
  name: string
  url: string
  notes?: string
}

export interface CompetitorPage {
  id: string
  competitor_id: string
  url: string
  title: string | null
  meta_description: string | null
  word_count: number
  created_at: string
}

export interface WebsiteVerification {
  id: string
  website_id: string
  method: VerificationMethod
  status: VerificationStatus
  attempts: number
  last_checked_at: string | null
  verified_at: string | null
  last_error: string | null
  instructions: Record<string, string> | null
  created_at: string
  updated_at: string
}

export interface Website {
  id: string
  organization_id: string
  name: string
  domain: string
  url: string
  business_name: string | null
  industry: string | null
  business_description: string | null
  business_type: WebsiteBusinessType | null
  cms: WebsiteCms | null
  target_countries: string[]
  target_cities: string[]
  target_languages: string[]
  target_audience: string | null
  main_services: string[]
  competitors: string[]
  address: string | null
  phone: string | null
  opening_hours: Record<string, string>
  service_areas: string[]
  google_business_profile: GoogleBusinessProfile | null
  status: WebsiteStatus
  verification?: WebsiteVerification | null
  created_at: string
  updated_at: string
}

export interface WebsiteInput {
  name: string
  url: string
  business_name?: string
  industry?: string
  business_description?: string
  business_type?: WebsiteBusinessType
  cms?: WebsiteCms
  target_countries?: string[]
  target_cities?: string[]
  target_languages?: string[]
  target_audience?: string
  main_services?: string[]
  competitors?: string[]
  address?: string
  phone?: string
  opening_hours?: Record<string, string>
  service_areas?: string[]
  google_business_profile?: GoogleBusinessProfile
}

// spec §21 GEO module (Phase 9).
export type GeoRunStatus = "succeeded" | "failed" | "unavailable"
export type GeoVisibilityResult = "mentioned" | "cited" | "not_mentioned"

export interface GeoCompetitorMention {
  competitor_id: string | null
  name: string
  excerpt: string | null
}

export interface GeoCitation {
  domain: string
  url: string | null
}

export interface GeoRun {
  id: string
  geo_query_id: string
  website_id: string
  provider: string
  model: string
  status: GeoRunStatus
  answer: string | null
  business_mentioned: boolean | null
  visibility_result: GeoVisibilityResult | null
  confidence: number | null
  error: string | null
  competitor_mentions?: GeoCompetitorMention[]
  citations?: GeoCitation[]
  created_at: string
}

export interface GeoQuery {
  id: string
  website_id: string
  query: string
  topic: string | null
  is_active: boolean
  latest_run: GeoRun | null
  created_at: string
  updated_at: string
}

export interface GeoQueryInput {
  query: string
  topic?: string
}

export interface GeoMetrics {
  metrics_version: string
  queries_total: number
  queries_run: number
  ai_visibility_score: number | null
  mention_rate: number | null
  citation_rate: number | null
  competitor_share: Record<string, number>
  topic_visibility: Record<string, number>
}

// spec §25 CMS integrations (Phase 10). WordPress-only for now (see
// App\Enums\CmsProvider's docblock) -- Shopify/Webflow are spec's own
// "Future:" list.
export type CmsProvider = "wordpress"
export type CmsConnectionStatus = "pending" | "connected" | "error"

export interface CmsConnection {
  id: string
  website_id: string
  provider: CmsProvider
  site_url: string
  username: string
  status: CmsConnectionStatus
  last_tested_at: string | null
  last_error: string | null
  created_at: string
  updated_at: string
}

export interface CmsConnectionInput {
  provider: CmsProvider
  site_url: string
  username: string
  application_password: string
}

export type CmsPublicationAction = "push" | "publish"
export type CmsPublicationStatus = "pending" | "succeeded" | "failed"

export interface CmsPublication {
  id: string
  content_document_id: string
  cms_connection_id: string
  action: CmsPublicationAction
  status: CmsPublicationStatus
  remote_post_id: string | null
  remote_url: string | null
  featured_image_uploaded: boolean
  error: string | null
  created_at: string
  updated_at: string
}

// spec §26 "Reporting" (Phase 11) -- read-only aggregations over data
// every earlier phase already computed. See docs/reporting.md.
export interface OverviewOpportunity {
  id: string
  type: OpportunityType
  title: string
  priority: OpportunityPriority
  impact: OpportunityImpact
}

export interface RecentAction {
  type: "content_published" | "opportunity_resolved" | "internal_link_accepted" | "cms_published"
  label: string
  occurred_at: string
}

export interface OverviewReport {
  growth_score: number | null
  score_version: string | null
  subscores: Subscore[]
  opportunities_by_priority: Record<OpportunityPriority, number>
  top_opportunities: OverviewOpportunity[]
  keyword_visibility: {
    keywords_tracked: number
    keywords_with_ranking: number
    average_rank: number | null
  }
  organic_traffic: {
    available: false
    reason: string
    organic_clicks: null
    impressions: null
    average_position: null
  }
  geo_metrics: GeoMetrics
  recent_actions: RecentAction[]
}

export interface SeoReportFindingCounts {
  total: number
  critical: number
  high: number
  medium: number
  low: number
}

export interface SeoReport {
  crawl_run_id: string | null
  findings_by_category: Record<FindingCategory, SeoReportFindingCounts>
  internal_links: { total: number; open: number; accepted: number; dismissed: number }
  keyword_findings: {
    keywords_tracked: number
    keywords_without_ranking: number
    keyword_gap_opportunities: number
  }
  competitor_gaps: {
    total: number
    open: number
    in_progress: number
    resolved: number
    dismissed: number
    competitors_analyzed: number
  }
}

export interface AiVisibilityMention {
  query: string
  occurred_at: string
  mentioned: boolean
  visibility_result: GeoVisibilityResult
}

export interface AiVisibilityCitation {
  domain: string
  url: string | null
  query: string
  occurred_at: string
}

export interface AiVisibilityQueryPerformance {
  id: string
  query: string
  topic: string | null
  runs_count: number
  mention_rate: number | null
  latest_visibility_result: GeoVisibilityResult | null
}

export interface AiVisibilityReport {
  metrics: GeoMetrics
  mentions: { total_runs: number; total_mentioned: number; recent: AiVisibilityMention[] }
  citations: { total: number; by_domain: Record<string, number>; recent: AiVisibilityCitation[] }
  visibility_trend: AiVisibilityMention[]
  query_performance: AiVisibilityQueryPerformance[]
}

// spec §39 "Billing Architecture" (Phase 12).
export interface PlanFeature {
  key: string
  name: string
  is_enabled: boolean
  limit_value: number | null
}

export interface Plan {
  id: string
  slug: "starter" | "growth" | "agency"
  name: string
  description: string | null
  price_cents: number | null
  billing_interval: string | null
  sort_order: number
  features: PlanFeature[]
}

export type SubscriptionStatus = "active" | "incomplete" | "past_due" | "canceled"

export interface Subscription {
  id: string
  status: SubscriptionStatus
  provider: "stripe" | null
  current_period_start: string | null
  current_period_end: string | null
  cancel_at_period_end: boolean
  canceled_at: string | null
  plan: Plan
  created_at: string
}

export interface UsageMetric {
  used: number
  limit: number | null
}

export interface SubscriptionOverview {
  subscription: Subscription
  usage: {
    websites: UsageMetric
    team_members: UsageMetric
    ai_credits: UsageMetric
  }
}

export const apiClient = {
  health: () => apiFetch<HealthStatus>("/health"),

  plans: {
    list: () => apiFetch<Plan[]>("/plans"),
  },

  auth: {
    register: (data: { name: string; email: string; password: string; password_confirmation: string }) =>
      apiFetch<User>("/auth/register", { method: "POST", body: data }),

    login: (data: { email: string; password: string; remember?: boolean }) =>
      apiFetch<User>("/auth/login", { method: "POST", body: data }),

    logout: () => apiFetch<{ message: string }>("/auth/logout", { method: "POST" }),

    me: () => apiFetch<CurrentUserPayload>("/auth/user"),

    forgotPassword: (email: string) =>
      apiFetch<{ message: string }>("/auth/forgot-password", { method: "POST", body: { email } }),

    resetPassword: (data: { token: string; email: string; password: string; password_confirmation: string }) =>
      apiFetch<{ message: string }>("/auth/reset-password", { method: "POST", body: data }),

    resendVerification: () =>
      apiFetch<{ message: string }>("/auth/email/verification-notification", { method: "POST" }),

    updateProfile: (data: { name: string; email: string }) =>
      apiFetch<User>("/auth/profile", { method: "PUT", body: data }),

    updatePassword: (data: { current_password: string; password: string; password_confirmation: string }) =>
      apiFetch<{ message: string }>("/auth/password", { method: "PUT", body: data }),

    logoutOtherSessions: (password: string) =>
      apiFetch<{ message: string }>("/auth/logout-other-sessions", { method: "POST", body: { password } }),
  },

  organizations: {
    list: () => apiFetch<Organization[]>("/organizations"),

    create: (name: string) =>
      apiFetch<Organization>("/organizations", { method: "POST", body: { name } }),

    show: (id: string) => apiFetch<Organization>(`/organizations/${id}`),

    update: (id: string, name: string) =>
      apiFetch<Organization>(`/organizations/${id}`, { method: "PUT", body: { name } }),

    remove: (id: string) =>
      apiFetch<{ message: string }>(`/organizations/${id}`, { method: "DELETE" }),

    switch: (id: string) =>
      apiFetch<Organization>(`/organizations/${id}/switch`, { method: "POST" }),

    leave: (id: string) =>
      apiFetch<{ message: string }>(`/organizations/${id}/leave`, { method: "POST" }),

    members: {
      list: (organizationId: string) =>
        apiFetch<OrganizationMember[]>(`/organizations/${organizationId}/members`),

      updateRole: (organizationId: string, userId: number, role: OrganizationRole) =>
        apiFetch<OrganizationMember>(`/organizations/${organizationId}/members/${userId}`, {
          method: "PUT",
          body: { role },
        }),

      remove: (organizationId: string, userId: number) =>
        apiFetch<{ message: string }>(`/organizations/${organizationId}/members/${userId}`, {
          method: "DELETE",
        }),
    },

    invitations: {
      list: (organizationId: string) =>
        apiFetch<OrganizationInvitation[]>(`/organizations/${organizationId}/invitations`),

      create: (organizationId: string, data: { email: string; role: OrganizationRole }) =>
        apiFetch<OrganizationInvitation>(`/organizations/${organizationId}/invitations`, {
          method: "POST",
          body: data,
        }),

      revoke: (organizationId: string, invitationId: string) =>
        apiFetch<{ message: string }>(`/organizations/${organizationId}/invitations/${invitationId}`, {
          method: "DELETE",
        }),
    },

    aiUsage: {
      show: (organizationId: string) => apiFetch<AiUsage>(`/organizations/${organizationId}/ai-usage`),
    },

    subscription: {
      show: (organizationId: string) => apiFetch<SubscriptionOverview>(`/organizations/${organizationId}/subscription`),

      checkout: (organizationId: string, planSlug: string) =>
        apiFetch<{ checkout_url: string }>(`/organizations/${organizationId}/subscription/checkout`, {
          method: "POST",
          body: { plan_slug: planSlug },
        }),

      cancel: (organizationId: string) =>
        apiFetch<Subscription>(`/organizations/${organizationId}/subscription/cancel`, { method: "POST" }),
    },
  },

  invitations: {
    accept: (token: string) =>
      apiFetch<Organization>(`/invitations/${token}/accept`, { method: "POST" }),
  },

  websites: {
    list: () => apiFetch<Website[]>("/websites"),

    create: (data: WebsiteInput) =>
      apiFetch<Website>("/websites", { method: "POST", body: data }),

    show: (id: string) => apiFetch<Website>(`/websites/${id}`),

    update: (id: string, data: WebsiteInput) =>
      apiFetch<Website>(`/websites/${id}`, { method: "PUT", body: data }),

    remove: (id: string) =>
      apiFetch<{ message: string }>(`/websites/${id}`, { method: "DELETE" }),

    verification: {
      show: (websiteId: string) =>
        apiFetch<WebsiteVerification>(`/websites/${websiteId}/verification`),

      start: (websiteId: string, method: VerificationMethod) =>
        apiFetch<WebsiteVerification>(`/websites/${websiteId}/verification`, {
          method: "POST",
          body: { method },
        }),

      check: (websiteId: string) =>
        apiFetch<WebsiteVerification>(`/websites/${websiteId}/verification/check`, {
          method: "POST",
        }),
    },

    crawl: {
      show: (websiteId: string) => apiFetch<CrawlRun>(`/websites/${websiteId}/crawl`),

      start: (websiteId: string, options?: CrawlOptions) =>
        apiFetch<CrawlRun>(`/websites/${websiteId}/crawl`, {
          method: "POST",
          body: options ?? {},
        }),
    },

    pages: {
      list: (websiteId: string, params?: { indexable_only?: boolean; search?: string; page?: number }) => {
        const query = new URLSearchParams()
        if (params?.indexable_only) query.set("indexable_only", "1")
        if (params?.search) query.set("search", params.search)
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<CrawledPage[]>(`/websites/${websiteId}/pages${qs ? `?${qs}` : ""}`)
      },

      show: (websiteId: string, pageId: string) =>
        apiFetch<CrawledPage>(`/websites/${websiteId}/pages/${pageId}`),
    },

    analysis: {
      show: (websiteId: string) => apiFetch<SeoScore>(`/websites/${websiteId}/analysis`),

      start: (websiteId: string) =>
        apiFetch<{ message: string }>(`/websites/${websiteId}/analyze`, { method: "POST" }),
    },

    findings: {
      list: (websiteId: string, params?: { category?: FindingCategory; severity?: FindingSeverity; search?: string; page?: number }) => {
        const query = new URLSearchParams()
        if (params?.category) query.set("category", params.category)
        if (params?.severity) query.set("severity", params.severity)
        if (params?.search) query.set("search", params.search)
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<SeoFinding[]>(`/websites/${websiteId}/findings${qs ? `?${qs}` : ""}`)
      },
    },

    opportunities: {
      list: (websiteId: string, params?: { type?: OpportunityType; status?: OpportunityStatus; search?: string; page?: number }) => {
        const query = new URLSearchParams()
        if (params?.type) query.set("type", params.type)
        if (params?.status) query.set("status", params.status)
        if (params?.search) query.set("search", params.search)
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<Opportunity[]>(`/websites/${websiteId}/opportunities${qs ? `?${qs}` : ""}`)
      },

      updateStatus: (websiteId: string, opportunityId: string, status: OpportunityStatus) =>
        apiFetch<Opportunity>(`/websites/${websiteId}/opportunities/${opportunityId}`, {
          method: "PATCH",
          body: { status },
        }),

      convertToTask: (websiteId: string, opportunityId: string) =>
        apiFetch<Task>(`/websites/${websiteId}/opportunities/${opportunityId}/convert-to-task`, { method: "POST" }),
    },

    tasks: {
      list: (websiteId: string, params?: { status?: TaskStatus; page?: number }) => {
        const query = new URLSearchParams()
        if (params?.status) query.set("status", params.status)
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<Task[]>(`/websites/${websiteId}/tasks${qs ? `?${qs}` : ""}`)
      },

      updateStatus: (websiteId: string, taskId: string, status: TaskStatus) =>
        apiFetch<Task>(`/websites/${websiteId}/tasks/${taskId}/status`, { method: "PATCH", body: { status } }),
    },

    contentBriefs: {
      list: (websiteId: string, params?: { status?: ContentBriefStatus; page?: number }) => {
        const query = new URLSearchParams()
        if (params?.status) query.set("status", params.status)
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<ContentBrief[]>(`/websites/${websiteId}/content-briefs${qs ? `?${qs}` : ""}`)
      },

      create: (websiteId: string, data: ContentBriefInput) =>
        apiFetch<ContentBrief>(`/websites/${websiteId}/content-briefs`, { method: "POST", body: data }),

      show: (websiteId: string, contentBriefId: string) =>
        apiFetch<ContentBrief>(`/websites/${websiteId}/content-briefs/${contentBriefId}`),
    },

    contentDocuments: {
      list: (websiteId: string, params?: { status?: ContentDocumentStatus; search?: string; page?: number }) => {
        const query = new URLSearchParams()
        if (params?.status) query.set("status", params.status)
        if (params?.search) query.set("search", params.search)
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<ContentDocument[]>(`/websites/${websiteId}/content-documents${qs ? `?${qs}` : ""}`)
      },

      create: (websiteId: string, contentBriefId: string) =>
        apiFetch<ContentDocument>(`/websites/${websiteId}/content-documents`, {
          method: "POST",
          body: { content_brief_id: contentBriefId },
        }),

      show: (websiteId: string, contentDocumentId: string) =>
        apiFetch<ContentDocument>(`/websites/${websiteId}/content-documents/${contentDocumentId}`),

      update: (websiteId: string, contentDocumentId: string, data: ContentDocumentUpdateInput) =>
        apiFetch<ContentDocument>(`/websites/${websiteId}/content-documents/${contentDocumentId}`, {
          method: "PUT",
          body: data,
        }),

      updateStatus: (websiteId: string, contentDocumentId: string, status: ContentDocumentStatus) =>
        apiFetch<ContentDocument>(`/websites/${websiteId}/content-documents/${contentDocumentId}/status`, {
          method: "PATCH",
          body: { status },
        }),

      cmsPublications: {
        list: (websiteId: string, contentDocumentId: string) =>
          apiFetch<CmsPublication[]>(`/websites/${websiteId}/content-documents/${contentDocumentId}/cms-publications`),

        create: (websiteId: string, contentDocumentId: string, data: { cms_connection_id: string; action: CmsPublicationAction }) =>
          apiFetch<CmsPublication>(`/websites/${websiteId}/content-documents/${contentDocumentId}/cms-publications`, {
            method: "POST",
            body: data,
          }),
      },
    },

    internalLinks: {
      list: (websiteId: string, params?: { status?: InternalLinkStatus; page?: number }) => {
        const query = new URLSearchParams()
        if (params?.status) query.set("status", params.status)
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<InternalLinkOpportunity[]>(`/websites/${websiteId}/internal-links${qs ? `?${qs}` : ""}`)
      },

      updateStatus: (websiteId: string, internalLinkId: string, status: InternalLinkStatus) =>
        apiFetch<InternalLinkOpportunity>(`/websites/${websiteId}/internal-links/${internalLinkId}`, {
          method: "PATCH",
          body: { status },
        }),
    },

    keywords: {
      list: (websiteId: string, params?: { group?: KeywordGroup; status?: KeywordStatus; search?: string; page?: number }) => {
        const query = new URLSearchParams()
        if (params?.group) query.set("group", params.group)
        if (params?.status) query.set("status", params.status)
        if (params?.search) query.set("search", params.search)
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<Keyword[]>(`/websites/${websiteId}/keywords${qs ? `?${qs}` : ""}`)
      },

      create: (websiteId: string, data: KeywordInput) =>
        apiFetch<Keyword>(`/websites/${websiteId}/keywords`, { method: "POST", body: data }),

      update: (websiteId: string, keywordId: string, data: Partial<KeywordInput> & { status?: KeywordStatus }) =>
        apiFetch<Keyword>(`/websites/${websiteId}/keywords/${keywordId}`, { method: "PUT", body: data }),

      remove: (websiteId: string, keywordId: string) =>
        apiFetch<{ message: string }>(`/websites/${websiteId}/keywords/${keywordId}`, { method: "DELETE" }),

      logRanking: (websiteId: string, keywordId: string, data: KeywordRankingInput) =>
        apiFetch<Keyword>(`/websites/${websiteId}/keywords/${keywordId}/rankings`, { method: "POST", body: data }),

      rankings: (websiteId: string, keywordId: string, params?: { page?: number }) => {
        const query = new URLSearchParams()
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<KeywordRanking[]>(`/websites/${websiteId}/keywords/${keywordId}/rankings${qs ? `?${qs}` : ""}`)
      },
    },

    competitors: {
      list: (websiteId: string) => apiFetch<Competitor[]>(`/websites/${websiteId}/competitors`),

      create: (websiteId: string, data: CompetitorInput) =>
        apiFetch<Competitor>(`/websites/${websiteId}/competitors`, { method: "POST", body: data }),

      remove: (websiteId: string, competitorId: string) =>
        apiFetch<{ message: string }>(`/websites/${websiteId}/competitors/${competitorId}`, { method: "DELETE" }),

      analyze: (websiteId: string, competitorId: string) =>
        apiFetch<Competitor>(`/websites/${websiteId}/competitors/${competitorId}/analyze`, { method: "POST" }),

      pages: (websiteId: string, competitorId: string, params?: { page?: number }) => {
        const query = new URLSearchParams()
        if (params?.page) query.set("page", String(params.page))
        const qs = query.toString()

        return apiFetchWithMeta<CompetitorPage[]>(`/websites/${websiteId}/competitors/${competitorId}/pages${qs ? `?${qs}` : ""}`)
      },
    },

    geo: {
      metrics: (websiteId: string) => apiFetch<GeoMetrics>(`/websites/${websiteId}/geo`),

      queries: {
        list: (websiteId: string) => apiFetch<GeoQuery[]>(`/websites/${websiteId}/geo/queries`),

        create: (websiteId: string, data: GeoQueryInput) =>
          apiFetch<GeoQuery>(`/websites/${websiteId}/geo/queries`, { method: "POST", body: data }),

        remove: (websiteId: string, geoQueryId: string) =>
          apiFetch<{ message: string }>(`/websites/${websiteId}/geo/queries/${geoQueryId}`, { method: "DELETE" }),

        runs: (websiteId: string, geoQueryId: string, params?: { page?: number }) => {
          const query = new URLSearchParams()
          if (params?.page) query.set("page", String(params.page))
          const qs = query.toString()

          return apiFetchWithMeta<GeoRun[]>(`/websites/${websiteId}/geo/queries/${geoQueryId}/runs${qs ? `?${qs}` : ""}`)
        },
      },

      run: (websiteId: string) =>
        apiFetch<{ queries_queued: number }>(`/websites/${websiteId}/geo/run`, { method: "POST" }),
    },

    cmsConnections: {
      list: (websiteId: string) => apiFetch<CmsConnection[]>(`/websites/${websiteId}/cms-connections`),

      create: (websiteId: string, data: CmsConnectionInput) =>
        apiFetch<CmsConnection>(`/websites/${websiteId}/cms-connections`, { method: "POST", body: data }),

      update: (websiteId: string, cmsConnectionId: string, data: Omit<CmsConnectionInput, "provider">) =>
        apiFetch<CmsConnection>(`/websites/${websiteId}/cms-connections/${cmsConnectionId}`, { method: "PUT", body: data }),

      test: (websiteId: string, cmsConnectionId: string) =>
        apiFetch<CmsConnection>(`/websites/${websiteId}/cms-connections/${cmsConnectionId}/test`, { method: "POST" }),

      remove: (websiteId: string, cmsConnectionId: string) =>
        apiFetch<{ message: string }>(`/websites/${websiteId}/cms-connections/${cmsConnectionId}`, { method: "DELETE" }),
    },

    reports: {
      overview: (websiteId: string) => apiFetch<OverviewReport>(`/websites/${websiteId}/reports/overview`),
      seo: (websiteId: string) => apiFetch<SeoReport>(`/websites/${websiteId}/reports/seo`),
      aiVisibility: (websiteId: string) => apiFetch<AiVisibilityReport>(`/websites/${websiteId}/reports/ai-visibility`),
    },
  },
}
