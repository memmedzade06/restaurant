<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Restoran hesabının çeki: qonaq şəklini yükləyir, admin məbləği təsdiqləyəndə faizi xal kimi yazılır */
class Receipt extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    /** Admin üçün hazır rədd səbəbləri */
    public const REJECT_REASONS = [
        'Şəkil oxunmur — çeki aydın çəkib yenidən yükləyin.',
        'Bu çek artıq yüklənib.',
        'Bu, 50 Qəpik restoranının çeki deyil.',
        'Çekin tarixi çox köhnədir.',
    ];

    protected $fillable = ['user_id', 'image_path', 'image_hash', 'amount_claimed', 'amount', 'receipt_no', 'status', 'points',
        'reject_reason', 'reviewed_by', 'reviewed_at'];

    protected $casts = [
        'amount_claimed' => 'float',
        'amount' => 'float',
        'points' => 'float',
        'reviewed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public static function percent(): float
    {
        return max(0, (float) config('receipts.percent', 5));
    }

    /** Məbləğə görə xal: 100 AZN, 5% → 5 xal */
    public static function pointsFor(float $amount): float
    {
        return round($amount * self::percent() / 100, 2);
    }

    /** Bu gün (Bakı vaxtı) yüklənmiş çeklərin sayı */
    public static function todayCount(int $userId): int
    {
        return self::where('user_id', $userId)->where('created_at', '>=', now('Asia/Baku')->startOfDay()->utc())->count();
    }

    /** Çek nömrəsi: boşluqsuz, böyük hərflə — "№ 0012 " və "0012" eyni sayılsın */
    public static function normalizeNo(?string $no): ?string
    {
        $no = strtoupper(preg_replace('~[\s№#]+~u', '', (string) $no));

        return $no !== '' ? mb_substr($no, 0, 40) : null;
    }
}
