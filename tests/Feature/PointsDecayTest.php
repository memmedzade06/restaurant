<?php

namespace Tests\Feature;

use App\Models\PointLog;
use App\Models\User;
use App\Services\PointsDecay;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** "Qum saatı": balansdakı xal hər 24 saatda 1 xal azalır (ofisiant və adminlərə aid deyil) */
class PointsDecayTest extends TestCase
{
    use DatabaseTransactions;

    private function user(float $points, string $type = User::TYPE_GUEST): User
    {
        $u = User::create([
            'name' => 'Qum Saatı',
            'email' => 'q' . uniqid() . '@example.com',
            'phone' => '+99450' . random_int(1000000, 9999999),
            'password' => 'secret123',
        ]);
        $u->forceFill(['phone_verified_at' => now(), 'type' => $type, 'points' => $points, 'is_admin' => $type === User::TYPE_ADMIN])->save();

        return $u->fresh();
    }

    /** son azalmanın vaxtını $hours saat geri çəkir */
    private function hoursAgo(float $hours): void
    {
        Cache::forever('points:decay:at', microtime(true) - $hours * 3600);
    }

    public function test_one_point_per_24_hours_down_to_zero(): void
    {
        config(['games.points_decay_per_day' => 1]);
        $rich = $this->user(2.5);
        $poor = $this->user(0.4);
        $waiter = $this->user(3, User::TYPE_WAITER);
        $admin = $this->user(5, User::TYPE_ADMIN);

        // ilk çağırış yalnız saatı işə salır
        $this->assertSame(0.0, PointsDecay::run());
        $this->assertEqualsWithDelta(2.5, (float) $rich->fresh()->points, 0.0001);

        $this->hoursAgo(24);
        $this->assertEqualsWithDelta(1.0, PointsDecay::run(), 0.0001);
        $this->assertEqualsWithDelta(1.5, (float) $rich->fresh()->points, 0.0001);
        $this->assertEqualsWithDelta(0.0, (float) $poor->fresh()->points, 0.0001);   // mənfiyə düşmür
        $this->assertEqualsWithDelta(3.0, (float) $waiter->fresh()->points, 0.0001); // ofisiant azalmır
        $this->assertEqualsWithDelta(5.0, (float) $admin->fresh()->points, 0.0001);  // admin azalmır

        // 12 saat sonra yarım xal; tarixçədə gündə bir sətir
        $this->hoursAgo(12);
        $this->assertEqualsWithDelta(0.5, PointsDecay::run(), 0.0001);
        $this->assertEqualsWithDelta(1.0, (float) $rich->fresh()->points, 0.0001);
        $logs = PointLog::where(['user_id' => $rich->id, 'source' => 'decay'])->get();
        $this->assertCount(1, $logs);
        $this->assertEqualsWithDelta(-1.5, $logs[0]->amount, 0.0001);
        $this->assertSame('Qum saatı', $logs[0]->sourceLabel());
        $this->assertEqualsWithDelta(-0.4, (float) PointLog::where(['user_id' => $poor->id, 'source' => 'decay'])->sum('amount'), 0.0001);
        $this->assertSame(0, PointLog::whereIn('user_id', [$waiter->id, $admin->id])->where('source', 'decay')->count());

        // dəqiqədən az keçibsə — 0,001-dən az, heç nə çıxılmır
        $this->hoursAgo(0.01);
        $this->assertSame(0.0, PointsDecay::run());
    }

    public function test_pages_show_hourglass_and_live_balance(): void
    {
        config(['games.points_decay_per_day' => 1]);
        $u = $this->user(3);
        $this->actingAs($u)->get(route('account'))->assertOk()
            ->assertSee('Xallar qum saatı kimi azalır!')->assertSee('data-live-points="3"', false)->assertSee('window.POINTS_DECAY', false);
        $this->get(route('market'))->assertOk()->assertSee('Xallar qum saatı kimi azalır!');
        $this->get(route('games.stack'))->assertOk()->assertSee('class="hourglass', false);

        // ofisiant üçün və söndürüləndə göstərilmir
        $this->actingAs($this->user(3, User::TYPE_WAITER))->get(route('account'))->assertOk()->assertDontSee('qum saatı kimi azalır');
        config(['games.points_decay_per_day' => 0]);
        $this->actingAs($u)->get(route('account'))->assertOk()->assertDontSee('qum saatı kimi azalır')->assertDontSee('window.POINTS_DECAY', false);
    }
}
