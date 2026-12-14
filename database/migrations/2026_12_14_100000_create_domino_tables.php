<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Onlayn domino: dəvətlər və oyunlar (Nərd sistemi ilə eyni quruluş).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domino_invites', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('from_user_id')->index();
            $table->unsignedBigInteger('to_user_id')->index();
            $table->string('status')->default('pending'); // pending | accepted | declined | cancelled
            $table->unsignedBigInteger('match_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('domino_matches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('player0_id')->index(); // dəvət edən
            $table->unsignedBigInteger('player1_id')->index(); // dəvəti qəbul edən
            $table->string('status')->default('playing')->index(); // playing | finished
            $table->longText('state')->nullable();                 // DominoRules vəziyyəti (JSON)
            $table->unsignedInteger('version')->default(0);
            $table->tinyInteger('winner')->nullable();             // 0 / 1
            $table->string('end_reason')->nullable();              // finished | resigned | left
            $table->timestamp('player0_seen_at')->nullable();
            $table->timestamp('player1_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domino_matches');
        Schema::dropIfExists('domino_invites');
    }
};
