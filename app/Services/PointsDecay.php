<?php

namespace App\Services;

use App\Models\PointLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Qum saatı": balansdakı xal zamanla azalır — hər 24 saatda config('games.points_decay_per_day') xal (defolt 1),
 * sıfıra qədər. Xal yığılıb qalmasın, tez xərclənsin deyə.
 *
 * Bütün sayt üzrə hesablanır: son azalmanın vaxtı keşdə saxlanır; run() o vaxtdan keçən müddətə düşən xalı
 * (0,001 dəqiqliyi ilə) hamının balansından çıxır və tarixçəyə gündə bir sətir ("Qum saatı") yazır.
 * Ofisiantlara (onların xalı pula çevrilir) və adminlərə aid deyil.
 * Brauzer ekranda rəqəmi həmin vaxtdan canlı azaldır (state()).
 */
class PointsDecay
{
    private const KEY = 'points:decay:at';

    /** gündə neçə xal azalır; 0 — söndürülüb */
    public static function perDay(): float
    {
        return max(0.0, (float) config('games.points_decay_per_day', 1));
    }

    /** Bu istifadəçinin balansı azalırmı? */
    public static function applies(?User $user): bool
    {
        return $user && self::perDay() > 0 && ! $user->is_admin && $user->type !== User::TYPE_WAITER;
    }

    /** Brauzer üçün: son azalmanın vaxtı (unix ms) və gündəlik sürət */
    public static function state(): array
    {
        $at = (float) (Cache::get(self::KEY) ?: microtime(true));

        return ['at' => (int) round($at * 1000), 'now' => (int) round(microtime(true) * 1000), 'perDay' => self::perDay()];
    }

    /** Keçən müddətə düşən xalı balanslardan çıxır. Qaytarır: neçə xal çıxıldı (hər balansdan) */
    public static function run(): float
    {
        $rate = self::perDay();
        if ($rate <= 0) {
            Cache::forget(self::KEY);

            return 0.0;
        }

        $lock = Cache::lock('points:decay:lock', 60);
        if (! $lock->get()) {
            return 0.0;
        }
        try {
            $now = microtime(true);
            $at = Cache::get(self::KEY);
            if (! $at || $at > $now) {
                Cache::forever(self::KEY, $now); // ilk dəfə: saat buradan işləməyə başlayır

                return 0.0;
            }
            $secondsPerUnit = 86.4 / $rate;                     // 0,001 xal neçə saniyəyə azalır
            $units = (int) floor(($now - $at) / $secondsPerUnit);
            if ($units < 1) {
                return 0.0;
            }
            $amount = $units / 1000;

            self::subtract($amount);
            // vaxtı tam çıxılan hissə qədər irəli çəkirik — qalıq itmir
            Cache::forever(self::KEY, $at + $units * $secondsPerUnit);

            return $amount;
        } finally {
            $lock->release();
        }
    }

    private static function subtract(float $amount): void
    {
        $today = now()->timezone('Asia/Baku')->toDateString();

        User::where('points', '>', 0)->where('is_admin', false)
            ->where(fn ($q) => $q->whereNull('type')->orWhere('type', '!=', User::TYPE_WAITER))
            ->select(['id', 'points'])->chunkById(500, function ($users) use ($amount, $today) {
                DB::transaction(function () use ($users, $amount, $today) {
                    foreach ($users as $u) {
                        $cut = round(min((float) $u->points, $amount), 3);
                        if ($cut <= 0) {
                            continue;
                        }
                        User::whereKey($u->id)->update(['points' => DB::raw('IF(points > ' . $cut . ', points - ' . $cut . ', 0)')]);

                        // tarixçədə gündə bir sətir: bu günün sətri varsa ona əlavə edilir
                        $log = PointLog::where(['user_id' => $u->id, 'source' => 'decay'])
                            ->where('meta->day', $today)->latest('id')->first();
                        if ($log) {
                            $log->update(['amount' => round($log->amount - $cut, 3)]);
                        } else {
                            Points::log($u->id, -$cut, 'decay', ['day' => $today]);
                        }
                    }
                });
            });
    }
}
