{{-- Çek yüklə — cashback: qonaq restoran hesabının çekini yükləyir, admin təsdiqləyəndə məbləğin faizi xal kimi yazılır --}}
@php
    $rcPercent = \App\Models\Receipt::percent();
    $rcMin = (float) config('receipts.min_amount', 10);
    $rcLimit = (int) config('receipts.daily_limit', 3);
    $rcList = \App\Models\Receipt::where('user_id', $me->id)->latest('id')->limit(5)->get();
    $rcLeft = $rcLimit > 0 ? max(0, $rcLimit - \App\Models\Receipt::todayCount($me->id)) : null;
@endphp
<div class="acc-card mt-4 rc-card" id="cekler">
    <div class="acc-head"><span class="acc-ico"><i class="fa fa-receipt"></i></span><h5>Çek yüklə — {{ $fmt($rcPercent) }}% xal qazan</h5></div>
    <p class="acc-note">Restoranda ödədiyiniz hesabın çekinin şəklini yükləyin. Admin yoxlayıb təsdiqləyəndə məbləğin <b>{{ $fmt($rcPercent) }}%-i</b> xal kimi balansınıza yazılır — məs. <b>100 AZN</b> hesab → <b>+{{ $fmt(\App\Models\Receipt::pointsFor(100)) }} xal</b>. Ən az {{ $fmt($rcMin) }} AZN.</p>

    @if (session('receipt_sent'))
        <div class="alert-ok mb-3"><i class="fa fa-check-circle me-2"></i>Çek göndərildi! Admin yoxlayan kimi xal balansınıza yazılacaq.</div>
    @endif
    @error('receipt') <div class="alert-soft mb-3">{{ $message }}</div> @enderror

    @if ($rcLeft === 0)
        <div class="ig-pending"><i class="fa fa-hourglass-half me-2"></i>Bu gün üçün çek limiti ({{ $rcLimit }}) dolub. Sabah yenidən yükləyə bilərsiniz.</div>
    @else
        <form method="POST" action="{{ route('account.receipt') }}" enctype="multipart/form-data" class="rc-form">
            @csrf
            <label class="btn btn-ghost-dark rc-file">
                <i class="fa fa-camera me-2"></i><span id="rcFileName">Çekin şəklini seç</span>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required hidden
                       onchange="document.getElementById('rcFileName').textContent = this.files[0] ? this.files[0].name : 'Çekin şəklini seç'">
            </label>
            <div class="rc-amount">
                <label for="rcAmount" class="visually-hidden">Hesabın məbləği (AZN)</label>
                <input type="number" id="rcAmount" name="amount" value="{{ old('amount') }}" step="0.01" min="0" inputmode="decimal" placeholder="Məbləğ, AZN" title="Hesabın məbləği — istəyə görə">
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa fa-upload me-2"></i>Göndər</button>
        </form>
    @endif

    @if ($rcList->isNotEmpty())
        <h6 class="acc-sub mt-4"><i class="fa fa-history me-2"></i>Son çeklərim</h6>
        <ul class="rc-list">
            @foreach ($rcList as $r)
                <li>
                    <a href="{{ route('receipts.image', $r) }}" target="_blank" rel="noopener" class="rc-thumb"><img src="{{ route('receipts.image', $r) }}" alt="Çek" loading="lazy"></a>
                    <div class="rc-info">
                        <small class="text-muted">{{ $r->created_at->timezone('Asia/Baku')->format('d.m.Y H:i') }}</small>
                        @if ($r->status === \App\Models\Receipt::APPROVED)
                            <span class="rc-status ok"><i class="fa fa-check-circle me-1"></i>Təsdiqləndi — {{ $fmt($r->amount) }} AZN, <b>+{{ $fmt($r->points) }} xal</b></span>
                        @elseif ($r->status === \App\Models\Receipt::REJECTED)
                            <span class="rc-status no"><i class="fa fa-times-circle me-1"></i>Rədd edildi{{ $r->reject_reason ? ': ' . $r->reject_reason : '' }}</span>
                        @else
                            <span class="rc-status wait"><i class="fa fa-hourglass-half me-1"></i>Yoxlanılır{{ $r->amount_claimed ? ' · ' . $fmt($r->amount_claimed) . ' AZN' : '' }}</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
<style>
    .rc-form { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .rc-file { margin: 0; cursor: pointer; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .rc-amount input { width: 200px; max-width: 100%; padding: 9px 12px; border: 1px solid rgba(0,0,0,.15); border-radius: 10px; }
    .rc-list { list-style: none; padding: 0; margin: 0; display: grid; gap: 10px; }
    .rc-list li { display: flex; gap: 12px; align-items: center; }
    .rc-thumb img { width: 48px; height: 64px; object-fit: cover; border-radius: 8px; border: 1px solid rgba(0,0,0,.1); }
    .rc-info { display: flex; flex-direction: column; min-width: 0; }
    .rc-status.ok { color: #1f7a3a; }
    .rc-status.no { color: #a3242f; }
    .rc-status.wait { color: #9a6a12; }
</style>
