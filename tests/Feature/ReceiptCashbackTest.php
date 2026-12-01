<?php

namespace Tests\Feature;

use App\Models\PointLog;
use App\Models\Receipt;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Çek cashback-i: qonaq çekin şəklini yükləyir, admin məbləği təsdiqləyəndə faizi xal kimi yazılır */
class ReceiptCashbackTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['receipts.percent' => 5, 'receipts.min_amount' => 10, 'receipts.max_amount' => 500, 'receipts.daily_limit' => 3]);
    }

    private function user(array $attrs = []): User
    {
        $u = User::create([
            'name' => 'Çek Testi',
            'email' => 'rc' . uniqid() . '@example.com',
            'phone' => '+99450' . random_int(1000000, 9999999),
            'password' => 'secret123',
        ]);
        $u->forceFill($attrs + ['phone_verified_at' => now()])->save();

        return $u->fresh();
    }

    private function photo(string $seed = 'a'): UploadedFile
    {
        // hər çağırışda fərqli məzmun — eyni şəkil yoxlamasına düşməsin
        return UploadedFile::fake()->createWithContent("cek-{$seed}.jpg", "\xFF\xD8\xFF\xE0" . str_repeat($seed . uniqid(), 50));
    }

    private function upload(User $u, array $extra = [])
    {
        return $this->actingAs($u)->post(route('account.receipt'), ['image' => $this->photo()] + $extra);
    }

    public function test_guest_uploads_receipt_and_admin_approves_it_for_five_percent(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $guest = $this->user(['points' => 2]);

        $this->actingAs($guest)->get(route('account'))->assertOk()->assertSee('id="cashback"', false)->assertSee('Cashback — hesabın 5%-i xal kimi');

        $this->upload($guest, ['amount' => '100'])->assertRedirect(route('account') . '#cashback')->assertSessionHas('receipt_sent');
        $r = Receipt::where('user_id', $guest->id)->firstOrFail();
        $this->assertSame(Receipt::PENDING, $r->status);
        $this->assertSame(100.0, $r->amount_claimed);
        Storage::disk('local')->assertExists($r->image_path);
        $this->actingAs($guest)->get(route('account'))->assertSee('Yoxlanılır');

        // admin siyahıda görür; menyuda gözləyən çek sayı
        $this->actingAs($admin)->get(route('admin.receipts'))->assertOk()->assertSee($guest->name)->assertSee(route('admin.receipts.approve', $r));

        // admin məbləği düzəldir: 120 AZN → 6 xal
        $this->actingAs($admin)->post(route('admin.receipts.approve', $r), ['amount' => '120', 'receipt_no' => ' № 00 12 '])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '6 xal'));
        $r->refresh();
        $this->assertSame(Receipt::APPROVED, $r->status);
        $this->assertSame(120.0, $r->amount);
        $this->assertSame(6.0, $r->points);
        $this->assertSame('0012', $r->receipt_no);
        $this->assertSame(8.0, (float) $guest->fresh()->points);

        $log = PointLog::where('user_id', $guest->id)->where('source', 'receipt')->firstOrFail();
        $this->assertSame(6.0, $log->amount);
        $this->assertSame('120 AZN hesab — 5% cashback', $log->describe());
        // qonağa söhbətdə bildiriş
        $this->assertTrue(SupportMessage::where('user_id', $guest->id)->where('from_admin', true)->where('body', 'like', '%+6 xal%')->exists());
        $this->actingAs($guest)->get(route('account'))->assertSee('Təsdiqləndi')->assertSee('Cashback');

        // ikinci dəfə təsdiq — xal təkrar yazılmır
        $this->actingAs($admin)->post(route('admin.receipts.approve', $r), ['amount' => '120'])->assertSessionHas('error');
        $this->assertSame(8.0, (float) $guest->fresh()->points);
    }

    public function test_fractional_points_and_amount_limits(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $guest = $this->user();
        $this->upload($guest);
        $r = Receipt::where('user_id', $guest->id)->firstOrFail();

        // limitdən kənar məbləğ — xəta, heç nə yazılmır
        $this->actingAs($admin)->post(route('admin.receipts.approve', $r), ['amount' => '9.99'])->assertSessionHasErrors('amount');
        $this->actingAs($admin)->post(route('admin.receipts.approve', $r), ['amount' => '5000'])->assertSessionHasErrors('amount');
        $this->assertSame(Receipt::PENDING, $r->fresh()->status);

        $this->actingAs($admin)->post(route('admin.receipts.approve', $r), ['amount' => '37.40'])->assertSessionHas('success');
        $this->assertSame(1.87, $r->fresh()->points);
    }

    public function test_same_receipt_number_or_same_photo_gets_points_only_once(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $a = $this->user();
        $b = $this->user();

        // eyni şəkil — ikinci yükləmə rədd olunur (başqa istifadəçi də olsa)
        $file = $this->photo('same');
        $this->actingAs($a)->post(route('account.receipt'), ['image' => $file])->assertSessionHas('receipt_sent');
        $copy = UploadedFile::fake()->createWithContent('copy.jpg', file_get_contents(Storage::disk('local')->path(Receipt::where('user_id', $a->id)->value('image_path'))));
        $this->actingAs($b)->post(route('account.receipt'), ['image' => $copy])->assertSessionHasErrors(['receipt' => 'Bu çek artıq yüklənib.']);

        // eyni çek nömrəsi — ikinci təsdiq olmur
        $this->upload($b);
        $first = Receipt::where('user_id', $a->id)->firstOrFail();
        $second = Receipt::where('user_id', $b->id)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.receipts.approve', $first), ['amount' => '50', 'receipt_no' => 'A-77'])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('admin.receipts.approve', $second), ['amount' => '50', 'receipt_no' => 'a-77'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'artıq təsdiqlənib'));
        $this->assertSame(Receipt::PENDING, $second->fresh()->status);
        $this->assertSame(0.0, (float) $b->fresh()->points);
    }

    public function test_reject_shows_reason_and_daily_limit(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $guest = $this->user();
        $this->upload($guest);
        $r = Receipt::where('user_id', $guest->id)->firstOrFail();

        $this->actingAs($admin)->post(route('admin.receipts.reject', $r), ['reason' => Receipt::REJECT_REASONS[0]])->assertSessionHas('success');
        $this->assertSame(Receipt::REJECTED, $r->fresh()->status);
        $this->assertSame(0.0, (float) $guest->fresh()->points);
        $this->assertTrue(SupportMessage::where('user_id', $guest->id)->where('body', 'like', '%Şəkil oxunmur%')->exists());
        $this->actingAs($guest)->get(route('account'))->assertSee('Rədd edildi')->assertSee('Şəkil oxunmur');

        // gündə 3 çek (rədd edilən də sayılır)
        $this->upload($guest)->assertSessionHas('receipt_sent');
        $this->upload($guest)->assertSessionHas('receipt_sent');
        $this->upload($guest)->assertSessionHasErrors('receipt');
        $this->assertSame(3, Receipt::where('user_id', $guest->id)->count());
        $this->actingAs($guest)->get(route('account'))->assertSee('limiti');
    }

    public function test_validation_and_who_can_upload_or_see(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $guest = $this->user();
        $other = $this->user();
        $waiter = $this->user(['type' => User::TYPE_WAITER]);

        // şəkil olmadan, şəkil olmayan fayl
        $this->actingAs($guest)->post(route('account.receipt'), [])->assertSessionHasErrors('receipt');
        $this->actingAs($guest)->post(route('account.receipt'), ['image' => UploadedFile::fake()->create('cek.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('receipt');
        // ofisiant çek yükləmir; qeydiyyatsız — girişə
        $this->upload($waiter)->assertSessionHasErrors('receipt');
        auth()->logout();
        $this->post(route('account.receipt'), ['image' => $this->photo()])->assertRedirect(route('login'));
        $this->assertSame(0, Receipt::whereIn('user_id', [$guest->id, $waiter->id])->count());

        // şəkli sahibi və admin görür, başqası — yox
        $this->upload($guest);
        $r = Receipt::where('user_id', $guest->id)->firstOrFail();
        $this->actingAs($guest)->get(route('receipts.image', $r))->assertOk();
        $this->actingAs($admin)->get(route('receipts.image', $r))->assertOk();
        $this->actingAs($other)->get(route('receipts.image', $r))->assertNotFound();

        // admin səhifəsi və təsdiq — yalnız admin
        $this->actingAs($waiter)->get(route('admin.receipts'))->assertForbidden();
        $this->actingAs($guest)->post(route('admin.receipts.approve', $r), ['amount' => '100'])->assertForbidden();
        $this->assertSame(Receipt::PENDING, $r->fresh()->status);
    }
}
