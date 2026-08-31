"use client"

import * as React from "react"
import { useRouter } from "next/navigation"
import { FileText, Loader2, Sparkles } from "lucide-react"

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
import { CreateContentBriefDialog } from "@/components/websites/create-content-brief-dialog"
import { useContentBriefs, useCreateContentDocument } from "@/hooks/use-content"
import type { ContentBriefStatus } from "@/lib/api-client"

function statusVariant(status: ContentBriefStatus): "default" | "secondary" | "destructive" | "outline" {
  if (status === "ready") return "default"
  if (status === "failed") return "destructive"
  return "secondary"
}

export function WebsiteContentBriefsTable({ websiteId }: { websiteId: string }) {
  const { data, isLoading } = useContentBriefs(websiteId)
  const createDocument = useCreateContentDocument(websiteId)
  const router = useRouter()

  const briefs = data?.briefs ?? []

  function generateDraft(contentBriefId: string) {
    createDocument.mutate(contentBriefId, {
      onSuccess: (document) => {
        router.push(`/dashboard/websites/${websiteId}/content/${document.id}`)
      },
    })
  }

  return (
    <Card>
      <CardHeader className="flex-row items-center justify-between">
        <CardTitle>Content briefs</CardTitle>
        <CreateContentBriefDialog
          websiteId={websiteId}
          trigger={
            <Button size="sm">
              <Sparkles /> Generate brief
            </Button>
          }
        />
      </CardHeader>
      <CardContent>
        {isLoading ? (
          <div className="flex justify-center py-10">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : briefs.length === 0 ? (
          <p className="py-10 text-center text-sm text-muted-foreground">
            No content briefs yet -- generate one from a target keyword to start the content pipeline (spec §15).
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Keyword</TableHead>
                <TableHead>Suggested title</TableHead>
                <TableHead>Status</TableHead>
                <TableHead className="text-right">Action</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {briefs.map((brief) => (
                <TableRow key={brief.id}>
                  <TableCell className="font-medium">{brief.primary_keyword}</TableCell>
                  <TableCell className="max-w-sm truncate text-sm text-muted-foreground">
                    {brief.status === "failed" ? brief.error : brief.suggested_title || "—"}
                  </TableCell>
                  <TableCell>
                    <Badge variant={statusVariant(brief.status)} className="capitalize">
                      {brief.status === "generating" && <Loader2 className="animate-spin" />}
                      {brief.status}
                    </Badge>
                  </TableCell>
                  <TableCell className="text-right">
                    {brief.status === "ready" && (
                      <Button
                        size="sm"
                        variant="outline"
                        disabled={createDocument.isPending}
                        onClick={() => generateDraft(brief.id)}
                      >
                        <FileText /> Generate draft
                      </Button>
                    )}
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
