@extends('frontend.layouts.app')
@section('title', 'Admin · Cashback - 50 Qəpik')

@php($fmt = fn ($v) => \App\Services\Referrals::format((float) $v))

@section('content')
<section class="page-hero page-hero-sm">
    <div class="container">
        <span class="eyebrow">Admin panel</span>
        <h1>Cashback</h1>
        <p>Qonaqlar restoran hesabının çekini yükləyir — məbləği yoxlayıb təsdiqləyin, <b>{{ $fmt($percent) }}%-i</b> xal kimi balansa yazılır ({{ $fmt($min) }}–{{ $fmt($max) }} AZN)</p>
    </div>
</section>

<section class="section pt-4">
    <div class="container">
        @include('frontend.admin._nav', ['active' => 'receipts'])

        @foreach (['success' => 'success', 'error' => 'danger'] as $key => $cls)
            @if (session($key))
                <div class="alert alert-{{ $cls }} admin-alert">{{ session($key) }}</div>
            @endif
        @endforeach
        @if ($errors->any())
            <div class="alert alert-danger admin-alert">{{ $errors->first() }}</div>
        @endif

        <div class="side-card">
            <div class="d-flex flex-wrap align-items-center gap-2">
                @foreach (['pending' => 'Gözləyir', 'approved' => 'Təsdiqlənib', 'rejected' => 'Rədd edilib'] as $key => $label)
                    <a href="{{ route('admin.receipts', $key === 'pending' ? [] : ['status' => $key]) }}"
                       class="btn btn-sm {{ $status === $key ? 'btn-wine' : 'btn-outline-secondary' }}">{{ $label }} <span class="ms-1">({{ $counts[$key] ?? 0 }})</span></a>
                @endforeach
            </div>
            @if ($status === 'pending')
                <p class="small text-muted mt-3 mb-0"><i class="fa fa-info-circle me-1"></i>Şəklə basıb böyüdün. Məbləğ qonağın yazdığıdır — çekdəki <b>ödənilən</b> məbləğlə yoxlayın, lazımsa düzəldin. Çek nömrəsini yazsanız, həmin çekə ikinci dəfə xal verilməz. Uyğun deyilsə — səbəb seçib <b>Rədd et</b> (qonaq səbəbi görür).</p>
            @endif
        </div>

        <div class="side-card">
            @if ($receipts->isEmpty())
                <p class="text-muted mb-0">{{ $status === 'pending' ? 'Gözləyən çek yoxdur.' : 'Siyahı boşdur.' }}</p>
            @else
                <div class="rc-admin-list">
                    @foreach ($receipts as $r)
                        <div class="rc-admin-row">
                            <a href="{{ route('receipts.image', $r) }}" target="_blank" rel="noopener" class="rc-admin-thumb" title="Böyüt">
                                <img src="{{ route('receipts.image', $r) }}" alt="Çek #{{ $r->id }}" loading="lazy">
                            </a>
                            <div class="rc-admin-body">
                                <div class="mb-2">
                                    @if ($r->user)
                                        <a href="{{ route('admin.users.edit', $r->user) }}" class="fw-bold">{{ $r->user->name }}</a>
                                        <small class="text-muted ms-1">{{ $r->user->phone ? \App\Support\Phone::format($r->user->phone) : $r->user->email }}</small>
                                    @else
                                        <span class="text-muted">silinmiş istifadəçi</span>
                                    @endif
                                    <small class="d-block text-muted">Yüklənib: {{ $r->created_at->timezone('Asia/Baku')->format('d.m.Y H:i') }}
                                        · qonağın yazdığı: {{ $r->amount_claimed ? $fmt($r->amount_claimed) . ' AZN' : '—' }}</small>
                                </div>

                                @if ($r->status === 'pending')
                                    <form method="POST" action="{{ route('admin.receipts.approve', $r) }}" class="rc-admin-form">
                                        @csrf
                                        <label>Məbləğ, AZN
                                            <input type="number" name="amount" step="0.01" min="{{ $min }}" max="{{ $max }}" required class="form-control form-control-sm"
                                                   value="{{ old('amount', $r->amount_claimed) }}" data-percent="{{ $percent }}" oninput="this.closest('form').querySelector('.rc-pts').textContent = this.value ? '= ' + (Math.round(this.value * this.dataset.percent) / 100) + ' xal' : ''">
                                        </label>
                                        <label>Çek №
                                            <input type="text" name="receipt_no" maxlength="40" class="form-control form-control-sm" placeholder="istəyə görə">
                                        </label>
                                        <button type="submit" class="btn btn-sm btn-success"><i class="fa fa-check me-1"></i>Təsdiqlə</button>
                                        <span class="rc-pts small text-muted">{{ $r->amount_claimed ? '= ' . $fmt(\App\Models\Receipt::pointsFor($r->amount_claimed)) . ' xal' : '' }}</span>
                                    </form>
                                    <form method="POST" action="{{ route('admin.receipts.reject', $r) }}" class="rc-admin-form mt-2">
                                        @csrf
                                        <select name="reason" class="form-select form-select-sm" aria-label="Rədd səbəbi">
                                            @foreach (\App\Models\Receipt::REJECT_REASONS as $reason)
                                                <option value="{{ $reason }}">{{ $reason }}</option>
                                            @endforeach
                                            <option value="">Səbəbsiz</option>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa fa-times me-1"></i>Rədd et</button>
                                    </form>
                                @else
                                    <div class="small">
                                        @if ($r->status === 'approved')
                                            <span class="text-success fw-bold"><i class="fa fa-check-circle me-1"></i>{{ $fmt($r->amount) }} AZN → +{{ $fmt($r->points) }} xal</span>
                                            @if ($r->receipt_no)<span class="text-muted"> · çek {{ $r->receipt_no }}</span>@endif
                                        @else
                                            <span class="text-danger fw-bold"><i class="fa fa-times-circle me-1"></i>Rədd edilib</span>{{ $r->reject_reason ? ' — ' . $r->reject_reason : '' }}
                                        @endif
                                        <span class="d-block text-muted">{{ $r->reviewer?->name ?? '—' }} · {{ $r->reviewed_at?->timezone('Asia/Baku')->format('d.m.Y H:i') }}</span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3">{{ $receipts->links() }}</div>
            @endif
        </div>
    </div>
</section>
<style>
    .rc-admin-list { display: grid; gap: 14px; }
    .rc-admin-row { display: flex; gap: 16px; align-items: flex-start; padding-bottom: 14px; border-bottom: 1px solid rgba(0,0,0,.07); }
    .rc-admin-row:last-child { border-bottom: 0; padding-bottom: 0; }
    .rc-admin-thumb img { width: 110px; height: 150px; object-fit: cover; border-radius: 10px; border: 1px solid rgba(0,0,0,.12); }
    .rc-admin-body { flex: 1; min-width: 0; }
    .rc-admin-form { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; }
    .rc-admin-form label { font-size: .8rem; color: #6c757d; }
    .rc-admin-form input { width: 130px; }
    .rc-admin-form select { width: auto; max-width: 100%; }
    @media (max-width: 575px) { .rc-admin-thumb img { width: 80px; height: 110px; } }
</style>
@endsection
