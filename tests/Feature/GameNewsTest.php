<?php

namespace Tests\Feature;

use App\Models\GameNews;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Oyunlar səhifəsindəki xəbər lenti: admin yazır, səhifədə yalnız aktiv və vaxtı bitməmiş xəbərlər görünür */
class GameNewsTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $type = User::TYPE_GUEST): User
    {
        $u = User::create([
            'name' => 'Xəbər Testi',
            'email' => 'gn' . uniqid() . '@example.com',
            'phone' => '+99450' . random_int(1000000, 9999999),
            'password' => 'secret123',
        ]);
        $u->forceFill(['phone_verified_at' => now(), 'type' => $type])->save();

        return $u->fresh();
    }

    protected function setUp(): void
    {
        parent::setUp();
        GameNews::query()->delete(); // yalnız tranzaksiya daxilində
    }

    public function test_admin_adds_edits_hides_and_deletes_news(): void
    {
        $admin = $this->user(User::TYPE_ADMIN);

        $this->actingAs($admin)->get(route('admin.news'))->assertOk()->assertSee('Yeni xəbər');

        $this->actingAs($admin)->post(route('admin.news.store'), [
            'text' => 'Yeni il həftəsi: 2 qat xal!', 'link' => '/oyunlar/bilik-yarisi', 'ends_at' => '2030-01-01T10:00',
        ])->assertRedirect(route('admin.news'));
        $news = GameNews::firstOrFail();
        $this->assertTrue($news->is_active);
        $this->assertSame('2030-01-01 06:00', $news->ends_at->format('Y-m-d H:i')); // Bakı vaxtı → UTC

        // "Görünür" işarəsi göndərilməyəndə gizlənir
        $this->actingAs($admin)->put(route('admin.news.update', $news), ['text' => 'Düzəldilmiş xəbər', 'sort' => 2])->assertRedirect();
        $news->refresh();
        $this->assertSame('Düzəldilmiş xəbər', $news->text);
        $this->assertFalse($news->is_active);
        $this->assertNull($news->link);

        $this->actingAs($admin)->delete(route('admin.news.destroy', $news))->assertRedirect();
        $this->assertDatabaseMissing('game_news', ['id' => $news->id]);
    }

    public function test_link_must_be_local_path_or_http(): void
    {
        $admin = $this->user(User::TYPE_ADMIN);
        foreach (['javascript:alert(1)', '//evil.example', 'oyunlar'] as $bad) {
            $this->actingAs($admin)->post(route('admin.news.store'), ['text' => 'X', 'link' => $bad])->assertSessionHasErrors('link');
        }
        $this->actingAs($admin)->post(route('admin.news.store'), ['text' => 'X', 'link' => 'https://instagram.com/x'])->assertSessionHasNoErrors();
    }

    public function test_only_admins_manage_news(): void
    {
        $this->actingAs($this->user(User::TYPE_WAITER))->get(route('admin.news'))->assertForbidden();
        $this->actingAs($this->user())->post(route('admin.news.store'), ['text' => 'X'])->assertForbidden();
        $this->assertSame(0, GameNews::count());
    }

    public function test_games_page_shows_only_visible_news_in_order(): void
    {
        GameNews::create(['text' => 'İkinci xəbər', 'sort' => 2]);
        GameNews::create(['text' => 'Birinci xəbər', 'sort' => 1, 'link' => 'https://instagram.com/x']);
        GameNews::create(['text' => 'Gizli xəbər', 'is_active' => false]);
        GameNews::create(['text' => 'Bitmiş xəbər', 'ends_at' => now()->subMinute()]);

        $this->get(route('games.index'))->assertOk()
            ->assertSee('id="news-strip"', false)
            ->assertSeeInOrder(['Birinci xəbər', 'İkinci xəbər'])
            ->assertSee('target="_blank"', false)
            ->assertDontSee('Gizli xəbər')->assertDontSee('Bitmiş xəbər');
    }

    public function test_no_news_items_without_news(): void
    {
        $this->get(route('games.index'))->assertOk()
            ->assertSee('id="news-strip"', false) // canlı hadisələr üçün yer qalır
            ->assertDontSee('data-news', false);
    }
}
