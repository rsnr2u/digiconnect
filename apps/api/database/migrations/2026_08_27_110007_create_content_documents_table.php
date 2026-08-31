<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §17 Content Editor fields + statuses (Draft/In Review/
        // Approved/Published/Archived) + spec §16 generation provenance
        // (model/prompt_version/ai_run_id). "Published" is user-settable
        // here but does not itself push content live -- the real
        // WordPress publish action is Phase 10 (spec §25); see
        // docs/ai-content-engine.md for that scope decision.
        Schema::create('content_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('content_project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('content_brief_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('ai_run_id')->nullable()->constrained()->nullOnDelete();

            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->longText('body')->nullable();

            $table->string('status')->default('generating');
            $table->text('error')->nullable();

            $table->unsignedTinyInteger('seo_score')->nullable();
            $table->json('keyword_usage')->nullable();
            $table->json('heading_analysis')->nullable();

            $table->string('model')->nullable();
            $table->string('prompt_version')->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('website_id');
            $table->index(['website_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_documents');
    }
};
