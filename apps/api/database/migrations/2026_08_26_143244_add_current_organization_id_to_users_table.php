<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Which organization's data the user is currently viewing
            // (spec §6/§27 workspace switcher). Nullable: a brand-new user
            // has none yet -- the product loop's step 2 ("Create a
            // workspace/business") is what first sets this.
            $table->foreignUuid('current_organization_id')
                ->nullable()
                ->after('id')
                ->constrained('organizations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_organization_id');
        });
    }
};
