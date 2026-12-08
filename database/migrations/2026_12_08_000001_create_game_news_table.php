<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Oyunlar səhifəsindəki nazik xəbər lenti: admin qısa xəbər/elan yazır, istəsə link və bitmə vaxtı qoyur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_news', function (Blueprint $table) {
            $table->id();
            $table->string('text', 200);
            $table->string('link', 255)->nullable();          // basanda açılan ünvan (sayt daxili /... və ya https://...)
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0); // kiçik rəqəm əvvəl göstərilir
            $table->timestamp('ends_at')->nullable();         // bu vaxtdan sonra özü gizlənir
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_news');
    }
};
