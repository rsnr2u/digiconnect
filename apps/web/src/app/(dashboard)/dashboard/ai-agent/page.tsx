import { Bot } from "lucide-react"

import { EmptyState } from "@/components/layout/empty-state"

export const metadata = { title: "AI Growth Agent | DIGICONNECT" }

export default function AiAgentPage() {
  return (
    <div className="flex flex-1 flex-col gap-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">
          AI Growth Agent
        </h1>
        <p className="text-sm text-muted-foreground">
          Ask what to do next and get evidence-backed, actionable
          recommendations grounded in your website&apos;s real data.
        </p>
      </div>
      <EmptyState
        icon={Bot}
        title="The AI Growth Agent needs a website and findings first"
        description="This conversational interface is built in Phase 6/7, once the opportunity engine and AI recommendation engine have real data to reason over."
        phase={7}
      />
    </div>
  )
}
