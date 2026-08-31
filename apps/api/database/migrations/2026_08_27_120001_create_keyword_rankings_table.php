<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only ranking history (same "never overwrite, always add
        // a row" reasoning as ai_runs/content_versions) -- "current rank"
        // and "previous rank" (spec §19) are derived from the latest two
        // rows here, not stored as mutable columns that would lose
        // history on every update. `source` is required and free-text
        // (e.g. "manual") rather than an enum: automated rank-checking
        // needs a real, ToS-compliant SERP data provider that doesn't
        // exist in this project yet (no such account/key -- see
        // docs/keyword-competitor-engine.md), so every row today is a
        // human-entered reading with its own stated source, never
        // fabricated by this codebase.
        Schema::create('keyword_rankings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('keyword_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('source');
            $table->unsignedInteger('rank')->nullable(); // null = not found in the checked range
            $table->string('url_ranking', 2048)->nullable();
            $table->json('serp_features')->nullable();
            // Microsecond precision, not the default (confirmed directly:
            // an unqualified `timestamp()` column here truncated to
            // whole seconds, which made two rankings logged within the
            // same second compare equal and broke previousRanking()'s
            // strict "<" ordering).
            $table->timestamp('checked_at', 6);

            $table->timestamp('created_at')->useCurrent();

            $table->index(['keyword_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keyword_rankings');
    }
};
