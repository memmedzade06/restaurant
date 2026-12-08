<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserActivity;
use App\Models\WheelSpin;
use App\Services\Activity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Admin üçün istifadəçinin fəaliyyət lenti: girişlər, səhifələr, oyunlar, market, kuponlar, mesajlar */
class UserActivityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(float $points = 0, bool $admin = false): User
    {
        $u = User::create([
            'name' => 'Lent Testi',
            'email' => 'act' . uniqid() . '@example.com',
            'phone' => '+99450' . random_int(1000000, 9999999),
            'password' => 'secret123',
        ]);
        $u->forceFill(['phone_verified_at' => now(), 'is_admin' => $admin, 'points' => $points])->save();

        return $u->fresh();
    }

    private function labels(User $u): array
    {
        return UserActivity::where('user_id', $u->id)->orderBy('id')->pluck('label')->all();
    }

    public function test_login_pages_purchase_message_and_logout_are_logged(): void
    {
        $u = $this->user(10);

        $this->post('/giris', ['login' => $u->email, 'password' => 'secret123'])->assertRedirect();
        $this->get('/oyunlar')->assertOk();
        $this->get('/oyunlar')->assertOk();               // 3 dəqiqə ərzində təkrar — yazılmır
        $this->get('/oyunlar/xerite-savasi/veziyyet');   // json sorğu — səhifə sayılmır
        $this->post('/hediyye-marketi/menu_84')->assertSessionHas('market_bought');
        $this->post('/hediyye-marketi/menu_84');         // xal çatmır — alış yazılmır (balans 6 → 2)
        $this->post('/mesajlar', ['body' => 'Salam, kuponum işləmir'])->assertSessionHasNoErrors();
        $this->post('/cixis')->assertRedirect();

        $labels = $this->labels($u);
        $this->assertSame('Sayta daxil oldu', $labels[0]);
        $this->assertContains('Səhifəyə baxdı: Oyunlar', $labels);
        $this->assertSame(1, collect($labels)->filter(fn ($l) => $l === 'Səhifəyə baxdı: Oyunlar')->count());
        $this->assertContains('Hədiyyə marketi: aldı — Snikers Tort', $labels);
        $this->assertSame(1, collect($labels)->filter(fn ($l) => str_starts_with($l, 'Hədiyyə marketi: aldı'))->count());
        $this->assertContains('Mesaj yazdı: Salam, kuponum işləmir', $labels);
        $this->assertSame('Saytdan çıxdı', end($labels));
    }

    public function test_game_events_are_described(): void
    {
        $describe = new \ReflectionMethod(Activity::class, 'describe');
        $describe->setAccessible(true);
        $call = fn (string $route, array $input, array $json) => $describe->invoke(null, $route, Request::create('/x', 'POST', $input), $json);

        $this->assertSame(['game', 'Stəkan qülləsi: 34 stəkan, yeni rekord (+0,3 xal)'], $call('games.stack.result', ['score' => 34], ['record' => true, 'bonus' => 0.3]));
        $this->assertSame(['game', 'Süfrəni doldur: 120 xal'], $call('games.sufre.result', [], ['score' => 120, 'record' => false, 'bonus' => 0]));
        $this->assertSame(['game', 'Bilik Yarışı: 4-cü mərhələni keçdi (+0,5 xal)'], $call('games.quiz.answer', [], ['stageDone' => true, 'stage' => 4, 'bonus' => 0.5]));
        $this->assertNull($call('games.quiz.answer', [], ['correct' => true]));          // adi cavab yazılmır
        $this->assertSame(['game', 'Xəritə savaşı: ' . \App\Services\MapWar::REGIONS['gence'][0] . ' bölgəsinə hücum'], $call('games.map.attack', ['region' => 'gence'], []));
        $this->assertSame(['game', 'Xəritə savaşı: ' . \App\Services\MapWar::REGIONS['seki'][0] . ' — 3/3 düz, bölgəni tutdu'],
            $call('games.map.answer', [], ['done' => ['region' => 'seki', 'correct' => 3, 'total' => 3, 'captured' => true]]));
        $this->assertSame(['game', 'Nərd (kompüterə qarşı): qazandı'], $call('games.nard.result', ['won' => 1], []));
        $this->assertSame(['game', 'Çarx oyunu: 10% endirim'], $call('games.wheel.stop', [], ['label' => '10% endirim']));
    }

    public function test_coupon_redeem_goes_to_owner_feed_and_admin_sees_feed(): void
    {
        $admin = $this->user(0, true);
        $player = $this->user();
        $p = WheelSpin::create([
            'user_id' => $player->id, 'prize_key' => 'discount_10', 'prize_label' => '10% endirim',
            'code' => 'QP-' . strtoupper(substr(uniqid(), -6)), 'spun_on' => now()->toDateString(), 'expires_at' => now()->addDays(7),
        ]);

        $this->actingAs($admin)->get(route('admin.prizes.qr', $p->code))->assertRedirect();
        $this->assertContains('Kuponu restoranda istifadə olundu — 10% endirim (təsdiqləyən: Lent Testi)', $this->labels($player));
        // adminin öz admin səhifələri lentə düşmür
        $this->assertSame([], $this->labels($admin));

        $this->get(route('admin.users.edit', $player))->assertOk()
            ->assertSee('Fəaliyyət')->assertSee('Kuponu restoranda istifadə olundu');
        $this->get(route('admin.users.edit', $this->user()))->assertOk()->assertSee('Hələ fəaliyyət yoxdur');
    }

    public function test_old_entries_are_pruned(): void
    {
        $u = $this->user();
        Activity::log($u->id, 'page', 'köhnə');
        UserActivity::where('user_id', $u->id)->update(['created_at' => now()->subDays(Activity::KEEP_DAYS + 1)]);
        Activity::log($u->id, 'page', 'yeni');
        Activity::prune();
        $this->assertSame(['yeni'], $this->labels($u));
    }
}
