<?php

namespace App\Services;

use App\Models\PointLog;
use App\Models\User;

/**
 * Xal tarixçəsi: balans dəyişəndə çağırılır (balansı dəyişən tranzaksiyanın içində).
 * Mənbələr: referral | quiz | stack | market | instagram | admin (PointLog::SOURCES).
 */
class Points
{
    public static function log(int $userId, float $amount, string $source, array $meta = [], ?int $relatedUserId = null, ?int $adminId = null, ?string $note = null): void
    {
        if (abs($amount) < 0.0005) {
            return;
        }
        PointLog::create([
            'user_id' => $userId,
            'amount' => round($amount, 3),
            'source' => $source,
            'related_user_id' => $relatedUserId,
            'admin_id' => $adminId,
            'meta' => $meta ?: null,
            'note' => $note !== null ? mb_substr($note, 0, 200) : null,
        ]);

        if ($amount > 0 && $source !== 'waiter_reward') {
            self::payWaiterReward($userId);
        }
    }

    /**
     * Ofisiantın balansı config('games.waiter_reward_points') xala (10) çatıbsa — restoran ona
     * config('games.waiter_reward_azn') AZN (10) mükafat verir: hər tam 10 xal balansdan çıxılır və
     * tarixçəyə "Restoran mükafatı" kimi yazılır. Qaytarır: verilən mükafat (AZN), yoxdursa 0.
     */
    public static function payWaiterReward(int $userId): float
    {
        $threshold = (float) config('games.waiter_reward_points', 10);
        if ($threshold <= 0) {
            return 0.0;
        }
        $user = User::whereKey($userId)->lockForUpdate()->first(['id', 'type', 'is_admin', 'points']);
        if (! $user || $user->is_admin || $user->type !== User::TYPE_WAITER) {
            return 0.0;
        }
        $times = (int) floor(((float) $user->points + 0.0005) / $threshold);
        if ($times < 1) {
            return 0.0;
        }
        $points = round($times * $threshold, 3);
        $azn = round($times * (float) config('games.waiter_reward_azn', 10), 2);

        User::whereKey($userId)->decrement('points', $points);
        self::log($userId, -$points, 'waiter_reward', ['points' => $points, 'azn' => $azn, 'times' => $times]);

        return $azn;
    }

    /**
     * Son config('games.stage_points_cooldown_hours') saatda (defolt 48) bu mənbədən xal verilmiş mərhələlər —
     * həmin mərhələlərə görə xal hələ təkrar verilmir. $metaKey — tarixçədə mərhələnin saxlandığı açar (tier, stage).
     */
    public static function recentStages(int $userId, string $source, string $metaKey): array
    {
        $since = now()->subHours((int) config('games.stage_points_cooldown_hours', 48));

        return PointLog::where('user_id', $userId)->where('source', $source)->where('created_at', '>=', $since)
            ->get(['meta'])->map(fn ($l) => (int) ($l->meta[$metaKey] ?? 0))->filter()->unique()->values()->all();
    }

    /** Bu mənbədən nə vaxtsa xal verilmiş bütün mərhələlər (müddətsiz — hər mərhələyə görə xal bir dəfə) */
    public static function rewardedStages(int $userId, string $source, string $metaKey): array
    {
        return PointLog::where('user_id', $userId)->where('source', $source)
            ->get(['meta'])->map(fn ($l) => (int) ($l->meta[$metaKey] ?? 0))->filter()->unique()->values()->all();
    }

    /**
     * İstifadəçinin tarixçəsi: son qeydlər, mənbələr üzrə yekun və tarixçədən əvvəlki xallar
     * (balans − bütün qeydlərin cəmi: oyunlardan gələn köhnə xallar heç yerdə saxlanmayıb).
     */
    public static function history(User $user, int $limit = 100): array
    {
        $logs = PointLog::where('user_id', $user->id)->with(['related:id,name', 'admin:id,name'])
            ->latest('created_at')->latest('id')->limit($limit)->get();
        $totals = PointLog::where('user_id', $user->id)->selectRaw('source, SUM(amount) as total, COUNT(*) as cnt')
            ->groupBy('source')->get()->keyBy('source');
        $sum = (float) $totals->sum('total');
        $before = round((float) $user->points - $sum, 3);

        return [
            'logs' => $logs,
            'totals' => collect(PointLog::SOURCES)->keys()
                ->filter(fn ($s) => isset($totals[$s]))
                ->mapWithKeys(fn ($s) => [$s => ['total' => round((float) $totals[$s]->total, 3), 'count' => (int) $totals[$s]->cnt]])->all(),
            'before' => abs($before) < 0.0005 ? 0.0 : $before,
            'count' => (int) $totals->sum('cnt'),
        ];
    }
}
