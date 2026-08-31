import type { ReactElement } from "react"
import { QueryClient, QueryClientProvider } from "@tanstack/react-query"
import { render } from "@testing-library/react"

/**
 * Components that use TanStack Query hooks (useMutation/useQuery) need a
 * QueryClientProvider ancestor -- this is the one place that sets one up,
 * with retries off so a failed test request doesn't retry and slow tests
 * down.
 */
export function renderWithProviders(ui: ReactElement) {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  })

  return render(
    <QueryClientProvider client={queryClient}>{ui}</QueryClientProvider>
  )
}
