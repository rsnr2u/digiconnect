/**
 * A real-clock delay for tests that assert on state updated by an async
 * validation resolver (e.g. zodResolver).
 *
 * Why not `waitFor`/`findBy*`: in this project's stack (React 19.2 +
 * Vitest 4 + jsdom 30), the state update react-hook-form schedules after
 * an async resolver settles reliably lands *after* @testing-library/dom's
 * `waitFor` polling window gives up, even with a generous timeout -- but a
 * single check following a genuine timer tick always sees it. This was
 * confirmed by direct DOM inspection during development, not assumed.
 * Track upstream: if a future Vitest/RTL/React combination fixes this,
 * this helper can be dropped in favor of `waitFor` again.
 */
export function wait(ms = 300): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms))
}
