import { SettingsContent } from "@/components/settings/settings-content"

export const metadata = { title: "Settings | DIGICONNECT" }

export default function SettingsPage() {
  return (
    <div className="flex flex-1 flex-col gap-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">Settings</h1>
        <p className="text-sm text-muted-foreground">
          Profile, security, and workspace settings.
        </p>
      </div>
      <SettingsContent />
    </div>
  )
}
