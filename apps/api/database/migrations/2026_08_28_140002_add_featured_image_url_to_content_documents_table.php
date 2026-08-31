<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §25 "upload featured image" -- a user-supplied URL a
        // strategist pastes in from wherever the image is actually
        // hosted (no image-generation AI capability exists in this
        // project to auto-produce one, so this is a manual editorial
        // field, not an AI-generated one -- CLAUDE.md "no invented
        // precision" extends to "no invented assets" the same way).
        Schema::table('content_documents', function (Blueprint $table) {
            $table->string('featured_image_url')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('content_documents', function (Blueprint $table) {
            $table->dropColumn('featured_image_url');
        });
    }
};
