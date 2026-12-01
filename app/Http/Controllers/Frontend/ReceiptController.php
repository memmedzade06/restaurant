<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Hesabım → Cashback: qonaq restoran hesabının çekinin şəklini yükləyir — admin təsdiqləyəndə məbləğin faizi xal kimi yazılır */
class ReceiptController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $back = redirect(route('account') . '#cashback');

        if (! $user->earnsGamePoints()) {
            return $back->withErrors(['receipt' => 'Ofisiant və admin hesabları çekə görə xal almır.']);
        }

        // xətalar bir açarda ("receipt") — kartda bir yerdə göstərilir
        $v = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:' . (int) config('receipts.max_kb', 10240)],
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
        ], [
            'image.required' => 'Çekin şəklini seçin.',
            'image.mimes' => 'Yalnız şəkil yükləyin (jpg, png, webp).',
            'image.max' => 'Şəkil ən çox ' . round(config('receipts.max_kb', 10240) / 1024) . ' MB ola bilər.',
            'image.*' => 'Şəkli yükləmək alınmadı — yenidən cəhd edin.',
            'amount.*' => 'Məbləği rəqəmlə yazın (məs. 45.50).',
        ]);
        if ($v->fails()) {
            return $back->withInput()->withErrors(['receipt' => $v->errors()->first()]);
        }
        $data = $v->validated();

        $limit = (int) config('receipts.daily_limit', 3);
        if ($limit > 0 && Receipt::todayCount($user->id) >= $limit) {
            return $back->withErrors(['receipt' => "Gündə ən çox {$limit} çek yükləmək olar. Sabah yenidən cəhd edin."]);
        }

        $file = $request->file('image');
        $hash = sha1_file($file->getRealPath());
        // eyni şəkil (rədd edilməmiş) artıq yüklənibsə — ikinci dəfə xal verilməsin
        if (Receipt::where('image_hash', $hash)->where('status', '!=', Receipt::REJECTED)->exists()) {
            return $back->withErrors(['receipt' => 'Bu çek artıq yüklənib.']);
        }

        $ext = strtolower($file->extension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $path = $file->storeAs('receipts/' . now()->format('Y/m'), Str::random(32) . '.' . $ext, 'local');

        Receipt::create([
            'user_id' => $user->id,
            'image_path' => $path,
            'image_hash' => $hash,
            'amount_claimed' => isset($data['amount']) ? round((float) $data['amount'], 2) : null,
            'status' => Receipt::PENDING,
        ]);

        return $back->with('receipt_sent', true);
    }

    /** Çekin şəkli: sahibi və admin görür */
    public function image(Request $request, Receipt $receipt): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->is_admin || $receipt->user_id === $user->id, 404);
        abort_unless(Storage::disk('local')->exists($receipt->image_path), 404);

        return Storage::disk('local')->response($receipt->image_path, null, ['X-Content-Type-Options' => 'nosniff']);
    }
}
