<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crawl_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('triggered_by')->constrained('users')->restrictOnDelete();

            $table->string('status')->default('queued');

            // The config this specific run used -- spec §9 "configurable
            // crawl rate, maximum pages, maximum depth" -- recorded per
            // run rather than only in a website-wide setting, since a
            // user can reasonably want a deeper one-off crawl without
            // changing every future crawl's defaults.
            $table->unsignedSmallInteger('max_pages');
            $table->unsignedSmallInteger('max_depth');
            $table->unsignedInteger('crawl_delay_ms');

            $table->unsignedInteger('pages_crawled')->nullable();
            $table->unsignedInteger('pages_discovered')->nullable();
            $table->boolean('robots_txt_found')->nullable();
            $table->unsignedInteger('robots_txt_disallow_count')->nullable();
            $table->unsignedInteger('robots_blocked_count')->nullable();
            $table->json('sitemap_urls')->nullable();
            $table->string('stopped_reason')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error')->nullable();

            $table->timestamps();

            $table->index('website_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crawl_runs');
    }
};
