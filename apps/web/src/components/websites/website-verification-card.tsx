"use client"

import * as React from "react"
import { AlertCircle, CheckCircle2, Loader2 } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import {
  useCheckWebsiteVerification,
  useStartWebsiteVerification,
  useWebsiteVerification,
} from "@/hooks/use-websites"
import { ApiRequestError, type VerificationMethod, type Website } from "@/lib/api-client"

const METHODS: { value: VerificationMethod; label: string; description: string }[] = [
  { value: "meta_tag", label: "HTML meta tag", description: "Add a tag to your homepage's <head>." },
  { value: "dns_txt", label: "DNS TXT record", description: "Add a TXT record with your DNS provider." },
  { value: "html_file", label: "HTML file", description: "Upload a file to your site's root directory." },
]

export function WebsiteVerificationCard({ website }: { website: Website }) {
  const { data: verification, isLoading } = useWebsiteVerification(website.id)
  const startVerification = useStartWebsiteVerification(website.id)
  const checkVerification = useCheckWebsiteVerification(website.id)
  // Only tracks an explicit method switch the user hasn't started yet --
  // once a verification exists, its own method is the source of truth
  // (derived directly below, not synced via an effect).
  const [pendingMethod, setPendingMethod] = React.useState<VerificationMethod | null>(null)
  const selectedMethod = pendingMethod ?? verification?.method ?? "meta_tag"

  const isVerified = website.status !== "created" && website.status !== "verification_pending"

  if (isLoading) {
    return (
      <Card>
        <CardContent className="flex justify-center py-10">
          <Loader2 className="size-4 animate-spin text-muted-foreground" />
        </CardContent>
      </Card>
    )
  }

  if (isVerified) {
    return (
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <CheckCircle2 className="size-4 text-primary" />
            Ownership verified
          </CardTitle>
          <CardDescription>
            {verification?.verified_at
              ? `Verified via ${methodLabel(verification.method)} on ${new Date(verification.verified_at).toLocaleString()}.`
              : "This website has been verified."}
          </CardDescription>
        </CardHeader>
      </Card>
    )
  }

  const startError =
    startVerification.error instanceof ApiRequestError ? startVerification.error.message : null
  const checkError =
    checkVerification.error instanceof ApiRequestError ? checkVerification.error.message : null

  return (
    <Card>
      <CardHeader>
        <CardTitle>Verify ownership</CardTitle>
        <CardDescription>
          Prove you control {website.domain} before DIGICONNECT can crawl and analyze it.
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex flex-wrap gap-2">
          {METHODS.map((method) => (
            <Button
              key={method.value}
              type="button"
              size="sm"
              variant={selectedMethod === method.value ? "default" : "outline"}
              onClick={() => setPendingMethod(method.value)}
            >
              {method.label}
            </Button>
          ))}
        </div>

        {(startError || checkError) && (
          <Alert variant="destructive">
            <AlertCircle />
            <AlertTitle>Something went wrong</AlertTitle>
            <AlertDescription>{startError ?? checkError}</AlertDescription>
          </Alert>
        )}

        {verification && verification.method === selectedMethod ? (
          <>
            <VerificationInstructions instructions={verification.instructions} />

            {verification.status === "failed" && verification.last_error && (
              <Alert variant="destructive">
                <AlertCircle />
                <AlertTitle>Not verified yet</AlertTitle>
                <AlertDescription>{verification.last_error}</AlertDescription>
              </Alert>
            )}

            <div className="flex items-center gap-2">
              <Button
                onClick={() => checkVerification.mutate()}
                disabled={checkVerification.isPending}
              >
                {checkVerification.isPending ? "Checking…" : "Check now"}
              </Button>
              <span className="text-xs text-muted-foreground">
                {verification.attempts > 0
                  ? `Checked ${verification.attempts} time${verification.attempts === 1 ? "" : "s"}.`
                  : "Not checked yet."}
              </span>
            </div>
          </>
        ) : (
          <Button
            onClick={() => {
              setPendingMethod(null)
              startVerification.mutate(selectedMethod)
            }}
            disabled={startVerification.isPending}
          >
            {startVerification.isPending ? "Setting up…" : `Set up ${methodLabel(selectedMethod)}`}
          </Button>
        )}
      </CardContent>
    </Card>
  )
}

function VerificationInstructions({ instructions }: { instructions: Record<string, string> | null }) {
  if (!instructions) return null

  if (instructions.snippet) {
    return (
      <div className="space-y-1">
        <p className="text-sm text-muted-foreground">{instructions.summary}</p>
        <pre className="overflow-x-auto rounded-md bg-muted p-3 text-xs">{instructions.snippet}</pre>
      </div>
    )
  }

  if (instructions.record_value) {
    return (
      <div className="space-y-1">
        <p className="text-sm text-muted-foreground">{instructions.summary}</p>
        <div className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-md bg-muted p-3 text-xs">
          <span className="text-muted-foreground">Host</span>
          <span className="font-mono">{instructions.record_host}</span>
          <span className="text-muted-foreground">Type</span>
          <span className="font-mono">{instructions.record_type}</span>
          <span className="text-muted-foreground">Value</span>
          <span className="font-mono break-all">{instructions.record_value}</span>
        </div>
      </div>
    )
  }

  if (instructions.filename) {
    return (
      <div className="space-y-1">
        <p className="text-sm text-muted-foreground">{instructions.summary}</p>
        <div className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-md bg-muted p-3 text-xs">
          <span className="text-muted-foreground">Filename</span>
          <span className="font-mono">{instructions.filename}</span>
          <span className="text-muted-foreground">URL</span>
          <span className="font-mono break-all">{instructions.url}</span>
          <span className="text-muted-foreground">Content</span>
          <span className="font-mono break-all">{instructions.content}</span>
        </div>
      </div>
    )
  }

  return null
}

function methodLabel(method: VerificationMethod): string {
  return METHODS.find((m) => m.value === method)?.label ?? method
}
