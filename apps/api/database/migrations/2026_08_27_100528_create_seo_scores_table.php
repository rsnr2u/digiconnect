<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_scores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            // One score per crawl (its findings are recomputed, not
            // appended, on a re-analysis of the same run -- see
            // AnalyzeWebsiteJob's idempotent delete-then-insert).
            $table->foreignUuid('crawl_run_id')->unique()->constrained()->cascadeOnDelete();

            // spec §11: "Score calculation must be deterministic and
            // versioned. This prevents historical reports from changing
            // unexpectedly when scoring rules change." -- stored per row,
            // not read from a live config, so an old score is never
            // silently reinterpreted under new rules.
            $table->string('score_version');
            $table->float('growth_score')->nullable();
            // [{key, label, value, available}, ...] -- spec §11's 11
            // named subscores; not every one is computable yet (see
            // docs/seo-engine.md), so this is JSON rather than a fixed
            // column per subscore that would need a migration each time
            // a new subscore becomes available.
            $table->json('subscores');

            $table->timestamps();

            $table->index('website_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_scores');
    }
};
