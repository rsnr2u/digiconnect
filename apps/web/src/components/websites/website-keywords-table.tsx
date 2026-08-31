"use client"

import * as React from "react"
import { ArrowDown, ArrowUp, Loader2, Minus, PlusCircle, Search, Trash2 } from "lucide-react"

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
import { CreateKeywordDialog } from "@/components/websites/create-keyword-dialog"
import { LogKeywordRankingDialog } from "@/components/websites/log-keyword-ranking-dialog"
import { useDeleteKeyword, useKeywords } from "@/hooks/use-keywords"
import type { KeywordGroup } from "@/lib/api-client"

const GROUPS: { value: KeywordGroup; label: string }[] = [
  { value: "primary", label: "Primary" },
  { value: "secondary", label: "Secondary" },
  { value: "branded", label: "Branded" },
  { value: "local", label: "Local" },
  { value: "commercial", label: "Commercial" },
  { value: "informational", label: "Informational" },
  { value: "transactional", label: "Transactional" },
]

function RankTrend({ current, previous }: { current: number | null; previous: number | null }) {
  if (current === null) return <span className="text-muted-foreground">Not tracked</span>
  if (previous === null) return <span>{current}</span>

  if (current < previous) {
    return (
      <span className="inline-flex items-center gap-1 text-green-600 dark:text-green-500">
        {current} <ArrowUp className="size-3" /> {previous - current}
      </span>
    )
  }
  if (current > previous) {
    return (
      <span className="inline-flex items-center gap-1 text-red-600 dark:text-red-500">
        {current} <ArrowDown className="size-3" /> {current - previous}
      </span>
    )
  }
  return (
    <span className="inline-flex items-center gap-1 text-muted-foreground">
      {current} <Minus className="size-3" />
    </span>
  )
}

export function WebsiteKeywordsTable({ websiteId }: { websiteId: string }) {
  const [search, setSearch] = React.useState("")
  const [group, setGroup] = React.useState<KeywordGroup | undefined>(undefined)
  const { data, isLoading } = useKeywords(websiteId, { search: search || undefined, group })
  const deleteKeyword = useDeleteKeyword(websiteId)

  const keywords = data?.keywords ?? []

  return (
    <Card>
      <CardHeader className="flex-row items-center justify-between">
        <CardTitle>Keywords</CardTitle>
        <CreateKeywordDialog
          websiteId={websiteId}
          trigger={
            <Button size="sm">
              <PlusCircle /> Add keyword
            </Button>
          }
        />
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex flex-wrap items-center gap-2">
          <div className="relative max-w-xs flex-1">
            <Search className="pointer-events-none absolute top-1.5 left-2 size-3.5 text-muted-foreground" />
            <Input
              placeholder="Search keywords…"
              className="pl-7"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
          <Select value={group ?? "all"} onValueChange={(v) => setGroup(v === "all" ? undefined : (v as KeywordGroup))}>
            <SelectTrigger size="sm" className="w-36">
              <SelectValue placeholder="Group" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All groups</SelectItem>
              {GROUPS.map((g) => (
                <SelectItem key={g.value} value={g.value}>
                  {g.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>

        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : keywords.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            {search || group ? "No keywords match this filter." : "No keywords tracked yet -- add one to start tracking."}
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Keyword</TableHead>
                <TableHead>Group</TableHead>
                <TableHead>Volume / Difficulty</TableHead>
                <TableHead>Rank</TableHead>
                <TableHead className="text-right">Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {keywords.map((keyword) => (
                <TableRow key={keyword.id}>
                  <TableCell className="font-medium">
                    {keyword.keyword}
                    {keyword.location && <div className="text-xs text-muted-foreground">{keyword.location}</div>}
                  </TableCell>
                  <TableCell>
                    <Badge variant="outline" className="capitalize">
                      {keyword.group}
                    </Badge>
                  </TableCell>
                  <TableCell className="text-sm text-muted-foreground">
                    {keyword.volume !== null || keyword.difficulty !== null ? (
                      <>
                        {keyword.volume ?? "—"} / {keyword.difficulty ?? "—"}
                        {keyword.data_source && <div className="text-xs italic">via {keyword.data_source}</div>}
                      </>
                    ) : (
                      "Not available"
                    )}
                  </TableCell>
                  <TableCell>
                    <RankTrend current={keyword.current_rank} previous={keyword.previous_rank} />
                  </TableCell>
                  <TableCell className="text-right">
                    <div className="flex justify-end gap-1">
                      <LogKeywordRankingDialog
                        websiteId={websiteId}
                        keywordId={keyword.id}
                        keywordLabel={keyword.keyword}
                        trigger={
                          <Button size="sm" variant="outline">
                            Log ranking
                          </Button>
                        }
                      />
                      <Button
                        size="icon-sm"
                        variant="ghost"
                        aria-label="Remove keyword"
                        onClick={() => deleteKeyword.mutate(keyword.id)}
                      >
                        <Trash2 />
                      </Button>
                    </div>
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
