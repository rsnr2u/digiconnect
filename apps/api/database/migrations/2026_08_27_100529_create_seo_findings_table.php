<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('crawl_run_id')->constrained()->cascadeOnDelete();
            // Nullable: a finding can be site-wide (e.g. "3 pages share
            // the same title") rather than tied to one crawled page.
            $table->foreignUuid('crawled_page_id')->nullable()->constrained()->nullOnDelete();

            $table->string('category');
            $table->string('severity');
            // Denormalized from crawled_page_id (or null for a
            // multi-page finding) purely for display -- the API can show
            // "https://acme.com/about" without a join, and it survives
            // even where crawled_page_id is null.
            $table->string('page_url', 2048)->nullable();
            $table->text('issue');
            $table->text('recommendation');
            $table->unsignedInteger('score_impact');

            $table->timestamps();

            $table->index('website_id');
            $table->index(['crawl_run_id', 'category']);
            $table->index(['crawl_run_id', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_findings');
    }
};
