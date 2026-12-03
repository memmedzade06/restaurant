<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WheelSpin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Hədiyyə Kranı: şarın içindəki hədiyyəni server seçir, gündə 3 cəhd, real kod (Çarx oyunu kimi).
 */
class ClawTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['games.claw.min_seconds_per_attempt' => 0]); // testdə çəngəlin hərəkətini gözləmirik
        config(['games.claw.enabled' => true]);              // oyun müvəqqəti bağlı ola bilər — testlərdə açıqdır
    }

    public function test_disabled_game_is_hidden_and_closed(): void
    {
        config(['games.claw.enabled' => false]);
        $this->get('/oyunlar')->assertOk()->assertDontSee('Rəngli şarı tutub');
        $this->get('/oyunlar/hediyye-krani')->assertNotFound();
        $this->postJson('/oyunlar/hediyye-krani/basla')->assertNotFound();
        $this->actingAs($this->user())->postJson('/oyunlar/hediyye-krani/gotur')->assertNotFound();
    }

    private function user(bool $verified = true): User
    {
        $u = User::create([
            'name' => 'Kran Test',
            'email' => 'k' . uniqid() . '@example.com',
            'phone' => '+99455' . random_int(1000000, 9999999),
            'password' => 'secret123',
        ]);
        if ($verified) {
            $u->forceFill(['phone_verified_at' => now()])->save();
        }

        return $u;
    }

    /** Maşında yalnız bu hədiyyənin şarları olsun */
    private function only(bool $prize): void
    {
        config(['games.claw.prizes' => [$prize
            ? ['key' => 'claw_10', 'label' => '10% endirim', 'count' => 34, 'place' => 'any', 'icon' => '10%', 'prize' => true]
            : ['key' => 'claw_empty', 'label' => 'Boş şar', 'count' => 34, 'place' => 'any', 'icon' => '', 'prize' => false]]]);
    }

    /** "basla" cavabından maşındakı ilk şarın nömrəsi */
    private function ball($start): int
    {
        return (int) $start->json('machine.balls.0.0');
    }

    /** Bir cəhd: çəngəl düşür, maşındakı ilk şar açılır */
    private function attempt(User $u)
    {
        $start = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk();

        return $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $start->json('token'), 'ball' => $this->ball($start)]);
    }

    /** Maşın: 1 dənə 30% (dibdə) və 33 boş şar */
    private function rareMachine(): void
    {
        config(['games.claw.prizes' => [
            ['key' => 'claw_empty', 'label' => 'Boş şar', 'count' => 33, 'place' => 'any', 'icon' => '', 'prize' => false],
            ['key' => 'claw_30', 'label' => '30% endirim', 'count' => 1, 'place' => 'bottom', 'icon' => '30%', 'prize' => true],
        ], 'games.claw.daily_stock' => ['claw_30' => 1]]);
    }

    public function test_ball_content_is_fixed_and_visible_not_random(): void
    {
        $this->rareMachine();
        $u = $this->user();

        // maşın səhifədə görünür: hər şarın növü məlumdur, qiymətli şar ən birinci (qalağın dibi)
        $this->actingAs($u)->get('/oyunlar/hediyye-krani')->assertOk()->assertSee('data-machine=', false)->assertSee('30% endirim');
        $start = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk();
        $kinds = $start->json('machine.kinds');
        $balls = $start->json('machine.balls');
        $this->assertCount(34, $balls);
        $this->assertSame('30% endirim', $kinds[$balls[0][1]]['label']);
        $this->assertSame('bottom', $kinds[$balls[0][1]]['place']);

        // 30% şarını tutdu — içindən məhz 30% çıxır
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $start->json('token'), 'ball' => $balls[0][0]])
            ->assertOk()->assertJson(['prize' => true, 'label' => '30% endirim']);

        // şar maşından çıxdı: eyni şarı ikinci dəfə açmaq olmur, boş şar boş çıxır
        $start = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk();
        $this->assertCount(33, $start->json('machine.balls'));
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $start->json('token'), 'ball' => $balls[0][0]])->assertStatus(422);
        $start = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk();
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $start->json('token'), 'ball' => $balls[5][0]])
            ->assertOk()->assertJson(['prize' => false, 'label' => 'Boş şar']);
    }

    public function test_unknown_ball_is_rejected(): void
    {
        $this->only(true);
        $u = $this->user();
        $start = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk();
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $start->json('token'), 'ball' => 9999])->assertStatus(422);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $start->json('token')])->assertStatus(422); // şarsız
    }

    public function test_daily_stock_limits_rare_prize_for_everyone(): void
    {
        $this->rareMachine();

        // birinci oyunçu 30% götürür — günün ehtiyatı (1) bitir
        $u = $this->user();
        $start = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk();
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $start->json('token'), 'ball' => $this->ball($start)])
            ->assertJson(['label' => '30% endirim']);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertOk()->assertJsonPath('state.claimed.label', '30% endirim');

        // ikinci oyunçunun maşınında 30% şarı artıq yoxdur
        $v = $this->user();
        $start = $this->actingAs($v)->postJson('/oyunlar/hediyye-krani/basla')->assertOk();
        $labels = collect($start->json('machine.balls'))->map(fn ($b) => $start->json('machine.kinds')[$b[1]]['label']);
        $this->assertFalse($labels->contains('30% endirim'));
        $this->assertSame(34, $labels->count());
    }

    public function test_rare_prize_sold_out_after_machine_was_built(): void
    {
        $this->rareMachine();
        $u = $this->user();
        $v = $this->user();
        // ikisinin də maşınında 30% var
        $su = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk();
        $sv = $this->actingAs($v)->postJson('/oyunlar/hediyye-krani/basla')->assertOk();

        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $su->json('token'), 'ball' => $this->ball($su)])->assertOk();
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertOk();

        // ikincisi sonra tutur — ehtiyat bitib, hədiyyə verilmir
        $this->actingAs($v)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $sv->json('token'), 'ball' => $this->ball($sv)])
            ->assertOk()->assertJson(['prize' => false, 'label' => '30% endirim — bu gün bitib']);
        $this->actingAs($v)->postJson('/oyunlar/hediyye-krani/gotur')->assertStatus(422);
    }

    public function test_page_shows_balls_game(): void
    {
        $this->get('/oyunlar/hediyye-krani')->assertOk()->assertSee('data-verified="0"', false)->assertSee('sınaq');
        $this->actingAs($this->user())->get('/oyunlar/hediyye-krani')->assertOk()
            ->assertSee('data-verified="1"', false)->assertSee('"attemptsLeft":3', false);
        $this->get('/oyunlar')->assertSee('Rəngli şarı tutub');
    }

    public function test_guest_plays_demo_without_code(): void
    {
        $this->only(true);
        $before = WheelSpin::where('game', 'claw')->count();
        $start = $this->postJson('/oyunlar/hediyye-krani/basla')->assertOk()->assertJson(['demo' => true]);
        $open = ['token' => $start->json('token'), 'ball' => $this->ball($start)];
        $this->postJson('/oyunlar/hediyye-krani/ac', $open)->assertOk()
            ->assertJson(['demo' => true, 'prize' => true, 'label' => '10% endirim']);
        // açar bir dəfəlikdir
        $this->postJson('/oyunlar/hediyye-krani/ac', $open)->assertStatus(422);
        $this->postJson('/oyunlar/hediyye-krani/gotur')->assertUnauthorized();
        $this->assertSame($before, WheelSpin::where('game', 'claw')->count());
    }

    public function test_prize_is_claimed_as_real_code_and_day_closes(): void
    {
        $this->only(true);
        $u = $this->user();

        $this->attempt($u)->assertOk()->assertJson(['demo' => false, 'prize' => true, 'label' => '10% endirim',
            'state' => ['attemptsLeft' => 2, 'last' => ['label' => '10% endirim', 'prize' => true]]]);

        $r = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertOk();
        $code = $r->json('state.claimed.code');
        $this->assertMatchesRegularExpression('/^QP-[A-Z0-9]{6}$/', $code);
        $this->assertSame(0, $r->json('state.attemptsLeft'));

        $spin = WheelSpin::where('code', $code)->first();
        $this->assertSame('claw', $spin->game);
        $this->assertSame('Hədiyyə Kranı', $spin->gameLabel());
        $this->assertEqualsWithDelta(now()->addMinutes(10)->timestamp, $spin->expires_at->timestamp, 60);

        // hədiyyə götürülüb: əyləncə üçün oynamaq olar (cəhd sayılmır), amma yeni hədiyyə yoxdur
        $start = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk()->assertJson(['fun' => true]);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $start->json('token'), 'ball' => $this->ball($start)])
            ->assertOk()->assertJson(['fun' => true, 'demo' => false]);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertOk()->assertJsonPath('state.claimed.code', $code); // eyni kod
        $this->assertSame(1, WheelSpin::where('user_id', $u->id)->count());
        $this->actingAs($u)->get('/hediyyelerim')->assertSee($code);

        // kod istifadə olunub bazadan silinsə də, bu gün yeni hədiyyə olmur — yalnız əyləncə
        $spin->delete();
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk()
            ->assertJson(['fun' => true])->assertJsonPath('state.claimed.expired', true);
    }

    public function test_prize_only_in_one_game_per_day(): void
    {
        $this->only(true);
        config(['games.wheel.segments' => [['key' => 'discount_10', 'label' => '10% endirim', 'color' => '#000', 'size' => 360, 'prize' => true]]]);
        $u = $this->user();

        // kranda hədiyyə götürdü
        $this->attempt($u)->assertOk();
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertOk();

        // çarx: oynamaq olar (əyləncə), xəbərdarlıq var, hədiyyə götürmək olmaz
        // xəbərdarlığı səhifədə JS göstərir — vəziyyətdə əyləncə rejimi var
        $this->actingAs($u)->get('/oyunlar/carx-oyunu')->assertOk()->assertSee('"fun":true', false);
        $this->actingAs($u)->postJson('/oyunlar/carx-oyunu/firlat')->assertOk()
            ->assertJson(['fun' => true, 'state' => ['blockedBy' => 'Hədiyyə Kranında', 'fun' => true]]);
        $this->actingAs($u)->postJson('/oyunlar/carx-oyunu/gotur')->assertStatus(422);
        $this->assertSame(0, WheelSpin::where('user_id', $u->id)->where('game', 'wheel')->count());

        // tərsinə: çarxda götürən kranda yalnız əyləncə üçün oynayır
        $v = $this->user();
        $this->actingAs($v)->postJson('/oyunlar/carx-oyunu/firlat')->assertOk();
        $this->actingAs($v)->postJson('/oyunlar/carx-oyunu/dayan', ['ms' => 0])->assertOk();
        $this->actingAs($v)->postJson('/oyunlar/carx-oyunu/gotur')->assertOk();
        $this->actingAs($v)->get('/oyunlar/hediyye-krani')->assertOk()->assertSee('Çarx oyununda artıq hədiyyə qazanmısınız');
        $this->attempt($v)->assertOk()->assertJson(['fun' => true, 'state' => ['blockedBy' => 'Çarx oyununda']]);
        $this->actingAs($v)->postJson('/oyunlar/hediyye-krani/gotur')->assertStatus(422);
        $this->assertSame(0, WheelSpin::where('user_id', $v->id)->where('game', 'claw')->count());
    }

    public function test_three_attempts_per_day_and_playing_again_loses_prize(): void
    {
        $this->only(true);
        $u = $this->user();

        $this->attempt($u)->assertOk();                                  // 1-ci: hədiyyə çıxdı, götürmür
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')    // 2-ci cəhd — əvvəlki hədiyyə itir
            ->assertOk()->assertJson(['state' => ['attemptsLeft' => 1, 'last' => null]]);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertStatus(422);

        $this->attempt($u)->assertOk();                                  // 3-cü
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertStatus(429); // 4-cü yoxdur
        // son hədiyyəni hələ götürmək olar
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertOk()->assertJsonPath('state.claimed.label', '10% endirim');
    }

    public function test_last_attempt_prize_can_be_declined_then_only_fun_mode(): void
    {
        $this->only(true);
        $u = $this->user();

        $this->attempt($u)->assertOk();
        // cəhd qalıbsa, imtina olmur (növbəti cəhd onsuz da hədiyyəni silir)
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/imtina')->assertStatus(422);
        $this->attempt($u)->assertOk();
        $this->attempt($u)->assertOk();                                   // son cəhd: hədiyyə çıxdı

        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/imtina')->assertOk()
            ->assertJson(['state' => ['fun' => true, 'funReason' => 'attempts', 'last' => null, 'claimed' => null]]);
        // hədiyyə itdi: götürmək olmur, kod yaranmayıb
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertStatus(422);
        $this->assertSame(0, WheelSpin::where('user_id', $u->id)->count());

        // yalnız əyləncə rejimi: oynamaq olur, amma hədiyyə verilmir
        $start = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk()->assertJson(['fun' => true]);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => $start->json('token'), 'ball' => $this->ball($start)])
            ->assertOk()->assertJson(['fun' => true]);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertStatus(422);
        $this->assertSame(0, WheelSpin::where('user_id', $u->id)->count());
    }

    public function test_decline_needs_verified_user(): void
    {
        $this->postJson('/oyunlar/hediyye-krani/imtina')->assertUnauthorized();
    }

    public function test_empty_ball_gives_nothing(): void
    {
        $this->only(false);
        $u = $this->user();
        $this->attempt($u)->assertOk()->assertJson(['prize' => false, 'label' => 'Boş şar']);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertStatus(422);
        $this->assertSame(0, WheelSpin::where('user_id', $u->id)->count());
    }

    public function test_ball_cannot_be_opened_without_valid_token_or_too_fast(): void
    {
        $this->only(true);
        $u = $this->user();

        // cəhd başlamadan və ya saxta açarla açmaq olmur
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => str_repeat('x', 32), 'ball' => 1])->assertStatus(422);
        $start = $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla');
        $open = ['token' => $start->json('token'), 'ball' => $this->ball($start)];
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', ['token' => str_repeat('y', 32), 'ball' => $open['ball']])->assertStatus(422);

        // çəngəl enib-qalxmamış (çox tez) açmaq olmur
        config(['games.claw.min_seconds_per_attempt' => 30]);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', $open)->assertStatus(422);
        config(['games.claw.min_seconds_per_attempt' => 0]);

        // düzgün açar bir dəfə işləyir
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', $open)->assertOk();
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/ac', $open)->assertStatus(422);
    }

    public function test_unverified_user_plays_demo(): void
    {
        $u = $this->user(false);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/basla')->assertOk()->assertJson(['demo' => true]);
        $this->actingAs($u)->postJson('/oyunlar/hediyye-krani/gotur')->assertForbidden();
    }
}
