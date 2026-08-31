<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §15's exact content-brief field list, plus the request
        // inputs (primary_keyword/secondary_keywords/status) and AI
        // provenance (ai_run_id). AI-generated fields are nullable:
        // while `status=generating` they're genuinely empty, and if
        // generation fails they stay empty rather than being filled with
        // fabricated placeholder text (CLAUDE.md "never fake data").
        Schema::create('content_briefs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('content_project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('ai_run_id')->nullable()->constrained()->nullOnDelete();

            $table->string('primary_keyword');
            $table->json('secondary_keywords')->default('[]');
            $table->text('additional_instructions')->nullable();

            $table->string('search_intent')->nullable();
            $table->string('target_audience')->nullable();
            $table->string('suggested_title')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->string('h1')->nullable();
            $table->json('heading_structure')->nullable();
            $table->json('questions_to_answer')->nullable();
            $table->json('entities')->nullable();
            $table->json('internal_links')->nullable();
            $table->json('external_references')->nullable();
            $table->text('cta')->nullable();
            $table->string('schema_recommendation')->nullable();

            $table->string('status')->default('generating');
            $table->text('error')->nullable();

            $table->timestamps();

            $table->index('website_id');
            $table->index(['website_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_briefs');
    }
};
