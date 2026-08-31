<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('crawl_run_id')->constrained()->cascadeOnDelete();
            // Nullable, null-on-delete -- same reasoning as
            // seo_findings.crawled_page_id: an opportunity can be
            // site-wide (e.g. "add structured data site-wide").
            $table->foreignUuid('crawled_page_id')->nullable()->constrained()->nullOnDelete();

            // spec §12's exact field list:
            $table->string('type');
            $table->string('title');
            $table->text('description');
            $table->json('evidence');
            $table->string('priority');
            $table->string('impact');
            $table->string('difficulty');
            $table->string('estimated_effort');
            $table->text('recommended_action');
            $table->string('status')->default('open');
            // Denormalized from crawled_page_id purely for display,
            // same reasoning as seo_findings.page_url.
            $table->string('page_url', 2048)->nullable();

            $table->timestamps();

            $table->index('website_id');
            $table->index(['crawl_run_id', 'type']);
            $table->index(['crawl_run_id', 'priority']);
            $table->index(['website_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities');
    }
};
