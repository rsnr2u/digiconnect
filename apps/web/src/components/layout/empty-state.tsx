import type { LucideIcon } from "lucide-react"

import { Badge } from "@/components/ui/badge"
import { Card, CardContent } from "@/components/ui/card"

export function EmptyState({
  icon: Icon,
  title,
  description,
  phase,
}: {
  icon: LucideIcon
  title: string
  /** What is missing and why -- never a vague "nothing here yet". */
  description: string
  /** Which spec phase (see the master prompt's §40) delivers this. */
  phase?: number
}) {
  return (
    <Card className="border-dashed">
      <CardContent className="flex flex-col items-center gap-3 py-16 text-center">
        <div className="flex size-12 items-center justify-center rounded-full bg-muted">
          <Icon className="size-6 text-muted-foreground" />
        </div>
        <div className="space-y-1">
          <h2 className="text-lg font-semibold">{title}</h2>
          <p className="max-w-md text-sm text-muted-foreground">
            {description}
          </p>
        </div>
        {phase !== undefined && (
          <Badge variant="secondary" className="mt-2">
            Planned for Phase {phase}
          </Badge>
        )}
      </CardContent>
    </Card>
  )
}
