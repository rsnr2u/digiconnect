<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §32 `content_projects` -- an optional grouping container
        // for briefs/documents (e.g. "Q1 blog campaign"). Phase 7 does
        // not build a dedicated management UI for this (nothing in spec
        // §15-§17's actual pipeline/editor description needs a project
        // concept to function) -- the table exists so content_briefs/
        // content_documents.content_project_id has somewhere real to
        // point once that UI is built, and grouping is optional (nullable
        // FK) until then. See docs/ai-content-engine.md.
        Schema::create('content_projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->index('website_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_projects');
    }
};
