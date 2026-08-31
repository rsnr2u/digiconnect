<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §16: AI content generation must be grounded in "brand
        // voice" -- a business-level concept (how the whole site should
        // sound), not a per-article one, so it lives on `websites`
        // alongside business_description/target_audience rather than on
        // content_briefs (CLAUDE.md "one source of truth").
        Schema::table('websites', function (Blueprint $table) {
            $table->text('brand_voice')->nullable()->after('target_audience');
        });
    }

    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn('brand_voice');
        });
    }
};
