<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Points;
use App\Services\Referrals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Admin → Cashback: qonaqların yüklədiyi çeklər — məbləği yoxlayıb təsdiqləmək (faizi xal kimi yazılır) və ya rədd etmək */
class ReceiptController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), [Receipt::APPROVED, Receipt::REJECTED], true)
            ? $request->query('status') : Receipt::PENDING;

        return view('frontend.admin.receipts', [
            'receipts' => Receipt::with(['user:id,name,phone,email,points', 'reviewer:id,name'])
                ->where('status', $status)
                ->orderBy($status === Receipt::PENDING ? 'created_at' : 'reviewed_at', $status === Receipt::PENDING ? 'asc' : 'desc')
                ->paginate(30)->withQueryString(),
            'status' => $status,
            'counts' => Receipt::selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'percent' => Receipt::percent(),
            'min' => (float) config('receipts.min_amount', 10),
            'max' => (float) config('receipts.max_amount', 500),
        ]);
    }

    public function approve(Request $request, Receipt $receipt): RedirectResponse
    {
        $min = (float) config('receipts.min_amount', 10);
        $max = (float) config('receipts.max_amount', 500);
        $data = $request->validate([
            'amount' => ['required', 'numeric', "min:{$min}", "max:{$max}"],
            'receipt_no' => ['nullable', 'string', 'max:40'],
        ], [
            'amount.required' => 'Çekin məbləğini yazın.',
            'amount.min' => "Məbləğ ən az {$min} AZN olmalıdır — daha az hesaba xal verilmir (rədd edin).",
            'amount.max' => "Məbləğ ən çox {$max} AZN ola bilər — rəqəmi yoxlayın.",
            'amount.*' => 'Məbləği rəqəmlə yazın (məs. 45.50).',
        ]);
        $admin = $request->user();
        $amount = round((float) $data['amount'], 2);
        $no = Receipt::normalizeNo($data['receipt_no'] ?? null);

        if ($no && Receipt::where('receipt_no', $no)->where('status', Receipt::APPROVED)->whereKeyNot($receipt->id)->exists()) {
            return back()->withInput()->with('error', "Çek {$no} artıq təsdiqlənib — ona ikinci dəfə xal verilmir. Bu çeki rədd edin.");
        }

        $given = DB::transaction(function () use ($receipt, $admin, $amount, $no) {
            $r = Receipt::whereKey($receipt->id)->lockForUpdate()->first();
            if (! $r || $r->status !== Receipt::PENDING) {
                return null; // artıq baxılıb (iki admin eyni anda basa bilər)
            }
            $user = User::whereKey($r->user_id)->lockForUpdate()->first();
            $points = $user && $user->earnsGamePoints() ? Receipt::pointsFor($amount) : 0;
            $r->update(['status' => Receipt::APPROVED, 'amount' => $amount, 'receipt_no' => $no, 'points' => $points,
                'reject_reason' => null, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            if ($points > 0) {
                $user->increment('points', $points);
                Points::log($user->id, $points, 'receipt', ['receipt_id' => $r->id, 'amount' => $amount, 'percent' => Receipt::percent(),
                    'receipt_no' => $no], null, $admin->id);
                $this->notify($r, $admin, 'Çekiniz təsdiqləndi ✅ ' . Referrals::format($amount) . ' AZN hesaba görə balansınıza +'
                    . Referrals::format($points) . ' xal yazıldı. Təşəkkür edirik!');
            }

            return $points;
        });

        return back()->with($given === null ? 'error' : 'success', $given === null
            ? 'Bu çekə artıq baxılıb.'
            : 'Çek təsdiqləndi' . ($given > 0 ? ' — ' . Referrals::format($given) . ' xal yazıldı.' : ' (bu hesab xal almır).'));
    }

    public function reject(Request $request, Receipt $receipt): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $reason = trim((string) ($data['reason'] ?? '')) ?: null;
        $admin = $request->user();

        $done = DB::transaction(function () use ($receipt, $admin, $reason) {
            $r = Receipt::whereKey($receipt->id)->lockForUpdate()->first();
            if (! $r || $r->status !== Receipt::PENDING) {
                return false;
            }
            $r->update(['status' => Receipt::REJECTED, 'reject_reason' => $reason, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            $this->notify($r, $admin, 'Yüklədiyiniz çek təsdiqlənmədi.' . ($reason ? ' Səbəb: ' . $reason : ''));

            return true;
        });

        return back()->with($done ? 'success' : 'error', $done ? 'Çek rədd edildi.' : 'Bu çekə artıq baxılıb.');
    }

    /** Qonağa sayt söhbətində bildiriş (küncdə "Yeni mesajınız var!") */
    private function notify(Receipt $r, User $admin, string $text): void
    {
        SupportMessage::create(['user_id' => $r->user_id, 'sender_id' => $admin->id, 'from_admin' => true, 'body' => $text,
            'link_url' => '/hesabim#cashback', 'link_label' => 'Cashback']);
    }
}
