"use client"

import { Loader2, PlusCircle, Search, Trash2 } from "lucide-react"

import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { CreateCompetitorDialog } from "@/components/websites/create-competitor-dialog"
import { useAnalyzeCompetitor, useCompetitors, useDeleteCompetitor } from "@/hooks/use-competitors"
import { ApiRequestError } from "@/lib/api-client"

export function WebsiteCompetitorsTable({ websiteId }: { websiteId: string }) {
  const { data: competitors, isLoading } = useCompetitors(websiteId)
  const analyzeCompetitor = useAnalyzeCompetitor(websiteId)
  const deleteCompetitor = useDeleteCompetitor(websiteId)

  const analyzeError =
    analyzeCompetitor.error instanceof ApiRequestError ? analyzeCompetitor.error.message : null

  return (
    <Card>
      <CardHeader className="flex-row items-center justify-between">
        <CardTitle>Competitors</CardTitle>
        <CreateCompetitorDialog
          websiteId={websiteId}
          trigger={
            <Button size="sm">
              <PlusCircle /> Add competitor
            </Button>
          }
        />
      </CardHeader>
      <CardContent className="space-y-3">
        {analyzeError && <p className="text-sm text-destructive">{analyzeError}</p>}

        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : !competitors || competitors.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            No competitors added yet -- add one manually to run a gap analysis (spec §20).
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Competitor</TableHead>
                <TableHead>Pages crawled</TableHead>
                <TableHead>Last analyzed</TableHead>
                <TableHead className="text-right">Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {competitors.map((competitor) => (
                <TableRow key={competitor.id}>
                  <TableCell className="font-medium">
                    {competitor.name}
                    <div className="text-xs text-muted-foreground">{competitor.domain}</div>
                  </TableCell>
                  <TableCell>
                    {competitor.pages_crawled !== null ? (
                      <Badge variant="outline">{competitor.pages_crawled}</Badge>
                    ) : (
                      "—"
                    )}
                  </TableCell>
                  <TableCell className="text-sm text-muted-foreground">
                    {competitor.last_crawled_at
                      ? new Date(competitor.last_crawled_at).toLocaleString()
                      : "Never"}
                  </TableCell>
                  <TableCell className="text-right">
                    <div className="flex justify-end gap-1">
                      <Button
                        size="sm"
                        variant="outline"
                        disabled={analyzeCompetitor.isPending}
                        onClick={() => analyzeCompetitor.mutate(competitor.id)}
                      >
                        <Search /> Analyze
                      </Button>
                      <Button
                        size="icon-sm"
                        variant="ghost"
                        aria-label="Remove competitor"
                        onClick={() => deleteCompetitor.mutate(competitor.id)}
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
        <p className="text-xs text-muted-foreground">
          Gap analysis results appear as &quot;Competitor Gap&quot; opportunities above.
        </p>
      </CardContent>
    </Card>
  )
}
