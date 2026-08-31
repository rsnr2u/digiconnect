<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §18: "Store: source page, target page, anchor, relevance
        // score, reason, status." Deliberately its own table, not another
        // `opportunities` row -- see docs/ai-content-engine.md for why
        // Phase 7's Internal Linking Engine is a dedicated,
        // page-pair-level, deterministic detector distinct from Phase 6's
        // coarser page-level `internal_link_opportunity` type.
        Schema::create('internal_link_opportunities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('crawl_run_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('source_crawled_page_id')->constrained('crawled_pages')->cascadeOnDelete();
            $table->foreignUuid('target_crawled_page_id')->constrained('crawled_pages')->cascadeOnDelete();
            $table->string('source_url', 2048);
            $table->string('target_url', 2048);
            $table->string('anchor_text');
            $table->decimal('relevance_score', 4, 3);
            $table->text('reason');
            $table->string('status')->default('open');
            $table->timestamps();

            $table->unique(['crawl_run_id', 'source_crawled_page_id', 'target_crawled_page_id'], 'internal_links_unique_pair');
            $table->index('website_id');
            $table->index(['website_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_link_opportunities');
    }
};
