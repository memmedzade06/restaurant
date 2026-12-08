<?php

namespace App\Services;

use App\Http\Controllers\Frontend\MarketController;
use App\Http\Controllers\Frontend\QuizController;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\WheelSpin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * İstifadəçinin fəaliyyət lenti (admin istifadəçinin səhifəsində görür). Middleware LogActivity hər sorğudan
 * sonra describe()-i çağırır: marşrutun adına görə hadisənin mətni qurulur (oyunun nəticəsi, alınan hədiyyə və s.).
 * Baxılan səhifələr də yazılır (eyni səhifə 3 dəqiqə ərzində bir dəfə). Qeydlər KEEP_DAYS gün saxlanır.
 */
class Activity
{
    public const KEEP_DAYS = 90;

    /** səhifə baxışları: marşrut → ad (siyahıda olmayanlar ünvanı ilə yazılır) */
    private const PAGES = [
        'home' => 'Ana səhifə', 'menu' => 'Menyu', 'contact' => 'Əlaqə', 'reservations' => 'Rezervasiya',
        'market' => 'Hədiyyə marketi', 'account' => 'Hesabım', 'prizes' => 'Hədiyyələrim', 'support' => 'Mesajlar',
        'games.index' => 'Oyunlar', 'games.stack' => 'Stəkan qülləsi', 'games.wheel' => 'Çarx oyunu', 'games.nard' => 'Nərd',
        'games.sufre' => 'Süfrəni doldur', 'games.quiz' => 'Bilik Yarışı', 'games.claw' => 'Hədiyyə kranı',
        'games.map' => 'Xəritə savaşı', 'games.nard.match' => 'Nərd (onlayn oyun)', 'verify.telegram' => 'Profil təsdiqi',
    ];

    public static function log(int $userId, string $kind, string $label, ?Request $request = null): void
    {
        UserActivity::create([
            'user_id' => $userId,
            'kind' => $kind,
            'label' => Str::limit($label, 250),
            'url' => $request ? Str::limit('/' . ltrim($request->path(), '/'), 250, '') : null,
            'ip' => $request?->ip(),
            'device' => $request ? self::device((string) $request->userAgent()) : null,
        ]);
    }

    /** Sorğu bitəndən sonra: yazılmalı hadisədirsə yazır. $before — sorğudan əvvəl daxil olmuş istifadəçi (çıxış üçün) */
    public static function record(Request $request, Response $response, ?User $before): void
    {
        $user = $request->user() ?? $before;
        if (! $user) {
            return;
        }
        $status = $response->getStatusCode();
        $route = (string) optional($request->route())->getName();
        $json = str_contains((string) $response->headers->get('Content-Type'), 'json')
            ? (json_decode((string) $response->getContent(), true) ?: []) : [];

        // giriş / çıxış / qeydiyyat — marşrutun adı olmaya bilər
        if ($request->isMethod('post') && $request->is('giris') && ! $before && $request->user()) {
            self::log($user->id, 'auth', 'Sayta daxil oldu', $request);

            return;
        }
        if ($request->isMethod('post') && $request->is('qeydiyyat') && ! $before && $request->user()) {
            self::log($user->id, 'auth', 'Qeydiyyatdan keçdi', $request);

            return;
        }
        if ($route === 'google.callback' && ! $before && $request->user()) {
            self::log($user->id, 'auth', 'Google ilə sayta daxil oldu', $request);

            return;
        }
        if ($route === 'logout' && $before) {
            self::log($before->id, 'auth', 'Saytdan çıxdı', $request);

            return;
        }
        if ($route === 'admin.prizes.redeem' || $route === 'admin.prizes.qr') {
            self::redeemed($request, $user);

            return;
        }
        if (str_starts_with($route, 'admin.') || $status >= 400) {
            return;
        }

        if ($request->isMethod('get')) {
            self::page($request, $response, $user, $route);

            return;
        }

        if ($event = self::describe($route, $request, $json)) {
            self::log($user->id, $event[0], $event[1], $request);
        }
    }

    /** [növ, mətn] və ya null (yazılmır) */
    private static function describe(string $route, Request $request, array $json): ?array
    {
        $fmt = fn ($p) => Referrals::format((float) $p);
        $bonus = fn () => ! empty($json['bonus']) && (float) $json['bonus'] > 0 ? ' (+' . $fmt($json['bonus']) . ' xal)' : '';
        $record = fn () => ! empty($json['record']) ? ', yeni rekord' : '';
        $prize = function () use ($json) {
            $p = $json['prize'] ?? $json['state']['prize'] ?? null;

            return is_array($p) ? ($p['label'] ?? null) : ($json['label'] ?? null);
        };
        $region = fn ($key) => MapWar::REGIONS[$key][0] ?? $key;

        switch ($route) {
            case 'games.stack.result':
                return ['game', 'Stəkan qülləsi: ' . (int) $request->input('score') . ' stəkan' . $record() . $bonus()];
            case 'games.stack.prize':
                return ['game', 'Stəkan qülləsi: hədiyyə götürdü' . (($l = $prize()) ? ' — ' . $l : '')];
            case 'games.sufre.result':
                return ['game', 'Süfrəni doldur: ' . (int) ($json['score'] ?? 0) . ' xal' . $record() . $bonus()];
            case 'games.sufre.prize':
                return ['game', 'Süfrəni doldur: hədiyyə götürdü' . (($l = $prize()) ? ' — ' . $l : '')];
            case 'games.quiz.start':
                return ['game', 'Bilik Yarışı: oyuna başladı'];
            case 'games.quiz.answer':
                if (! empty($json['stageDone'])) {
                    return ['game', 'Bilik Yarışı: ' . QuizController::ordinal((int) $json['stage']) . ' mərhələni keçdi' . $bonus()];
                }
                if (! empty($json['gameOver'])) {
                    return ['game', 'Bilik Yarışı: oyun bitdi (keçdiyi mərhələ: ' . (int) ($json['passed'] ?? 0) . ', düz cavab: ' . (int) ($json['totalCorrect'] ?? 0) . ')'];
                }

                return null;
            case 'games.wheel.stop':
                return ['game', 'Çarx oyunu: ' . ($prize() ?? 'fırlatdı')];
            case 'games.wheel.claim':
                return ['game', 'Çarx oyunu: hədiyyəni götürdü'];
            case 'games.claw.open':
                return ['game', 'Hədiyyə kranı: ' . ($json['label'] ?? 'şar açdı')];
            case 'games.claw.claim':
                return ['game', 'Hədiyyə kranı: hədiyyəni götürdü'];
            case 'games.claw.decline':
                return ['game', 'Hədiyyə kranı: hədiyyədən imtina etdi'];
            case 'games.nard.result':
                return ['game', 'Nərd (kompüterə qarşı): ' . ($request->boolean('won') ? 'qazandı' : 'uduzdu')];
            case 'games.nard.invite':
                return ['game', 'Nərd: oyuna dəvət göndərdi' . (($to = $json['invite']['to'] ?? null) ? ' — ' . $to : '')];
            case 'games.nard.invite.accept':
                return ['game', 'Nərd: dəvəti qəbul etdi, oyun başladı'];
            case 'games.nard.match.resign':
                return ['game', 'Nərd: təslim oldu'];
            case 'games.map.attack':
                return ['game', 'Xəritə savaşı: ' . $region($request->input('region')) . ' bölgəsinə hücum'];
            case 'games.map.answer':
                if ($done = $json['done'] ?? null) {
                    return ['game', 'Xəritə savaşı: ' . $region($done['region'] ?? '') . ' — ' . (int) $done['correct'] . '/' . (int) $done['total'] . ' düz'
                        . (! empty($done['captured']) ? ', bölgəni tutdu' : '')];
                }

                return null;
            case 'games.map.team.create':
                return ['game', 'Xəritə savaşı: komanda yaratdı — ' . Str::limit((string) $request->input('name'), 40)];
            case 'games.map.team.leave':
                return ['game', 'Xəritə savaşı: komandadan çıxdı'];
            case 'games.map.request':
                return ['game', 'Xəritə savaşı: komandaya qoşulmaq üçün sorğu göndərdi'];
            case 'games.map.request.decide':
                return ['game', 'Xəritə savaşı: sorğunu ' . ($request->boolean('approve') ? 'təsdiqlədi' : 'rədd etdi')];
            case 'market.buy':
                if (! session('market_bought')) {
                    return null; // xal çatmadı, limit bitdi və s. — alış olmayıb
                }
                $key = (string) $request->route('key');
                $label = MarketController::items()[$key]['label'] ?? $key;

                return ['market', 'Hədiyyə marketi: aldı — ' . $label];
            case 'support.store':
                return ['message', 'Mesaj yazdı: ' . Str::limit(trim((string) $request->input('body', $request->input('message', ''))), 80)];
            case 'reservations.store':
                return ['account', 'Rezervasiya etdi'];
            case 'account.instagram':
                return ['account', 'Instagram izləmə sorğusu göndərdi'];
            case 'account.receipt':
                return ['account', 'Cashback üçün çek göndərdi'];
            case 'account.birthday':
                return ['account', 'Ad gününü yazdı'];
            case 'account.birthday.claim':
                return ['account', 'Ad günü kuponunu götürdü'];
        }

        return null;
    }

    private static function page(Request $request, Response $response, User $user, string $route): void
    {
        if ($request->ajax() || $request->expectsJson() || $response->getStatusCode() !== 200
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return;
        }
        $path = '/' . ltrim($request->path(), '/');
        // eyni səhifəni yeniləmək lenti doldurmasın
        if (! Cache::add('activity:page:' . $user->id . ':' . md5($path), true, 180)) {
            return;
        }
        $name = self::PAGES[$route] ?? $path;
        self::log($user->id, 'page', 'Səhifəyə baxdı: ' . $name, $request);
    }

    /** Ofisiant/admin kuponu istifadə edəndə — kupon sahibinin lentinə */
    private static function redeemed(Request $request, User $staff): void
    {
        $key = (string) ($request->route('prize') ?? $request->route('code'));
        $spin = WheelSpin::where('id', $key)->orWhere('code', $key)->first(['id', 'user_id', 'prize_label', 'redeemed_at', 'redeemed_by']);
        if (! $spin || ! $spin->user_id || ! $spin->redeemed_at || (int) $spin->redeemed_by !== $staff->id
            || $spin->redeemed_at->lt(now()->subMinute())) {
            return;
        }
        self::log($spin->user_id, 'prize', 'Kuponu restoranda istifadə olundu — ' . $spin->prize_label . ' (təsdiqləyən: ' . $staff->name . ')');
    }

    public static function prune(): void
    {
        UserActivity::where('created_at', '<', now()->subDays(self::KEEP_DAYS))->limit(5000)->delete();
    }

    private static function device(string $agent): ?string
    {
        if ($agent === '') {
            return null;
        }
        if (preg_match('/iPad|Tablet/i', $agent)) {
            return 'planşet';
        }

        return preg_match('/Mobile|Android|iPhone/i', $agent) ? 'telefon' : 'kompüter';
    }
}
