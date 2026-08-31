import { DashboardOverview } from "@/components/dashboard/dashboard-overview"

export const metadata = {
  title: "Dashboard | DIGICONNECT",
}

export default function DashboardPage() {
  return (
    <div className="flex flex-1 flex-col gap-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">Dashboard</h1>
        <p className="text-sm text-muted-foreground">
          Your DIGICONNECT Growth Score, opportunities, and recent activity
          will appear here once a website is connected.
        </p>
      </div>
      <DashboardOverview />
    </div>
  )
}
