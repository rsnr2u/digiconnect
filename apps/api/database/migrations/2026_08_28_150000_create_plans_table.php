<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // spec §39's three named plans (Starter/Growth/Agency). Seeded
        // here, in the migration itself, rather than a separate
        // Seeder class -- every environment that runs migrations
        // (including the ephemeral PHPUnit test database) needs these
        // rows to exist for the app to function at all, not just
        // optionally when someone remembers to run a seeder.
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            // No verified real-world price exists anywhere in the spec
            // (spec §39 names the three plans but gives no dollar
            // figures) -- left null rather than inventing one
            // (CLAUDE.md "no invented precision" applies doubly hard to
            // money). `StripePaymentGateway` refuses to create a real
            // checkout session for a plan with no price configured; see
            // docs/billing.md.
            $table->unsignedInteger('price_cents')->nullable();
            $table->string('billing_interval')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('plans')->insert([
            [
                'id' => (string) Str::orderedUuid(),
                'slug' => 'starter',
                'name' => 'Starter',
                'description' => '1 website, basic audit, limited AI, keyword tracking.',
                'price_cents' => null,
                'billing_interval' => null,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => (string) Str::orderedUuid(),
                'slug' => 'growth',
                'name' => 'Growth',
                'description' => 'Multiple websites, AI content, GEO, AEO, competitor analysis, integrations.',
                'price_cents' => null,
                'billing_interval' => null,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => (string) Str::orderedUuid(),
                'slug' => 'agency',
                'name' => 'Agency',
                'description' => 'Multiple clients, multiple websites, team members, white-label reports, advanced limits.',
                'price_cents' => null,
                'billing_interval' => null,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
