<?php

namespace App\Services;

use App\Models\MapTeam;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Xəritə savaşı. Oyunçular komanda yaradır (adını özləri yazır). Komandaya hər kəs qoşula bilməz:
 * üzv öz dəvət linkini paylaşır, linklə gələn oyunçunun sorğusunu yalnız həmin dəvətçi təsdiqləyir.
 * Hücumda suallara düz cavab verən oyunçu bölgəyə öz komandasının gücünü əlavə edir;
 * bölgə ən çox gücü olan komandanındır (bərabərlikdə köhnə sahib qalır).
 * Həftə bazar ertəsi 00:00-da (Bakı vaxtı) başlayır və hər şey sıfırdan gedir. Bitmiş həftənin
 * yekunu (finalizePastWeeks) bir dəfə yazılır: xal yalnız qalib komandanın aktiv üzvlərinə verilir.
 */
class MapWar
{
    private const TZ = 'Asia/Baku';

    /**
     * Bölgələr (iqtisadi rayonlar): açar => [ad, təsirlik hal ("Abşeronu tutdu"), adın yeri [x, y], xəritədə yazılışı ("|" — yeni sətir)].
     * Xəritə şəkildir (public/images/games/az-map.webp); kliklənən zonalar MapShapes::SHAPES-dədir.
     * Adlar şəkildə deyil — SVG mətni kimi yazılır ki, istənilən ekranda kəskin görünsün.
     */
    public const REGIONS = [
        'gence' => ['Gəncə-Qazax', 'Gəncə-Qazaxı', [318, 360], 'Gəncə-Qazax'],
        'seki' => ['Şəki-Zaqatala', 'Şəki-Zaqatalanı', [580, 250], 'Şəki-Zaqatala'],
        'quba' => ['Quba-Xaçmaz', 'Quba-Xaçmazı', [845, 205], 'Quba-Xaçmaz'],
        'sirvan' => ['Dağlıq Şirvan', 'Dağlıq Şirvanı', [835, 372], 'Dağlıq|Şirvan'],
        'abseron' => ['Abşeron', 'Abşeronu', [1080, 428], 'Abşeron'],
        'aran' => ['Aran', 'Aranı', [760, 540], 'Aran'],
        'qarabag' => ['Yuxarı Qarabağ', 'Yuxarı Qarabağı', [505, 612], 'Yuxarı|Qarabağ'],
        'kelbecer' => ['Kəlbəcər-Laçın', 'Kəlbəcər-Laçını', [322, 568], 'Kəlbəcər-|Laçın'],
        'naxcivan' => ['Naxçıvan', 'Naxçıvanı', [192, 766], 'Naxçıvan'],
        'lenkeran' => ['Lənkəran', 'Lənkəranı', [826, 880], 'Lənkəran'],
    ];

    /** Xəritə şəklinin ölçüsü (SVG viewBox) */
    public const MAP_SIZE = [1269, 1047];

    public static function config(string $key, mixed $default = null): mixed
    {
        return config("games.map.{$key}", $default);
    }

    /* ---------- Həftə ---------- */

    /** Həftənin açarı: bazar ertəsi (Bakı vaxtı), Y-m-d */
    public static function week(?CarbonImmutable $at = null): string
    {
        return ($at ?? CarbonImmutable::now(self::TZ))->setTimezone(self::TZ)->startOfWeek()->toDateString();
    }

    /** Bu həftənin bitdiyi an (növbəti bazar ertəsi 00:00, Bakı vaxtı) */
    public static function weekEndsAt(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TZ)->startOfWeek()->addWeek();
    }

    /* ---------- Komandalar ---------- */

    /**
     * Oyunçu oynaya bilərmi: təsdiqlənmiş qonaqlar və adminlər. Ofisiantlar yalnız baxır.
     * Admin oynayır, amma xal almır (reward() yalnız qonaqlara yazır).
     */
    public static function canPlay(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->is_admin || ($user->isVerified() && $user->earnsGamePoints());
    }

    /** Komandanı dəyişmək nə vaxt mümkün olur; indi olarsa — null */
    public static function switchLockedUntil(User $user): ?CarbonImmutable
    {
        if (! $user->map_team_joined_at) {
            return null;
        }
        $until = CarbonImmutable::parse($user->map_team_joined_at)->addDays((int) self::config('switch_days', 7));

        return $until->isFuture() ? $until : null;
    }

    /**
     * Komandadan çıxan oyunçu yeni komandaya (və ya öz yeni komandasına) yalnız növbəti həftə qoşula bilər —
     * həftənin ortasında qalib gələn komandaya keçib xal almaq olmasın. Qoşulmaq nə vaxt mümkündür; indi olarsa — null.
     */
    public static function rejoinLockedUntil(User $user): ?CarbonImmutable
    {
        if (! $user->map_left_at) {
            return null;
        }
        $until = CarbonImmutable::parse($user->map_left_at)->setTimezone(self::TZ)->startOfWeek()->addWeek();

        return $until->isFuture() ? $until : null;
    }

    public static function cleanName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name));
    }

    /** Yeni komanda yaradır və oyunçunu ona qoşur */
    public static function createTeam(User $user, string $rawName): MapTeam
    {
        $name = self::cleanName($rawName);
        $min = (int) self::config('team_name_min', 3);
        $max = (int) self::config('team_name_max', 20);
        $len = mb_strlen($name);
        if ($len < $min || $len > $max) {
            throw ValidationException::withMessages(['name' => "Komandanın adı {$min}–{$max} simvol olmalıdır."]);
        }
        if (! preg_match('/^[\p{L}\p{N}][\p{L}\p{N} \-]*$/u', $name)) {
            throw ValidationException::withMessages(['name' => 'Adda yalnız hərf, rəqəm, boşluq və "-" ola bilər.']);
        }
        self::assertCanJoin($user);

        return DB::transaction(function () use ($user, $name) {
            if (MapTeam::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['name' => 'Bu adda komanda artıq var — başqa ad seçin və ya ona qoşulun.']);
            }
            $team = MapTeam::create(['name' => $name, 'color' => MapTeam::freeColor(), 'creator_id' => $user->id]);
            self::moveTo($user, $team);

            return $team;
        });
    }

    /* ---------- Dəvət və qoşulma sorğusu ---------- */

    /** Üzvün şəxsi dəvət linki: açan oyunçu sorğu göndərir, sorğunu yalnız bu üzv təsdiqləyir */
    public static function inviteUrl(User $member): ?string
    {
        return $member->map_team_id
            ? \Illuminate\Support\Facades\URL::signedRoute('games.map.invite', ['team' => $member->map_team_id, 'inviter' => $member->id])
            : null;
    }

    /** Dəvətçi hələ də həmin komandadadırmı */
    public static function validInviter(int $teamId, int $inviterId): ?User
    {
        return User::whereKey($inviterId)->where('map_team_id', $teamId)->first();
    }

    /** Komandada ən çox neçə nəfər ola bilər (yaradan da daxil) */
    public static function maxMembers(): int
    {
        return max(1, (int) self::config('team_max_members', 4));
    }

    private static function assertNotFull(int $teamId): void
    {
        if (User::where('map_team_id', $teamId)->count() >= self::maxMembers()) {
            throw ValidationException::withMessages(['team' => 'Bu komanda doludur (ən çox ' . self::maxMembers() . ' nəfər). Başqa komandaya qoşulun və ya öz komandanızı yaradın.']);
        }
    }

    /** Oyunçu dəvət linki ilə qoşulma sorğusu göndərir (əvvəlki gözləyən sorğusu ləğv olunur) */
    public static function requestJoin(User $user, int $teamId, int $inviterId): void
    {
        if ($user->map_team_id === $teamId) {
            throw ValidationException::withMessages(['team' => 'Siz artıq bu komandadasınız.']);
        }
        self::assertCanJoin($user);
        if (! self::validInviter($teamId, $inviterId)) {
            throw ValidationException::withMessages(['team' => 'Bu dəvət artıq etibarlı deyil — dəvətçi komandada deyil.']);
        }
        self::assertNotFull($teamId);
        DB::transaction(function () use ($user, $teamId, $inviterId) {
            DB::table('map_join_requests')->where(['user_id' => $user->id, 'status' => 'pending'])->delete();
            DB::table('map_join_requests')->insert([
                'team_id' => $teamId, 'user_id' => $user->id, 'inviter_id' => $inviterId,
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public static function cancelRequest(User $user): void
    {
        DB::table('map_join_requests')->where(['user_id' => $user->id, 'status' => 'pending'])->delete();
    }

    /** Dəvətçi sorğunu təsdiqləyir və ya rədd edir. Qaytarır: qoşulan oyunçu (təsdiqdə) */
    public static function decide(User $inviter, int $requestId, bool $approve): ?User
    {
        $req = DB::table('map_join_requests')->where(['id' => $requestId, 'inviter_id' => $inviter->id, 'status' => 'pending'])->first();
        if (! $req) {
            throw ValidationException::withMessages(['team' => 'Sorğu tapılmadı və ya artıq baxılıb.']);
        }
        if (! $approve || (int) $inviter->map_team_id !== (int) $req->team_id) {
            DB::table('map_join_requests')->where('id', $req->id)->update(['status' => 'rejected', 'updated_at' => now()]);

            return null;
        }
        $user = User::findOrFail($req->user_id);
        DB::transaction(function () use ($req, $user) {
            // əvvəl "təsdiqləndi" — qoşulanda oyunçunun gözləyən sorğuları silinir, bu sorğu isə qalmalıdır
            DB::table('map_join_requests')->where('id', $req->id)->update(['status' => 'approved', 'updated_at' => now()]);
            self::joinTeam($user, MapTeam::findOrFail($req->team_id));
        });

        return $user;
    }

    /** Komandaya qoşur (yalnız dəvətçinin təsdiqi ilə çağırılır) */
    private static function joinTeam(User $user, MapTeam $team): void
    {
        if ($user->map_team_id === $team->id) {
            return;
        }
        self::assertCanJoin($user);
        DB::transaction(function () use ($user, $team) {
            $count = User::where('map_team_id', $team->id)->lockForUpdate()->count();
            if ($count >= self::maxMembers()) {
                throw ValidationException::withMessages(['team' => 'Bu komanda doludur (ən çox ' . self::maxMembers() . ' nəfər). Başqa komandaya qoşulun və ya öz komandanızı yaradın.']);
            }
            self::moveTo($user, $team);
        });
    }

    public static function leaveTeam(User $user): void
    {
        $old = $user->map_team_id;
        if (! $old) {
            return;
        }
        $until = self::switchLockedUntil($user);
        if ($until) {
            throw ValidationException::withMessages(['team' => 'Komandadan ' . $until->setTimezone(self::TZ)->format('d.m H:i') . '-dən sonra çıxmaq olar.']);
        }
        $user->forceFill(['map_team_id' => null, 'map_left_at' => now()])->save();
        self::dropIfEmpty($old);
    }

    private static function assertCanJoin(User $user): void
    {
        if (! self::canPlay($user)) {
            throw ValidationException::withMessages(['team' => 'Xəritə savaşında təsdiqlənmiş qonaqlar və adminlər oynaya bilər.']);
        }
        // komandası olan başqa komandaya birbaşa keçə bilməz: əvvəl çıxmalı, yeni komanda — növbəti həftədən
        if ($user->map_team_id) {
            throw ValidationException::withMessages(['team' => 'Siz artıq komandadasınız. Başqa komandaya keçmək üçün əvvəlcə komandadan çıxın — yeni komandaya gələn həftə qoşula bilərsiniz.']);
        }
        if ($until = self::rejoinLockedUntil($user)) {
            throw ValidationException::withMessages(['team' => 'Komandadan çıxdığınız üçün yeni komandaya ' . self::dayLabel($until) . ' qoşula bilərsiniz (həftə yeni başlayanda).']);
        }
    }

    /** "bazar ertəsi, 15.12" */
    public static function dayLabel(CarbonImmutable $at): string
    {
        return 'bazar ertəsi, ' . $at->setTimezone(self::TZ)->format('d.m');
    }

    private static function moveTo(User $user, MapTeam $team): void
    {
        $old = $user->map_team_id;
        $user->forceFill(['map_team_id' => $team->id, 'map_team_joined_at' => now()])->save();
        self::cancelRequest($user); // başqa komandaya göndərdiyi sorğu artıq lazım deyil
        if ($old && $old !== $team->id) {
            self::dropIfEmpty($old);
        }
    }

    /** Üzvü qalmayan komanda silinir (tutduğu bölgələr boşalır) */
    private static function dropIfEmpty(int $teamId): void
    {
        if (! User::where('map_team_id', $teamId)->exists()) {
            MapTeam::whereKey($teamId)->delete();
            Cache::forget('map:state:' . self::week());
        }
    }

    /* ---------- Hücum ---------- */

    private static function attacksKey(int $userId): string
    {
        return 'map:attacks:' . $userId . ':' . CarbonImmutable::now(self::TZ)->toDateString();
    }

    public static function attacksLeft(User $user): int
    {
        return max(0, (int) self::config('attacks_per_day', 10) - (int) Cache::get(self::attacksKey($user->id), 0));
    }

    /** Bir hücum xərclənir (hücum başlayanda — sualları görüb yenidən başlamaq olmasın) */
    public static function useAttack(User $user): bool
    {
        $key = self::attacksKey($user->id);

        return Cache::lock($key . ':lock', 5)->block(5, function () use ($user, $key) {
            if (self::attacksLeft($user) <= 0) {
                return false;
            }
            Cache::put($key, (int) Cache::get($key, 0) + 1, CarbonImmutable::now(self::TZ)->endOfDay());

            return true;
        });
    }

    /**
     * Hücumun nəticəsi: bölgəyə komandanın gücü əlavə olunur, sahib lazım olsa dəyişir.
     * Qaytarır: ['captured' => bölgə bu hücumla alındımı, 'owner' => sahib komandanın id-si]
     */
    public static function addPower(User $user, string $region, int $power): array
    {
        $teamId = $user->map_team_id;
        $week = self::week();
        if (! $teamId || ! isset(self::REGIONS[$region])) {
            return ['captured' => false, 'owner' => null];
        }

        $result = Cache::lock("map:region:{$week}:{$region}", 10)->block(10, fn () => DB::transaction(function () use ($user, $teamId, $week, $region, $power) {
            $now = now();
            DB::table('map_contributions')->insertOrIgnore(['week' => $week, 'user_id' => $user->id, 'team_id' => $teamId, 'power' => 0, 'attacks' => 0, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('map_contributions')->where(['week' => $week, 'user_id' => $user->id, 'team_id' => $teamId])
                ->update(['power' => DB::raw('power + ' . (int) $power), 'attacks' => DB::raw('attacks + 1'), 'updated_at' => $now]);
            if ($power <= 0) {
                $owner = DB::table('map_owners')->where(['week' => $week, 'region' => $region])->value('team_id');

                return ['captured' => false, 'owner' => $owner];
            }

            DB::table('map_power')->insertOrIgnore(['week' => $week, 'region' => $region, 'team_id' => $teamId, 'power' => 0, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('map_power')->where(['week' => $week, 'region' => $region, 'team_id' => $teamId])
                ->update(['power' => DB::raw('power + ' . (int) $power), 'updated_at' => $now]);

            $owner = DB::table('map_owners')->where(['week' => $week, 'region' => $region])->lockForUpdate()->first();
            $mine = (int) DB::table('map_power')->where(['week' => $week, 'region' => $region, 'team_id' => $teamId])->value('power');
            $captured = false;
            if (! $owner) {
                DB::table('map_owners')->insert(['week' => $week, 'region' => $region, 'team_id' => $teamId, 'created_at' => $now, 'updated_at' => $now]);
                $captured = true;
            } elseif ((int) $owner->team_id !== $teamId) {
                $theirs = (int) DB::table('map_power')->where(['week' => $week, 'region' => $region, 'team_id' => $owner->team_id])->value('power');
                if ($mine > $theirs) {
                    DB::table('map_owners')->where('id', $owner->id)->update(['team_id' => $teamId, 'updated_at' => $now]);
                    $captured = true;
                }
            }
            if ($captured) {
                DB::table('map_events')->insert(['week' => $week, 'region' => $region, 'team_id' => $teamId, 'user_id' => $user->id, 'created_at' => $now]);
            }

            return ['captured' => $captured, 'owner' => $captured ? $teamId : (int) ($owner->team_id ?? $teamId)];
        }));
        Cache::forget('map:state:' . $week);

        return $result;
    }

    /* ---------- Vəziyyət ---------- */

    /** Xəritənin bu həftəki vəziyyəti (hamı üçün eynidir — qısa müddət keşdə) */
    public static function board(): array
    {
        $week = self::week();

        return Cache::remember('map:state:' . $week, 10, function () use ($week) {
            $owners = DB::table('map_owners')->where('week', $week)->pluck('team_id', 'region');
            $powers = DB::table('map_power')->where('week', $week)->where('power', '>', 0)
                ->orderByDesc('power')->get(['region', 'team_id', 'power'])->groupBy('region');
            $teams = MapTeam::withCount('members')->get(['id', 'name', 'color'])->keyBy('id');
            $teamPower = DB::table('map_power')->where('week', $week)->groupBy('team_id')->selectRaw('team_id, SUM(power) p')->pluck('p', 'team_id');
            $regionsByTeam = $owners->countBy();

            $regions = [];
            foreach (self::REGIONS as $key => [$name, , $label, $text]) {
                $regions[] = [
                    'key' => $key, 'name' => $name, 'points' => MapShapes::SHAPES[$key],
                    'lx' => $label[0], 'ly' => $label[1], 'label' => explode('|', $text),
                    'owner' => isset($owners[$key]) ? (int) $owners[$key] : null,
                    'powers' => collect($powers[$key] ?? [])->take(3)->map(fn ($p) => ['team' => (int) $p->team_id, 'power' => (int) $p->power])->values()->all(),
                ];
            }

            return [
                'week' => $week,
                'endsAt' => self::weekEndsAt()->toIso8601String(),
                'regions' => $regions,
                'teams' => $teams->map(fn (MapTeam $t) => [
                    'id' => $t->id, 'name' => $t->name, 'color' => $t->color, 'members' => $t->members_count,
                    'regions' => (int) ($regionsByTeam[$t->id] ?? 0), 'power' => (int) ($teamPower[$t->id] ?? 0),
                ])->sortBy([['regions', 'desc'], ['power', 'desc'], ['members', 'desc']])->values()->all(),
                'top' => self::topPlayers($week, 5),
                'last' => self::lastResult(),
            ];
        });
    }

    /** Oyunçunun öz vəziyyəti */
    public static function me(?User $user): array
    {
        if (! $user) {
            return ['guest' => true];
        }
        $until = self::switchLockedUntil($user);

        return [
            'guest' => false,
            'canPlay' => self::canPlay($user),
            'noPoints' => self::canPlay($user) && ! $user->earnsGamePoints(), // admin oynayır, xal almır
            'verified' => $user->isVerified(),
            'team' => $user->map_team_id,
            'attacksLeft' => self::canPlay($user) ? self::attacksLeft($user) : 0,
            'power' => (int) DB::table('map_contributions')->where(['week' => self::week(), 'user_id' => $user->id])->sum('power'),
            'switchAt' => $user->map_team_id && $until ? $until->setTimezone(self::TZ)->format('d.m H:i') : null,
            // komandadan çıxıb: yeni komandaya nə vaxt qoşula bilər
            'rejoinAt' => ! $user->map_team_id && ($rejoin = self::rejoinLockedUntil($user)) ? self::dayLabel($rejoin) : null,
            'inviteUrl' => self::inviteUrl($user),
            // mənim göndərdiyim (gözləyən) sorğu
            'request' => ($r = DB::table('map_join_requests as r')->join('map_teams as t', 't.id', '=', 'r.team_id')
                ->join('users as u', 'u.id', '=', 'r.inviter_id')
                ->where(['r.user_id' => $user->id, 'r.status' => 'pending'])->first(['t.name as team', 'u.name']))
                ? ['team' => $r->team, 'inviter' => (new User(['name' => $r->name]))->short_name] : null,
            // mənə gələn sorğular (mənim linkimlə gələnlər, mənim indiki komandama)
            'requests' => $user->map_team_id ? DB::table('map_join_requests as r')->join('users as u', 'u.id', '=', 'r.user_id')
                ->where(['r.inviter_id' => $user->id, 'r.team_id' => $user->map_team_id, 'r.status' => 'pending'])
                ->orderBy('r.id')->get(['r.id', 'u.name'])
                ->map(fn ($r) => ['id' => $r->id, 'name' => (new User(['name' => $r->name]))->short_name])->all() : [],
        ];
    }

    /** Həftənin ən aktiv oyunçuları (bütün komandalardan) */
    public static function topPlayers(string $week, int $limit): array
    {
        return DB::table('map_contributions as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->leftJoin('map_teams as t', 't.id', '=', 'c.team_id')
            ->where('c.week', $week)->where('c.power', '>', 0)
            ->groupBy('c.user_id', 'u.name')
            ->selectRaw('c.user_id, u.name, SUM(c.power) as power, MAX(t.name) as team, MAX(t.color) as color')
            ->orderByDesc('power')->orderBy('c.user_id')->limit($limit)->get()
            ->map(fn ($r) => [
                'name' => (new User(['name' => $r->name]))->short_name,
                'power' => (int) $r->power, 'team' => $r->team, 'color' => $r->color,
            ])->all();
    }

    public static function lastResult(): ?array
    {
        $r = DB::table('map_week_results')->orderByDesc('week')->first();

        return $r && $r->winner_name ? ['week' => $r->week, 'name' => $r->winner_name, 'color' => $r->winner_color, 'regions' => (int) $r->regions] : null;
    }

    /* ---------- Həftənin yekunu ---------- */

    /** Bitmiş və hələ yekunu yazılmamış həftələr üçün qalib və mükafatlar (cron olmasa da, səhifə açılanda) */
    public static function finalizePastWeeks(): void
    {
        $current = self::week();
        if (Cache::get('map:finalized') === $current) {
            return;
        }
        $done = DB::table('map_week_results')->pluck('week')->map(fn ($w) => substr((string) $w, 0, 10))->all();
        $weeks = DB::table('map_contributions')->where('week', '<', $current)->distinct()->pluck('week')
            ->map(fn ($w) => substr((string) $w, 0, 10))->diff($done);

        foreach ($weeks as $week) {
            self::finalizeWeek($week);
        }
        Cache::put('map:finalized', $current, self::weekEndsAt());
    }

    public static function finalizeWeek(string $week): void
    {
        DB::transaction(function () use ($week) {
            $now = now();
            // bir dəfə: ikinci çağırış (və ya eyni anda gələn sorğu) heç nə etmir
            if (! DB::table('map_week_results')->insertOrIgnore(['week' => $week, 'created_at' => $now, 'updated_at' => $now])) {
                return;
            }

            $counts = DB::table('map_owners')->where('week', $week)->groupBy('team_id')->selectRaw('team_id, COUNT(*) c')->pluck('c', 'team_id');
            $power = DB::table('map_power')->where('week', $week)->groupBy('team_id')->selectRaw('team_id, SUM(power) p')->pluck('p', 'team_id');
            $winnerId = $counts->keys()->sortByDesc(fn ($id) => [(int) $counts[$id], (int) ($power[$id] ?? 0)])->first();
            $winner = $winnerId ? MapTeam::find($winnerId) : null;
            DB::table('map_week_results')->where('week', $week)->update([
                'winner_name' => $winner?->name, 'winner_color' => $winner?->color,
                'regions' => $winnerId ? (int) $counts[$winnerId] : 0, 'updated_at' => $now,
            ]);

            // qalib komandanın aktiv üzvləri: həftədə qazandıqları gücə görə sıralanır (bərabərlikdə — gücə
            // əvvəl çatan öndədir). 1-ci, 2-ci, 3-cü yerə place_points, qalanlara winner_points.
            // Sıraya yalnız xal ala bilənlər (təsdiqlənmiş qonaqlar) düşür — admin yer tutmur.
            if ($winner) {
                $rows = DB::table('map_contributions')->where(['week' => $week, 'team_id' => $winner->id])
                    ->where('power', '>=', (int) self::config('min_power', 3))
                    ->orderByDesc('power')->orderBy('updated_at')->orderBy('id')->get(['user_id', 'power']);
                $users = User::whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');
                $place = 0;
                foreach ($rows as $row) {
                    $u = $users[$row->user_id] ?? null;
                    if (! $u || ! $u->isVerified() || ! $u->earnsGamePoints()) {
                        continue;
                    }
                    $place++;
                    $points = self::placePoints($place);
                    if ($points > 0) {
                        self::reward($u, $points, ['type' => 'winner', 'team' => $winner->name, 'week' => $week, 'place' => $place, 'power' => (int) $row->power]);
                    }
                }
            }
        });
    }

    /** Qalib komandada $place-ci yerə verilən xal: ilk yerlər place_points-dən (5, 4, 3), qalanlar winner_points (1) */
    public static function placePoints(int $place): float
    {
        $places = array_values((array) self::config('place_points', [5, 4, 3]));

        return (float) ($places[$place - 1] ?? self::config('winner_points', 1));
    }

    private static function reward(User $user, float $points, array $meta): void
    {
        if (! $user->isVerified() || ! $user->earnsGamePoints()) {
            return;
        }
        User::whereKey($user->id)->increment('points', $points);
        Points::log($user->id, $points, 'map', $meta);
    }
}
