<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §16/§32: "Prompt versions must be tracked" / `ai_prompts`.
        // A lightweight reference table, not a full in-app prompt editor
        // (deferred -- see docs/ai-content-engine.md): rows are seeded
        // from the code-defined prompt version constants in
        // apps/intelligence's app/agents/content_agent.py so an
        // `ai_runs.ai_prompt_id` has something real to point at.
        Schema::create('ai_prompts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key');
            $table->string('version');
            $table->string('agent_type');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['key', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_prompts');
    }
};
