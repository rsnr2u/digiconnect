<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // spec §25 "CMS Integrations" / §35 "encrypted secrets, secure
        // OAuth token handling": one connection per (website, provider).
        // `application_password` is a WordPress Application Password
        // (WP core 5.6+'s own third-party-app auth mechanism -- not a
        // generic OAuth token, since a self-hosted WordPress site has no
        // OAuth server of its own), stored via Eloquent's `encrypted`
        // cast so the raw secret never sits in the database in plaintext
        // (CLAUDE.md "crypto over policy"). See docs/cms-integrations.md.
        Schema::create('cms_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider');
            $table->string('site_url');
            $table->string('username');
            $table->text('application_password');
            $table->string('status')->default('pending');
            $table->timestamp('last_tested_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['website_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_connections');
    }
};
