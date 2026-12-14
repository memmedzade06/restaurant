/*
 * Onlayn domino "101" — iki real oyunçu (dəvətlə). Oyun vəziyyəti serverdədir;
 * brauzer hər ~1.5 saniyədən bir soruşur (DominoOnlineController::state) və gedişləri göndərir.
 * Qaydaları və xal hesabını server aparır — bu fayl yalnız göstərir və gediş göndərir.
 */
(function () {
  "use strict";

  var root = document.getElementById("dominoOnline");
  if (!root) return;

  var D = root.dataset;
  var csrf = D.csrf;
  var boardEl = document.getElementById("doBoard");
  var handEl = document.getElementById("doHand");
  var msgEl = document.getElementById("doMsg");
  var toastEl = document.getElementById("doToast");
  var oppCountEl = document.getElementById("doOppCount");
  var oppDotEl = document.getElementById("doOppDot");
  var boneEl = document.getElementById("doBone");
  var scoreEl = document.getElementById("doScore");
  var drawBtn = document.getElementById("doDraw");
  var passBtn = document.getElementById("doPass");
  var endsEl = document.getElementById("doEnds");
  var resultEl = document.getElementById("doResult");
  var timerEl = document.getElementById("doTimer");
  var fullBtn = document.getElementById("doFull");
  var deadlineAt = 0; // cari növbənin bitmə vaxtı (lokal saat, ms)

  var ver = -1;          // son göstərilən versiya
  var lastRound = 0;     // son göstərilən əl nömrəsi (keçən əl bildirişi üçün)
  var picking = null;    // iki uca uyğun daş seçiləndə {index, sides}
  var sending = false;   // sorğu gedir
  var finished = false;

  /* ---------- Daş rəsmi (bot oyunundakı ilə eyni görünüş) ---------- */
  var PIPS = {0: [], 1: [4], 2: [0, 8], 3: [0, 4, 8], 4: [0, 2, 6, 8], 5: [0, 2, 4, 6, 8], 6: [0, 2, 3, 5, 6, 8]};
  function halfHTML(n) {
    var cells = "";
    for (var i = 0; i < 9; i++) cells += '<i class="' + (PIPS[n].indexOf(i) > -1 ? "on" : "") + '"></i>';
    return '<span class="dom-half">' + cells + "</span>";
  }
  function isDouble(t) { return t[0] === t[1]; }
  function tileHTML(tile, laid, vert) {
    return '<span class="dom-tile' + (laid ? " laid" : "") + (vert ? " vert" : "") + (isDouble(tile) ? " dbl" : "") + '">' +
      halfHTML(tile[0]) + '<span class="dom-div"></span>' + halfHTML(tile[1]) + "</span>";
  }

  function msg(t) { if (msgEl) msgEl.textContent = t; }

  function toast(t) {
    if (!toastEl) return;
    toastEl.textContent = t;
    toastEl.hidden = false;
    clearTimeout(toast._t);
    toast._t = setTimeout(function () { toastEl.hidden = true; }, 4500);
  }

  /* ---------- Sorğu ---------- */
  async function get(url) {
    var r = await fetch(url, {credentials: "same-origin", headers: {"Accept": "application/json"}});
    if (!r.ok && r.status !== 422) return null;
    return r.json().catch(function () { return null; });
  }
  async function post(url, body) {
    if (sending) return null;
    sending = true;
    try {
      var r = await fetch(url, {
        method: "POST", credentials: "same-origin",
        headers: {"Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": csrf, "X-Requested-With": "XMLHttpRequest"},
        body: JSON.stringify(body || {}),
      });
      return r.json().catch(function () { return null; });
    } catch (e) { return null; }
    finally { sending = false; }
  }

  /* ---------- Render ---------- */
  function render(s) {
    if (!s) return;
    ver = s.version;
    // serverdən gələn qalan saniyəyə görə lokal sayğacı sinxronla
    if (typeof s.turnSeconds === "number" && s.turn !== null) {
      deadlineAt = Date.now() + s.turnSeconds * 1000;
    }

    if (oppCountEl) oppCountEl.textContent = s.oppCount;
    if (boneEl) boneEl.textContent = s.bone;
    if (oppDotEl) oppDotEl.classList.toggle("on", !!s.oppOnline);
    if (scoreEl) scoreEl.innerHTML = "Siz <b>" + s.scores[0] + "</b> : <b>" + s.scores[1] + "</b> Rəqib <span>/ " + s.target + "</span>";

    // keçən əlin nəticəsi (server yeni əli avtomatik açır)
    if (s.round > lastRound) {
      if (s.round_end && lastRound > 0) {
        var re = s.round_end;
        if (re.result === "win") toast("Keçən əli siz uddunuz! +" + re.pts + " xal" + (re.blocked ? " (bağlandı)" : ""));
        else if (re.result === "loss") toast("Keçən əli rəqib uddu (+" + re.pts + ")" + (re.blocked ? " (bağlandı)" : ""));
        else toast("Keçən əl bərabərə bitdi — xal yoxdur.");
      }
      lastRound = s.round;
    }

    renderBoard(s);
    renderHand(s);
    renderActions(s);
    renderStatus(s);

    if (s.status !== "playing" && s.result) showResult(s);
    updateTimer();
  }

  // Lövhə — botdakı kimi "ilan" düzülüşü: daşlar bitişik gedir, kənara çatanda
  // şaquli künc daşı ilə aşağı dönür. Seçilmiş daşın qoyulacağı uc(lar) işıqlanır.
  function renderBoard(s) {
    var chain = s.chain || [];
    var n = chain.length;
    if (!n) { boardEl.innerHTML = '<div class="do-empty">Lövhə boşdur</div>'; boardEl.style.height = ""; return; }
    var last = n - 1;
    var mobile = (window.innerWidth || 1000) < 560;
    var PAD = 6, GAP = 1;
    var L = mobile ? 52 : 72;   // yataq daşın uzunluğu (botdakı kimi)
    var T = mobile ? 26 : 36;   // yataq daşın eni (botdakı kimi)
    var BAND = L;
    var BW = Math.max(T + 10, (boardEl.clientWidth || 900) - PAD * 2);
    var x = 0, y = 0, dir = 1;
    var out = "";
    function endCls(gi) {
      var c = "";
      if (picking) {
        if (gi === 0 && picking.sides.indexOf("left") > -1) c += " end-l";
        if (gi === last && picking.sides.indexOf("right") > -1) c += " end-r";
      }
      return c;
    }
    function put(tile, left, top, vert, gi) {
      return '<span class="dom-tile laid' + (vert ? " vert" : "") + (isDouble(tile) ? " dbl" : "") + endCls(gi) +
        '" style="left:' + (left + PAD) + 'px;top:' + top + 'px">' +
        halfHTML(tile[0]) + '<span class="dom-div"></span>' + halfHTML(tile[1]) + "</span>";
    }
    for (var i = 0; i < n; i++) {
      var t = chain[i];
      var wantW = isDouble(t) ? T : L;
      var fitRow = dir === 1 ? (x + wantW <= BW - T) : (x - wantW >= T);
      if (!fitRow) {
        var cx = dir === 1 ? Math.min(x, BW - T) : Math.max(0, x - T);
        out += put(t, cx, y + T, true, i);
        y += L + (L - T) / 2;
        dir = -dir;
        x = dir === 1 ? (cx + T) : cx;
        continue;
      }
      var vert = isDouble(t);
      var w = vert ? T : L;
      var left = dir === 1 ? x : (x - w);
      var top = y + (BAND - (vert ? L : T)) / 2;
      var disp = dir === 1 ? t : [t[1], t[0]]; // sola gedəndə daş çevrilir ki, uclar uyğun gəlsin
      out += put(disp, left, top, vert, i);
      x = dir === 1 ? (x + w + GAP) : (x - w - GAP);
    }
    boardEl.innerHTML = out;
    boardEl.style.height = (y + L + T + 4) + "px";
  }

  function renderHand(s) {
    var myTurn = s.turn === 0 && !finished;
    var playableIdx = {};
    (s.playable || []).forEach(function (p) { playableIdx[p.index] = p.sides; });
    handEl.innerHTML = (s.hand || []).map(function (t, i) {
      var ok = myTurn && playableIdx[i];
      return '<button type="button" class="dom-pick' + (ok ? " ok" : "") + '" data-idx="' + i + '" ' +
        (ok ? "" : "disabled") + ">" + tileHTML(t) + "</button>";
    }).join("");
  }

  function renderActions(s) {
    drawBtn.hidden = !(s.turn === 0 && s.canDraw && !finished);
    passBtn.hidden = !(s.turn === 0 && s.canPass && !finished);
    // Sol/Sağ paneli yoxdur — daşı seçib lövhədə işıqlanan uca klikləyirsiniz (botdakı kimi)
    endsEl.hidden = true;
    endsEl.innerHTML = "";
  }

  function renderStatus(s) {
    if (finished) return;
    if (s.turn === 0) {
      if (picking) msg("İşıqlanan uca klikləyin (başqa daş da seçə bilərsiniz).");
      else if (s.canDraw) msg("Uyğun daşınız yoxdur — bazardan çəkin.");
      else if (s.canPass) msg("Nə daşınız var, nə bazar — pas verin.");
      else msg("Sizin növbənizdir — daş seçin.");
    } else if (s.turn === 1) {
      msg("Rəqibin növbəsidir…" + (s.oppOnline ? "" : " (rəqib səhifədə deyil)"));
    } else {
      msg("");
    }
  }

  function showResult(s) {
    finished = true;
    var r = s.result;
    var title, note;
    if (r.won) {
      title = "🎉 Qalib gəldiniz!";
      note = "Yekun hesab — Siz: " + s.scores[0] + " · Rəqib: " + s.scores[1] + ".";
    } else {
      title = "Bu dəfə uduzdunuz";
      note = "Yekun hesab — Siz: " + s.scores[0] + " · Rəqib: " + s.scores[1] + ".";
    }
    if (r.reason === "resigned") note += r.won ? " Rəqib təslim oldu." : " Siz təslim oldunuz.";
    if (r.reason === "left") note += r.won ? " Rəqib oyundan çıxdı." : "";
    if (r.reason === "timeout") note += r.won ? " Rəqib vaxtında gediş etmədi." : " Vaxtında gediş etmədiniz.";
    if (r.points > 0) note += "  ✅ Balansınıza +" + r.points + " xal.";
    else if (r.points < 0) note += "  ➖ Balansınızdan " + Math.abs(r.points) + " xal çıxıldı.";
    resultEl.querySelector(".dom-result-title").textContent = title;
    resultEl.querySelector(".dom-result-note").textContent = note;
    resultEl.hidden = false;
  }

  /* ---------- Hərəkətlər ---------- */
  handEl.addEventListener("click", function (e) {
    var btn = e.target.closest(".dom-pick.ok");
    if (!btn || finished) return;
    var idx = +btn.dataset.idx;
    var s = window.__doLast;
    var p = null;
    (s && s.playable || []).forEach(function (x) { if (x.index === idx) p = x; });
    if (!p) return;
    if (picking && picking.index === idx) { picking = null; render(s); return; } // təkrar klik — ləğv
    // botdakı kimi: yalnız hər iki uca uyğun VƏ uclar fərqli olanda seçim istənir; əks halda avtomatik qoyulur
    if (p.sides.length >= 2 && s.left !== s.right) {
      picking = {index: idx, sides: p.sides}; // lövhədə işıqlanan uca klikləyin
      render(s);
    } else {
      sendPlay(idx, p.sides[0]);
    }
  });

  // Lövhədə işıqlanan uca klik — daşı ora qoy (botdakı kimi)
  boardEl.addEventListener("click", function (e) {
    if (!picking || finished) return;
    var el = e.target.closest(".dom-tile.end-l, .dom-tile.end-r");
    if (!el) return;
    var side = el.classList.contains("end-r") ? "right" : "left";
    if (picking.sides.indexOf(side) < 0) side = picking.sides[0];
    sendPlay(picking.index, side);
  });

  // Tam ekran rejimi
  if (fullBtn) fullBtn.addEventListener("click", function () {
    var on = root.classList.toggle("is-full");
    document.body.classList.toggle("dom-no-scroll", on);
    fullBtn.innerHTML = on ? '<i class="fa fa-compress"></i>' : '<i class="fa fa-expand"></i>';
    if (window.__doLast) renderBoard(window.__doLast); // yeni enə görə yenidən çək
  });

  // Növbə sayğacı — hər çeyrək saniyədə yenilənir; vaxt bitəndə serveri soruşur (server qərar verir)
  function updateTimer() {
    if (!timerEl) return;
    var s = window.__doLast;
    if (finished || !s || s.turn === null || typeof s.turnSeconds !== "number") {
      timerEl.textContent = ""; timerEl.classList.remove("warn"); return;
    }
    var rem = Math.max(0, Math.ceil((deadlineAt - Date.now()) / 1000));
    timerEl.textContent = (s.turn === 0 ? "Sizin vaxtınız: " : "Rəqibin vaxtı: ") + rem + " san";
    timerEl.classList.toggle("warn", rem <= 10);
    if (rem <= 0 && Date.now() - (updateTimer._last || 0) > 1600) { updateTimer._last = Date.now(); poll(); }
  }
  setInterval(updateTimer, 250);

  // (Sol/Sağ paneli yoxdur — uc seçimi lövhədə işıqlanan uca klikləməklə olur)

  drawBtn.addEventListener("click", function () { act(D.drawUrl); });
  passBtn.addEventListener("click", function () { act(D.passUrl); });

  var resignBtn = document.getElementById("doResign");
  if (resignBtn) resignBtn.addEventListener("click", function () {
    if (finished) return;
    if (confirm("Təslim olmaq istədiyinizə əminsiniz? Oyunu uduzacaqsınız.")) act(D.resignUrl);
  });

  // Yenidən oyna — eyni rəqibə dərhal yeni dəvət göndər, qəbul olunanda yeni oyuna keç
  var rematchBtn = document.getElementById("doRematch");
  var rematchPoll = null;
  function rematchNote(t) { var n = resultEl.querySelector(".dom-result-note"); if (n) n.textContent = t; }
  if (rematchBtn) rematchBtn.addEventListener("click", async function () {
    rematchBtn.disabled = true;
    rematchBtn.innerHTML = '<i class="fa fa-spinner fa-spin me-2"></i>Dəvət göndərilir…';
    var r = await post(D.inviteUrl, {user_id: +D.oppId});
    if (!r || !r.invite) {
      rematchBtn.disabled = false;
      rematchBtn.innerHTML = '<i class="fa fa-redo me-2"></i>Yenidən oyna';
      rematchNote((r && r.message) || "Dəvət göndərilmədi — rəqib saytda olmaya bilər.");
      return;
    }
    rematchBtn.innerHTML = '<i class="fa fa-spinner fa-spin me-2"></i>Rəqib gözlənilir…';
    rematchPoll = setInterval(checkRematch, 2000);
    checkRematch();
  });
  async function checkRematch() {
    var d = await get(D.inboxUrl);
    if (!d || !d.outgoing) return;
    var o = d.outgoing;
    if (o.status === "accepted" && o.match_url) { clearInterval(rematchPoll); location.href = o.match_url; return; }
    if (o.status === "declined" || o.status === "expired" || o.status === "cancelled") {
      clearInterval(rematchPoll);
      if (rematchBtn) { rematchBtn.disabled = false; rematchBtn.innerHTML = '<i class="fa fa-redo me-2"></i>Yenidən oyna'; }
      rematchNote(o.status === "declined" ? "Rəqib dəvəti rədd etdi." : "Dəvətin vaxtı keçdi.");
    }
  }

  async function sendPlay(idx, side) {
    picking = null;
    var s = await post(D.playUrl, {index: idx, side: side});
    if (s) { window.__doLast = s; render(s); }
  }
  async function act(url) {
    var s = await post(url, {});
    if (s) { window.__doLast = s; render(s); }
  }

  /* ---------- Polling ---------- */
  async function poll() {
    if (document.hidden || finished) return;
    var s = await get(D.stateUrl);
    if (s) { window.__doLast = s; render(s); }
  }
  setInterval(poll, 1500);
  document.addEventListener("visibilitychange", function () { if (!document.hidden) poll(); });
  poll();
})();
