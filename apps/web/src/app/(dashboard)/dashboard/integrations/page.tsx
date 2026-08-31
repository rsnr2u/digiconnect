"use client"

import { Globe, Loader2 } from "lucide-react"

import { EmptyState } from "@/components/layout/empty-state"
import { CmsConnectionCard } from "@/components/websites/cms-connection-card"
import { useWebsites } from "@/hooks/use-websites"

export default function IntegrationsPage() {
  const { data: websites, isLoading } = useWebsites()

  return (
    <div className="flex flex-1 flex-col gap-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">Integrations</h1>
        <p className="text-sm text-muted-foreground">
          Connect each website&apos;s WordPress site to push content directly from its Content tab (spec §25).
          Google Search Console, Analytics, and Business Profile (spec §24) aren&apos;t built yet.
        </p>
      </div>

      {isLoading ? (
        <div className="flex justify-center py-16">
          <Loader2 className="size-5 animate-spin text-muted-foreground" />
        </div>
      ) : !websites || websites.length === 0 ? (
        <EmptyState
          icon={Globe}
          title="No websites yet"
          description="Add a website first -- a CMS connection belongs to a specific website's own WordPress site."
        />
      ) : (
        <div className="grid gap-4 md:grid-cols-2">
          {websites.map((website) => (
            <CmsConnectionCard key={website.id} website={website} />
          ))}
        </div>
      )}
    </div>
  )
}
