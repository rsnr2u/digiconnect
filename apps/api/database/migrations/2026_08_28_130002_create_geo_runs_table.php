<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §21/§32 "geo_runs": one real AI-answer check of a
        // monitored query -- "For each monitored query, store: query,
        // model/provider, timestamp, answer, business mentioned,
        // competitor mentions, cited domains, cited URLs, visibility
        // result, confidence." Competitor mentions/cited domains+URLs
        // are their own child tables (geo_mentions/geo_citations) since
        // a run can have zero or many of each -- query/website are
        // reached via geo_query_id, "timestamp" is created_at.
        Schema::create('geo_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('geo_query_id')->constrained()->cascadeOnDelete();
            // Denormalized, same reasoning as crawled_pages.website_id --
            // lets "this website's GEO runs" be queried without a join
            // through geo_queries.
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            // Provenance link to the underlying AI call's cost/token/
            // latency record (spec §37/§38) -- nullable, same pattern as
            // content_briefs.ai_run_id (null when the call never reached
            // a real provider, e.g. unavailable).
            $table->foreignUuid('ai_run_id')->nullable()->constrained()->nullOnDelete();

            $table->string('provider');
            $table->string('model');
            // App\Enums\AiRunStatus reused (succeeded/failed/unavailable)
            // -- a GEO run's outcome is the exact same shape as any other
            // AI call's outcome, no need for a parallel enum.
            $table->string('status');
            $table->text('answer')->nullable();
            $table->boolean('business_mentioned')->nullable();
            // App\Enums\GeoVisibilityResult: mentioned/cited/not_mentioned.
            $table->string('visibility_result')->nullable();
            $table->float('confidence')->nullable();
            $table->text('error')->nullable();

            $table->timestamps();

            $table->index(['geo_query_id', 'created_at']);
            $table->index('website_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_runs');
    }
};
