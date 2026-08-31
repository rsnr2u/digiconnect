<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Competitor-gap opportunities (spec §12's `competitor_gap` type,
        // now detected as of Phase 8) need to be re-runnable per
        // competitor without clobbering another competitor's gaps on the
        // same crawl_run -- `DiscoverCompetitorGapsJob` deletes+reinserts
        // scoped to (crawl_run_id, competitor_id), the same idempotent-
        // restart pattern every other discovery job in this project uses.
        Schema::table('opportunities', function (Blueprint $table) {
            $table->foreignUuid('competitor_id')->nullable()->after('crawled_page_id')->constrained()->nullOnDelete();
            $table->index(['crawl_run_id', 'competitor_id']);
        });
    }

    public function down(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('competitor_id');
        });
    }
};
