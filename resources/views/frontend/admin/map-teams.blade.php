@extends('frontend.layouts.app')
@section('title', 'Admin · Komandalar - 50 Qəpik')

@section('content')
<section class="page-hero page-hero-sm">
    <div class="container">
        <span class="eyebrow">Admin panel</span>
        <h1>Xəritə savaşı — komandalar</h1>
        <p>Komanda adlarını oyunçular özləri yazır: yaraşmayan adı dəyişin və ya komandanı silin</p>
    </div>
</section>

<section class="section pt-4">
    <div class="container">
        @include('frontend.admin._nav', ['active' => 'teams'])

        @foreach (['success' => 'success', 'error' => 'danger'] as $key => $cls)
            @if (session($key))
                <div class="alert alert-{{ $cls }} admin-alert">{{ session($key) }}</div>
            @endif
        @endforeach
        @if ($errors->any())
            <div class="alert alert-danger admin-alert">{{ $errors->first() }}</div>
        @endif

        <div class="side-card">
            @if ($teams->isEmpty())
                <p class="text-muted mb-0">Hələ komanda yoxdur.</p>
            @else
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead>
                            <tr><th>Komanda</th><th>Üzv</th><th>Yaradan</th><th>Yaradılıb</th><th><span class="visually-hidden">Əməliyyat</span></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($teams as $t)
                                <tr>
                                    <td>
                                        <form method="POST" action="{{ route('admin.teams.update', $t) }}" class="d-flex align-items-center gap-2">
                                            @csrf
                                            @method('PUT')
                                            <span class="mw-dot" style="background: {{ $t->color }}"></span>
                                            <input type="text" name="name" value="{{ $t->name }}" class="form-control form-control-sm" style="max-width: 220px" maxlength="40" required aria-label="Komandanın adı">
                                            <button type="submit" class="btn btn-sm btn-success" title="Adı yadda saxla"><i class="fa fa-check"></i></button>
                                        </form>
                                    </td>
                                    <td>{{ $t->members_count }}</td>
                                    <td>@if ($t->creator)<a href="{{ route('admin.users.edit', $t->creator) }}">{{ $t->creator->name }}</a>@else <span class="text-muted">—</span>@endif</td>
                                    <td>{{ $t->created_at->timezone('Asia/Baku')->format('d.m.Y H:i') }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('admin.teams.destroy', $t) }}" onsubmit="return confirm('Komanda silinsin? Üzvlər komandasız qalacaq, bölgələri boşalacaq.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa fa-trash me-1"></i>Sil</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</section>
@endsection
