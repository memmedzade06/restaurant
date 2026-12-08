<?php

namespace Tests\Feature;

use App\Models\MapTeam;
use App\Models\User;
use App\Services\MapWar;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Xəritə savaşı: komandanı oyunçu yaradır, qoşulmaq yalnız dəvətlə və yalnız dəvətçinin təsdiqi ilə,
 * hücumun sualları serverdədir, həftənin yekunu bir dəfə yazılır.
 */
class MapWarTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // yalnız tranzaksiya daxilində — lokal oyun məlumatı testə qarışmasın
        foreach (['map_join_requests', 'map_events', 'map_contributions', 'map_owners', 'map_power', 'map_week_results'] as $t) {
            DB::table($t)->delete();
        }
        User::whereNotNull('map_team_id')->update(['map_team_id' => null]);
        MapTeam::query()->delete();
    }

    private function user(string $type = User::TYPE_GUEST, bool $verified = true): User
    {
        $u = User::create([
            'name' => 'Xəritə Oyunçusu',
            'email' => 'mw' . uniqid() . random_int(10, 99) . '@example.com',
            'phone' => '+99450' . random_int(1000000, 9999999),
            'password' => 'secret123',
        ]);
        $u->forceFill(['phone_verified_at' => $verified ? now() : null, 'type' => $type])->save();

        return $u->fresh();
    }

    /** Komanda yaradan oyunçu */
    private function captain(string $name = 'Qartallar'): User
    {
        $u = $this->user();
        $this->actingAs($u)->postJson(route('games.map.team.create'), ['name' => $name])->assertOk();

        return $u->fresh();
    }

    /** $member-in dəvət linki ilə $guest sorğu göndərir; sorğunun id-si */
    private function requestVia(User $member, User $guest): int
    {
        $link = MapWar::inviteUrl($member);
        $this->actingAs($guest)->get($link)->assertRedirect(route('games.map'));
        $this->actingAs($guest)->postJson(route('games.map.request'))->assertOk();

        return (int) DB::table('map_join_requests')->where(['user_id' => $guest->id, 'status' => 'pending'])->value('id');
    }

    public function test_page_renders_and_card_is_on_games_index(): void
    {
        $this->get(route('games.map'))->assertOk()->assertSee('Xəritə savaşı')->assertSee('id="mwMap"', false);
        $this->get(route('games.index'))->assertOk()->assertSee(route('games.map'));
    }

    public function test_player_creates_team_with_own_name(): void
    {
        $u = $this->captain('  Bakı   Şirləri ');
        $team = MapTeam::firstOrFail();
        $this->assertSame('Bakı Şirləri', $team->name);
        $this->assertSame($u->id, $team->creator_id);
        $this->assertSame($team->id, $u->map_team_id);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $team->color);

        // eyni ad (böyük-kiçik hərf fərqi ilə) və pis adlar qəbul olunmur
        $other = $this->user();
        $this->actingAs($other)->postJson(route('games.map.team.create'), ['name' => 'bakı şirləri'])->assertStatus(422);
        $this->actingAs($other)->postJson(route('games.map.team.create'), ['name' => 'ab'])->assertStatus(422);
        $this->actingAs($other)->postJson(route('games.map.team.create'), ['name' => '<script>'])->assertStatus(422);
        $this->assertSame(1, MapTeam::count());
    }

    public function test_waiter_and_unverified_guest_cannot_play(): void
    {
        $this->actingAs($this->user(User::TYPE_WAITER))->postJson(route('games.map.team.create'), ['name' => 'Ofisiantlar'])->assertStatus(422);
        $this->actingAs($this->user(User::TYPE_GUEST, false))->postJson(route('games.map.team.create'), ['name' => 'Təsdiqsizlər'])->assertStatus(422);
        $this->actingAs($this->user(User::TYPE_GUEST, false))->postJson(route('games.map.attack'), ['region' => 'aran'])->assertStatus(403);
        $this->assertSame(0, MapTeam::count());
    }

    public function test_admin_plays_but_gets_no_points(): void
    {
        $admin = $this->user(User::TYPE_ADMIN, false); // təsdiqsiz admin də oynaya bilir
        $this->actingAs($admin)->postJson(route('games.map.team.create'), ['name' => 'Rəhbərlik'])->assertOk()
            ->assertJsonPath('me.canPlay', true)->assertJsonPath('me.noPoints', true);
        $admin = $admin->fresh();
        $this->actingAs($admin)->postJson(route('games.map.attack'), ['region' => 'aran'])->assertOk();

        // admin dəvət edir və təsdiqləyir; komanda qalib olur — xalı qonaq üzv alır, admin yox
        $guest = $this->user();
        $reqId = $this->requestVia($admin, $guest);
        $this->actingAs($admin)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();

        $this->travel(-7)->days();
        $week = MapWar::week();
        MapWar::addPower($admin, 'aran', 5);
        MapWar::addPower($guest->fresh(), 'quba', 4);
        $this->travelBack();

        $adminBefore = (float) $admin->fresh()->points;
        $guestBefore = (float) $guest->fresh()->points;
        MapWar::finalizeWeek($week);
        $this->assertSame('Rəhbərlik', DB::table('map_week_results')->where('week', $week)->value('winner_name'));
        $this->assertEqualsWithDelta($adminBefore, (float) $admin->fresh()->points, 0.001);
        $this->assertEqualsWithDelta($guestBefore + 5, (float) $guest->fresh()->points, 0.001);
    }

    public function test_join_needs_invite_link(): void
    {
        $captain = $this->captain();
        $guest = $this->user();

        // linksiz sorğu yoxdur
        $this->actingAs($guest)->postJson(route('games.map.request'))->assertStatus(422);
        // saxta (imzasız) link işləmir
        $this->actingAs($guest)->get(route('games.map.invite', ['team' => $captain->map_team_id, 'inviter' => $captain->id]))->assertStatus(403);
        $this->assertSame(0, DB::table('map_join_requests')->count());
        $this->assertNull($guest->fresh()->map_team_id);
    }

    public function test_only_inviter_can_approve_request(): void
    {
        $captain = $this->captain();
        $teamId = $captain->map_team_id;
        $guest = $this->user();
        $reqId = $this->requestVia($captain, $guest);
        $this->assertNull($guest->fresh()->map_team_id); // təsdiqə qədər üzv deyil

        // başqa komandanın üzvü də, eyni komandanın başqa üzvü də təsdiqləyə bilməz
        $stranger = $this->captain('Başqaları');
        $this->actingAs($stranger)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertStatus(422);
        $this->actingAs($guest)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertStatus(422);
        $this->assertNull($guest->fresh()->map_team_id);

        // dəvətçi sorğunu görür və təsdiqləyir
        $me = $this->actingAs($captain)->getJson(route('games.map.state'))->assertOk()->json('me');
        $this->assertSame([$reqId], array_column($me['requests'], 'id'));
        $this->actingAs($captain)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();
        $this->assertSame($teamId, $guest->fresh()->map_team_id);
        $this->assertSame('approved', DB::table('map_join_requests')->where('id', $reqId)->value('status'));

        // təkrar təsdiq heç nə etmir
        $this->actingAs($captain)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertStatus(422);
    }

    public function test_new_member_gets_own_invite_link_and_approves_own_guests(): void
    {
        $captain = $this->captain();
        $member = $this->user();
        $reqId = $this->requestVia($captain, $member);
        $this->actingAs($captain)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();

        $friend = $this->user();
        $reqId = $this->requestVia($member->fresh(), $friend);
        // kapitan başqasının dəvət etdiyini təsdiqləyə bilməz — yalnız dəvət edən
        $this->actingAs($captain)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertStatus(422);
        $this->actingAs($member->fresh())->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();
        $this->assertSame($captain->map_team_id, $friend->fresh()->map_team_id);
    }

    public function test_reject_and_cancel_request(): void
    {
        $captain = $this->captain();
        $guest = $this->user();
        $reqId = $this->requestVia($captain, $guest);
        $this->actingAs($captain)->postJson(route('games.map.request.decide', $reqId), ['approve' => 0])->assertOk();
        $this->assertSame('rejected', DB::table('map_join_requests')->where('id', $reqId)->value('status'));
        $this->assertNull($guest->fresh()->map_team_id);

        $this->requestVia($captain, $guest);
        $this->actingAs($guest)->postJson(route('games.map.request.cancel'))->assertOk();
        $this->assertSame(0, DB::table('map_join_requests')->where(['user_id' => $guest->id, 'status' => 'pending'])->count());
    }

    public function test_team_cap_and_switch_lock(): void
    {
        // komandada ən çox 4 nəfər: yaradan + 3 dəvətli
        $this->assertSame(4, \App\Services\MapWar::maxMembers());
        $captain = $this->captain();
        $this->actingAs($captain)->get(route('games.map'))->assertOk()->assertSee('ən çox <b>4 nəfər</b>', false);
        $joined = [];
        foreach ([1, 2] as $n) {
            $m = $this->user();
            $reqId = $this->requestVia($captain, $m);
            $this->actingAs($captain)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();
            $joined[] = $m;
        }
        // iki sorğu eyni vaxtda gözləyir, yer isə biridir: birincisi qəbul olunur, ikincisi — "doludur"
        $third = $this->user();
        $fourth = $this->user();
        $req3 = $this->requestVia($captain, $third);
        $req4 = $this->requestVia($captain, $fourth);
        $this->actingAs($captain)->postJson(route('games.map.request.decide', $req3), ['approve' => 1])->assertOk();
        $this->actingAs($captain)->postJson(route('games.map.request.decide', $req4), ['approve' => 1])->assertStatus(422)->assertJsonFragment(['Bu komanda doludur (ən çox 4 nəfər). Başqa komandaya qoşulun və ya öz komandanızı yaradın.']);
        $this->assertSame(4, User::where('map_team_id', $captain->fresh()->map_team_id)->count());
        $this->assertNull($fourth->fresh()->map_team_id);

        // dolu komandaya yeni sorğu göndərmək də olmur
        $late = $this->user();
        $this->actingAs($late)->get(MapWar::inviteUrl($captain->fresh()))->assertRedirect(route('games.map'));
        $this->actingAs($late)->postJson(route('games.map.request'))->assertStatus(422);
        $this->assertSame(0, DB::table('map_join_requests')->where(['user_id' => $late->id, 'status' => 'pending'])->count());

        // yeni üzv 7 gün çıxa / komanda dəyişə bilməz
        $this->actingAs($captain)->postJson(route('games.map.team.leave'))->assertStatus(422);
        $this->travel(8)->days();
        foreach ([$captain, ...$joined, $third] as $m) {
            $this->actingAs($m->fresh())->postJson(route('games.map.team.leave'))->assertOk();
            $this->assertNull($m->fresh()->map_team_id);
        }
        $this->assertSame(0, MapTeam::count()); // üzvü qalmayan komanda silinir
    }

    public function test_after_leaving_player_joins_new_team_only_next_week(): void
    {
        // çərşənbə günü: oyunçu komandaya qoşulub, 8 gün sonra (növbəti həftənin cümə axşamı) çıxır
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-02 12:00', 'Asia/Baku'));
        $a = $this->captain('Birinci');
        $b = $this->captain('İkinci');
        $p = $this->user();
        $reqId = $this->requestVia($a, $p);
        $this->actingAs($a)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();

        // komandası olan başqa komandaya birbaşa keçə bilməz
        $this->actingAs($p->fresh())->get(MapWar::inviteUrl($b->fresh()));
        $this->actingAs($p->fresh())->postJson(route('games.map.request'))->assertStatus(422)
            ->assertJsonFragment(['Siz artıq komandadasınız. Başqa komandaya keçmək üçün əvvəlcə komandadan çıxın — yeni komandaya gələn həftə qoşula bilərsiniz.']);

        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-10 18:00', 'Asia/Baku'));
        $this->actingAs($p->fresh())->postJson(route('games.map.team.leave'))->assertOk();
        $this->assertNull($p->fresh()->map_team_id);

        // bu həftə nə yeni komanda yarada, nə sorğu göndərə bilər
        $msg = 'Komandadan çıxdığınız üçün yeni komandaya bazar ertəsi, 14.12 qoşula bilərsiniz (həftə yeni başlayanda).';
        $this->actingAs($p->fresh())->postJson(route('games.map.team.create'), ['name' => 'Qaçaqlar'])->assertStatus(422)->assertJsonFragment([$msg]);
        $this->actingAs($p->fresh())->get(MapWar::inviteUrl($b->fresh()));
        $this->actingAs($p->fresh())->postJson(route('games.map.request'))->assertStatus(422)->assertJsonFragment([$msg]);
        $this->assertSame('bazar ertəsi, 14.12', MapWar::me($p->fresh())['rejoinAt']);

        // bazar günü axşam da hələ olmur, bazar ertəsi 00:00-dan olur
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-13 23:59', 'Asia/Baku'));
        $this->assertNotNull(MapWar::rejoinLockedUntil($p->fresh()));
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 00:01', 'Asia/Baku'));
        $this->assertNull(MapWar::me($p->fresh())['rejoinAt']);
        $this->actingAs($p->fresh())->get(MapWar::inviteUrl($b->fresh()));
        $this->actingAs($p->fresh())->postJson(route('games.map.request'))->assertOk();
        $reqId = (int) DB::table('map_join_requests')->where(['user_id' => $p->id, 'status' => 'pending'])->value('id');
        $this->actingAs($b->fresh())->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();
        $this->assertSame($b->fresh()->map_team_id, $p->fresh()->map_team_id);
    }

    public function test_attack_adds_power_and_captures_region(): void
    {
        $captain = $this->captain();
        $teamId = $captain->map_team_id;

        $res = $this->actingAs($captain)->postJson(route('games.map.attack'), ['region' => 'gence'])->assertOk();
        $this->assertArrayNotHasKey('answer', $res->json('attack')); // düz cavab brauzerə getmir
        $this->assertSame(MapWar::config('attacks_per_day') - 1, MapWar::attacksLeft($captain));

        // hamısına düz cavab
        $last = null;
        for ($i = 0; $i < MapWar::config('questions_per_attack'); $i++) {
            $answer = Cache::get('map:attack:' . $captain->id)['items'][$i]['answer'];
            $last = $this->actingAs($captain)->postJson(route('games.map.answer'), ['choice' => $answer])->assertOk();
            $this->assertTrue($last->json('right'));
        }
        $this->assertTrue($last->json('done.captured'));
        $this->assertSame(3, $last->json('done.power'));

        $week = MapWar::week();
        $this->assertSame($teamId, (int) DB::table('map_owners')->where(['week' => $week, 'region' => 'gence'])->value('team_id'));
        $this->assertSame(3, (int) DB::table('map_power')->where(['week' => $week, 'region' => 'gence', 'team_id' => $teamId])->value('power'));
        $this->assertSame(1, DB::table('map_events')->where(['week' => $week, 'region' => 'gence'])->count());

        // canlı lentdə görünür
        $this->get(route('games.index'))->assertOk()->assertViewHas('feed', fn ($feed) => collect($feed)->contains(fn ($e) => str_contains($e['text'], 'Gəncə-Qazaxı')));
    }

    public function test_stronger_team_takes_region_tie_keeps_owner(): void
    {
        $a = $this->captain('Birinci');
        $b = $this->captain('İkinci');
        MapWar::addPower($a, 'abseron', 2);
        $this->assertFalse(MapWar::addPower($b, 'abseron', 2)['captured']); // bərabərlik — köhnə sahib qalır
        $this->assertTrue(MapWar::addPower($b, 'abseron', 1)['captured']);
        $this->assertSame($b->map_team_id, (int) DB::table('map_owners')->where(['week' => MapWar::week(), 'region' => 'abseron'])->value('team_id'));
    }

    public function test_wrong_or_late_answers_give_no_power(): void
    {
        $captain = $this->captain();
        $this->actingAs($captain)->postJson(route('games.map.attack'), ['region' => 'quba'])->assertOk();

        $answer = Cache::get('map:attack:' . $captain->id)['items'][0]['answer'];
        $this->actingAs($captain)->postJson(route('games.map.answer'), ['choice' => ($answer + 1) % 3])->assertOk()->assertJson(['right' => false]);

        // vaxt keçib
        $key = 'map:attack:' . $captain->id;
        $attack = Cache::get($key);
        $attack['askedAt'] = microtime(true) - 60;
        Cache::put($key, $attack, now()->addMinutes(30));
        $answer = $attack['items'][1]['answer'];
        $this->actingAs($captain)->postJson(route('games.map.answer'), ['choice' => $answer])->assertOk()->assertJson(['right' => false, 'late' => true]);

        $this->actingAs($captain)->postJson(route('games.map.answer'), ['choice' => null])->assertOk()->assertJsonPath('done.power', 0);
        $this->assertSame(0, DB::table('map_owners')->count());
    }

    public function test_questions_do_not_repeat_until_base_is_used_up(): void
    {
        config([
            'games.map.attacks_per_day' => 10,
            'quiz.questions' => array_map(fn ($i) => ['q' => "Sual $i?", 'a' => "Düz $i", 'w' => ["Səhv {$i}a", "Səhv {$i}b"], 'l' => 1], range(1, 6)),
        ]);
        $captain = $this->captain();

        // bir hücumu sonadək oynayır, verilən sualları qaytarır
        $play = function () use ($captain) {
            $asked = [];
            $this->actingAs($captain)->postJson(route('games.map.attack'), ['region' => 'aran'])->assertOk();
            for ($i = 0; $i < 3; $i++) {
                $asked[] = Cache::get('map:attack:' . $captain->id)['items'][$i]['q'];
                $this->actingAs($captain)->postJson(route('games.map.answer'), ['choice' => 0])->assertOk();
            }

            return $asked;
        };

        $first = $play();
        $second = $play();
        $this->assertCount(6, array_unique(array_merge($first, $second))); // 6 sualın hamısı, təkrarsız

        // baza bitdi — yeni dövr: yenə 3 fərqli sual, sonrakı hücum isə onları təkrarlamır
        $third = $play();
        $this->assertCount(3, array_unique($third));
        $fourth = $play();
        $this->assertSame([], array_intersect($third, $fourth));
    }

    public function test_daily_attack_limit(): void
    {
        config(['games.map.attacks_per_day' => 1]);
        $captain = $this->captain();
        $this->actingAs($captain)->postJson(route('games.map.attack'), ['region' => 'seki'])->assertOk();
        // yarımçıq hücum davam edir, yeni hücum xərclənmir
        $this->actingAs($captain)->postJson(route('games.map.attack'), ['region' => 'seki'])->assertOk();
        Cache::forget('map:attack:' . $captain->id);
        $this->actingAs($captain)->postJson(route('games.map.attack'), ['region' => 'seki'])->assertStatus(429);
        // komandasız hücum yoxdur
        $this->actingAs($this->user())->postJson(route('games.map.attack'), ['region' => 'seki'])->assertStatus(422);
    }

    public function test_week_finalize_rewards_once(): void
    {
        $a = $this->captain('Qaliblər');
        $b = $this->captain('Uduzanlar');
        $lazy = $this->user();
        $reqId = $this->requestVia($a, $lazy);
        $this->actingAs($a)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();

        $this->travel(-7)->days();
        $week = MapWar::week();
        MapWar::addPower($a, 'abseron', 5);
        MapWar::addPower($a, 'gence', 1);
        MapWar::addPower($lazy->fresh(), 'quba', 1); // min_power-dən az — qalib payı yoxdur
        MapWar::addPower($b, 'seki', 4);
        $this->travelBack();

        $before = [$a->id => (float) $a->fresh()->points, $b->id => (float) $b->fresh()->points, $lazy->id => (float) $lazy->fresh()->points];
        $this->get(route('games.map'))->assertOk();
        MapWar::finalizeWeek($week); // təkrar — heç nə etmir

        $result = DB::table('map_week_results')->where('week', $week)->first();
        $this->assertSame('Qaliblər', $result->winner_name);
        $this->assertSame(3, (int) $result->regions);

        // xal yalnız qalib komandaya: a (6 güc, 1-ci yer) +5; lazy qalib komandadadır, amma min_power-dən az; b uduzan komandadır
        $this->assertEqualsWithDelta($before[$a->id] + 5, (float) $a->fresh()->points, 0.001);
        $this->assertEqualsWithDelta($before[$b->id], (float) $b->fresh()->points, 0.001);
        $this->assertEqualsWithDelta($before[$lazy->id], (float) $lazy->fresh()->points, 0.001);
        $this->assertSame(1, DB::table('point_logs')->where(['user_id' => $a->id, 'source' => 'map'])->count());
        $this->assertSame(0, DB::table('point_logs')->whereIn('user_id', [$b->id, $lazy->id])->where('source', 'map')->count());
    }

    public function test_winner_team_members_get_points_by_place(): void
    {
        config(['games.map.team_max_members' => 10]); // yerləri yoxlamaq üçün böyük komanda
        $a = $this->captain('Qaliblər');
        $members = [];
        foreach ([1, 2, 3, 4] as $n) {
            $m = $this->user();
            $reqId = $this->requestVia($a, $m);
            $this->actingAs($a)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();
            $members[] = $m->fresh();
        }
        $admin = $this->user(User::TYPE_ADMIN);
        $reqId = $this->requestVia($a, $admin);
        $this->actingAs($a)->postJson(route('games.map.request.decide', $reqId), ['approve' => 1])->assertOk();
        [$m1, $m2, $m3, $m4] = $members;

        $this->travel(-7)->days();
        $week = MapWar::week();
        MapWar::addPower($admin->fresh(), 'quba', 20);   // admin xal almır və yer tutmur
        MapWar::addPower($m3, 'gence', 9);               // 1-ci yer
        MapWar::addPower($a, 'abseron', 7);              // 2-ci yer
        MapWar::addPower($m1, 'seki', 5);                // 3-cü yer
        MapWar::addPower($m2, 'sirvan', 4);              // qalan üzv
        MapWar::addPower($m4, 'aran', 2);                // min_power-dən az — heç nə
        $this->travelBack();

        $before = collect([$admin, $m3, $a, $m1, $m2, $m4])->mapWithKeys(fn ($u) => [$u->id => (float) $u->fresh()->points]);
        MapWar::finalizeWeek($week);

        foreach ([[$admin, 0], [$m3, 5], [$a, 4], [$m1, 3], [$m2, 1], [$m4, 0]] as [$u, $got]) {
            $this->assertEqualsWithDelta($before[$u->id] + $got, (float) $u->fresh()->points, 0.001, "user {$u->id}");
        }
        $this->assertSame([1, 2, 3, 4], DB::table('point_logs')->whereIn('user_id', [$m3->id, $a->id, $m1->id, $m2->id])
            ->where('source', 'map')->orderByDesc('amount')->pluck('meta')->map(fn ($m) => json_decode($m, true)['place'])->all());

        $this->actingAs($m1)->get(route('games.map'))->assertOk()
            ->assertSee('1-ci yer +5 xal')->assertSee('2-ci yer +4 xal')->assertSee('3-cü yer +3 xal')->assertSee('+1 xal');
    }

    public function test_admin_renames_and_deletes_team(): void
    {
        $captain = $this->captain('Pis Ad');
        $team = MapTeam::firstOrFail();
        $admin = $this->user(User::TYPE_ADMIN);

        $this->actingAs($admin)->get(route('admin.teams'))->assertOk()->assertSee('Pis Ad');
        $this->actingAs($captain)->get(route('admin.teams'))->assertStatus(403);

        $this->actingAs($admin)->put(route('admin.teams.update', $team), ['name' => 'Yaxşı Ad'])->assertRedirect();
        $this->assertSame('Yaxşı Ad', $team->fresh()->name);

        $this->actingAs($admin)->delete(route('admin.teams.destroy', $team))->assertRedirect();
        $this->assertNull(MapTeam::find($team->id));
        $this->assertNull($captain->fresh()->map_team_id);
    }
}
