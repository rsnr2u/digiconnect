<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §21/§32 "geo_citations": cited domains/URLs detected in
        // one geo_run's answer text. A bare domain mention has no URL
        // (nullable) -- both are still a real citation signal.
        Schema::create('geo_citations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('geo_run_id')->constrained()->cascadeOnDelete();

            $table->string('domain');
            $table->string('url', 2048)->nullable();

            $table->timestamps();

            $table->index('geo_run_id');
            $table->index(['geo_run_id', 'domain']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_citations');
    }
};
