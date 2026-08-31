<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §21/§32 "geo_queries": a monitored query the tenant wants
        // to track AI-answer visibility for (e.g. "Best web development
        // companies in Hyderabad"). Manual entry only, like Phase 8's
        // keywords/competitors -- spec §21 gives no automated
        // query-discovery requirement.
        Schema::create('geo_queries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->text('query');
            // Free-form grouping label for spec §21's "Topic Visibility"
            // metric (e.g. "web development", "ecommerce") -- documented
            // assumption, since spec names the metric but not how a
            // query's topic is determined. Null groups under
            // "Uncategorized" in GeoMetricsService.
            $table->string('topic')->nullable();
            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->index('website_id');
            $table->unique(['website_id', 'query']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_queries');
    }
};
