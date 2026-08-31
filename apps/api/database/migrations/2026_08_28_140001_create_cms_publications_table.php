<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per push/publish attempt (spec §25) -- an audit trail
        // of what was sent to the CMS and when, not just the latest
        // state (CLAUDE.md "audit trail on every write"). Rows are
        // created `pending` and updated in place to their terminal
        // status by `PublishContentToCmsJob`, the same shape as
        // `ai_runs`/`crawl_runs` (not append-only in the ledger sense --
        // this isn't financial data).
        Schema::create('cms_publications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('content_document_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('cms_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('status')->default('pending');
            $table->string('remote_post_id')->nullable();
            $table->string('remote_url')->nullable();
            $table->boolean('featured_image_uploaded')->default(false);
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['content_document_id', 'created_at']);
            $table->index('cms_connection_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_publications');
    }
};
