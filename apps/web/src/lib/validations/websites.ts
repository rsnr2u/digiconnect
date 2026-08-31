import { z } from "zod"
import type { UseFormReturn } from "react-hook-form"

import { ApiRequestError, type WebsiteBusinessType, type WebsiteCms, type WebsiteInput } from "@/lib/api-client"

export const BUSINESS_TYPES: { value: WebsiteBusinessType; label: string }[] = [
  { value: "ecommerce", label: "E-commerce" },
  { value: "saas", label: "SaaS" },
  { value: "local_business", label: "Local business" },
  { value: "b2b_services", label: "B2B services" },
  { value: "b2c_services", label: "B2C services" },
  { value: "marketplace", label: "Marketplace" },
  { value: "publisher", label: "Publisher / media" },
  { value: "other", label: "Other" },
]

export const CMS_OPTIONS: { value: WebsiteCms; label: string }[] = [
  { value: "wordpress", label: "WordPress" },
  { value: "shopify", label: "Shopify" },
  { value: "webflow", label: "Webflow" },
  { value: "wix", label: "Wix" },
  { value: "custom", label: "Custom-built" },
  { value: "other", label: "Other" },
  { value: "none", label: "None / static site" },
]

// Comma-separated free text for the list fields (target countries/cities/
// languages, main services, competitors) rather than a dedicated tag-input
// per field -- a real multi-select/tag UI is worth building once these
// lists actually drive something (keywords, GEO targeting) in a later
// phase; documented as a known Phase 3 limitation, not silently shipped
// as if it were the final UI.
export const websiteFormSchema = z.object({
  name: z.string().trim().min(2, "Enter a website name."),
  url: z
    .string()
    .trim()
    .min(1, "Enter a URL.")
    .url("Enter a full URL, including https://."),
  business_name: z.string().trim().optional(),
  industry: z.string().trim().optional(),
  business_description: z.string().trim().optional(),
  // A `""` sentinel (never `undefined`) alongside the real enum values --
  // the Select these drive always has *some* string value from its first
  // render (Base UI warns on switching an element between uncontrolled
  // and controlled otherwise, see website-form-fields.tsx); toWebsiteInput
  // collapses "" back to `undefined` before it ever reaches the API.
  business_type: z.union([
    z.literal(""),
    z.enum(["ecommerce", "saas", "local_business", "b2b_services", "b2c_services", "marketplace", "publisher", "other"]),
  ]),
  cms: z.union([z.literal(""), z.enum(["wordpress", "shopify", "webflow", "wix", "custom", "other", "none"])]),
  target_countries: z
    .string()
    .trim()
    .optional()
    .refine(
      (value) => !value || value.split(",").every((code) => /^[a-zA-Z]{2}$/.test(code.trim())),
      "Use comma-separated 2-letter country codes (e.g. US, GB)."
    ),
  target_cities: z.string().trim().optional(),
  target_languages: z.string().trim().optional(),
  target_audience: z.string().trim().optional(),
  main_services: z.string().trim().optional(),
  competitors: z.string().trim().optional(),
  // spec §23 Local SEO fields (Phase 9) -- never invented, so all
  // optional. opening_hours uses the same "comma-separated free text"
  // simplification as the other list fields above (e.g. "mon: 9-5, tue: 9-5").
  address: z.string().trim().optional(),
  phone: z.string().trim().optional(),
  opening_hours: z.string().trim().optional(),
  service_areas: z.string().trim().optional(),
})

export type WebsiteFormValues = z.infer<typeof websiteFormSchema>

function toList(value: string | undefined): string[] | undefined {
  if (!value) return undefined
  const items = value
    .split(",")
    .map((item) => item.trim())
    .filter(Boolean)
  return items.length > 0 ? items : undefined
}

/** "mon: 9-5, tue: 9-5" -> {mon: "9-5", tue: "9-5"} -- same "comma-separated free text" simplification as the other list fields, not a dedicated per-day UI (documented Phase 9 limitation, same reasoning as Phase 3's target_countries/etc.). */
function toOpeningHours(value: string | undefined): Record<string, string> | undefined {
  const entries = toList(value)
  if (!entries) return undefined

  const hours: Record<string, string> = {}
  for (const entry of entries) {
    const [day, ...rest] = entry.split(":")
    if (day && rest.length > 0) {
      hours[day.trim()] = rest.join(":").trim()
    }
  }
  return Object.keys(hours).length > 0 ? hours : undefined
}

function fromOpeningHours(hours: Record<string, string>): string {
  return Object.entries(hours)
    .map(([day, range]) => `${day}: ${range}`)
    .join(", ")
}

/** Empty optional strings become `undefined` so they're omitted rather than sent as junk empty values (CLAUDE.md "no fake/nonsense data"). */
export function toWebsiteInput(values: WebsiteFormValues): WebsiteInput {
  return {
    name: values.name,
    url: values.url,
    business_name: values.business_name || undefined,
    industry: values.industry || undefined,
    business_description: values.business_description || undefined,
    business_type: values.business_type || undefined,
    cms: values.cms || undefined,
    target_countries: toList(values.target_countries)?.map((code) => code.toUpperCase()),
    target_cities: toList(values.target_cities),
    target_languages: toList(values.target_languages)?.map((code) => code.toLowerCase()),
    target_audience: values.target_audience || undefined,
    main_services: toList(values.main_services),
    competitors: toList(values.competitors),
    address: values.address || undefined,
    phone: values.phone || undefined,
    opening_hours: toOpeningHours(values.opening_hours),
    service_areas: toList(values.service_areas),
  }
}

export function fromWebsiteInput(website: {
  name: string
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
  address?: string | null
  phone?: string | null
  opening_hours?: Record<string, string>
  service_areas?: string[]
}): WebsiteFormValues {
  return {
    name: website.name,
    url: website.url,
    business_name: website.business_name ?? "",
    industry: website.industry ?? "",
    business_description: website.business_description ?? "",
    business_type: website.business_type ?? "",
    cms: website.cms ?? "",
    target_countries: website.target_countries.join(", "),
    target_cities: website.target_cities.join(", "),
    target_languages: website.target_languages.join(", "),
    target_audience: website.target_audience ?? "",
    main_services: website.main_services.join(", "),
    competitors: website.competitors.join(", "),
    address: website.address ?? "",
    phone: website.phone ?? "",
    opening_hours: website.opening_hours ? fromOpeningHours(website.opening_hours) : "",
    service_areas: (website.service_areas ?? []).join(", "),
  }
}

/**
 * Maps a 422's field-keyed details back onto this form (shared by
 * CreateWebsiteDialog/EditWebsiteDialog, CLAUDE.md "one source of
 * truth") -- including array-item keys Laravel returns for the
 * `target_countries.*`/etc. rules (e.g. `target_countries.0`), which
 * this form only ever shows as one comma-separated text field. Without
 * this, a server-side rule the client schema doesn't already enforce
 * (or hasn't yet been taught to enforce) surfaces only as a generic
 * "the given data was invalid" banner instead of pointing at the field.
 */
export function applyWebsiteServerErrors(
  error: ApiRequestError,
  form: UseFormReturn<WebsiteFormValues>
): void {
  if (!error.details) return

  const fields = Object.keys(form.getValues()) as (keyof WebsiteFormValues)[]

  for (const key of Object.keys(error.details)) {
    const field = fields.find((f) => key === f || key.startsWith(`${f}.`))
    if (!field) continue

    const message = error.fieldError(key)
    if (message) form.setError(field, { message })
  }
}
