<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §38 "AI Cost Control": every organization gets a monthly
        // AI-credit quota, enforced before a brief/draft generation job
        // is even dispatched (see AiUsageService). Nullable so an org
        // created before Phase 12's real billing plans exist gets a
        // system default (config('ai.default_credit_limit')) applied at
        // creation time rather than a fabricated "real" plan number
        // baked into this migration (CLAUDE.md "no invented precision").
        Schema::table('organizations', function (Blueprint $table) {
            $table->unsignedInteger('ai_credit_limit')->nullable()->after('slug');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('ai_credit_limit');
        });
    }
};
