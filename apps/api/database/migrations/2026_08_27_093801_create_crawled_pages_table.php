<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crawled_pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('crawl_run_id')->constrained()->cascadeOnDelete();
            // Denormalized from crawl_runs.website_id -- lets the pages
            // endpoint (and later, Phase 5's SEO engine) query "this
            // website's pages" directly, without joining through
            // crawl_runs on every read. Kept in sync because it's only
            // ever written once, by CrawlWebsiteJob, alongside
            // crawl_run_id -- never edited independently afterward.
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();

            $table->string('url', 2048);
            $table->string('normalized_url', 2048);
            $table->unsignedSmallInteger('depth');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->json('redirect_chain')->nullable();
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->string('content_type')->nullable();

            $table->string('title')->nullable();
            $table->text('meta_description')->nullable();
            $table->string('meta_robots')->nullable();
            $table->string('x_robots_tag')->nullable();
            $table->string('canonical_url', 2048)->nullable();
            $table->json('headings')->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->json('images')->nullable();
            $table->json('links')->nullable();
            $table->json('structured_data')->nullable();
            $table->json('open_graph')->nullable();
            $table->json('hreflang')->nullable();
            $table->boolean('is_indexable')->default(false);
            $table->text('error')->nullable();

            $table->timestamps();

            $table->unique(['crawl_run_id', 'normalized_url']);
            $table->index('website_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crawled_pages');
    }
};
