<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // spec §32's `subscriptions` table. One row per organization
        // (unique on organization_id -- an org has exactly one current
        // subscription, never several concurrent ones). Every
        // organization gets a real Starter subscription the moment it's
        // created (see `Organization::booted()`) -- there's no
        // "organization with no subscription" state to handle
        // elsewhere in the app.
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained();
            $table->string('status')->default('active');
            $table->string('provider')->nullable();
            $table->string('provider_customer_id')->nullable();
            $table->string('provider_subscription_id')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('provider_subscription_id');
        });

        // Backfill: any organization created before this migration
        // (Phases 1-11) gets a real Starter subscription too, not left
        // in an undefined pre-billing state.
        $starterPlanId = DB::table('plans')->where('slug', 'starter')->value('id');
        $now = now();

        $existingOrganizationIds = DB::table('organizations')->pluck('id');
        if ($existingOrganizationIds->isNotEmpty() && $starterPlanId !== null) {
            DB::table('subscriptions')->insert($existingOrganizationIds->map(fn ($id) => [
                'id' => (string) Str::orderedUuid(),
                'organization_id' => $id,
                'plan_id' => $starterPlanId,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
