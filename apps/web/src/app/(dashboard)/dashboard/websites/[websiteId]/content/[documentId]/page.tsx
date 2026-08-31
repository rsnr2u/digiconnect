"use client"

import { useParams } from "next/navigation"

import { ContentEditorView } from "@/components/websites/content-editor/content-editor-view"

export default function ContentDocumentPage() {
  const { websiteId, documentId } = useParams<{ websiteId: string; documentId: string }>()

  return <ContentEditorView websiteId={websiteId} documentId={documentId} />
}
