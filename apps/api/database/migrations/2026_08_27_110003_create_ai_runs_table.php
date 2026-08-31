<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §37 "Observability": every AI call tracks provider/model/
        // prompt version/tokens/cost/latency/status. spec §32 `ai_runs`.
        Schema::create('ai_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('website_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('ai_prompt_id')->nullable()->constrained()->nullOnDelete();
            $table->string('agent_type');
            $table->string('provider')->nullable();
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            // "cost where available" (spec §37) -- left null always for
            // now: computing a real dollar figure needs a verified,
            // per-model pricing table this codebase doesn't have yet
            // (CLAUDE.md "no invented precision"). Wire this once a
            // real pricing source exists rather than estimating.
            $table->decimal('cost', 10, 6)->nullable();
            $table->string('status');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index(['website_id', 'agent_type']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_runs');
    }
};
