"use client"

import * as React from "react"
import { ChevronLeft, ChevronRight, Loader2, Search } from "lucide-react"

import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { useCrawledPages } from "@/hooks/use-websites"

/**
 * A first cut of spec CLAUDE.md's table baseline (search + filter +
 * server-side pagination + a speaking empty state) -- deliberately not
 * the full set (no column picker, saved views, or export yet). Worth
 * building out once these pages actually feed something downstream
 * (Phase 5's SEO engine), not speculatively now.
 */
export function WebsitePagesTable({ websiteId }: { websiteId: string }) {
  const [search, setSearch] = React.useState("")
  const [indexableOnly, setIndexableOnly] = React.useState(false)
  const [page, setPage] = React.useState(1)

  const { data, isLoading } = useCrawledPages(websiteId, {
    search: search || undefined,
    indexable_only: indexableOnly || undefined,
    page,
  })

  const pages = data?.pages ?? []
  const meta = data?.meta

  return (
    <Card>
      <CardHeader>
        <CardTitle>Pages</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex flex-wrap items-center gap-2">
          <div className="relative max-w-xs flex-1">
            <Search className="pointer-events-none absolute top-1.5 left-2 size-3.5 text-muted-foreground" />
            <Input
              placeholder="Search URL or title…"
              className="pl-7"
              value={search}
              onChange={(e) => {
                setPage(1)
                setSearch(e.target.value)
              }}
            />
          </div>
          <Button
            type="button"
            size="sm"
            variant={indexableOnly ? "default" : "outline"}
            onClick={() => {
              setPage(1)
              setIndexableOnly((v) => !v)
            }}
          >
            Indexable only
          </Button>
          {meta && (
            <span className="ml-auto text-xs text-muted-foreground">
              {meta.total} page{meta.total === 1 ? "" : "s"}
            </span>
          )}
        </div>

        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : pages.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            {search || indexableOnly
              ? "No pages match this filter."
              : "No pages yet -- run a crawl to discover this website's pages."}
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>URL</TableHead>
                <TableHead>Title</TableHead>
                <TableHead>Status</TableHead>
                <TableHead>Words</TableHead>
                <TableHead>Indexable</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {pages.map((crawledPage) => (
                <TableRow key={crawledPage.id}>
                  <TableCell className="max-w-xs truncate font-mono text-xs">
                    <a href={crawledPage.url} target="_blank" rel="noreferrer" className="hover:underline">
                      {crawledPage.url}
                    </a>
                  </TableCell>
                  <TableCell className="max-w-xs truncate">{crawledPage.title ?? "—"}</TableCell>
                  <TableCell>
                    {crawledPage.status_code ? (
                      <Badge variant={crawledPage.status_code < 400 ? "secondary" : "destructive"}>
                        {crawledPage.status_code}
                      </Badge>
                    ) : (
                      <Badge variant="destructive">Error</Badge>
                    )}
                  </TableCell>
                  <TableCell className="text-muted-foreground">{crawledPage.word_count}</TableCell>
                  <TableCell>
                    <Badge variant={crawledPage.is_indexable ? "secondary" : "outline"}>
                      {crawledPage.is_indexable ? "Yes" : "No"}
                    </Badge>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}

        {meta && meta.last_page > 1 && (
          <div className="flex items-center justify-end gap-2">
            <Button
              variant="outline"
              size="icon-sm"
              disabled={meta.current_page <= 1}
              onClick={() => setPage((p) => p - 1)}
              aria-label="Previous page"
            >
              <ChevronLeft />
            </Button>
            <span className="text-xs text-muted-foreground">
              Page {meta.current_page} of {meta.last_page}
            </span>
            <Button
              variant="outline"
              size="icon-sm"
              disabled={meta.current_page >= meta.last_page}
              onClick={() => setPage((p) => p + 1)}
              aria-label="Next page"
            >
              <ChevronRight />
            </Button>
          </div>
        )}
      </CardContent>
    </Card>
  )
}
