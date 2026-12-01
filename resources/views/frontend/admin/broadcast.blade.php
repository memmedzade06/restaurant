@extends('frontend.layouts.app')
@section('title', 'Admin · Hamıya mesaj - 50 Qəpik')

@section('content')
<section class="page-hero page-hero-sm">
    <div class="container">
        <span class="eyebrow">Admin panel · Mesajlar</span>
        <h1>Hamıya mesaj</h1>
        <p>Mesaj seçdiyiniz istifadəçilərin hamısının söhbətinə gedir — onlar onu profildə və chat-də görür</p>
    </div>
</section>

<section class="section pt-4">
    <div class="container">
        @include('frontend.admin._nav', ['active' => 'support'])

        @foreach (['success' => 'success', 'error' => 'danger'] as $key => $cls)
            @if (session($key))
                <div class="alert alert-{{ $cls }} admin-alert">{{ session($key) }}</div>
            @endif
        @endforeach

        <div class="row justify-content-center">
            <div class="col-lg-9">
                <a href="{{ route('admin.support') }}" class="btn btn-sm btn-outline-secondary mb-3"><i class="fa fa-arrow-left me-1"></i>Bütün söhbətlər</a>

                <div class="side-card">
                    <form method="POST" action="{{ route('admin.support.broadcast.store') }}" id="broadcastForm" enctype="multipart/form-data">
                        @csrf
                        <label class="form-label fw-bold" for="broadcastBody">Mesaj</label>
                        <textarea name="body" id="broadcastBody" rows="4" maxlength="{{ \App\Models\SupportMessage::MAX_LENGTH }}" class="form-control mb-1"
                                  placeholder="Məs.: Bu axşam saat 20:00-da canlı musiqi! Masanızı əvvəlcədən rezerv edin.">{{ old('body') }}</textarea>
                        @error('body') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

                        {{-- istəyə görə: mesajın altında düymə — istifadəçi basıb saytın həmin səhifəsinə keçir --}}
                        <div class="row g-2 mt-2">
                            <div class="col-md-7">
                                <label class="form-label fw-bold mb-1" for="broadcastLink">Link <span class="fw-normal text-muted">(istəyə görə)</span></label>
                                <input type="text" name="link_url" id="broadcastLink" maxlength="500" class="form-control" value="{{ old('link_url') }}"
                                       placeholder="/hediyye-marketi və ya https://...">
                                @error('link_url') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-5">
                                <label class="form-label fw-bold mb-1" for="broadcastLinkLabel">Düymənin yazısı</label>
                                <input type="text" name="link_label" id="broadcastLinkLabel" maxlength="60" class="form-control" value="{{ old('link_label') }}"
                                       placeholder="Məs.: Hədiyyə marketinə keç">
                                @error('link_label') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <label class="form-label fw-bold mb-1 mt-3" for="broadcastFile">Fayl <span class="fw-normal text-muted">(istəyə görə)</span></label>
                        <input type="file" name="file" id="broadcastFile" class="form-control" accept=".{{ str_replace(',', ',.', \App\Models\SupportMessage::FILE_TYPES) }}">
                        @error('file') <div class="text-danger small">{{ $message }}</div> @enderror
                        @if ($errors->any() && ! $errors->has('file'))
                            {{-- xəta olanda brauzer seçilmiş faylı saxlamır — yenidən seçmək lazımdır --}}
                            <div class="text-danger small fw-bold"><i class="fa fa-exclamation-triangle me-1"></i>Fayl seçmişdinizsə, onu yenidən seçin — xətadan sonra fayl yadda qalmır.</div>
                        @endif
                        <p class="small text-muted mt-1 mb-0">Şəkil, video (mp4, mov, webm — ən çox {{ \App\Models\SupportMessage::VIDEO_MAX_KB / 1024 }} MB), PDF, Word, Excel və ya mətn faylı (ən çox {{ \App\Models\SupportMessage::FILE_MAX_KB / 1024 }} MB). Şəkil və video söhbətdə görünür, video böyük ekranda da açılır; qalan fayllar yüklənir.</p>
                        <p class="small text-muted mt-2 mb-0">Link yazsanız, mesajın altında düymə görünəcək. Saytın səhifəsi üçün yalnız yolu yazın (məs. <code>/hediyye-marketi</code>, <code>/oyunlar</code>). Yazı boş qalsa: «{{ \App\Models\SupportMessage::DEFAULT_LINK_LABEL }}».</p>

                        <div class="fw-bold mt-3 mb-2">Kimə</div>
                        @foreach ($audiences as $key => $a)
                            <label class="broadcast-audience">
                                <input type="radio" name="audience" value="{{ $key }}" data-count="{{ $a['count'] }}" data-channels='@json($a['channels'])' data-allowed='@json($a['allowed'])' @checked(old('audience', 'all') === $key)>
                                <span><b>{{ $a['label'] }}</b> <span class="badge bg-secondary ms-1">{{ $a['count'] }} nəfər</span>
                                    <small class="d-block text-muted">{{ $a['hint'] }}</small></span>
                            </label>
                        @endforeach
                        @error('audience') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

                        {{-- hara göndərilsin: bir və ya bir neçəsi; yanında seçilmiş qrupda neçə nəfərə çatacağı --}}
                        <div class="fw-bold mt-3 mb-2">Hara göndərilsin</div>
                        @php $oldChannels = old('channels', ['chat']); @endphp
                        <div class="broadcast-channels">
                            @foreach (\App\Models\SupportBroadcast::CHANNELS as $ch => [$chLabel, $chHint, $chIcon])
                                <label class="broadcast-channel">
                                    <input type="checkbox" name="channels[]" value="{{ $ch }}" @checked(in_array($ch, $oldChannels, true))
                                           @if ($ch === 'telegram' && ! $telegramReady) disabled @endif>
                                    <span><i class="{{ $chIcon }} me-1"></i><b>{{ $chLabel }}</b>
                                        <span class="badge bg-secondary ms-1" data-channel-count="{{ $ch }}">{{ $audiences[old('audience', 'all')]['channels'][$ch] ?? 0 }} nəfər</span>
                                        <small class="d-block text-muted">{{ $ch === 'telegram' && ! $telegramReady ? 'Telegram botu qoşulmayıb (TELEGRAM_BOT_TOKEN)' : $chHint }}</small></span>
                                </label>
                            @endforeach
                        </div>
                        @error('channels') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
                        @error('channels.*') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

                        <p class="small text-muted mt-3 mb-3"><i class="fa fa-info-circle me-1"></i>Ofisiant və adminlərə getmir. İstifadəçi saytda cavab yazsa, söhbət <a href="{{ route('admin.support') }}">Mesajlar</a> siyahısında görünəcək. Telegram və e-poçt arxa planda göndərilir — nəticə aşağıdakı tarixçədə görünür. E-poçtda {{ \App\Mail\BroadcastMail::ATTACH_MAX_BYTES / 1048576 }} MB-dan böyük fayl (məs. video) məktuba əlavə olunmur — məktubda {{ \App\Mail\BroadcastMail::LINK_DAYS }} gün açılan "Videoya bax" linki olur.</p>
                        <button type="submit" class="btn btn-wine px-4"><i class="fa fa-paper-plane me-2"></i>Göndər</button>
                    </form>
                </div>

                <div class="side-card mt-4">
                    <h5 class="mb-3"><i class="fa fa-history me-2 text-primary"></i>Göndərilmiş mesajlar</h5>
                    @if ($history->isEmpty())
                        <p class="text-muted mb-0">Hələ hamıya mesaj göndərilməyib.</p>
                    @else
                        <div class="broadcast-history">
                            @foreach ($history as $b)
                                <div class="broadcast-item">
                                    <div class="broadcast-meta">
                                        <span>{{ $b->created_at->timezone('Asia/Baku')->format('d.m.Y H:i') }} · {{ $b->admin?->name ?? '—' }}</span>
                                        <span>{{ $b->audienceLabel() }}</span>
                                    </div>
                                    {{-- hər kanalın nəticəsi: Telegram/e-poçt arxa planda göndərilir (çatdı / cəmi) --}}
                                    <div class="broadcast-results">
                                        @if ($b->hasChannel('chat'))
                                            <span><i class="fa fa-comments me-1"></i>Söhbət: <b>{{ $b->recipients }}</b></span>
                                            @if ($b->recipients)
                                                {{-- sayt söhbətində oxuyanlar: istifadəçi söhbəti açanda mesaj "oxundu" olur --}}
                                                <a href="{{ route('admin.support.broadcast.readers', $b) }}" class="broadcast-read">
                                                    <i class="fa fa-check-double me-1"></i>Oxuyub: <b>{{ $b->read_count }}</b> / {{ $b->recipients }}
                                                    ({{ (int) round($b->read_count * 100 / max(1, $b->recipients)) }}%) <i class="fa fa-arrow-right ms-1"></i>
                                                </a>
                                            @endif
                                        @endif
                                        {{-- "…" — hələ başlamayıb (növbədə), rəqəm — neçəsinə çatıb; səhifəni yeniləyəndə artır --}}
                                        @if ($b->hasChannel('telegram'))
                                            <span><i class="fab fa-telegram-plane me-1"></i>Telegram: <b>{{ $b->telegram_sent ?? '…' }}</b> / {{ $b->telegram_total }}@if ($b->telegram_sent === null && $b->created_at->gt(now()->subHour())) <small class="text-muted">(növbədə)</small>@endif</span>
                                        @endif
                                        @if ($b->hasChannel('email'))
                                            <span><i class="fa fa-envelope me-1"></i>E-poçt: <b>{{ $b->email_sent ?? '…' }}</b> / {{ $b->email_total }}@if ($b->email_sent === null && $b->created_at->gt(now()->subHour())) <small class="text-muted">(növbədə)</small>@endif</span>
                                        @endif
                                    </div>
                                    @if ($b->hasChannel('telegram') && ($tgError = \Illuminate\Support\Facades\Cache::get(\App\Services\BroadcastSender::errorKey($b->id))))
                                        {{-- Telegram-ın rədd etmə səbəbi (bloklayanlar sayılmır) --}}
                                        <div class="small text-danger mb-1"><i class="fa fa-exclamation-triangle me-1"></i>Telegram xətası: {{ $tgError }}</div>
                                    @endif
                                    <div class="broadcast-body">{{ $b->body }}</div>
                                    @if ($b->attachment_path)
                                        <div class="small mt-1"><i class="fa fa-paperclip me-1 text-primary"></i>{{ $b->attachment_name }} ({{ \App\Models\SupportMessage::humanSize((int) $b->attachment_size) }})</div>
                                    @endif
                                    @if ($b->link_url)
                                        <div class="small mt-1"><i class="fa fa-link me-1 text-primary"></i>{{ $b->link_label ?: \App\Models\SupportMessage::DEFAULT_LINK_LABEL }} → <a href="{{ $b->link_url }}" target="_blank" rel="noopener">{{ $b->link_url }}</a></div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-3">{{ $history->links() }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@section('js')
<script>
    var form = document.getElementById('broadcastForm');
    var names = { chat: 'sayt söhbətinə', telegram: 'Telegram-a', email: 'e-poçtla' };
    function counts() {
        var r = form.querySelector('input[name="audience"]:checked');
        return r ? JSON.parse(r.dataset.channels) : {};
    }
    // qrup dəyişəndə kanalların yanındakı say yenilənir; qrupda olmayan kanal bağlanır (məs. təsdiqlənməmişlər — yalnız e-poçt)
    function syncAudience() {
        var r = form.querySelector('input[name="audience"]:checked');
        if (!r) return;
        var c = counts(), allowed = JSON.parse(r.dataset.allowed || '[]');
        form.querySelectorAll('[data-channel-count]').forEach(function (el) { el.textContent = (c[el.dataset.channelCount] || 0) + ' nəfər'; });
        var boxes = form.querySelectorAll('input[name="channels[]"]');
        boxes.forEach(function (x) {
            if (x.dataset.off === undefined) x.dataset.off = x.disabled ? '1' : ''; // serverin bağladığı (məs. Telegram botu yoxdur)
            var ok = allowed.indexOf(x.value) !== -1 && !x.dataset.off;
            x.disabled = !ok;
            if (!ok) x.checked = false;
            x.closest('.broadcast-channel').style.opacity = ok ? '' : '.45';
        });
        // yalnız bir kanal mümkündürsə, onu özü seçir
        var open = Array.prototype.filter.call(boxes, function (x) { return !x.disabled; });
        if (open.length === 1) open[0].checked = true;
    }
    form.querySelectorAll('input[name="audience"]').forEach(function (r) { r.addEventListener('change', syncAudience); });
    syncAudience();
    // göndərməzdən əvvəl: hara və neçə nəfərə gedəcəyini soruşuruq
    form.addEventListener('submit', function (e) {
        var c = counts(), parts = [];
        form.querySelectorAll('input[name="channels[]"]:checked').forEach(function (x) { parts.push(names[x.value] + ' ' + (c[x.value] || 0) + ' nəfərə'); });
        if (!parts.length) { e.preventDefault(); alert('Hara göndəriləcəyini seçin: sayt söhbəti, Telegram və ya e-poçt.'); return; }
        if (!confirm('Mesaj ' + parts.join(', ') + ' göndəriləcək. Göndərilsin?')) e.preventDefault();
    });
</script>
@endsection
