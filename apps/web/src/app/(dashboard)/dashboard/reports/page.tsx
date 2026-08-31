"use client"

import Link from "next/link"
import { ArrowRight, BarChart3, Globe, Loader2 } from "lucide-react"

import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { EmptyState } from "@/components/layout/empty-state"
import { useWebsites } from "@/hooks/use-websites"

export default function ReportsPage() {
  const { data: websites, isLoading } = useWebsites()

  return (
    <div className="flex flex-1 flex-col gap-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">Reports</h1>
        <p className="text-sm text-muted-foreground">
          Website Overview, SEO, and AI Visibility reports (spec §26) -- pick a website to view its reports.
        </p>
      </div>

      {isLoading ? (
        <div className="flex justify-center py-16">
          <Loader2 className="size-5 animate-spin text-muted-foreground" />
        </div>
      ) : !websites || websites.length === 0 ? (
        <EmptyState icon={Globe} title="No websites yet" description="Add a website first -- reports are generated per website." />
      ) : (
        <div className="grid gap-4 md:grid-cols-2">
          {websites.map((website) => (
            <Card key={website.id}>
              <CardHeader>
                <CardTitle>{website.name}</CardTitle>
                <CardDescription>{website.domain}</CardDescription>
              </CardHeader>
              <CardContent>
                <Button
                  size="sm"
                  variant="outline"
                  render={<Link href={`/dashboard/websites/${website.id}/reports`} />}
                >
                  <BarChart3 /> View reports <ArrowRight />
                </Button>
              </CardContent>
            </Card>
          ))}
        </div>
      )}
    </div>
  )
}
