<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WheelSpin;
use App\Support\DailyPrize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Hədiyyə Kranı: şansa bağlı deyil — hər şarın içindəki hədiyyə (dumanlı) görünür, oyunçu nəyi tutacağını özü seçir.
 *
 * Maşın: hər oyunçunun bu gün üçün öz şar dəsti var ([şarın nömrəsi, hədiyyə açarı], aşağıdan yuxarı sıra ilə) —
 * serverdə saxlanılır (təsdiqlənmiş istifadəçidə günün raundunda, qonaqda sessiyada). Tutulan şar maşından çıxır.
 *
 * Gedişat (cəhd sayı, hədiyyə və kod serverdədir):
 *  1) "basla" — çəngəl düşür: bir cəhd sayılır, bir dəfəlik açar (token) verilir;
 *  2) "ac"    — şar çıxışa düşdü: açar + şarın nömrəsi; hədiyyə həmin şarın içindəkidir (təsadüf yoxdur);
 *  3) "gotur" — son hədiyyə üçün kod yaranır, günün raundu bağlanır. Yenidən oynasa, əvvəlki hədiyyə itir.
 * Qiymətli hədiyyələrin gündəlik ehtiyatı var (config('games.claw.daily_stock')) — bitəndə maşına qoyulmur.
 * Təsdiqlənməmiş istifadəçi və qonaq sınaq rejimində oynayır — kod verilmir.
 */
class ClawController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $verified = $user && $user->isVerified();

        // əyləncə rejimində maşın boşaldılıbsa — yenidən doldurulur
        $balls = $this->machine($request);
        if (count($balls) < (int) config('games.claw.refill_below', 12)) {
            $this->saveMachine($request, $this->newMachine());
        }

        return view('frontend.games.claw', [
            'verified' => $verified,
            'attempts' => $this->attempts(),
            'state' => $verified ? $this->state($user->id) : null,
            'machine' => $this->machinePayload($request),
            // maşındakı hədiyyələr: neçə dənə (boş şar siyahıda deyil)
            'prizes' => collect(config('games.claw.prizes'))->where('prize', true)->values(),
        ]);
    }

    /** Çəngəl düşür: cəhd sayılır və şarı açmaq üçün bir dəfəlik açar verilir */
    public function start(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = Str::random(32);

        if (! $user || ! $user->isVerified()) {
            $request->session()->put('claw_demo', ['token' => $token, 'at' => microtime(true)]);

            return response()->json(['token' => $token, 'demo' => true, 'machine' => $this->machinePayload($request)]);
        }

        return DB::transaction(function () use ($request, $user, $token) {
            User::whereKey($user->id)->lockForUpdate()->first(); // eyni anda iki cəhd olmasın
            $state = $this->state($user->id);

            // Bu gün hədiyyə artıq götürülüb (kranda və ya Çarx oyununda) — əyləncə üçün oynaya bilər:
            // cəhd sayılmır, şar açılır, amma hədiyyə verilmir
            if ($state['fun']) {
                $request->session()->put('claw_demo', ['token' => $token, 'at' => microtime(true)]);

                return response()->json(['token' => $token, 'demo' => false, 'fun' => true, 'state' => $state, 'machine' => $this->machinePayload($request)]);
            }
            if ($state['attemptsLeft'] <= 0) {
                return response()->json(['message' => 'Bu gün üçün cəhdləriniz bitdi. Sabah yenə gəlin!', 'state' => $state], 429);
            }

            $round = $this->round($user->id);
            $round['count']++;
            $round['last'] = null;                                   // yeni cəhd — götürülməmiş hədiyyə itir
            $round['token'] = ['value' => $token, 'at' => microtime(true)];
            $this->saveRound($user->id, $round);

            return response()->json(['token' => $token, 'demo' => false, 'state' => $this->state($user->id), 'machine' => $this->machinePayload($request)]);
        });
    }

    /** Şar çıxışa düşdü: hədiyyə həmin şarın içindəkidir (şar maşından çıxır) */
    public function open(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:32'],
            'ball' => ['required', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $minSeconds = (float) config('games.claw.min_seconds_per_attempt', 1.5);

        // sınaq (qonaq) və əyləncə (bu gün hədiyyə götürülüb) cəhdləri — hədiyyəsiz
        $demo = $request->session()->get('claw_demo');
        if ($demo && hash_equals($demo['token'], $data['token'])) {
            $request->session()->forget('claw_demo');
            if (microtime(true) - $demo['at'] < $minSeconds) {
                return response()->json(['message' => 'Cəhd tapılmadı.'], 422);
            }
            $balls = $this->machine($request);
            $key = $this->removeBall($balls, (int) $data['ball']);
            if ($key === null) {
                return response()->json(['message' => 'Şar tapılmadı. Səhifəni yeniləyin.'], 422);
            }
            $this->saveMachine($request, $balls);
            $p = $this->ballKind($key);
            $verified = $user && $user->isVerified();

            return response()->json(['label' => $p['label'], 'prize' => (bool) $p['prize'], 'demo' => ! $verified, 'fun' => $verified]
                + ($verified ? ['state' => $this->state($user->id)] : []));
        }
        if (! $user || ! $user->isVerified()) {
            return response()->json(['message' => 'Cəhd tapılmadı.'], 422);
        }

        return DB::transaction(function () use ($request, $user, $data, $minSeconds) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $this->machine($request); // maşın hələ yaradılmayıbsa
            $round = $this->round($user->id);
            $t = $round['token'];

            // açar bu cəhdə aid olmalı, bir dəfə işləməli və çəngəlin hərəkətinə vaxt keçməlidir
            if (! $t || ! hash_equals($t['value'], $data['token']) || microtime(true) - $t['at'] < $minSeconds) {
                return response()->json(['message' => 'Cəhd tapılmadı.', 'state' => $this->state($user->id)], 422);
            }
            // şar bu oyunçunun maşınında olmalıdır
            $balls = (array) ($round['balls'] ?? []);
            $key = $this->removeBall($balls, (int) $data['ball']);
            if ($key === null) {
                return response()->json(['message' => 'Şar tapılmadı. Səhifəni yeniləyin.', 'state' => $this->state($user->id)], 422);
            }

            $p = $this->ballKind($key);
            $round['balls'] = $balls;
            $round['token'] = null;
            $round['last'] = ['key' => $p['key'], 'label' => $p['label']];
            $this->saveRound($user->id, $round);

            return response()->json(['label' => $p['label'], 'prize' => (bool) $p['prize'], 'demo' => false, 'state' => $this->state($user->id)]);
        });
    }

    /** "Hədiyyəni götür": son açılan şarın hədiyyəsi üçün kod yaradır və günü bağlayır */
    public function claim(Request $request): JsonResponse
    {
        $user = $request->user();

        return DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $state = $this->state($user->id);
            if ($state['claimed']) {
                return response()->json(['state' => $state]); // artıq götürülüb — eyni kodu qaytarırıq
            }
            if ($state['blockedBy']) {
                return response()->json(['message' => $state['blockedMessage'], 'state' => $state], 422);
            }

            $round = $this->round($user->id);
            $last = $round['last'];
            if (! $last || ! $this->isPrize($last['key'])) {
                return response()->json(['message' => 'Götürüləcək hədiyyə yoxdur. Şar tutun.', 'state' => $state], 422);
            }
            // bu arada günün ehtiyatını başqası götürübsə
            if ($this->stockLeft($last['key']) <= 0) {
                return response()->json(['message' => $last['label'] . ' bu gün bitdi. Sabah yenə gəlin!', 'state' => $state], 422);
            }
            $this->takeStock($last['key']);

            $spin = WheelSpin::create([
                'user_id' => $user->id,
                'game' => 'claw',
                'prize_key' => $last['key'],
                'prize_label' => $last['label'],
                'code' => WheelSpin::newCode(),
                'spun_on' => $this->today(),
                'expires_at' => now()->addMinutes((int) config('games.claw.code_valid_minutes', 10)),
            ]);

            $round['last'] = null;
            // kupon istifadə olunub və ya vaxtı keçib silinsə də, "bu gün götürülüb" qeydi gün sonunadək qalır
            $round['claimed'] = $this->payload($spin);
            $this->saveRound($user->id, $round);

            return response()->json(['state' => $this->state($user->id)]);
        });
    }

    /**
     * "Hədiyyəsiz davam et": son cəhddə çıxan hədiyyədən imtina. Hədiyyə itir, kod yaranmır,
     * oyunçu əyləncə rejiminə keçir (bu gün cəhd qalmayıb). Cəhd qalıbsa, imtinaya ehtiyac yoxdur —
     * növbəti cəhd onsuz da əvvəlki hədiyyəni silir.
     */
    public function decline(Request $request): JsonResponse
    {
        $user = $request->user();

        return DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $state = $this->state($user->id);
            if ($state['claimed'] || ! $state['last'] || ! $state['last']['prize'] || $state['attemptsLeft'] > 0) {
                return response()->json(['message' => 'İmtina ediləcək hədiyyə yoxdur.', 'state' => $state], 422);
            }

            $round = $this->round($user->id);
            $round['last'] = null;
            $this->saveRound($user->id, $round);

            return response()->json(['state' => $this->state($user->id)]);
        });
    }

    /* ---------------------------------------------------------------- */

    /** Bu günün vəziyyəti: neçə cəhd qalıb, son açılan şar, götürülmüş hədiyyə */
    private function state(int $userId): array
    {
        $spin = WheelSpin::where('game', 'claw')->where('user_id', $userId)
            ->whereDate('spun_on', $this->today())->whereNotNull('code')->latest('id')->first();
        $round = $this->round($userId);

        $claimed = $spin ? $this->payload($spin) : ($round['claimed'] ?? null);
        if ($claimed && ! $spin) {
            $claimed['expired'] = true;
        }
        $last = $round['last'];
        // gündə yalnız bir oyunda hədiyyə: bu gün Çarx oyununda götürübsə, kranda yalnız əyləncə üçün oynayır
        $blockedBy = $claimed ? null : DailyPrize::claimedElsewhere($userId, 'claw');

        $left = $claimed || $blockedBy ? 0 : max(0, $this->attempts() - $round['count']);
        // cəhdlər hədiyyəsiz bitib (götürülməmiş hədiyyə gözləmir) — əyləncə üçün oynaya bilər
        $outOfAttempts = ! $claimed && ! $blockedBy && $left <= 0 && ! ($last && $this->isPrize($last['key']));

        return [
            'attempts' => $this->attempts(),
            'attemptsLeft' => $left,
            'last' => $last && ! $claimed && ! $blockedBy ? ['label' => $last['label'], 'prize' => $this->isPrize($last['key'])] : null,
            'claimed' => $claimed,
            'blockedBy' => $blockedBy,
            'blockedMessage' => $blockedBy ? DailyPrize::message($blockedBy) : null,
            // əyləncə rejimi: limitsiz oynamaq olar, hədiyyəsiz — hədiyyə götürülüb və ya cəhdlər bitib
            'fun' => (bool) ($claimed || $blockedBy || $outOfAttempts),
            'funReason' => $claimed ? 'claimed' : ($blockedBy ? 'blocked' : ($outOfAttempts ? 'attempts' : null)),
        ];
    }

    private function payload(WheelSpin $spin): array
    {
        return [
            'label' => $spin->prize_label,
            'code' => $spin->code,
            'expires' => $spin->expires_at?->timezone('Asia/Baku')->format('d.m.Y H:i'),
            'claimed_at' => $spin->created_at?->timezone('Asia/Baku')->format('d.m.Y H:i'),
            'min_bill' => WheelSpin::minBill('claw'), // kuponda: minimal masa hesabı (AZN)
            // istifadə olunmuş kod da artıq keçərli deyil (silinmir, admin paneldə saxlanılır)
            'expired' => $spin->status() !== WheelSpin::ACTIVE,
            'used' => $spin->status() === WheelSpin::USED,
        ];
    }

    /* ---------- maşın: şarlar və içindəkilər ---------- */

    /**
     * Yeni maşın: config('games.claw.prizes')-dəki sayda şar, aşağıdan yuxarı sıra ilə — əvvəl "bottom" (qiymətlilər,
     * qalağın dibinə düşür), sonra "any" (qarışıq), sonda "top". Günün ehtiyatı bitmiş hədiyyə boş şarla əvəz olunur.
     * Qaytarır: [[nömrə, açar], ...]
     */
    private function newMachine(): array
    {
        $empty = collect(config('games.claw.prizes'))->firstWhere('prize', false)['key'] ?? 'claw_empty';
        $groups = ['bottom' => [], 'any' => [], 'top' => []];
        foreach (config('games.claw.prizes') as $p) {
            $key = $p['prize'] && $this->stockLeft($p['key']) <= 0 ? $empty : $p['key'];
            $place = isset($groups[$p['place'] ?? 'any']) ? $p['place'] : 'any';
            for ($i = 0; $i < (int) ($p['count'] ?? 0); $i++) {
                $groups[$place][] = $key;
            }
        }
        shuffle($groups['bottom']);
        shuffle($groups['any']);
        shuffle($groups['top']);
        $balls = [];
        foreach (array_merge($groups['bottom'], $groups['any'], $groups['top']) as $i => $key) {
            $balls[] = [$i + 1, $key];
        }

        return $balls;
    }

    /** Bu oyunçunun maşını (yoxdursa yaradılır): təsdiqlənmiş istifadəçidə günün raundunda, qonaqda sessiyada */
    private function machine(Request $request): array
    {
        $user = $request->user();
        if ($user && $user->isVerified()) {
            $balls = $this->round($user->id)['balls'];
        } else {
            $m = $request->session()->get('claw_machine');
            $balls = $m && ($m['day'] ?? null) === $this->today() ? $m['balls'] : null;
        }
        if (! is_array($balls)) {
            $balls = $this->newMachine();
            $this->saveMachine($request, $balls);
        }

        return $balls;
    }

    private function saveMachine(Request $request, array $balls): void
    {
        $user = $request->user();
        if ($user && $user->isVerified()) {
            $round = $this->round($user->id);
            $round['balls'] = array_values($balls);
            $this->saveRound($user->id, $round);
        } else {
            $request->session()->put('claw_machine', ['day' => $this->today(), 'balls' => array_values($balls)]);
        }
    }

    /** Şarı maşından çıxarır; qaytarır: onun içindəkinin açarı (şar yoxdursa null) */
    private function removeBall(array &$balls, int $id): ?string
    {
        foreach ($balls as $i => $b) {
            if ((int) $b[0] === $id) {
                array_splice($balls, $i, 1);

                return (string) $b[1];
            }
        }

        return null;
    }

    /** Şarın içindəki: config-dəki hədiyyə; günün ehtiyatı bu arada bitibsə — hədiyyəsiz */
    private function ballKind(string $key): array
    {
        $p = collect(config('games.claw.prizes'))->firstWhere('key', $key)
            ?? ['key' => $key, 'label' => 'Boş şar', 'prize' => false];
        if ($p['prize'] && $this->stockLeft($key) <= 0) {
            return ['key' => 'claw_sold_out', 'label' => $p['label'] . ' — bu gün bitib', 'prize' => false];
        }

        return $p;
    }

    /** Brauzer üçün: hədiyyə növləri və şarlar ([nömrə, növün indeksi]) */
    private function machinePayload(Request $request): array
    {
        $kinds = collect(config('games.claw.prizes'))->values();
        $index = $kinds->pluck('key')->flip();

        return [
            'kinds' => $kinds->map(fn ($p) => ['label' => $p['label'], 'icon' => $p['icon'] ?? '', 'prize' => (bool) $p['prize'], 'place' => $p['place'] ?? 'any'])->all(),
            'balls' => collect($this->machine($request))->map(fn ($b) => [(int) $b[0], (int) ($index[$b[1]] ?? 0)])->all(),
        ];
    }

    /** Bu gün bütün restoran üzrə bu hədiyyədən daha neçə dənə verilə bilər (limitsizdirsə — çox böyük ədəd) */
    private function stockLeft(string $key): int
    {
        $limit = config("games.claw.daily_stock.{$key}");
        if ($limit === null) {
            return PHP_INT_MAX;
        }

        return max(0, (int) $limit - (int) Cache::get($this->stockKey($key), 0));
    }

    private function takeStock(string $key): void
    {
        if (config("games.claw.daily_stock.{$key}") === null) {
            return;
        }
        $k = $this->stockKey($key);
        Cache::put($k, (int) Cache::get($k, 0) + 1, now('Asia/Baku')->endOfDay());
    }

    private function stockKey(string $key): string
    {
        return "claw_stock:{$key}:" . $this->today();
    }

    private function isPrize(string $key): bool
    {
        return (bool) (collect(config('games.claw.prizes'))->firstWhere('key', $key)['prize'] ?? false);
    }

    private function attempts(): int
    {
        return max(1, (int) config('games.claw.attempts_per_day', 3));
    }

    private function round(int $userId): array
    {
        return Cache::get($this->roundKey($userId), []) + ['count' => 0, 'last' => null, 'claimed' => null, 'token' => null, 'balls' => null];
    }

    private function saveRound(int $userId, array $round): void
    {
        Cache::put($this->roundKey($userId), $round, now('Asia/Baku')->endOfDay()); // gün bitəndə özü silinir
    }

    private function roundKey(int $userId): string
    {
        return "claw_round:{$userId}:" . $this->today();
    }

    private function today(): string
    {
        return now('Asia/Baku')->toDateString();
    }
}
