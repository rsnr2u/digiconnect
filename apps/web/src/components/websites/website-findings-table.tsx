"use client"

import * as React from "react"
import { ChevronLeft, ChevronRight, Loader2, Search } from "lucide-react"

import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { useSeoFindings } from "@/hooks/use-websites"
import type { FindingCategory, FindingSeverity } from "@/lib/api-client"

const CATEGORIES: { value: FindingCategory; label: string }[] = [
  { value: "technical", label: "Technical" },
  { value: "metadata", label: "Metadata" },
  { value: "content", label: "Content" },
  { value: "headings", label: "Headings" },
  { value: "links", label: "Links" },
  { value: "images", label: "Images" },
  { value: "schema", label: "Schema" },
  { value: "aeo", label: "AEO" },
  { value: "local_seo", label: "Local SEO" },
]

const SEVERITIES: { value: FindingSeverity; label: string }[] = [
  { value: "critical", label: "Critical" },
  { value: "high", label: "High" },
  { value: "medium", label: "Medium" },
  { value: "low", label: "Low" },
]

function severityVariant(severity: FindingSeverity): "destructive" | "secondary" | "outline" {
  if (severity === "critical" || severity === "high") return "destructive"
  if (severity === "medium") return "secondary"
  return "outline"
}

export function WebsiteFindingsTable({ websiteId }: { websiteId: string }) {
  const [search, setSearch] = React.useState("")
  const [category, setCategory] = React.useState<FindingCategory | undefined>(undefined)
  const [severity, setSeverity] = React.useState<FindingSeverity | undefined>(undefined)
  const [page, setPage] = React.useState(1)

  const { data, isLoading } = useSeoFindings(websiteId, {
    search: search || undefined,
    category,
    severity,
    page,
  })

  const findings = data?.findings ?? []
  const meta = data?.meta

  return (
    <Card>
      <CardHeader>
        <CardTitle>SEO Findings</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex flex-wrap items-center gap-2">
          <div className="relative max-w-xs flex-1">
            <Search className="pointer-events-none absolute top-1.5 left-2 size-3.5 text-muted-foreground" />
            <Input
              placeholder="Search findings…"
              className="pl-7"
              value={search}
              onChange={(e) => {
                setPage(1)
                setSearch(e.target.value)
              }}
            />
          </div>
          <Select
            value={category ?? "all"}
            onValueChange={(value) => {
              setPage(1)
              setCategory(value === "all" ? undefined : (value as FindingCategory))
            }}
          >
            <SelectTrigger size="sm" className="w-36">
              <SelectValue placeholder="Category" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All categories</SelectItem>
              {CATEGORIES.map((c) => (
                <SelectItem key={c.value} value={c.value}>
                  {c.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Select
            value={severity ?? "all"}
            onValueChange={(value) => {
              setPage(1)
              setSeverity(value === "all" ? undefined : (value as FindingSeverity))
            }}
          >
            <SelectTrigger size="sm" className="w-32">
              <SelectValue placeholder="Severity" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All severities</SelectItem>
              {SEVERITIES.map((s) => (
                <SelectItem key={s.value} value={s.value}>
                  {s.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          {meta && (
            <span className="ml-auto text-xs text-muted-foreground">
              {meta.total} finding{meta.total === 1 ? "" : "s"}
            </span>
          )}
        </div>

        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : findings.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            {search || category || severity
              ? "No findings match this filter."
              : "No findings -- run an analysis to check this website's SEO."}
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Severity</TableHead>
                <TableHead>Category</TableHead>
                <TableHead>Issue</TableHead>
                <TableHead>Page</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {findings.map((finding) => (
                <TableRow key={finding.id}>
                  <TableCell>
                    <Badge variant={severityVariant(finding.severity)} className="capitalize">
                      {finding.severity}
                    </Badge>
                  </TableCell>
                  <TableCell className="text-muted-foreground capitalize">{finding.category}</TableCell>
                  <TableCell className="max-w-md">
                    <div className="font-medium">{finding.issue}</div>
                    <div className="text-xs text-muted-foreground">{finding.recommendation}</div>
                  </TableCell>
                  <TableCell className="max-w-40 truncate font-mono text-xs">
                    {finding.page_url ? (
                      <a href={finding.page_url} target="_blank" rel="noreferrer" className="hover:underline">
                        {finding.page_url}
                      </a>
                    ) : (
                      <span className="text-muted-foreground italic">Site-wide</span>
                    )}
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
