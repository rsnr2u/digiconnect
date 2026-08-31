<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'slug', 'created_by', 'ai_credit_limit'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return ['ai_credit_limit' => 'integer'];
    }

    /**
     * spec §39: every organization has a real subscription from the
     * moment it exists -- there's no "no subscription yet" state
     * anywhere else in the app to special-case. Provisioned on the
     * free Starter plan (no payment required), same event whether the
     * organization was created via the controller or a factory in a
     * test (Eloquent model events fire either way).
     */
    protected static function booted(): void
    {
        static::created(function (Organization $organization): void {
            if ($organization->subscription()->exists()) {
                return;
            }

            $starterPlan = Plan::where('slug', 'starter')->first();

            if ($starterPlan === null) {
                // The seeded plans migration hasn't run -- genuinely
                // shouldn't happen outside a mid-migration state, but
                // fail open rather than block organization creation on
                // internal bookkeeping (CLAUDE.md "a gate on your own
                // paperwork never blocks the customer's product").
                return;
            }

            $organization->subscription()->create([
                'plan_id' => $starterPlan->id,
                'status' => SubscriptionStatus::Active,
            ]);
        });
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_members')
            ->using(OrganizationMember::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    public function pendingInvitations(): HasMany
    {
        return $this->invitations()->whereNull('accepted_at');
    }

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }

    public function aiRuns(): HasMany
    {
        return $this->hasMany(AiRun::class);
    }

    public function aiUsage(): HasMany
    {
        return $this->hasMany(AiUsage::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
