<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('oauth_accounts') || Schema::hasColumn('oauth_accounts', 'email')) {
            return;
        }

        Schema::table('oauth_accounts', function (Blueprint $table) {
            $table->string('email')->nullable()->after('username');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('oauth_accounts') || ! Schema::hasColumn('oauth_accounts', 'email')) {
            return;
        }

        Schema::table('oauth_accounts', function (Blueprint $table) {
            $table->dropColumn('email');
        });
    }
};
