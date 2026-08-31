"use client"

import * as React from "react"
import { ChevronLeft, ChevronRight, Loader2 } from "lucide-react"

import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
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
import { useTasks, useUpdateTaskStatus } from "@/hooks/use-tasks"
import type { TaskStatus, TaskType } from "@/lib/api-client"

const TYPE_LABELS: Record<TaskType, string> = {
  analyze_page: "Analyze Page",
  generate_content: "Generate Content",
  optimize_metadata: "Optimize Metadata",
  add_internal_link: "Add Internal Link",
  create_schema: "Create Schema",
  create_content_brief: "Create Content Brief",
  publish_content: "Publish Content",
  monitor_keyword: "Monitor Keyword",
  run_geo_test: "Run GEO Test",
}

const STATUS_LABELS: Record<TaskStatus, string> = {
  recommended: "Recommended",
  queued: "Queued",
  in_progress: "In Progress",
  awaiting_approval: "Awaiting Approval",
  completed: "Completed",
  dismissed: "Dismissed",
  failed: "Failed",
}

function statusVariant(status: TaskStatus): "default" | "secondary" | "destructive" | "outline" {
  if (status === "completed") return "default"
  if (status === "failed" || status === "dismissed") return "destructive"
  if (status === "awaiting_approval") return "secondary"
  return "outline"
}

/** spec §30/§50 -- tasks created by converting an opportunity (see WebsiteOpportunitiesTable), tracked through a real server-enforced status lifecycle. */
export function WebsiteTasksTable({ websiteId }: { websiteId: string }) {
  const [status, setStatus] = React.useState<TaskStatus | undefined>(undefined)
  const [page, setPage] = React.useState(1)
  const { data, isLoading } = useTasks(websiteId, { status, page })
  const updateStatus = useUpdateTaskStatus(websiteId)

  const tasks = data?.tasks ?? []
  const meta = data?.meta

  return (
    <Card>
      <CardHeader>
        <CardTitle>Tasks</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex flex-wrap items-center gap-2">
          <Select
            value={status ?? "all"}
            onValueChange={(value) => {
              setPage(1)
              setStatus(value === "all" ? undefined : (value as TaskStatus))
            }}
          >
            <SelectTrigger size="sm" className="w-44">
              <SelectValue placeholder="Status" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All statuses</SelectItem>
              {(Object.keys(STATUS_LABELS) as TaskStatus[]).map((s) => (
                <SelectItem key={s} value={s}>
                  {STATUS_LABELS[s]}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          {meta && (
            <span className="ml-auto text-xs text-muted-foreground">
              {meta.total} task{meta.total === 1 ? "" : "s"}
            </span>
          )}
        </div>

        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : tasks.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            No tasks yet -- convert an opportunity into a task from the Opportunities table above.
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Task</TableHead>
                <TableHead>Type</TableHead>
                <TableHead>Status</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {tasks.map((task) => (
                <TableRow key={task.id}>
                  <TableCell className="max-w-md">
                    <div className="font-medium">{task.title}</div>
                    {task.description && <div className="text-xs text-muted-foreground">{task.description}</div>}
                  </TableCell>
                  <TableCell className="text-xs text-muted-foreground">{TYPE_LABELS[task.type]}</TableCell>
                  <TableCell>
                    {task.allowed_status_transitions.length === 0 ? (
                      <Badge variant={statusVariant(task.status)}>{STATUS_LABELS[task.status]}</Badge>
                    ) : (
                      <Select
                        value={task.status}
                        onValueChange={(value) => updateStatus.mutate({ taskId: task.id, status: value as TaskStatus })}
                      >
                        <SelectTrigger size="sm" className="w-40">
                          <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value={task.status}>{STATUS_LABELS[task.status]}</SelectItem>
                          {task.allowed_status_transitions.map((next) => (
                            <SelectItem key={next} value={next}>
                              {STATUS_LABELS[next]}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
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
