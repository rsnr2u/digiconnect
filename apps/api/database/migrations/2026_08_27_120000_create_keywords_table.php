<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §19 Keyword Module. `volume`/`difficulty` are nullable and
        // never auto-populated -- spec: "Do not claim search volume or
        // difficulty unless supplied by a legitimate data provider."
        // `data_source` is required (app-validated) whenever either is
        // set, so a number is never presented without its provenance
        // (CLAUDE.md "human attestation is a field, not a formality").
        Schema::create('keywords', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->string('keyword');
            $table->string('group'); // App\Enums\KeywordGroup
            $table->string('search_intent')->nullable();
            $table->string('country', 2)->nullable();
            $table->string('language', 8)->nullable();
            $table->string('location')->nullable();
            $table->string('target_url', 2048)->nullable();

            $table->unsignedInteger('volume')->nullable();
            $table->unsignedTinyInteger('difficulty')->nullable();
            $table->string('data_source')->nullable();

            $table->text('notes')->nullable();
            $table->string('status')->default('active'); // App\Enums\KeywordStatus

            $table->timestamps();
            $table->softDeletes();

            // A keyword can legitimately be tracked separately per
            // country/language (the same term ranks differently per
            // locale) but not duplicated identically. Known Postgres
            // limitation: NULL is never equal to NULL in a unique
            // constraint, so this only actually prevents a duplicate
            // when country AND language are both set -- acceptable here,
            // since a locale-less keyword duplicate is a minor UX
            // annoyance (visible in the list, easy to spot/merge), not a
            // data-integrity problem.
            $table->unique(['website_id', 'keyword', 'country', 'language'], 'keywords_unique_per_locale');
            $table->index('website_id');
            $table->index(['website_id', 'status']);
            $table->index(['website_id', 'group']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keywords');
    }
};
