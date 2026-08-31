"use client"

import * as React from "react"
import Link from "@tiptap/extension-link"
import { EditorContent, useEditor } from "@tiptap/react"
import StarterKit from "@tiptap/starter-kit"
import { Bold, Heading2, Heading3, Italic, Link as LinkIcon, List, ListOrdered, Redo, Undo } from "lucide-react"

import { Button } from "@/components/ui/button"
import { Separator } from "@/components/ui/separator"
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip"

/**
 * The content editor's rich text surface (spec §17). A self-hosted,
 * npm-bundled editor (Tiptap) -- no runtime fetch to a third-party
 * editor service, consistent with CLAUDE.md "no delivered product
 * fetches anything from a third party at runtime".
 */
export function RichTextEditor({
  content,
  onChange,
  editable = true,
}: {
  content: string
  onChange: (html: string) => void
  editable?: boolean
}) {
  const editor = useEditor({
    extensions: [StarterKit, Link.configure({ openOnClick: false })],
    content,
    editable,
    immediatelyRender: false,
    editorProps: {
      attributes: { class: "tiptap-content min-h-64 focus-visible:outline-none" },
    },
    onUpdate: ({ editor }) => onChange(editor.getHTML()),
  })

  // Keep the editor in sync when a different document's content loads
  // (e.g. navigating between drafts) without fighting the user's own
  // in-progress edits on every keystroke.
  const lastSyncedContent = React.useRef(content)
  React.useEffect(() => {
    if (!editor || content === lastSyncedContent.current) return
    editor.commands.setContent(content)
    lastSyncedContent.current = content
  }, [content, editor])

  if (!editor) {
    return <div className="min-h-64 rounded-md border bg-muted/30" />
  }

  return (
    <div className="rounded-md border">
      {editable && (
        <div className="flex flex-wrap items-center gap-1 border-b p-1.5">
          <ToolbarButton
            label="Bold"
            active={editor.isActive("bold")}
            onClick={() => editor.chain().focus().toggleBold().run()}
          >
            <Bold />
          </ToolbarButton>
          <ToolbarButton
            label="Italic"
            active={editor.isActive("italic")}
            onClick={() => editor.chain().focus().toggleItalic().run()}
          >
            <Italic />
          </ToolbarButton>
          <Separator orientation="vertical" className="mx-1 h-5" />
          <ToolbarButton
            label="Heading 2"
            active={editor.isActive("heading", { level: 2 })}
            onClick={() => editor.chain().focus().toggleHeading({ level: 2 }).run()}
          >
            <Heading2 />
          </ToolbarButton>
          <ToolbarButton
            label="Heading 3"
            active={editor.isActive("heading", { level: 3 })}
            onClick={() => editor.chain().focus().toggleHeading({ level: 3 }).run()}
          >
            <Heading3 />
          </ToolbarButton>
          <Separator orientation="vertical" className="mx-1 h-5" />
          <ToolbarButton
            label="Bullet list"
            active={editor.isActive("bulletList")}
            onClick={() => editor.chain().focus().toggleBulletList().run()}
          >
            <List />
          </ToolbarButton>
          <ToolbarButton
            label="Numbered list"
            active={editor.isActive("orderedList")}
            onClick={() => editor.chain().focus().toggleOrderedList().run()}
          >
            <ListOrdered />
          </ToolbarButton>
          <ToolbarButton
            label="Link"
            active={editor.isActive("link")}
            onClick={() => {
              const url = window.prompt("Link URL")
              if (url) editor.chain().focus().setLink({ href: url }).run()
              else if (url === "") editor.chain().focus().unsetLink().run()
            }}
          >
            <LinkIcon />
          </ToolbarButton>
          <Separator orientation="vertical" className="mx-1 h-5" />
          <ToolbarButton label="Undo" onClick={() => editor.chain().focus().undo().run()}>
            <Undo />
          </ToolbarButton>
          <ToolbarButton label="Redo" onClick={() => editor.chain().focus().redo().run()}>
            <Redo />
          </ToolbarButton>
        </div>
      )}
      <EditorContent editor={editor} className="px-4 py-3" />
    </div>
  )
}

function ToolbarButton({
  label,
  active,
  onClick,
  children,
}: {
  label: string
  active?: boolean
  onClick: () => void
  children: React.ReactNode
}) {
  return (
    <Tooltip>
      <TooltipTrigger
        render={
          <Button
            type="button"
            variant={active ? "secondary" : "ghost"}
            size="icon-sm"
            onClick={onClick}
            aria-label={label}
          />
        }
      >
        {children}
      </TooltipTrigger>
      <TooltipContent>{label}</TooltipContent>
    </Tooltip>
  )
}
