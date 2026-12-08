<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Xəritə savaşı: oyunçuların yaratdığı komandalar, bölgələrdə həftəlik güc, bölgənin sahibi,
 * oyunçuların həftəlik töhfəsi, "tutdu" hadisələri (canlı lent üçün) və həftənin yekunu.
 * week — həftənin bazar ertəsi (Bakı vaxtı ilə), Y-m-d.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('map_teams', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->char('color', 7);
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('map_team_id')->nullable()->after('points')->constrained('map_teams')->nullOnDelete();
            $table->timestamp('map_team_joined_at')->nullable()->after('map_team_id');
        });

        // bölgədə komandanın bu həftəki gücü
        Schema::create('map_power', function (Blueprint $table) {
            $table->id();
            $table->date('week');
            $table->string('region', 20);
            $table->foreignId('team_id')->constrained('map_teams')->cascadeOnDelete();
            $table->unsignedInteger('power')->default(0);
            $table->timestamps();
            $table->unique(['week', 'region', 'team_id']);
        });

        // bölgənin bu həftəki sahibi (bərabər gücdə köhnə sahib qalır)
        Schema::create('map_owners', function (Blueprint $table) {
            $table->id();
            $table->date('week');
            $table->string('region', 20);
            $table->foreignId('team_id')->constrained('map_teams')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['week', 'region']);
        });

        // oyunçunun həftəlik töhfəsi (aktivlər cədvəli və mükafat üçün)
        Schema::create('map_contributions', function (Blueprint $table) {
            $table->id();
            $table->date('week');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('map_teams')->nullOnDelete();
            $table->unsignedInteger('power')->default(0);
            $table->unsignedInteger('attacks')->default(0);
            $table->timestamps();
            $table->unique(['week', 'user_id', 'team_id']);
            $table->index(['week', 'power']);
        });

        // "X komandası Gəncəni tutdu"
        Schema::create('map_events', function (Blueprint $table) {
            $table->id();
            $table->date('week');
            $table->string('region', 20);
            $table->foreignId('team_id')->constrained('map_teams')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
        });

        // həftənin yekunu: bir dəfə yazılır (mükafatlar ikinci dəfə verilmir)
        Schema::create('map_week_results', function (Blueprint $table) {
            $table->id();
            $table->date('week')->unique();
            $table->string('winner_name', 40)->nullable(); // komanda sonra silinsə də adı qalsın
            $table->char('winner_color', 7)->nullable();
            $table->unsignedSmallInteger('regions')->default(0);
            $table->timestamps();
        });

        // komandaya qoşulma sorğusu: oyunçu üzvün dəvət linki ilə gəlir, sorğunu yalnız həmin dəvətçi təsdiqləyir
        Schema::create('map_join_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('map_teams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();    // qoşulmaq istəyən
            $table->foreignId('inviter_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 10)->default('pending')->index();        // pending | approved | rejected
            $table->timestamps();
            $table->index(['inviter_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_join_requests');
        Schema::dropIfExists('map_week_results');
        Schema::dropIfExists('map_events');
        Schema::dropIfExists('map_contributions');
        Schema::dropIfExists('map_owners');
        Schema::dropIfExists('map_power');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('map_team_id');
            $table->dropColumn('map_team_joined_at');
        });
        Schema::dropIfExists('map_teams');
    }
};
