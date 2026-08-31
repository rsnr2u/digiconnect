<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Spec §23 Local SEO field list: name (already `business_name`),
        // address, phone, opening hours, service areas -- genuinely
        // missing from the Phase 3 `websites` table (only
        // `google_business_profile.name/place_id/url` existed, a
        // placeholder for a future GBP API connection, not a NAP data
        // model). "Locations" (multi-location businesses), "reviews",
        // and real GBP sync are deliberately NOT added here -- see
        // docs/geo-aeo-engine.md for why (no detector/consumer for
        // multi-location data exists yet, and reviews need a real
        // Google/Yelp API this dev environment doesn't have).
        Schema::table('websites', function (Blueprint $table) {
            $table->string('address')->nullable()->after('main_services');
            $table->string('phone')->nullable()->after('address');
            // {"monday": "9:00-17:00", ...} -- free-form per spec §23,
            // no fixed schema imposed since opening-hours formats vary
            // widely by locale/business.
            $table->json('opening_hours')->nullable()->after('phone');
            $table->json('service_areas')->nullable()->after('opening_hours');
        });
    }

    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn(['address', 'phone', 'opening_hours', 'service_areas']);
        });
    }
};
