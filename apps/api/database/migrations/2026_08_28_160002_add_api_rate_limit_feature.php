<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 13 production hardening resolves the aspirational
        // comment left on AppServiceProvider's baseline API rate limiter
        // since Phase 2 ("Per-plan limits replace this once billing
        // exists") -- billing exists as of Phase 12, this is that limit.
        // Numbers are this project's own product decision (documented
        // assumption, not a spec-given figure) -- Starter continues the
        // pre-existing global baseline (60/min) rather than tightening
        // it, Growth/Agency scale up.
        $now = now();
        $featureId = (string) Str::orderedUuid();

        DB::table('features')->insert([
            'id' => $featureId,
            'key' => 'api_rate_limit',
            'name' => 'API Rate Limit',
            'description' => 'Requests per minute against /api/* (spec §35/§38).',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $planIds = DB::table('plans')->pluck('id', 'slug');
        $limits = ['starter' => 60, 'growth' => 120, 'agency' => 300];

        DB::table('feature_limits')->insert(collect($limits)->map(fn ($limit, $slug) => [
            'id' => (string) Str::orderedUuid(),
            'plan_id' => $planIds[$slug],
            'feature_id' => $featureId,
            'limit_value' => $limit,
            'is_enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ])->values()->all());
    }

    public function down(): void
    {
        $featureId = DB::table('features')->where('key', 'api_rate_limit')->value('id');

        if ($featureId !== null) {
            DB::table('feature_limits')->where('feature_id', $featureId)->delete();
            DB::table('features')->where('id', $featureId)->delete();
        }
    }
};
