@extends('frontend.layouts.app')
@section('title', 'Onlayn Domino - 50 Qəpik Oyunlar')

@section('content')
<section class="page-hero page-hero-sm">
    <div class="container">
        <span class="eyebrow">Oyunlar</span>
        <h1>Onlayn Domino 101</h1>
        <p>Dostla oyun: <b>{{ $opponentName }}</b> ilə. Gedişlər dərhal rəqibə görünür.</p>
    </div>
</section>

<section class="section pt-4 games-scene">
    <div class="container">
        @include('frontend.games._topbar')
        <div class="row g-4">
            <div class="col-xl-9">
                <div id="dominoOnline" class="dom"
                     data-csrf="{{ csrf_token() }}"
                     data-seat="{{ $seat }}"
                     data-opp-name="{{ $opponentName }}"
                     data-state-url="{{ route('games.domino.match.state', $match) }}"
                     data-play-url="{{ route('games.domino.match.play', $match) }}"
                     data-draw-url="{{ route('games.domino.match.draw', $match) }}"
                     data-pass-url="{{ route('games.domino.match.pass', $match) }}"
                     data-resign-url="{{ route('games.domino.match.resign', $match) }}"
                     data-opp-id="{{ $seat === 0 ? $match->player1_id : $match->player0_id }}"
                     data-invite-url="{{ route('games.domino.invite') }}"
                     data-inbox-url="{{ route('games.domino.inbox') }}">
                    <div class="dom-top">
                        <div class="dom-opp"><i class="fa fa-user me-2"></i>{{ $opponentName }} · <b id="doOppCount">7</b> daş <span id="doOppDot" class="do-dot" title="Rəqib səhifədədir"></span></div>
                        <div class="dom-score" id="doScore"></div>
                        <div class="dom-boneyard"><i class="fa fa-layer-group me-2"></i>Bazar: <b id="doBone">14</b></div>
                    </div>

                    <div class="dom-board-wrap">
                        <div class="dom-board do-board" id="doBoard" aria-label="Oyun lövhəsi"></div>
                        <div class="do-toast" id="doToast" hidden></div>
                        <button type="button" class="dom-full" id="doFull" title="Böyük ekran" aria-label="Böyük ekran"><i class="fa fa-expand"></i></button>
                        <div class="dom-result" id="doResult" hidden>
                            <div class="dom-result-box">
                                <h3 class="dom-result-title"></h3>
                                <p class="dom-result-note"></p>
                                <div class="dom-result-btns">
                                    <button type="button" class="btn btn-primary px-4" id="doRematch"><i class="fa fa-redo me-2"></i>Yenidən oyna</button>
                                    <a href="{{ route('games.domino') }}" class="btn btn-ghost-dark px-4">Dominoya qayıt</a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <p class="dom-msg" id="doMsg" aria-live="polite"></p>
                    <div class="dom-timer" id="doTimer" aria-hidden="true"></div>
                    <div class="dom-ends" id="doEnds" hidden></div>

                    <div class="dom-hand-wrap">
                        <div class="dom-hand" id="doHand" aria-label="Sizin daşlarınız"></div>
                    </div>

                    <div class="dom-actions">
                        <button type="button" class="btn btn-primary" id="doDraw" hidden><i class="fa fa-hand-paper me-2"></i>Bazardan çək</button>
                        <button type="button" class="btn btn-ghost-dark" id="doPass" hidden><i class="fa fa-forward me-2"></i>Pas</button>
                        <button type="button" class="btn btn-ghost-dark btn-sm dom-resign" id="doResign"><i class="fa fa-flag me-2"></i>Təslim</button>
                    </div>
                </div>
            </div>

            <div class="col-xl-3">
                <div class="game-side">
                    <div class="side-card">
                        <h5><i class="fa fa-user-friends me-2 text-primary"></i>Dostla oyun</h5>
                        <p class="mb-2">Rəqib: <b>{{ $opponentName }}</b>. Gedişlər dərhal rəqibə görünür, geri almaq olmur.</p>
                        <p class="mb-0 small text-muted">Qalib balansına <b>{{ \App\Services\Referrals::format(config('games.domino.points_win')) }} xal</b>, uduzandan <b>{{ \App\Services\Referrals::format(config('games.domino.points_loss')) }} xal</b> çıxılır. Növbənizdə <b>{{ config('games.domino.turn_seconds') }} saniyə</b> gediş etməsəniz uduzursunuz.</p>
                    </div>

                    <div class="side-card">
                        <h5><i class="fa fa-book me-2 text-primary"></i>Qısa qaydalar</h5>
                        <ul class="rules">
                            <li>Oyun <b>101 xala</b> qədər gedir: rəqibdən ilk 101 xal toplayan udur.</li>
                            <li>Hər əli udan, rəqibin əlində qalan daşların <b>xallarını</b> alır.</li>
                            <li>Uyğun daşınız yoxdursa <b>bazardan çəkin</b>; bazarda son 2 daş qalanda <b>pas</b> verilir.</li>
                            <li>Növbənizdə <b>{{ config('games.domino.turn_seconds') }} saniyə</b> gediş etməsəniz, rəqib qalib sayılır.</li>
                            <li>Rəqib səhifəni tərk etsə, bir müddətdən sonra siz qalib sayılırsınız.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@section('css')
<style>
.dom{background:linear-gradient(160deg,#0f3d2e,#0a2e22);border-radius:18px;padding:18px;color:#fff;box-shadow:0 18px 40px rgba(0,0,0,.25)}
.dom-top{display:flex;justify-content:space-between;align-items:center;gap:12px;font-weight:700;font-size:14px;margin-bottom:12px;flex-wrap:wrap}
.dom-top b{color:#ffd68a}
.do-dot{display:inline-block;width:9px;height:9px;border-radius:50%;background:#7a7a7a;margin-left:4px;vertical-align:middle}
.do-dot.on{background:#3ec28f;box-shadow:0 0 6px #3ec28f}
.dom-score{background:rgba(0,0,0,.25);border:1px solid rgba(255,214,138,.35);border-radius:999px;padding:5px 16px;font-size:15px;white-space:nowrap}
.dom-score b{color:#ffd68a;font-size:17px}
.dom-score span{opacity:.6;font-weight:600}
.dom-board-wrap{position:relative;min-height:400px;background:rgba(0,0,0,.18);border-radius:14px;padding:20px;border:1px solid rgba(255,255,255,.08)}
.do-board{position:relative;min-height:340px}
.do-empty{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;opacity:.5;font-weight:600}
/* Tam ekran düyməsi və rejimi (botdakı kimi) */
.dom-full{position:absolute;top:10px;right:10px;z-index:6;width:38px;height:38px;border:0;border-radius:10px;background:rgba(0,0,0,.35);color:#ffd68a;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;transition:background .15s}
.dom-full:hover{background:rgba(0,0,0,.6)}
.dom.is-full{position:fixed;inset:0;z-index:9999;margin:0;border-radius:0;overflow:auto;display:flex;flex-direction:column}
.dom.is-full .dom-board-wrap{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;justify-content:center}
body.dom-no-scroll{overflow:hidden}
.dom-msg{text-align:center;margin:12px 0 4px;min-height:22px;font-weight:600;color:#e7f5ee}
.dom-timer{text-align:center;font-weight:800;color:#ffd68a;min-height:18px;margin-bottom:6px;letter-spacing:.3px}
.dom-timer.warn{color:#ff8a8a;animation:doTick .5s steps(1) infinite}
@keyframes doTick{50%{opacity:.35}}
.dom-hand-wrap{background:rgba(0,0,0,.12);border-radius:14px;padding:12px;margin-top:4px}
.dom-hand{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;min-height:70px}
.dom-pick{display:flex;background:none;border:0;padding:0;transition:transform .12s;opacity:.55;filter:grayscale(.3)}
.dom-pick.ok{opacity:1;filter:none;cursor:pointer}
.dom-pick.ok .dom-tile{box-shadow:inset 0 0 0 1px rgba(0,0,0,.15),0 3px 6px rgba(0,0,0,.3),0 0 0 3px #ffd68a}
.dom-pick.ok:hover{transform:translateY(-6px)}
.dom-hand .dom-tile{flex-direction:column}
.dom-hand .dom-tile .dom-div{width:100%;height:2px;margin:1px 0}
.dom-actions{display:flex;gap:10px;justify-content:center;margin-top:14px;flex-wrap:wrap}
.dom-resign{opacity:.7}
.dom-resign:hover{opacity:1}
.dom-ends{display:flex;gap:8px;align-items:center;justify-content:center;margin-top:10px;flex-wrap:wrap}
.dom-ends span{font-weight:700;color:#ffd68a}
.dom-ends button{background:#1b6b4f;color:#fff;border:0;border-radius:8px;padding:7px 16px;font-weight:700;cursor:pointer}
.dom-ends button:hover{background:#228a66}
.dom-ends .dom-ends-x{background:rgba(255,255,255,.15);padding:7px 12px}

/* Daş */
.dom-tile{display:inline-flex;background:#fbf6ec;border-radius:7px;padding:4px;gap:4px;box-shadow:inset 0 0 0 1px rgba(0,0,0,.15),0 3px 6px rgba(0,0,0,.3)}
.dom-tile .dom-div{width:2px;background:#c9bfa8;border-radius:2px}
.dom-tile.dbl .dom-div{background:#c33}
.dom-half{display:grid;grid-template-columns:repeat(3,10px);grid-template-rows:repeat(3,10px);gap:1px;width:32px;height:32px}
.dom-half i{width:8px;height:8px;border-radius:50%;margin:auto}
.dom-half i.on{background:#1a1a1a}
/* Lövhədəki daşlar — botdakı kimi dəqiq yerləşir (absolute), amma kiçik ki yer çox olsun */
.do-board .dom-tile.laid{position:absolute;padding:0;gap:0;width:72px;height:36px;justify-content:center;align-items:center}
.do-board .dom-tile.laid.vert{width:36px;height:72px;flex-direction:column}
.do-board .dom-tile.laid .dom-half{width:29px;height:29px;grid-template-columns:repeat(3,9px);grid-template-rows:repeat(3,9px)}
.do-board .dom-tile.laid .dom-div{margin:0 2px;width:2px;height:29px}
.do-board .dom-tile.laid.vert .dom-div{margin:2px 0;width:100%;height:2px}
/* Seçilən daşın qoyulacağı uc(lar) işıqlanır — birbaşa ora klikləyin */
.do-board .dom-tile.end-l,.do-board .dom-tile.end-r{cursor:pointer;animation:doGlow 1s ease-in-out infinite;z-index:3}
@keyframes doGlow{0%,100%{box-shadow:0 0 10px 3px rgba(255,214,138,.85)}50%{box-shadow:0 0 20px 7px rgba(255,214,138,1)}}
.do-board .dom-tile.end-l::after,.do-board .dom-tile.end-r::after{content:"▲";position:absolute;left:50%;bottom:-18px;transform:translateX(-50%);color:#ffd68a;font-size:15px;line-height:1;text-shadow:0 1px 2px rgba(0,0,0,.5);animation:doArrow .8s ease-in-out infinite}
@keyframes doArrow{0%,100%{bottom:-18px}50%{bottom:-23px}}

/* Keçən əl bildirişi */
.do-toast{position:absolute;top:10px;left:50%;transform:translateX(-50%);background:rgba(0,0,0,.78);color:#ffd68a;padding:8px 18px;border-radius:999px;font-weight:700;font-size:14px;z-index:4;max-width:90%;text-align:center}

/* Nəticə pərdəsi */
.dom-result{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(6,30,22,.88);border-radius:14px;z-index:7}
.dom-result-box{text-align:center;padding:20px}
.dom-result-title{color:#fff;margin-bottom:8px}
.dom-result-note{color:#cfe7dc;margin-bottom:16px}
.dom-result-btns{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}

@media (max-width:560px){
  .dom-half{grid-template-columns:repeat(3,7px);grid-template-rows:repeat(3,7px);width:23px;height:23px}
  .dom-half i{width:6px;height:6px}
  .do-board .dom-tile.laid{width:52px;height:26px}
  .do-board .dom-tile.laid.vert{width:26px;height:52px}
  .do-board .dom-tile.laid .dom-half{width:20px;height:20px;grid-template-columns:repeat(3,6px);grid-template-rows:repeat(3,6px)}
  .do-board .dom-tile.laid .dom-div{height:20px}
  .do-board .dom-tile.laid.vert .dom-div{height:2px}
  .dom-score{order:3;width:100%;text-align:center}
}
</style>
@endsection

@section('js')
<script src="{{ asset('js/games/domino-online.js') }}?v=5"></script>
@endsection
