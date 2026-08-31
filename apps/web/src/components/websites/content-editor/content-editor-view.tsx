"use client"

import * as React from "react"
import Link from "next/link"
import { AlertCircle, ArrowLeft, Check, Loader2, Save } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Textarea } from "@/components/ui/textarea"
import { CmsPublishPanel } from "@/components/websites/content-editor/cms-publish-panel"
import { RichTextEditor } from "@/components/websites/content-editor/rich-text-editor"
import {
  useContentDocument,
  useUpdateContentDocument,
  useUpdateContentDocumentStatus,
} from "@/hooks/use-content"
import type { ContentDocumentStatus } from "@/lib/api-client"

const STATUS_ACTION_LABEL: Record<ContentDocumentStatus, string> = {
  generating: "Generating",
  failed: "Failed",
  draft: "Move to Draft",
  in_review: "Submit for Review",
  approved: "Approve",
  published: "Publish",
  archived: "Archive",
}

export function ContentEditorView({ websiteId, documentId }: { websiteId: string; documentId: string }) {
  const { data: doc, isLoading, isError } = useContentDocument(websiteId, documentId)
  const updateDocument = useUpdateContentDocument(websiteId, documentId)
  const updateStatus = useUpdateContentDocumentStatus(websiteId)

  const [title, setTitle] = React.useState("")
  const [slug, setSlug] = React.useState("")
  const [metaTitle, setMetaTitle] = React.useState("")
  const [metaDescription, setMetaDescription] = React.useState("")
  const [body, setBody] = React.useState("")
  const [featuredImageUrl, setFeaturedImageUrl] = React.useState("")
  const [dirty, setDirty] = React.useState(false)
  const loadedDocumentId = React.useRef<string | null>(null)

  React.useEffect(() => {
    if (!doc) return
    // Don't clobber an in-progress edit with a background refetch of the
    // same doc -- only re-sync on first load or after switching to
    // a different doc entirely.
    if (loadedDocumentId.current === doc.id) return

    setTitle(doc.title ?? "")
    setSlug(doc.slug ?? "")
    setMetaTitle(doc.meta_title ?? "")
    setMetaDescription(doc.meta_description ?? "")
    setBody(doc.body ?? "")
    setFeaturedImageUrl(doc.featured_image_url ?? "")
    loadedDocumentId.current = doc.id
    setDirty(false)
  }, [doc])

  function save() {
    updateDocument.mutate(
      {
        title,
        slug,
        meta_title: metaTitle || null,
        meta_description: metaDescription || null,
        body,
        featured_image_url: featuredImageUrl || null,
      },
      { onSuccess: () => setDirty(false) }
    )
  }

  if (isLoading) {
    return (
      <div className="flex flex-1 items-center justify-center">
        <Loader2 className="size-5 animate-spin text-muted-foreground" />
      </div>
    )
  }

  if (isError || !doc) {
    return (
      <div className="flex flex-1 flex-col items-center justify-center gap-3 text-center">
        <p className="text-sm text-muted-foreground">This draft doesn&apos;t exist, or you don&apos;t have access to it.</p>
        <Button variant="outline" size="sm" render={<Link href={`/dashboard/websites/${websiteId}`} />}>
          <ArrowLeft /> Back to website
        </Button>
      </div>
    )
  }

  if (doc.status === "generating") {
    return (
      <div className="flex flex-1 flex-col items-center justify-center gap-3 text-center">
        <Loader2 className="size-6 animate-spin text-muted-foreground" />
        <p className="text-sm text-muted-foreground">
          The Content Agent is writing this draft (spec §16) -- this usually takes a few seconds.
        </p>
      </div>
    )
  }

  if (doc.status === "failed") {
    return (
      <div className="mx-auto max-w-lg py-16">
        <Alert variant="destructive">
          <AlertCircle />
          <AlertTitle>Draft generation failed</AlertTitle>
          <AlertDescription>{doc.error}</AlertDescription>
        </Alert>
        <Button
          variant="outline"
          size="sm"
          className="mt-4"
          render={<Link href={`/dashboard/websites/${websiteId}`} />}
        >
          <ArrowLeft /> Back to website
        </Button>
      </div>
    )
  }

  return (
    <div className="flex flex-1 flex-col gap-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <Link
            href={`/dashboard/websites/${websiteId}`}
            className="mb-1 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
          >
            <ArrowLeft className="size-3.5" /> Back to website
          </Link>
          <div className="flex items-center gap-2">
            <h1 className="text-xl font-semibold tracking-tight">{title || "Untitled draft"}</h1>
            <Badge variant="outline" className="capitalize">
              {doc.status.replace("_", " ")}
            </Badge>
          </div>
        </div>
        <div className="flex items-center gap-2">
          <Button size="sm" onClick={save} disabled={!dirty || updateDocument.isPending}>
            {updateDocument.isPending ? <Loader2 className="animate-spin" /> : <Save />}
            Save draft
          </Button>
          {doc.allowed_status_transitions.map((next) => (
            <Button
              key={next}
              size="sm"
              variant="outline"
              disabled={updateStatus.isPending}
              onClick={() => updateStatus.mutate({ contentDocumentId: doc.id, status: next })}
            >
              <Check /> {STATUS_ACTION_LABEL[next]}
            </Button>
          ))}
        </div>
      </div>

      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-4 lg:col-span-2">
          <Card>
            <CardContent className="space-y-4 pt-6">
              <div className="space-y-2">
                <Label htmlFor="title">Title</Label>
                <Input id="title" value={title} onChange={(e) => { setTitle(e.target.value); setDirty(true) }} />
              </div>
              <div className="space-y-2">
                <Label htmlFor="slug">Slug</Label>
                <Input id="slug" value={slug} onChange={(e) => { setSlug(e.target.value); setDirty(true) }} />
              </div>
              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-2">
                  <Label htmlFor="meta_title">Meta title</Label>
                  <Input
                    id="meta_title"
                    value={metaTitle}
                    onChange={(e) => { setMetaTitle(e.target.value); setDirty(true) }}
                  />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="meta_description">Meta description</Label>
                  <Textarea
                    id="meta_description"
                    className="min-h-9"
                    value={metaDescription}
                    onChange={(e) => { setMetaDescription(e.target.value); setDirty(true) }}
                  />
                </div>
              </div>
              <div className="space-y-2">
                <Label htmlFor="featured_image_url">Featured image URL</Label>
                <Input
                  id="featured_image_url"
                  type="url"
                  placeholder="https://…"
                  value={featuredImageUrl}
                  onChange={(e) => { setFeaturedImageUrl(e.target.value); setDirty(true) }}
                />
              </div>
            </CardContent>
          </Card>

          <RichTextEditor content={body} onChange={(html) => { setBody(html); setDirty(true) }} />
        </div>

        <div className="space-y-4">
          <CmsPublishPanel websiteId={websiteId} document={doc} />

          <Card>
            <CardHeader>
              <CardTitle>SEO check</CardTitle>
            </CardHeader>
            <CardContent className="space-y-3 text-sm">
              <ScoreRow label="SEO score" value={doc.seo_score !== null ? `${doc.seo_score}/100` : "—"} />
              {doc.keyword_usage && (
                <>
                  <ScoreRow label="Word count" value={String(doc.keyword_usage.word_count)} />
                  <ScoreRow label="Keyword mentions" value={String(doc.keyword_usage.primary_keyword_count)} />
                  <ScoreRow
                    label="Keyword in title"
                    value={doc.keyword_usage.primary_keyword_in_title ? "Yes" : "No"}
                  />
                  <ScoreRow label="Keyword in H1" value={doc.keyword_usage.primary_keyword_in_h1 ? "Yes" : "No"} />
                </>
              )}
              {doc.heading_analysis && (
                <ScoreRow
                  label="Headings"
                  value={Object.entries(doc.heading_analysis)
                    .map(([tag, count]) => `${count} ${tag.toUpperCase()}`)
                    .join(", ")}
                />
              )}
            </CardContent>
          </Card>

          {(doc.model || doc.prompt_version) && (
            <Card>
              <CardHeader>
                <CardTitle>Generation</CardTitle>
              </CardHeader>
              <CardContent className="space-y-3 text-sm">
                <ScoreRow label="Model" value={doc.model ?? "—"} />
                <ScoreRow label="Prompt version" value={doc.prompt_version ?? "—"} />
              </CardContent>
            </Card>
          )}
        </div>
      </div>
    </div>
  )
}

function ScoreRow({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-center justify-between gap-2">
      <span className="text-muted-foreground">{label}</span>
      <span className="text-right font-medium">{value}</span>
    </div>
  )
}
