<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Çek cashback-i: qonaq restoran hesabının çekinin şəklini yükləyir, admin məbləği təsdiqləyir —
 * məbləğin faizi (config/receipts.php) xal kimi balansa yazılır. Rədd edilsə, səbəbi qonağa göstərilir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('image_path');
            $table->char('image_hash', 40)->index();               // eyni şəkil ikinci dəfə yüklənməsin (sha1)
            $table->decimal('amount_claimed', 10, 2)->nullable();  // qonağın yazdığı məbləğ (köməkçi)
            $table->decimal('amount', 10, 2)->nullable();          // adminin təsdiqlədiyi məbləğ
            $table->string('receipt_no', 40)->nullable()->index(); // çekin nömrəsi — eyni çekə iki dəfə xal verilməsin
            $table->string('status', 10)->default('pending')->index(); // pending | approved | rejected
            $table->decimal('points', 8, 3)->nullable();           // təsdiqlənəndə yazılan xal
            $table->string('reject_reason', 200)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
