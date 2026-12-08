<?php

namespace App\Services;

use App\Models\GameResult;
use App\Models\PointLog;
use App\Models\User;
use App\Models\WheelSpin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ana səhifədəki "Saytda indi" canlı lenti: kim hansı oyunda nə qazandı, kim bizə qoşuldu.
 * Adlar qısa göstərilir (User::short_name), kupon kodu, çek məbləği kimi şəxsi məlumat göstərilmir.
 * Admin və ofisiant hesabları lentə düşmür. Nəticə bir neçə saniyə keşdə saxlanılır — hamı eyni siyahını soruşur.
 */
class ActivityFeed
{
    public const LIMIT = 12;

    /** Lent neçə gün geriyə baxır */
    public const DAYS = 7;

    /** Bir oyunun ardıcıl xal sətirləri (məs. Bilik Yarışının hər mərhələsi) bu qədər dəqiqə içində birləşir */
    public const MERGE_MINUTES = 15;

    /** Lentdə göstərilən xal mənbələri (admin düzəlişi, ofisiant, marketdə xərclənən xal göstərilmir) */
    private const POINT_TEXTS = [
        'quiz' => 'Bilik Yarışında :x xal qazandı',
        'stack' => 'Stəkan qülləsində :x xal qazandı',
        'sufre' => '«Süfrəni doldur» oyununda :x xal qazandı',
        'referral' => 'dostlarını dəvət edib :x xal qazandı',
        'instagram' => 'Instagramda bizi izləyib :x xal qazandı',
        'receipt' => 'cashback ilə :x xal qazandı',
        'map' => 'Xəritə savaşında :x xal qazandı',
    ];

    private const PRIZE_TEXTS = [
        'wheel' => ['Çarx oyununda «:p» qazandı', 'fa fa-dharmachakra'],
        'stack' => ['Stəkan qülləsində «:p» qazandı', 'fa fa-layer-group'],
        'sufre' => ['«Süfrəni doldur» oyununda «:p» qazandı', 'fa fa-mug-hot'],
        'claw' => ['Hədiyyə Kranından «:p» götürdü', 'fa fa-hand-rock'],
        'nard' => ['nərddə günün qalibi oldu — «:p»', 'fa fa-trophy'],
        'market' => ['Hədiyyə marketindən «:p» aldı', 'fa fa-gift'],
    ];

    public const CACHE_KEY = 'activity-feed';

    /** Ən yeni hadisələr, yenidən köhnəyə */
    public static function recent(): array
    {
        return Cache::remember(self::CACHE_KEY, 10, fn () => self::build()->all());
    }

    public static function build(): Collection
    {
        $since = now()->subDays(self::DAYS);

        return collect()
            ->merge(self::prizes($since))
            ->merge(self::points($since))
            ->merge(self::nardWins($since))
            ->merge(self::mapCaptures($since))
            ->merge(self::joined($since))
            ->sortByDesc('ts')
            ->take(self::LIMIT)
            ->values()
            ->map(fn (array $e) => array_diff_key($e, ['ts' => 1]));
    }

    private static function prizes(Carbon $since): Collection
    {
        return WheelSpin::query()
            ->whereNotNull('code')
            ->whereIn('game', array_keys(self::PRIZE_TEXTS))
            ->where('created_at', '>=', $since)
            ->whereHas('user', fn ($q) => self::guests($q))
            ->with('user:id,name')
            ->latest('id')->limit(self::LIMIT)
            ->get()
            ->map(fn (WheelSpin $s) => self::entry(
                'w' . $s->id,
                $s->user,
                str_replace(':p', $s->prize_label, self::PRIZE_TEXTS[$s->game][0]),
                self::PRIZE_TEXTS[$s->game][1],
                $s->created_at,
                true,
            ));
    }

    private static function points(Carbon $since): Collection
    {
        $rows = PointLog::query()
            ->whereIn('source', array_keys(self::POINT_TEXTS))
            ->where('amount', '>', 0)
            ->where('created_at', '>=', $since)
            ->whereHas('user', fn ($q) => self::guests($q))
            ->with('user:id,name')
            ->latest('id')->limit(self::LIMIT * 4)
            ->get();

        // eyni oyunçunun eyni oyundakı ardıcıl xalları bir sətir olur: "Bilik Yarışında 1,25 xal qazandı"
        $groups = [];
        foreach ($rows as $log) { // yenidən köhnəyə
            $key = $log->user_id . '|' . $log->source;
            $g = $groups[$key] ?? null;
            if ($g && $g['oldest']->diffInMinutes($log->created_at, true) <= self::MERGE_MINUTES) {
                $groups[$key]['amount'] += $log->amount;
                $groups[$key]['oldest'] = $log->created_at;
                continue;
            }
            if ($g) {
                $groups[$key . '|' . $g['log']->id] = $g; // köhnə qrup bağlandı, yeri saxlanılır
            }
            $groups[$key] = ['log' => $log, 'amount' => $log->amount, 'oldest' => $log->created_at];
        }

        return collect($groups)->map(fn (array $g) => self::entry(
            'p' . $g['log']->id,
            $g['log']->user,
            str_replace(':x', Referrals::format($g['amount']), self::POINT_TEXTS[$g['log']->source]),
            PointLog::iconClass($g['log']->source),
            $g['log']->created_at,
        ))->values();
    }

    private static function nardWins(Carbon $since): Collection
    {
        return GameResult::query()
            ->where('game', 'nard')->where('won', true)
            ->where('created_at', '>=', $since)
            ->whereHas('user', fn ($q) => self::guests($q))
            ->with('user:id,name')
            ->latest('id')->limit(self::LIMIT)
            ->get()
            ->map(fn (GameResult $r) => self::entry(
                'n' . $r->id,
                $r->user,
                $r->mars ? 'nərddə mars ilə qalib gəldi' : 'nərddə qalib gəldi',
                'fa fa-dice',
                $r->created_at,
            ));
    }

    /** Xəritə savaşı: "«Kabab» komandası üçün Gəncəni tutdu" */
    private static function mapCaptures(Carbon $since): Collection
    {
        if (! config('games.map.enabled', true)) {
            return collect();
        }

        return DB::table('map_events as e')
            ->join('map_teams as t', 't.id', '=', 'e.team_id')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.created_at', '>=', $since)
            ->where('u.is_admin', false)
            ->orderByDesc('e.id')->limit(self::LIMIT)
            ->get(['e.id', 'e.region', 'e.created_at', 't.name as team', 'u.name'])
            ->map(fn ($e) => self::entry(
                'm' . $e->id,
                new User(['name' => $e->name]),
                '«' . $e->team . '» komandası üçün ' . (MapWar::REGIONS[$e->region][1] ?? $e->region) . ' tutdu',
                'fa fa-flag',
                Carbon::parse($e->created_at),
            ));
    }

    /** Hesabını təsdiqləyən yeni istifadəçilər */
    private static function joined(Carbon $since): Collection
    {
        return self::guests(User::query())
            ->where(fn ($q) => $q->where('phone_verified_at', '>=', $since)->orWhere('email_verified_at', '>=', $since))
            ->latest('id')->limit(self::LIMIT)
            ->get(['id', 'name', 'phone_verified_at', 'email_verified_at'])
            ->map(function (User $u) {
                $at = collect([$u->phone_verified_at, $u->email_verified_at])->filter()->min();

                return self::entry('u' . $u->id, $u, 'bizə qoşuldu', 'fa fa-user-plus', $at);
            });
    }

    /** Lentdə yalnız qonaqlar: admin və ofisiantlar görünmür (xal liderlərindəki kimi) */
    private static function guests($query)
    {
        return $query->where('is_admin', false)
            ->where(fn ($q) => $q->where('type', User::TYPE_GUEST)->orWhereNull('type'));
    }

    private static function entry(string $id, ?User $user, string $text, string $icon, Carbon $at, bool $prize = false): array
    {
        return [
            'id' => $id,
            'name' => $user?->short_name ?? 'Oyunçu',
            'text' => $text,
            'icon' => $icon,
            'prize' => $prize,
            'at' => $at->toIso8601String(),
            'ts' => $at->getTimestamp(),
        ];
    }
}
