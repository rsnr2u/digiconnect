/**
 * Validates a `?redirect=` query param as an internal-only path. A bare
 * "//host" is interpreted by the browser as protocol-relative, so
 * anything not starting with exactly one "/" falls back to `fallback`
 * rather than becoming an open redirect.
 */
export function safeRedirect(value: string | null, fallback = "/dashboard"): string {
  if (value && value.startsWith("/") && !value.startsWith("//")) {
    return value
  }
  return fallback
}
