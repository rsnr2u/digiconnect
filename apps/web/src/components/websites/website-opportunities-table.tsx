"use client"

import * as React from "react"
import { CheckCircle2, ChevronLeft, ChevronRight, ListTodo, Loader2, Search } from "lucide-react"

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
import { useConvertOpportunityToTask } from "@/hooks/use-tasks"
import { useOpportunities, useUpdateOpportunityStatus } from "@/hooks/use-websites"
import type { OpportunityPriority, OpportunityStatus, OpportunityType } from "@/lib/api-client"

const TYPES: { value: OpportunityType; label: string }[] = [
  { value: "weak_page", label: "Weak Page" },
  { value: "internal_link_opportunity", label: "Internal Link" },
  { value: "schema_opportunity", label: "Schema" },
  { value: "local_seo_opportunity", label: "Local SEO" },
  { value: "missing_page", label: "Missing Page" },
  { value: "keyword_gap", label: "Keyword Gap" },
  { value: "topic_gap", label: "Topic Gap" },
  { value: "content_gap", label: "Content Gap" },
  { value: "competitor_gap", label: "Competitor Gap" },
  { value: "ai_visibility_gap", label: "AI Visibility Gap" },
]

const STATUSES: { value: OpportunityStatus; label: string }[] = [
  { value: "open", label: "Open" },
  { value: "in_progress", label: "In Progress" },
  { value: "resolved", label: "Resolved" },
  { value: "dismissed", label: "Dismissed" },
]

function priorityVariant(priority: OpportunityPriority): "destructive" | "secondary" | "outline" {
  if (priority === "critical" || priority === "high") return "destructive"
  if (priority === "medium") return "secondary"
  return "outline"
}

export function WebsiteOpportunitiesTable({ websiteId }: { websiteId: string }) {
  const [search, setSearch] = React.useState("")
  const [type, setType] = React.useState<OpportunityType | undefined>(undefined)
  const [status, setStatus] = React.useState<OpportunityStatus | undefined>(undefined)
  const [page, setPage] = React.useState(1)

  const { data, isLoading } = useOpportunities(websiteId, {
    search: search || undefined,
    type,
    status,
    page,
  })
  const updateStatus = useUpdateOpportunityStatus(websiteId)
  const convertToTask = useConvertOpportunityToTask(websiteId)
  const [convertedIds, setConvertedIds] = React.useState<Set<string>>(new Set())

  const opportunities = data?.opportunities ?? []
  const meta = data?.meta

  return (
    <Card>
      <CardHeader>
        <CardTitle>Opportunities</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex flex-wrap items-center gap-2">
          <div className="relative max-w-xs flex-1">
            <Search className="pointer-events-none absolute top-1.5 left-2 size-3.5 text-muted-foreground" />
            <Input
              placeholder="Search opportunities…"
              className="pl-7"
              value={search}
              onChange={(e) => {
                setPage(1)
                setSearch(e.target.value)
              }}
            />
          </div>
          <Select
            value={type ?? "all"}
            onValueChange={(value) => {
              setPage(1)
              setType(value === "all" ? undefined : (value as OpportunityType))
            }}
          >
            <SelectTrigger size="sm" className="w-40">
              <SelectValue placeholder="Type" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All types</SelectItem>
              {TYPES.map((t) => (
                <SelectItem key={t.value} value={t.value}>
                  {t.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Select
            value={status ?? "all"}
            onValueChange={(value) => {
              setPage(1)
              setStatus(value === "all" ? undefined : (value as OpportunityStatus))
            }}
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
          {meta && (
            <span className="ml-auto text-xs text-muted-foreground">
              {meta.total} opportunit{meta.total === 1 ? "y" : "ies"}
            </span>
          )}
        </div>

        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : opportunities.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            {search || type || status
              ? "No opportunities match this filter."
              : "No opportunities yet -- run an analysis to discover growth opportunities for this website."}
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Priority</TableHead>
                <TableHead>Opportunity</TableHead>
                <TableHead>Impact / Effort</TableHead>
                <TableHead>Status</TableHead>
                <TableHead>Task</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {opportunities.map((opportunity) => (
                <TableRow key={opportunity.id}>
                  <TableCell>
                    <Badge variant={priorityVariant(opportunity.priority)} className="capitalize">
                      {opportunity.priority}
                    </Badge>
                  </TableCell>
                  <TableCell className="max-w-md">
                    <div className="font-medium">{opportunity.title}</div>
                    <div className="text-xs text-muted-foreground">{opportunity.description}</div>
                    <div className="mt-1 text-xs text-muted-foreground">
                      → {opportunity.recommended_action}
                    </div>
                  </TableCell>
                  <TableCell className="text-xs text-muted-foreground capitalize">
                    {opportunity.impact} impact · {opportunity.estimated_effort} effort
                  </TableCell>
                  <TableCell>
                    <Select
                      value={opportunity.status}
                      onValueChange={(value) =>
                        updateStatus.mutate({ opportunityId: opportunity.id, status: value as OpportunityStatus })
                      }
                    >
                      <SelectTrigger size="sm" className="w-32 capitalize">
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
                  <TableCell>
                    {convertedIds.has(opportunity.id) ? (
                      <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                        <CheckCircle2 className="size-3.5 text-primary" /> Task created
                      </span>
                    ) : (
                      <Button
                        size="sm"
                        variant="outline"
                        disabled={convertToTask.isPending}
                        onClick={() =>
                          convertToTask.mutate(opportunity.id, {
                            onSuccess: () => setConvertedIds((prev) => new Set(prev).add(opportunity.id)),
                          })
                        }
                      >
                        {convertToTask.isPending ? <Loader2 className="animate-spin" /> : <ListTodo />}
                        Convert to task
                      </Button>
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
