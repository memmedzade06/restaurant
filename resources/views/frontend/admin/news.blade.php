@extends('frontend.layouts.app')
@section('title', 'Admin · Xəbər lenti - 50 Qəpik')

@section('content')
<section class="page-hero page-hero-sm">
    <div class="container">
        <span class="eyebrow">Admin panel</span>
        <h1>Xəbər lenti</h1>
        <p>Oyunlar səhifəsinin yuxarısındakı nazik lent: xəbərlər bir-bir sürüşərək göstərilir</p>
    </div>
</section>

<section class="section pt-4">
    <div class="container">
        @include('frontend.admin._nav', ['active' => 'news'])

        @foreach (['success' => 'success', 'error' => 'danger'] as $key => $cls)
            @if (session($key))
                <div class="alert alert-{{ $cls }} admin-alert">{{ session($key) }}</div>
            @endif
        @endforeach
        @if ($errors->any())
            <div class="alert alert-danger admin-alert">{{ $errors->first() }}</div>
        @endif

        {{-- yeni xəbər --}}
        <div class="side-card">
            <h5><i class="fa fa-plus-circle me-2 text-primary"></i>Yeni xəbər</h5>
            <form method="POST" action="{{ route('admin.news.store') }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-lg-6">
                    <label class="form-label small text-muted mb-1" for="news-text">Mətn (ən çox 200 simvol)</label>
                    <input type="text" name="text" id="news-text" class="form-control" maxlength="200" required
                           value="{{ old('text') }}" placeholder="🎄 31 dekabra qədər bütün oyunlarda 2 qat xal!">
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small text-muted mb-1" for="news-link">Link (istəyə görə)</label>
                    <input type="text" name="link" id="news-link" class="form-control" maxlength="255"
                           value="{{ old('link') }}" placeholder="/oyunlar/bilik-yarisi">
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small text-muted mb-1" for="news-ends">Bitmə vaxtı (istəyə görə)</label>
                    <input type="datetime-local" name="ends_at" id="news-ends" class="form-control" value="{{ old('ends_at') }}">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-wine"><i class="fa fa-bullhorn me-1"></i>Lentə əlavə et</button>
                    <span class="small text-muted ms-2">Link: sayt daxili ünvan <code>/...</code> və ya tam ünvan <code>https://...</code>. Bitmə vaxtı keçəndə xəbər özü gizlənir.</span>
                </div>
            </form>
        </div>

        {{-- mövcud xəbərlər --}}
        <div class="side-card">
            <h5><i class="fa fa-list me-2 text-primary"></i>Xəbərlər <span class="text-muted fw-normal">({{ $news->count() }})</span></h5>
            @if ($news->isEmpty())
                <p class="text-muted mb-0">Hələ xəbər yoxdur. Xəbər olmayanda lent Oyunlar səhifəsində görünmür.</p>
            @else
                <p class="small text-muted">Sıra: kiçik rəqəm əvvəl göstərilir. «Görünür» işarəsini götürsəniz, xəbər silinmədən gizlənir.</p>
                @foreach ($news as $n)
                    <form method="POST" action="{{ route('admin.news.update', $n) }}" class="news-admin-row row g-2 align-items-center {{ $n->isVisible() ? '' : 'is-hidden' }}">
                        @csrf
                        @method('PUT')
                        <div class="col-lg-5">
                            <input type="text" name="text" class="form-control form-control-sm" maxlength="200" required value="{{ $n->text }}" aria-label="Mətn">
                        </div>
                        <div class="col-sm-6 col-lg-2">
                            <input type="text" name="link" class="form-control form-control-sm" maxlength="255" value="{{ $n->link }}" placeholder="Link yoxdur" aria-label="Link">
                        </div>
                        <div class="col-sm-6 col-lg-2">
                            <input type="datetime-local" name="ends_at" class="form-control form-control-sm" aria-label="Bitmə vaxtı"
                                   value="{{ $n->ends_at?->timezone('Asia/Baku')->format('Y-m-d\TH:i') }}">
                        </div>
                        <div class="col-3 col-lg-1">
                            <input type="number" name="sort" class="form-control form-control-sm" min="0" max="999" value="{{ $n->sort }}" aria-label="Sıra" title="Sıra">
                        </div>
                        <div class="col-9 col-lg-2 d-flex align-items-center gap-2 justify-content-end">
                            <label class="form-check mb-0 small text-nowrap">
                                <input type="checkbox" name="is_active" value="1" class="form-check-input" @checked($n->is_active)> Görünür
                            </label>
                            <button type="submit" class="btn btn-sm btn-success" title="Yadda saxla"><i class="fa fa-check"></i></button>
                            <button type="submit" form="news-del-{{ $n->id }}" class="btn btn-sm btn-outline-danger" title="Sil"><i class="fa fa-trash"></i></button>
                        </div>
                        @if ($n->ends_at && ! $n->ends_at->isFuture())
                            <div class="col-12"><small class="text-muted"><i class="fa fa-clock me-1"></i>Vaxtı bitib — lentdə görünmür</small></div>
                        @endif
                    </form>
                    <form method="POST" action="{{ route('admin.news.destroy', $n) }}" id="news-del-{{ $n->id }}"
                          onsubmit="return confirm('Bu xəbər silinsin?')">
                        @csrf
                        @method('DELETE')
                    </form>
                @endforeach
            @endif
        </div>
    </div>
</section>
@endsection
