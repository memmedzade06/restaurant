@extends('frontend.layouts.app')
@section('title', 'Domino 101 - 50 Qəpik Oyunlar')

@section('content')
<section class="page-hero page-hero-sm">
    <div class="container">
        <span class="eyebrow">Oyunlar</span>
        <h1>Domino 101</h1>
        <p>Klassik çək domino — kompüterə qarşı. Rəqibdən <b>101 xal</b> topla və qalib gəl. Tezliklə dostla onlayn oyun da!</p>
    </div>
</section>

<section class="section pt-4 games-scene">
    <div class="container">
        @include('frontend.games._topbar')

        {{-- İki seçim: bot ilə və ya digər istifadəçi ilə oyna --}}
        <div class="dom-mode-tabs" id="domModeTabs">
            <button type="button" class="dom-mode-btn active" data-target="domBotPane"><i class="fa fa-robot me-2"></i>Bot ilə oyna</button>
            <button type="button" class="dom-mode-btn" data-target="domOnlinePane"><i class="fa fa-user-friends me-2"></i>Digər istifadəçi ilə oyna</button>
        </div>

        <div id="domBotPane" class="dom-pane">
        <div class="row g-4">
            <div class="col-xl-9">
                <div id="domino" class="dom" data-mode="bot"
                     data-win-url="{{ route('games.domino.result') }}"
                     data-csrf="{{ csrf_token() }}"
                     data-auth="{{ auth()->check() ? 1 : 0 }}">
                    <div class="dom-top">
                        <div class="dom-opp"><i class="fa fa-robot me-2"></i>Kompüter · <b id="domOppCount">7</b> daş</div>
                        <div class="dom-score" id="domScore"></div>
                        <div class="dom-boneyard"><i class="fa fa-layer-group me-2"></i>Bazar: <b id="domBone">14</b></div>
                    </div>

                    <div class="dom-board-wrap">
                        <div class="dom-board" id="domBoard" aria-label="Oyun lövhəsi"></div>
                        <div class="dom-result" id="domResult" hidden>
                            <div class="dom-result-box">
                                <h3 class="dom-result-title"></h3>
                                <p class="dom-result-note"></p>
                                <div class="dom-result-btns">
                                    <button type="button" class="btn btn-primary px-5" id="domNext" hidden>Növbəti əl</button>
                                    <button type="button" class="btn btn-primary px-5" id="domNew" hidden>Yeni oyun</button>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="dom-newgame" title="Yeni oyun" aria-label="Yeni oyun"><i class="fa fa-redo"></i></button>
                        <button type="button" class="dom-full" title="Böyük ekran" aria-label="Böyük ekran"><i class="fa fa-expand"></i></button>
                    </div>

                    <p class="dom-msg" id="domMsg" aria-live="polite"></p>
                    <div class="dom-timer" id="domTimer" aria-hidden="true"></div>

                    <div class="dom-hand-wrap">
                        <div class="dom-hand" id="domHand" aria-label="Sizin daşlarınız"></div>
                    </div>

                    <div class="dom-actions">
                        <button type="button" class="btn btn-primary" id="domDraw" hidden><i class="fa fa-hand-paper me-2"></i>Bazardan çək</button>
                        <button type="button" class="btn btn-ghost-dark" id="domPass" hidden><i class="fa fa-forward me-2"></i>Pas</button>
                    </div>
                </div>
            </div>

            <div class="col-xl-3">
                <div class="game-side">
                    <div class="side-card">
                        <h5><i class="fa fa-trophy me-2 text-primary"></i>Liderlər</h5>
                        @if ($leaders->isEmpty())
                            <p class="text-muted mb-0">Hələ heç kim oynamayıb. İlk olun!</p>
                        @else
                            <ol class="leaders dom-leaders">
                                @foreach ($leaders as $i => $row)
                                    <li class="{{ auth()->id() === $row->user_id ? 'me' : '' }}">
                                        <span class="pos">{{ $i + 1 }}</span>
                                        <span class="who">{{ $row->user?->short_name ?? 'Oyunçu' }}</span>
                                        <span class="pts"><b class="dom-w">{{ $row->wins }}</b> ud · <b class="dom-l">{{ $row->losses }}</b> uduz</span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>

                    <div class="side-card" data-game-rules="Domino 101">
                        <h5><i class="fa fa-book me-2 text-primary"></i>Qısa qaydalar</h5>
                        <ul class="rules">
                            <li>Oyun <b>101 xala</b> qədər gedir: rəqibdən ilk 101 xal toplayan udur.</li>
                            <li>Hər əli udan, rəqibin əlində qalan daşların <b>xallarını</b> alır.</li>
                            <li><b>İlk əl</b> ən kiçik qoşa ilə açılır: kimdə 1–1 varsa o başlayır, yoxdursa 2–2, sonra 3–3 və s. Sonrakı əllərdə <b>əvvəlki əli udan başlayır</b> və istədiyi daşı qoyur.</li>
                            <li>Uyğun daşınız yoxdursa <b>bazardan çəkin</b>. İki nəfərlik oyunda bazarda <b>son 2 daş qalır</b> (çəkilmir) — o zaman <b>pas</b> verilir.</li>
                            <li>İki tərəf də bağlananda <b>az xallı</b> udur; bərabərdirsə xal yazılmır.</li>
                            <li>Növbənizdə <b>30 saniyə</b> gediş etməsəniz, oyun dayanır.</li>
                            <li>Bota qalib gələndə (101 xala ilk siz çatanda) balansınıza <b>+0,2 xal</b> yazılır — gündə ilk 5 qələbə üçün (daxil olmaq lazımdır).</li>
                            <li>Bota uduzanda balansınızdan <b>0,1 xal</b> çıxılır (hər uduzmada; balans 0-dan aşağı düşmür).</li>
                        </ul>
                    </div>
                    <button type="button" id="domRestart" class="btn btn-ghost-dark w-100"><i class="fa fa-redo me-2"></i>Yeni oyun</button>
                </div>
            </div>
        </div>
        </div>{{-- /#domBotPane --}}

        {{-- Onlayn (digər istifadəçi ilə) rejim --}}
        <div id="domOnlinePane" class="dom-pane" hidden>
            <div class="row g-4 justify-content-center">
                <div class="col-xl-7 col-lg-9">
                    @if (auth()->check() && auth()->user()->isVerified())
                        <div class="side-card" id="dominoFriends"
                             data-players-url="{{ route('games.domino.players') }}"
                             data-invite-url="{{ route('games.domino.invite') }}"
                             data-cancel-url="{{ route('games.domino.invite.cancel', '__ID__') }}">
                            <h5><i class="fa fa-user-friends me-2 text-primary"></i>Saytdakı oyunçular</h5>
                            <p class="text-muted small mb-3">Onlayn oyunçunu seçib dəvət göndərin. Qalib <b>+{{ \App\Services\Referrals::format(config('games.domino.points_win')) }} xal</b>, uduzan <b>−{{ \App\Services\Referrals::format(config('games.domino.points_loss')) }} xal</b>.</p>
                            <div class="np-wait" hidden></div>
                            <p class="text-muted small np-empty mb-0">Hazırda saytda başqa oyunçu yoxdur. Dostunuz da bu səhifəni açsın.</p>
                            <ul class="nard-players dom-players"></ul>
                        </div>
                    @else
                        <div class="side-card side-cta text-center">
                            <h5><i class="fa fa-user-friends me-2 text-primary"></i>Digər istifadəçi ilə oyna</h5>
                            <p class="mb-3">Başqa oyunçunu dəvət edib onlayn 101 oynamaq və xal qazanmaq üçün daxil olun və profilinizi təsdiqləyin.</p>
                            <a href="{{ auth()->check() ? route('verify.telegram') : route('register') }}" class="btn btn-primary px-4 mb-2">{{ auth()->check() ? 'Profili təsdiqlə' : 'Qeydiyyat' }}</a>
                            @guest<a href="{{ route('login') }}" class="btn btn-ghost-dark px-4">Daxil ol</a>@endguest
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@section('css')
<style>
.dom-mode-tabs{display:flex;gap:10px;justify-content:center;margin-bottom:18px;flex-wrap:wrap}
.dom-mode-btn{background:rgba(0,0,0,.2);color:#e7f5ee;border:1px solid rgba(255,214,138,.25);border-radius:999px;padding:10px 22px;font-weight:700;cursor:pointer;transition:all .15s;font-size:15px}
.dom-mode-btn:hover{background:rgba(0,0,0,.35)}
.dom-mode-btn.active{background:#ffd68a;color:#0a2e22;border-color:#ffd68a}
.dom{background:linear-gradient(160deg,#0f3d2e,#0a2e22);border-radius:18px;padding:18px;color:#fff;box-shadow:0 18px 40px rgba(0,0,0,.25)}
.dom-top{display:flex;justify-content:space-between;align-items:center;gap:12px;font-weight:700;font-size:14px;margin-bottom:12px;flex-wrap:wrap}
.dom-top b{color:#ffd68a}
.dom-score{background:rgba(0,0,0,.25);border:1px solid rgba(255,214,138,.35);border-radius:999px;padding:5px 16px;font-size:15px;white-space:nowrap}
.dom-score b{color:#ffd68a;font-size:17px}
.dom-score span{opacity:.6;font-weight:600}
.dom-board-wrap{position:relative;min-height:320px;background:rgba(0,0,0,.18);border-radius:14px;padding:20px;border:1px solid rgba(255,255,255,.08)}
/* Tam ekran düyməsi və rejimi (stəkandakı kimi) */
.dom-full,.dom-newgame{position:absolute;top:10px;z-index:6;width:38px;height:38px;border:0;border-radius:10px;background:rgba(0,0,0,.35);color:#ffd68a;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;transition:background .15s}
.dom-full{right:10px}
.dom-newgame{right:56px}
.dom-full:hover,.dom-newgame:hover{background:rgba(0,0,0,.6)}
.dom.is-full{position:fixed;inset:0;z-index:9999;margin:0;border-radius:0;overflow:auto;display:flex;flex-direction:column}
.dom.is-full .dom-board-wrap{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;justify-content:center}
body.dom-no-scroll{overflow:hidden}
.dom-board{position:relative;min-height:260px}
.dom-msg{text-align:center;margin:12px 0 4px;min-height:22px;font-weight:600;color:#e7f5ee}
.dom-timer{text-align:center;font-weight:800;color:#ffd68a;min-height:18px;margin-bottom:6px;letter-spacing:.3px}
.dom-timer.warn{color:#ff8a8a;animation:domTick .5s steps(1) infinite}
.dom-leaders .pts{white-space:nowrap;font-size:.86em}
.dom-leaders .dom-w{color:#3ec28f}
.dom-leaders .dom-l{color:#ff8a8a}
@keyframes domTick{50%{opacity:.35}}
.dom-hand-wrap{background:rgba(0,0,0,.12);border-radius:14px;padding:12px;margin-top:4px}
.dom-hand{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;min-height:70px}
.dom-pick{display:flex;background:none;border:0;padding:0;transition:transform .12s;opacity:.55;filter:grayscale(.3)}
.dom-pick.ok{opacity:1;filter:none;cursor:pointer}
/* Sarı işıqlanma daşın özünə — tam daşın ölçüsündə və künc radiusunda, kənara çıxmır */
.dom-pick.ok .dom-tile{box-shadow:inset 0 0 0 1px rgba(0,0,0,.15),0 3px 6px rgba(0,0,0,.3),0 0 0 3px #ffd68a}
.dom-pick.ok:hover{transform:translateY(-6px)}
/* Əldəki daşlar şaquli (dik) göstərilir */
.dom-hand .dom-tile{flex-direction:column}
.dom-hand .dom-tile .dom-div{width:100%;height:2px;margin:1px 0}
.dom-actions{display:flex;gap:10px;justify-content:center;margin-top:14px;flex-wrap:wrap}
.dom-ends{display:flex;gap:8px;align-items:center;justify-content:center;margin-top:10px;flex-wrap:wrap}
.dom-ends span{font-weight:700;color:#ffd68a}
.dom-ends button{background:#1b6b4f;color:#fff;border:0;border-radius:8px;padding:7px 16px;font-weight:700}
.dom-ends button:hover{background:#228a66}
.dom-ends .dom-ends-x{background:rgba(255,255,255,.15);padding:7px 12px}

/* Daş */
.dom-tile{display:inline-flex;background:#fbf6ec;border-radius:7px;padding:4px;gap:4px;box-shadow:inset 0 0 0 1px rgba(0,0,0,.15),0 3px 6px rgba(0,0,0,.3)}
.dom-tile .dom-div{width:2px;background:#c9bfa8;border-radius:2px}
.dom-tile.dbl .dom-div{background:#c33}
/* Lövhədə qoşa — şaquli qoyulur (əsl dominodakı kimi) */
.dom-tile.vert{flex-direction:column}
.dom-tile.vert .dom-div{width:100%;height:2px}
.dom-half{display:grid;grid-template-columns:repeat(3,10px);grid-template-rows:repeat(3,10px);gap:1px;width:32px;height:32px}
.dom-half i{width:8px;height:8px;border-radius:50%;margin:auto}
.dom-half i.on{background:#1a1a1a}
/* Lövhədəki daşlar dəqiq yerləşdirilir (absolute, sabit ölçü) */
.dom-tile.laid{position:absolute;padding:0;gap:0;width:72px;height:36px;justify-content:center;align-items:center}
.dom-tile.laid.vert{width:36px;height:72px}
.dom-tile.laid .dom-half{width:29px;height:29px;grid-template-columns:repeat(3,9px);grid-template-rows:repeat(3,9px)}
.dom-tile.laid .dom-div{margin:0 2px;height:29px}
.dom-tile.laid.vert .dom-div{margin:2px 0;width:100%;height:2px}
/* Daş seçiləndə açıq uclar işıqlanır və altında ▲ işarəsi çıxır — oyunçu birbaşa ora klikləyir */
.dom-tile.end-l,.dom-tile.end-r{position:relative;cursor:pointer;animation:domGlow 1s ease-in-out infinite;z-index:3}
@keyframes domGlow{0%,100%{box-shadow:0 0 10px 3px rgba(255,214,138,.85)}50%{box-shadow:0 0 20px 7px rgba(255,214,138,1)}}
.dom-tile.end-l::after,.dom-tile.end-r::after{content:"▲";position:absolute;left:50%;bottom:-20px;transform:translateX(-50%);color:#ffd68a;font-size:16px;line-height:1;text-shadow:0 1px 2px rgba(0,0,0,.5);animation:domArrow .8s ease-in-out infinite}
@keyframes domArrow{0%,100%{bottom:-20px}50%{bottom:-25px}}

/* Nəticə pərdəsi */
.dom-result{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(6,30,22,.86);border-radius:14px;z-index:5}
.dom-result-box{text-align:center;padding:20px}
.dom-result-title{color:#fff;margin-bottom:8px}
.dom-result-note{color:#cfe7dc;margin-bottom:16px}
.dom-result-btns{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}

@media (max-width:560px){
  .dom-half{grid-template-columns:repeat(3,7px);grid-template-rows:repeat(3,7px);width:23px;height:23px}
  .dom-half i{width:6px;height:6px}
  .dom-tile.laid{width:52px;height:26px}
  .dom-tile.laid.vert{width:26px;height:52px}
  .dom-tile.laid .dom-half{width:20px;height:20px;grid-template-columns:repeat(3,6px);grid-template-rows:repeat(3,6px)}
  .dom-tile.laid .dom-div{height:20px}
  .dom-tile.laid.vert .dom-div{height:2px}
  .dom-score{order:3;width:100%;text-align:center}
}
</style>
@endsection

@section('js')
<script src="{{ asset('js/games/domino.js') }}?v=32"></script>
<script src="{{ asset('js/games/domino-lobby.js') }}?v=1"></script>
<script>
(function () {
    var tabs = document.getElementById('domModeTabs');
    if (!tabs) return;
    var bot = document.getElementById('domBotPane'), online = document.getElementById('domOnlinePane');
    tabs.addEventListener('click', function (e) {
        var b = e.target.closest('.dom-mode-btn'); if (!b) return;
        tabs.querySelectorAll('.dom-mode-btn').forEach(function (x) { x.classList.toggle('active', x === b); });
        var t = b.dataset.target;
        if (bot) bot.hidden = (t !== 'domBotPane');
        if (online) online.hidden = (t !== 'domOnlinePane');
    });
})();
</script>
@endsection
