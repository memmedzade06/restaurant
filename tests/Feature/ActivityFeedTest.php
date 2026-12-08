<?php

namespace Tests\Feature;

use App\Models\GameResult;
use App\Models\PointLog;
use App\Models\User;
use App\Models\WheelSpin;
use App\Services\ActivityFeed;
use App\Services\Points;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Oyunlar səhifəsindəki "Canlı lent": kim nə qazandı, qısa adla, kupon kodu olmadan */
class ActivityFeedTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $name, bool $admin = false): User
    {
        $u = User::create([
            'name' => $name,
            'email' => 'af' . uniqid() . '@example.com',
            'phone' => '+99450' . random_int(1000000, 9999999),
            'password' => 'secret123',
        ]);
        $u->forceFill(['phone_verified_at' => now(), 'is_admin' => $admin])->save();

        return $u->fresh();
    }

    private function prize(User $u, string $game, string $label): WheelSpin
    {
        return WheelSpin::create([
            'user_id' => $u->id, 'game' => $game, 'prize_key' => 'k', 'prize_label' => $label,
            'code' => WheelSpin::newCode(), 'spun_on' => now()->toDateString(), 'expires_at' => now()->addHour(),
        ]);
    }

    private function feedFor(User $u): array
    {
        return collect(ActivityFeed::build())->where('name', $u->short_name)->values()->all();
    }

    public function test_prizes_points_and_nard_wins_show_with_short_name_and_no_code(): void
    {
        $leyla = $this->user('Leyla Əliyeva');
        $spin = $this->prize($leyla, 'claw', 'Paxlava');
        GameResult::create(['user_id' => $leyla->id, 'game' => 'nard', 'won' => true, 'mars' => true, 'points' => 2]);

        $texts = collect($this->feedFor($leyla))->pluck('text');
        $this->assertContains('Hədiyyə Kranından «Paxlava» götürdü', $texts);
        $this->assertContains('nərddə mars ilə qalib gəldi', $texts);
        $this->assertContains('bizə qoşuldu', $texts);
        $this->assertStringNotContainsString($spin->code, json_encode(ActivityFeed::build()));
    }

    public function test_quiz_stage_points_of_one_game_merge_into_one_line(): void
    {
        $u = $this->user('Nicat Məmmədov');
        Points::log($u->id, 0.25, 'quiz', ['stage' => 3]);
        Points::log($u->id, 0.5, 'quiz', ['stage' => 4]);
        Points::log($u->id, 0.5, 'quiz', ['stage' => 5]);

        $quiz = collect($this->feedFor($u))->filter(fn ($e) => str_contains($e['text'], 'Bilik Yarışı'))->values();
        $this->assertCount(1, $quiz);
        $this->assertSame('Bilik Yarışında 1,25 xal qazandı', $quiz[0]['text']);
    }

    public function test_old_quiz_points_stay_a_separate_line(): void
    {
        $u = $this->user('Aysel Quliyeva');
        Points::log($u->id, 0.25, 'quiz', ['stage' => 3]);
        PointLog::where('user_id', $u->id)->update(['created_at' => now()->subHour()]);
        Points::log($u->id, 0.5, 'quiz', ['stage' => 4]);

        $quiz = collect($this->feedFor($u))->filter(fn ($e) => str_contains($e['text'], 'Bilik Yarışı'));
        $this->assertCount(2, $quiz);
    }

    public function test_staff_spending_and_admin_corrections_are_hidden(): void
    {
        $admin = $this->user('Admin Adminov', admin: true);
        $this->prize($admin, 'wheel', 'Çay');
        $u = $this->user('Rəşad Kərimov');
        Points::log($u->id, 3, 'admin', [], null, $admin->id, 'düzəliş');
        Points::log($u->id, -1, 'market', ['label' => 'Çaynik çay', 'code' => 'QP-X']);

        $waiter = $this->user('Ofisiant Vüqar');
        $waiter->forceFill(['type' => User::TYPE_WAITER])->save();
        Points::log($waiter->id, 0.5, 'quiz', ['stage' => 4]);

        $this->assertSame([], $this->feedFor($admin));
        $this->assertSame([], $this->feedFor($waiter));
        $this->assertSame(['bizə qoşuldu'], collect($this->feedFor($u))->pluck('text')->all());
    }

    public function test_old_events_are_left_out(): void
    {
        $u = $this->user('Köhnə Oyunçu');
        $this->prize($u, 'wheel', 'Çay')->forceFill(['created_at' => now()->subDays(ActivityFeed::DAYS + 1)])->save();
        $u->forceFill(['phone_verified_at' => now()->subDays(ActivityFeed::DAYS + 1)])->save();

        $this->assertSame([], $this->feedFor($u));
    }

    public function test_games_page_and_online_poll_carry_the_feed(): void
    {
        $u = $this->user('Leyla Əliyeva');
        $this->prize($u, 'claw', 'Paxlava');

        $this->get(route('games.index'))->assertOk()->assertSee('id="news-strip"', false)
            // canlı hadisələr xəbər lentinə JSON ilə gəlir
            ->assertViewHas('feed', fn ($feed) => in_array('Hədiyyə Kranından «Paxlava» götürdü', array_column($feed, 'text'), true))
            ->assertDontSee('Canlı lent');

        $feed = $this->getJson(route('games.online'))->assertOk()->json('feed');
        $this->assertContains('Hədiyyə Kranından «Paxlava» götürdü', collect($feed)->pluck('text'));
    }
}
