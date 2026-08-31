<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * CLAUDE.md [HARD] "audit trail on every write": actor, role at the
 * time, action, before/after state, timestamp. The only writer of
 * `audit_logs` -- every call site passes through here rather than
 * inserting rows itself, so the record shape can never drift between
 * call sites.
 *
 * Wired into the highest-value write paths as of Phase 13: login,
 * organization member role changes/removal, website deletion, CMS
 * disconnection, and subscription cancellation. This is disclosed,
 * honest partial coverage -- not every write in the app is audited yet
 * (see docs/security.md's "Explicitly deferred" note before this phase,
 * now partially resolved) -- rather than a claim of exhaustive coverage.
 */
class AuditLogService
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        ?User $actor = null,
        ?Organization $organization = null,
        ?Model $auditable = null,
        ?array $before = null,
        ?array $after = null,
        ?string $ip = null,
    ): AuditLog {
        return AuditLog::create([
            'organization_id' => $organization?->id,
            'actor_id' => $actor?->id,
            'actor_email' => $actor?->email,
            'actor_role' => ($actor !== null && $organization !== null) ? $actor->roleIn($organization)?->value : null,
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip_address' => $ip,
        ]);
    }
}
