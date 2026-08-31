<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §38 "monthly AI usage tracking" / §32 `ai_usage`. One row
        // per organization per calendar month (`period`, "YYYY-MM") --
        // AiUsageService upserts `credits_used` as ai_runs complete and
        // checks it against organizations.ai_credit_limit before a new
        // brief/draft generation job is dispatched.
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7); // "YYYY-MM"
            $table->unsignedInteger('credits_used')->default(0);
            $table->timestamps();

            $table->unique(['organization_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
    }
};
