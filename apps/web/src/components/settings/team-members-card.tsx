"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useForm } from "react-hook-form"
import { AlertCircle, Loader2, MoreHorizontal, X } from "lucide-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form"
import { Input } from "@/components/ui/input"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { Separator } from "@/components/ui/separator"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { useCurrentUser } from "@/hooks/use-auth"
import {
  useInviteMember,
  useOrganizationInvitations,
  useOrganizationMembers,
  useRemoveMember,
  useRevokeInvitation,
  useUpdateMemberRole,
} from "@/hooks/use-organizations"
import { ApiRequestError, type OrganizationRole } from "@/lib/api-client"
import { inviteMemberSchema, type InviteMemberValues } from "@/lib/validations/auth"

const ROLES: { value: OrganizationRole; label: string }[] = [
  { value: "admin", label: "Admin" },
  { value: "manager", label: "Manager" },
  { value: "member", label: "Member" },
  { value: "viewer", label: "Viewer" },
]

export function TeamMembersCard({
  organizationId,
  myRole,
}: {
  organizationId: string
  myRole: OrganizationRole
}) {
  const { data: currentUser } = useCurrentUser()
  const { data: members = [], isLoading } = useOrganizationMembers(organizationId)
  const { data: invitations = [] } = useOrganizationInvitations(organizationId)
  const updateRole = useUpdateMemberRole(organizationId)
  const removeMember = useRemoveMember(organizationId)
  const revokeInvitation = useRevokeInvitation(organizationId)
  const canManage = myRole === "owner" || myRole === "admin"

  // A role change, removal, or invitation revoke can each be rejected by a
  // real server-side guard (e.g. "must have at least one Owner") -- none of
  // these three actions has its own form field to attach an inline error
  // to (they're a Select/menu action, not a submission), so the most
  // recent failure surfaces here as one shared banner instead of failing
  // silently with no feedback at all.
  const actionError =
    (updateRole.error instanceof ApiRequestError && updateRole.error.message) ||
    (removeMember.error instanceof ApiRequestError && removeMember.error.message) ||
    (revokeInvitation.error instanceof ApiRequestError && revokeInvitation.error.message) ||
    null

  return (
    <Card>
      <CardHeader>
        <CardTitle>Team</CardTitle>
        <CardDescription>Who has access to this workspace.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-6">
        {actionError && (
          <Alert variant="destructive">
            <AlertCircle />
            <AlertTitle>Couldn&apos;t update the team</AlertTitle>
            <AlertDescription>{actionError}</AlertDescription>
          </Alert>
        )}
        {canManage && <InviteMemberForm organizationId={organizationId} />}

        {isLoading ? (
          <div className="flex justify-center py-6">
            <Loader2 className="size-4 animate-spin text-muted-foreground" />
          </div>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Name</TableHead>
                <TableHead>Role</TableHead>
                {canManage && <TableHead className="w-10" />}
              </TableRow>
            </TableHeader>
            <TableBody>
              {members.map((member) => {
                const isSelf = member.id === currentUser?.user.id
                const canEditThisMember = canManage && !isSelf && member.role !== "owner"

                return (
                  <TableRow key={member.id}>
                    <TableCell>
                      <div className="flex flex-col">
                        <span className="font-medium">
                          {member.name}
                          {isSelf && <span className="text-muted-foreground"> (you)</span>}
                        </span>
                        <span className="text-xs text-muted-foreground">{member.email}</span>
                      </div>
                    </TableCell>
                    <TableCell>
                      {canEditThisMember ? (
                        <Select
                          value={member.role}
                          onValueChange={(role) =>
                            updateRole.mutate({ userId: member.id, role: role as OrganizationRole })
                          }
                        >
                          <SelectTrigger size="sm" className="w-32 capitalize">
                            <SelectValue />
                          </SelectTrigger>
                          <SelectContent>
                            {ROLES.map((role) => (
                              <SelectItem key={role.value} value={role.value} className="capitalize">
                                {role.label}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      ) : (
                        <Badge variant="secondary" className="capitalize">
                          {member.role}
                        </Badge>
                      )}
                    </TableCell>
                    {canManage && (
                      <TableCell>
                        {canEditThisMember && (
                          <DropdownMenu>
                            <DropdownMenuTrigger render={<Button variant="ghost" size="icon-sm" />}>
                              <MoreHorizontal />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                              <DropdownMenuItem
                                variant="destructive"
                                onClick={() => removeMember.mutate(member.id)}
                              >
                                Remove from workspace
                              </DropdownMenuItem>
                            </DropdownMenuContent>
                          </DropdownMenu>
                        )}
                      </TableCell>
                    )}
                  </TableRow>
                )
              })}
            </TableBody>
          </Table>
        )}

        {canManage && invitations.length > 0 && (
          <>
            <Separator />
            <div className="space-y-3">
              <h3 className="text-sm font-medium">Pending invitations</h3>
              <ul className="space-y-2">
                {invitations.map((invitation) => (
                  <li
                    key={invitation.id}
                    className="flex items-center justify-between rounded-md border px-3 py-2 text-sm"
                  >
                    <div className="flex flex-col">
                      <span>{invitation.email}</span>
                      <span className="text-xs text-muted-foreground capitalize">
                        {invitation.role} · expires {new Date(invitation.expires_at).toLocaleDateString()}
                      </span>
                    </div>
                    <Button
                      variant="ghost"
                      size="icon-sm"
                      aria-label="Revoke invitation"
                      onClick={() => revokeInvitation.mutate(invitation.id)}
                    >
                      <X />
                    </Button>
                  </li>
                ))}
              </ul>
            </div>
          </>
        )}
      </CardContent>
    </Card>
  )
}

function InviteMemberForm({ organizationId }: { organizationId: string }) {
  const invite = useInviteMember(organizationId)
  const form = useForm<InviteMemberValues>({
    resolver: zodResolver(inviteMemberSchema),
    defaultValues: { email: "", role: "member" },
  })

  const formError =
    invite.error instanceof ApiRequestError && !invite.error.fieldError("email")
      ? invite.error.message
      : null

  return (
    <Form {...form}>
      <form
        onSubmit={form.handleSubmit((values) =>
          invite.mutate(values, {
            onSuccess: () => form.reset(),
            onError: (error) => {
              if (error instanceof ApiRequestError) {
                const message = error.fieldError("email")
                if (message) form.setError("email", { message })
              }
            },
          })
        )}
        className="space-y-3"
      >
        {formError && (
          <Alert variant="destructive">
            <AlertCircle />
            <AlertTitle>Couldn&apos;t send invitation</AlertTitle>
            <AlertDescription>{formError}</AlertDescription>
          </Alert>
        )}
        <div className="flex items-end gap-2">
          <FormField
            control={form.control}
            name="email"
            render={({ field }) => (
              <FormItem className="flex-1">
                <FormLabel>Invite by email</FormLabel>
                <FormControl>
                  <Input type="email" placeholder="teammate@company.com" {...field} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <FormField
            control={form.control}
            name="role"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Role</FormLabel>
                <Select value={field.value} onValueChange={field.onChange}>
                  <FormControl>
                    <SelectTrigger className="w-32 capitalize">
                      <SelectValue />
                    </SelectTrigger>
                  </FormControl>
                  <SelectContent>
                    {ROLES.map((role) => (
                      <SelectItem key={role.value} value={role.value} className="capitalize">
                        {role.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </FormItem>
            )}
          />
          <Button type="submit" disabled={invite.isPending}>
            {invite.isPending ? "Sending…" : "Invite"}
          </Button>
        </div>
      </form>
    </Form>
  )
}
