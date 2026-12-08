<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** İstifadəçinin fəaliyyət lenti (admin üçün): girişlər, baxılan səhifələr, oyunlar, market, mesajlar */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);              // page | auth | game | market | prize | message | account
            $table->string('label', 255);
            $table->string('url', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('device', 20)->nullable(); // telefon | kompüter | planşet
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activities');
    }
};
