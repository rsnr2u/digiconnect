<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §32 `content_versions`: an append-only edit history for a
        // content_document -- version 1 is the AI-generated draft
        // (edited_by null), every save afterward adds a new row rather
        // than overwriting history (same "append-only, never edit"
        // reasoning CLAUDE.md applies to ledger data, applied here to
        // editorial history so "what did this look like before" is
        // always answerable).
        Schema::create('content_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('content_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('title')->nullable();
            $table->longText('body')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['content_document_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_versions');
    }
};
