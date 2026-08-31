<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // UUID primary key (spec §32): a website ID is referenced
        // externally (dashboard URLs, later public report links) and
        // shouldn't leak a sequential row count, same reasoning as
        // organizations.
        Schema::create('websites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->string('name');
            // Bare host (e.g. "example.com"), normalized on write --
            // what verification, crawling, and tenant-scoped uniqueness
            // key off. `url` keeps the scheme/path the user actually
            // entered for display and as the crawler's start URL.
            $table->string('domain');
            $table->string('url');

            $table->string('business_name')->nullable();
            $table->string('industry')->nullable();
            $table->text('business_description')->nullable();
            $table->string('business_type')->nullable();
            $table->string('cms')->nullable();

            // Free-form lists (spec §7): ISO country/language codes,
            // city names, competitor URLs -- none of these need their
            // own table yet, and forcing them into normalized child
            // tables now would be speculative ahead of the modules
            // (keywords, competitors, GEO) that actually consume them.
            $table->json('target_countries')->nullable();
            $table->json('target_cities')->nullable();
            $table->json('target_languages')->nullable();
            $table->text('target_audience')->nullable();
            $table->json('main_services')->nullable();
            $table->json('competitors')->nullable();

            // Placeholder structure until Phase 24 (Google Integrations)
            // wires a real Google Business Profile connection -- storing
            // whatever the user can tell us now (name/address/place ID)
            // rather than blocking website creation on an integration
            // that doesn't exist yet.
            $table->json('google_business_profile')->nullable();

            $table->string('status')->default('created');

            $table->timestamps();
            $table->softDeletes();

            // A given domain can legitimately appear more than once
            // across different organizations (an agency and its client
            // both track the same site, or a competitor is tracked as
            // someone else's website) -- so uniqueness is scoped to the
            // tenant, not global.
            $table->unique(['organization_id', 'domain']);
            $table->index('organization_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('websites');
    }
};
