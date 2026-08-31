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
        // spec §39: "Do not hard-code plan limits throughout the
        // application." One row per (plan, feature) -- `limit_value`
        // null means unlimited; `is_enabled` false means the feature
        // doesn't exist on that plan regardless of `limit_value`.
        // FeatureService is the only code that ever reads this table.
        Schema::create('feature_limits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('feature_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('limit_value')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->unique(['plan_id', 'feature_id']);
        });

        $planIds = DB::table('plans')->pluck('id', 'slug');
        $featureIds = DB::table('features')->pluck('id', 'key');
        $now = now();

        // Numeric limits and feature toggles below are DIGICONNECT's own
        // product decision -- spec §39 names the three plans and which
        // capabilities each includes, but gives no concrete numbers
        // (unlike a price, this is a genuine product/business choice
        // this project is allowed to make, not a fact being fabricated
        // as verified truth -- documented here, not silently invented).
        // `ai_credits`' Starter figure (50) matches the pre-existing
        // `DEFAULT_AI_CREDIT_LIMIT` env default from Phase 7 for
        // continuity.
        $rows = [
            // Starter (spec §39): "1 website, basic audit, limited AI, keyword tracking".
            ['plan' => 'starter', 'feature' => 'websites', 'limit_value' => 1, 'is_enabled' => true],
            ['plan' => 'starter', 'feature' => 'team_members', 'limit_value' => 3, 'is_enabled' => true],
            ['plan' => 'starter', 'feature' => 'ai_credits', 'limit_value' => 50, 'is_enabled' => true],
            ['plan' => 'starter', 'feature' => 'ai_content', 'limit_value' => null, 'is_enabled' => false],
            ['plan' => 'starter', 'feature' => 'geo', 'limit_value' => null, 'is_enabled' => false],
            ['plan' => 'starter', 'feature' => 'competitor_analysis', 'limit_value' => null, 'is_enabled' => false],
            ['plan' => 'starter', 'feature' => 'integrations', 'limit_value' => null, 'is_enabled' => false],
            ['plan' => 'starter', 'feature' => 'keyword_tracking', 'limit_value' => null, 'is_enabled' => true],

            // Growth (spec §39): "multiple websites, AI content, GEO, AEO, competitor analysis, integrations".
            ['plan' => 'growth', 'feature' => 'websites', 'limit_value' => 10, 'is_enabled' => true],
            ['plan' => 'growth', 'feature' => 'team_members', 'limit_value' => 10, 'is_enabled' => true],
            ['plan' => 'growth', 'feature' => 'ai_credits', 'limit_value' => 500, 'is_enabled' => true],
            ['plan' => 'growth', 'feature' => 'ai_content', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'growth', 'feature' => 'geo', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'growth', 'feature' => 'competitor_analysis', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'growth', 'feature' => 'integrations', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'growth', 'feature' => 'keyword_tracking', 'limit_value' => null, 'is_enabled' => true],

            // Agency (spec §39): "multiple clients, multiple websites, team members, white-label reports, advanced limits".
            ['plan' => 'agency', 'feature' => 'websites', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'agency', 'feature' => 'team_members', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'agency', 'feature' => 'ai_credits', 'limit_value' => 2000, 'is_enabled' => true],
            ['plan' => 'agency', 'feature' => 'ai_content', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'agency', 'feature' => 'geo', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'agency', 'feature' => 'competitor_analysis', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'agency', 'feature' => 'integrations', 'limit_value' => null, 'is_enabled' => true],
            ['plan' => 'agency', 'feature' => 'keyword_tracking', 'limit_value' => null, 'is_enabled' => true],
        ];

        DB::table('feature_limits')->insert(array_map(fn ($r) => [
            'id' => (string) Str::orderedUuid(),
            'plan_id' => $planIds[$r['plan']],
            'feature_id' => $featureIds[$r['feature']],
            'limit_value' => $r['limit_value'],
            'is_enabled' => $r['is_enabled'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows));
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_limits');
    }
};
