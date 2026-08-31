<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One active verification attempt per website (spec §8): picking
        // a new method replaces this row rather than accumulating a
        // history table, since only the current method/token is ever
        // actionable -- see docs/database.md for why this wasn't modeled
        // as a full attempt log.
        Schema::create('website_verifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->string('method');
            $table->string('token');
            $table->string('status')->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            // Human-readable reason the last check failed (CLAUDE.md
            // "when automation can't answer deterministically, it halts
            // and flags" -- a bare "failed" status with no reason isn't
            // actionable for the user).
            $table->text('last_error')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_verifications');
    }
};
