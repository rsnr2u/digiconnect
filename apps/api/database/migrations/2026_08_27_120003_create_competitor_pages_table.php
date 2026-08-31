<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A trimmed-down `crawled_pages` shape (spec §32 `competitor_pages`)
        // -- only the fields the Competitor Gap engine actually compares
        // (title/headings/structured_data/word_count), not the full
        // crawl-diagnostics shape crawled_pages carries (redirect chains,
        // response times, ...), since this isn't the tenant's own SEO
        // audit. Populated by `CrawlCompetitorJob` reusing the same
        // stateless `/api/v1/crawl` Python endpoint the main crawler uses
        // -- no new crawling code, no new SSRF surface.
        Schema::create('competitor_pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('competitor_id')->constrained()->cascadeOnDelete();

            $table->string('url', 2048);
            $table->string('normalized_url', 2048);
            $table->string('title')->nullable();
            $table->text('meta_description')->nullable();
            $table->json('headings')->nullable();
            $table->json('structured_data')->nullable();
            $table->unsignedInteger('word_count')->default(0);

            $table->timestamps();

            $table->unique(['competitor_id', 'normalized_url']);
            $table->index('competitor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competitor_pages');
    }
};
