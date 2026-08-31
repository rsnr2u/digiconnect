<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §20: "Allow users to add competitors manually. Later
        // support discovery." -- manual only for now, discovery
        // deliberately deferred (spec's own wording permits this).
        Schema::create('competitors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->string('name');
            $table->string('domain');
            $table->string('url');
            $table->text('notes')->nullable();
            $table->string('status')->default('active'); // App\Enums\CompetitorStatus
            $table->timestamp('last_crawled_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['website_id', 'domain']);
            $table->index('website_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competitors');
    }
};
