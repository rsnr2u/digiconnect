<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §21/§32 "geo_mentions": competitor mentions detected in
        // one geo_run's answer text. Only positive matches are stored
        // (never a row recording "competitor X was NOT mentioned") --
        // an absence isn't evidence to persist, same reasoning as
        // opportunities.evidence only ever listing concrete findings.
        Schema::create('geo_mentions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('geo_run_id')->constrained()->cascadeOnDelete();
            // Nullable, null-on-delete -- a mention is still real
            // evidence even if the matched name doesn't map to a
            // Competitor row the tenant has separately added (Phase 8's
            // competitor tracking is manual-entry-only).
            $table->foreignUuid('competitor_id')->nullable()->constrained()->nullOnDelete();

            $table->string('competitor_name');
            $table->text('excerpt')->nullable();

            $table->timestamps();

            $table->index('geo_run_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_mentions');
    }
};
