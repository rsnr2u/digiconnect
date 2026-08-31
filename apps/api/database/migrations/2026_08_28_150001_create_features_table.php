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
        Schema::create('features', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $now = now();
        $features = [
            ['key' => 'websites', 'name' => 'Websites', 'description' => 'Number of websites that can be added to the organization.'],
            ['key' => 'team_members', 'name' => 'Team Members', 'description' => 'Number of members that can belong to the organization.'],
            ['key' => 'ai_credits', 'name' => 'AI Credits', 'description' => 'Monthly AI generation credits (spec §38) -- content briefs/drafts, GEO query runs.'],
            ['key' => 'ai_content', 'name' => 'AI Content Engine', 'description' => 'Generate content briefs and drafts (spec §15/§16).'],
            ['key' => 'geo', 'name' => 'GEO', 'description' => 'Track AI-visibility monitored queries (spec §21).'],
            ['key' => 'competitor_analysis', 'name' => 'Competitor Analysis', 'description' => 'Crawl and gap-analyze competitor sites (spec §20).'],
            ['key' => 'integrations', 'name' => 'CMS Integrations', 'description' => 'Connect and publish to a CMS (spec §25).'],
            // Every plan enables this today (spec §39 lists it under
            // Starter, and nothing in the spec removes it from Growth/
            // Agency) -- included for a complete, honest plan-comparison
            // display, not actively gate-checked anywhere in code since
            // there's no plan that lacks it (see FeatureService's
            // docblock).
            ['key' => 'keyword_tracking', 'name' => 'Keyword Tracking', 'description' => 'Track keywords and manually log rankings (spec §19).'],
        ];

        DB::table('features')->insert(array_map(fn ($f) => [
            'id' => (string) Str::orderedUuid(),
            ...$f,
            'created_at' => $now,
            'updated_at' => $now,
        ], $features));
    }

    public function down(): void
    {
        Schema::dropIfExists('features');
    }
};
