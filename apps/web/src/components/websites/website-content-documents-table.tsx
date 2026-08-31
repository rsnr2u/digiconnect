"use client"

import * as React from "react"
import Link from "next/link"
import { Loader2, Search } from "lucide-react"

import { Badge } from "@/components/ui/badge"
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
import { useContentDocuments } from "@/hooks/use-content"
import type { ContentDocumentStatus } from "@/lib/api-client"

const STATUSES: { value: ContentDocumentStatus; label: string }[] = [
  { value: "draft", label: "Draft" },
  { value: "in_review", label: "In Review" },
  { value: "approved", label: "Approved" },
  { value: "published", label: "Published" },
  { value: "archived", label: "Archived" },
  { value: "generating", label: "Generating" },
  { value: "failed", label: "Failed" },
]

function statusVariant(status: ContentDocumentStatus): "default" | "secondary" | "destructive" | "outline" {
  if (status === "published") return "default"
  if (status === "failed") return "destructive"
  if (status === "approved" || status === "in_review") return "secondary"
  return "outline"
}

export function WebsiteContentDocumentsTable({ websiteId }: { websiteId: string }) {
  const [search, setSearch] = React.useState("")
  const [status, setStatus] = React.useState<ContentDocumentStatus | undefined>(undefined)
  const { data, isLoading } = useContentDocuments(websiteId, { search: search || undefined, status })

  const documents = data?.documents ?? []

  return (
    <Card>
      <CardHeader>
        <CardTitle>Content drafts</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex flex-wrap items-center gap-2">
          <div className="relative max-w-xs flex-1">
            <Search className="pointer-events-none absolute top-1.5 left-2 size-3.5 text-muted-foreground" />
            <Input
              placeholder="Search drafts…"
              className="pl-7"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
          <Select
            value={status ?? "all"}
            onValueChange={(value) => setStatus(value === "all" ? undefined : (value as ContentDocumentStatus))}
          >
            <SelectTrigger size="sm" className="w-36">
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
        </div>

        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : documents.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            {search || status
              ? "No drafts match this filter."
              : "No drafts yet -- generate one from a ready content brief above."}
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Title</TableHead>
                <TableHead>SEO score</TableHead>
                <TableHead>Status</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {documents.map((document) => (
                <TableRow key={document.id}>
                  <TableCell className="max-w-md font-medium">
                    <Link
                      href={`/dashboard/websites/${websiteId}/content/${document.id}`}
                      className="hover:underline"
                    >
                      {document.title || (document.status === "generating" ? "Generating…" : "Untitled")}
                    </Link>
                  </TableCell>
                  <TableCell className="text-sm text-muted-foreground">
                    {document.seo_score !== null ? `${document.seo_score}/100` : "—"}
                  </TableCell>
                  <TableCell>
                    <Badge variant={statusVariant(document.status)} className="capitalize">
                      {document.status === "generating" && <Loader2 className="animate-spin" />}
                      {document.status.replace("_", " ")}
                    </Badge>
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
