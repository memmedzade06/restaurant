@extends('frontend.layouts.app')
@section('title', 'Xəritə savaşı - 50 Qəpik Oyunlar')

@section('content')
<section class="page-hero page-hero-sm">
    <div class="container">
        <span class="eyebrow">Oyunlar</span>
        <h1>Xəritə savaşı</h1>
        <p>Komandanla Azərbaycanın bölgələrini tut — həftənin qalibləri xal qazanır</p>
    </div>
</section>

<section class="section pt-4 games-scene">
    <div class="container">
        @include('frontend.games._topbar')

        {{-- Bütün məzmun JS ilə qurulur (public/js/games/map.js); komanda adları istifadəçilərindir — yalnız textContent ilə yazılır --}}
        <div id="mw" data-map='@json($map)'>
            <div class="mw-invite d-none" id="mwInvite"></div>
            <div class="mw-last d-none" id="mwLast"></div>

            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="side-card mw-board mb-0">
                        <div class="mw-board-head">
                            <h5 class="mb-0"><i class="fa fa-map-marked-alt me-2 text-primary"></i>Xəritə</h5>
                            <span class="mw-ends" id="mwEnds"></span>
                        </div>
                        <svg id="mwMap" class="mw-map" role="img" aria-label="Azərbaycan xəritəsi: bölgələr və onları tutan komandalar"></svg>
                        <div class="mw-region" id="mwRegion">
                            <p class="text-muted mb-0"><i class="fa fa-hand-pointer me-1"></i>Bölgəni seçin — kimin olduğunu görün və hücum edin.</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="side-card" id="mwMe"></div>
                    <div class="side-card">
                        <h5><i class="fa fa-flag me-2 text-primary"></i>Komandalar</h5>
                        <ol class="mw-teams" id="mwTeams"></ol>
                        <p class="text-muted small mb-0 d-none" id="mwTeamsEmpty">Hələ komanda yoxdur — ilk komandanı siz yaradın!</p>
                    </div>
                    <div class="side-card">
                        <h5><i class="fa fa-fire me-2 text-primary"></i>Həftənin aktivləri</h5>
                        <ol class="mw-top" id="mwTop"></ol>
                        <p class="text-muted small mb-0 d-none" id="mwTopEmpty">Bu həftə hələ hücum olmayıb.</p>
                    </div>
                    <div class="side-card mb-0">
                        <h5><i class="fa fa-info-circle me-2 text-primary"></i>Qaydalar</h5>
                        <ul class="rules">
                            <li>Komanda yaradın və adını özünüz seçin. Komandaya <b>yalnız dəvətlə</b> qoşulmaq olar: dostunuza öz linkinizi göndərin, sorğusunu <b>siz</b> təsdiqləyin. Komandada ən çox <b>{{ $map['maxMembers'] }} nəfər</b> ola bilər.</li>
                            <li>Komandaya qoşulandan sonra 7 gün ondan çıxmaq olmur. Komandadan çıxan oyunçu yeni komanda yarada və ya başqa komandaya qoşula bilər yalnız <b>gələn həftə</b> — bazar ertəsi, həftə yeni başlayanda.</li>
                            <li>Bölgəni seçib hücum edin: {{ $map['perAttack'] }} sual, hər birinə {{ $map['seconds'] }} saniyə. Hər düz cavab bölgəyə komandanıza +1 güc verir.</li>
                            <li>Bölgə ən çox gücü olan komandanındır. Gündə {{ $map['attacksPerDay'] }} hücum.</li>
                            <li>Həftə bazar günü bitir. Ən çox bölgəsi olan komanda qalib olur (bərabərlikdə — ümumi gücü çox olan). Xal <b>yalnız qalib komandaya</b> verilir — üzvlər həftədə qazandıqları gücə görə sıralanır:
                                @foreach ($rewards['places'] as $i => $p)
                                    <b>{{ \App\Http\Controllers\Frontend\QuizController::ordinal($i + 1) }} yer +{{ \App\Services\Referrals::format($p) }} xal</b>,
                                @endforeach
                                @if ($rewards['winner'] > 0)
                                    qalan üzvlərin hər biri <b>+{{ \App\Services\Referrals::format($rewards['winner']) }} xal</b>.
                                @endif
                                Xal almaq üçün həftədə ən azı {{ $rewards['minPower'] }} güc qazanmaq lazımdır.</li>
                            <li>Bazar ertəsi xəritə təzədən başlayır.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        {{-- hücum pəncərəsi --}}
        <div class="mw-modal d-none" id="mwModal" role="dialog" aria-modal="true" aria-labelledby="mwModalTitle">
            <div class="mw-modal-card">
                <div class="mw-modal-head">
                    <span id="mwModalTitle"></span>
                    <span class="mw-q-count" id="mwQCount"></span>
                </div>
                <div class="qz-timer" aria-hidden="true"><span class="qz-timer-bar" id="mwTimer"></span></div>
                <div id="mwQuestionBox">
                    <h3 class="mw-question" id="mwQuestion" aria-live="polite"></h3>
                    <div class="mw-options" id="mwOptions"></div>
                </div>
                <div class="mw-result d-none" id="mwResult"></div>
            </div>
        </div>
    </div>
</section>
@endsection

@section('js')
<script src="{{ asset('js/games/map.js') }}?v=7"></script>
@endsection
