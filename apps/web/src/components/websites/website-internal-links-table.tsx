"use client"

import * as React from "react"
import { Loader2 } from "lucide-react"

import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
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
import { useInternalLinks, useUpdateInternalLinkStatus } from "@/hooks/use-content"
import type { InternalLinkStatus } from "@/lib/api-client"

const STATUSES: { value: InternalLinkStatus; label: string }[] = [
  { value: "open", label: "Open" },
  { value: "accepted", label: "Accepted" },
  { value: "dismissed", label: "Dismissed" },
]

export function WebsiteInternalLinksTable({ websiteId }: { websiteId: string }) {
  const [status, setStatus] = React.useState<InternalLinkStatus | undefined>(undefined)
  const { data, isLoading } = useInternalLinks(websiteId, { status })
  const updateStatus = useUpdateInternalLinkStatus(websiteId)

  const links = data?.links ?? []

  return (
    <Card>
      <CardHeader className="flex-row items-center justify-between">
        <CardTitle>Internal link suggestions</CardTitle>
        <Select
          value={status ?? "all"}
          onValueChange={(value) => setStatus(value === "all" ? undefined : (value as InternalLinkStatus))}
        >
          <SelectTrigger size="sm" className="w-32">
            <SelectValue placeholder="Status" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All statuses</SelectItem>
            {STATUSES.map((s) => (
              <SelectItem key={s.value} value={s.value}>
                {s.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </CardHeader>
      <CardContent>
        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : links.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            {status
              ? "No suggestions match this filter."
              : "No internal link suggestions yet -- run a crawl to discover topically related pages (spec §18)."}
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Source → Target</TableHead>
                <TableHead>Suggested anchor</TableHead>
                <TableHead>Relevance</TableHead>
                <TableHead>Status</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {links.map((link) => (
                <TableRow key={link.id}>
                  <TableCell className="max-w-md text-xs">
                    <div className="truncate text-muted-foreground">{link.source_url}</div>
                    <div className="truncate font-medium">→ {link.target_url}</div>
                    <div className="mt-1 text-muted-foreground">{link.reason}</div>
                  </TableCell>
                  <TableCell className="max-w-xs text-sm">{link.anchor_text}</TableCell>
                  <TableCell className="text-sm text-muted-foreground">
                    {Math.round(link.relevance_score * 100)}%
                  </TableCell>
                  <TableCell>
                    <Select
                      value={link.status}
                      onValueChange={(value) =>
                        updateStatus.mutate({ internalLinkId: link.id, status: value as InternalLinkStatus })
                      }
                    >
                      <SelectTrigger size="sm" className="w-28 capitalize">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {STATUSES.map((s) => (
                          <SelectItem key={s.value} value={s.value} className="capitalize">
                            {s.label}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
      </CardContent>
    </Card>
  )
}
