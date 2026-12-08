<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Xəritə savaşı: komandadan çıxan oyunçu yeni komandaya yalnız növbəti həftə qoşula bilər */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('map_left_at')->nullable()->after('map_team_joined_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('map_left_at');
        });
    }
};
