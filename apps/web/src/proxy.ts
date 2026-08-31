import { NextResponse } from "next/server"
import type { NextRequest } from "next/server"

const SESSION_COOKIE =
  process.env.NEXT_PUBLIC_SESSION_COOKIE_NAME ?? "digiconnect-session"

const AUTH_PAGES = ["/login", "/register"]

/**
 * UX-only redirecting based on "does a session cookie exist" -- it cannot
 * validate the cookie (httpOnly, encrypted) so this is a fast, convenient
 * redirect, never the real access control (CLAUDE.md "Display is not a
 * gate"). Every /dashboard/* page still gets a 401 from the API itself if
 * the cookie turns out to be stale, and the dashboard layout below reacts
 * to that the same way.
 */
export function proxy(request: NextRequest) {
  const hasSessionCookie = request.cookies.has(SESSION_COOKIE)
  const { pathname } = request.nextUrl

  if (pathname.startsWith("/dashboard") && !hasSessionCookie) {
    const url = new URL("/login", request.url)
    url.searchParams.set("redirect", pathname)
    return NextResponse.redirect(url)
  }

  if (AUTH_PAGES.includes(pathname) && hasSessionCookie) {
    return NextResponse.redirect(new URL("/dashboard", request.url))
  }

  return NextResponse.next()
}

export const config = {
  matcher: ["/dashboard/:path*", "/login", "/register"],
}
