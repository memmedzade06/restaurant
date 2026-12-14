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
    if (s.version === ver && !picking) { /* yalnız növbə/online nişanı dəyişə bilər */ }
    ver = s.version;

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
  }

  // Lövhə — sadə üfüqi axın (sətirlərə sığışır); açıq uclar işıqlanır
  function renderBoard(s) {
    if (!s.chain || !s.chain.length) { boardEl.innerHTML = '<div class="do-empty">Lövhə boşdur</div>'; return; }
    var html = "";
    for (var i = 0; i < s.chain.length; i++) {
      var t = s.chain[i];
      var cls = isDouble(t) ? " vert" : "";
      var endCls = "";
      if (picking && s.turn === 0) {
        if (i === 0) endCls += " end-l";
        if (i === s.chain.length - 1) endCls += " end-r";
      }
      html += '<span class="dom-tile laid' + cls + (isDouble(t) ? " dbl" : "") + endCls + '">' +
        halfHTML(t[0]) + '<span class="dom-div"></span>' + halfHTML(t[1]) + "</span>";
    }
    boardEl.innerHTML = html;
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
    // uc seçimi
    if (picking) {
      endsEl.hidden = false;
      var sides = picking.sides;
      var html = '<span>Hansı uca?</span>';
      if (sides.indexOf("left") > -1) html += '<button type="button" data-side="left">Sol (' + s.left + ')</button>';
      if (sides.indexOf("right") > -1) html += '<button type="button" data-side="right">Sağ (' + s.right + ')</button>';
      html += '<button type="button" class="dom-ends-x" data-side="cancel">Ləğv</button>';
      endsEl.innerHTML = html;
    } else {
      endsEl.hidden = true;
      endsEl.innerHTML = "";
    }
  }

  function renderStatus(s) {
    if (finished) return;
    if (s.turn === 0) {
      if (s.canDraw) msg("Uyğun daşınız yoxdur — bazardan çəkin.");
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
    var p = null;
    (window.__doLast && window.__doLast.playable || []).forEach(function (x) { if (x.index === idx) p = x; });
    if (!p) return;
    if (p.sides.length === 1) {
      sendPlay(idx, p.sides[0]);
    } else {
      picking = {index: idx, sides: p.sides};
      render(window.__doLast);
    }
  });

  endsEl.addEventListener("click", function (e) {
    var b = e.target.closest("button[data-side]");
    if (!b || !picking) return;
    var side = b.dataset.side;
    var idx = picking.index;
    picking = null;
    if (side === "cancel") { render(window.__doLast); return; }
    sendPlay(idx, side);
  });

  drawBtn.addEventListener("click", function () { act(D.drawUrl); });
  passBtn.addEventListener("click", function () { act(D.passUrl); });

  var resignBtn = document.getElementById("doResign");
  if (resignBtn) resignBtn.addEventListener("click", function () {
    if (finished) return;
    if (confirm("Təslim olmaq istədiyinizə əminsiniz? Oyunu uduzacaqsınız.")) act(D.resignUrl);
  });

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
