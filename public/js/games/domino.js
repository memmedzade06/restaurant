/*
 * Domino "101" (çək domino, double-six, 28 daş) — bota qarşı.
 * Çox əlli oyun: hər əli udan rəqibin əlində qalan daşların xallarını toplayır.
 * Kim əvvəl 101 xala çatsa — bütün oyunu udur. Bu rejim məşqdir, sayta xal verilmir.
 *
 * Əl qaydaları: hər tərəfə 7 daş, qalan 14 bazarda. Uyğun daş yoxdursa bazardan
 * çəkirsən; yenə yoxdursa pas. Daşları ilk qurtaran əli udur (rəqibin qalan xalını alır).
 * İki tərəf də bağlananda az xallı udur (rəqibin xalını alır); bərabərdirsə xal yoxdur.
 */
(function () {
  "use strict";

  var root = document.getElementById("domino");
  if (!root) return;

  var boardEl = document.getElementById("domBoard");
  var handEl = document.getElementById("domHand");
  var msgEl = document.getElementById("domMsg");
  var boneEl = document.getElementById("domBone");
  var oppCountEl = document.getElementById("domOppCount");
  var scoreEl = document.getElementById("domScore");
  var drawBtn = document.getElementById("domDraw");
  var passBtn = document.getElementById("domPass");
  var nextBtn = document.getElementById("domNext");
  var newBtn = document.getElementById("domNew");
  var resultEl = document.getElementById("domResult");
  var timerEl = document.getElementById("domTimer");

  var TARGET = 101;
  var IDLE_SEC = 30;   // növbədə bu qədər saniyə ərzində gediş etməsən, əl bağlanır
  var turnTimer = null, turnLeft = 0;
  var RESERVE = 2;     // iki nəfərlik oyunda bazarda qalan (çəkilməyən) son daşlar
  var total = { me: 0, bot: 0 }; // oyun boyu toplanan xal (əllər arası qalır)
  var firstGame = true;          // ilk əl qoşa ilə başlayır
  var nextStarter = null;        // növbəti əli kim başlayır (əvvəlki əlin qalibi); null — qoşa ilə
  var S = null;        // cari əlin vəziyyəti
  var picking = null;  // iki uca uyğun gələn daş seçiləndə
  var busy = false;
  // Güclü bot: rəqibin boş dəyərlərini izləyir, bloklama/qıtlığa üstünlük verir, öz çevikliyini qoruyur (əlinə baxmır)
  var oppVoid = { 0: false, 1: false, 2: false, 3: false, 4: false, 5: false, 6: false };
  function resetOppVoid() { for (var v = 0; v <= 6; v++) oppVoid[v] = false; }

  /* ---------- Köməkçilər ---------- */
  function shuffle(a) {
    for (var i = a.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var t = a[i]; a[i] = a[j]; a[j] = t;
    }
    return a;
  }
  function fullSet() {
    var set = [];
    for (var a = 0; a <= 6; a++) for (var b = a; b <= 6; b++) set.push([a, b]);
    return set;
  }
  function pip(n) { return n[0] + n[1]; }
  function isDouble(t) { return t[0] === t[1]; }
  function handPips(hand) { return hand.reduce(function (s, t) { return s + pip(t); }, 0); }
  // masada bu dəyərdən neçə pip var
  function boardCount(v) {
    var c = 0;
    for (var i = 0; i < S.chain.length; i++) { if (S.chain[i][0] === v) c++; if (S.chain[i][1] === v) c++; }
    return c;
  }
  // əldə bu dəyərdən neçə pip var
  function handCount(hand, v) {
    var c = 0;
    for (var i = 0; i < hand.length; i++) { if (hand[i][0] === v) c++; if (hand[i][1] === v) c++; }
    return c;
  }
  // bu dəyər cəmi 8 dəfə var: bot əli + masada görünənləri çıxsaq, rəqibdə/bazarda neçəsi gizli qalıb
  function unseenOf(v) { return 8 - boardCount(v) - handCount(S.bot, v); }

  function fits(tile, side) {
    if (!S.chain.length) return true;
    var end = side === "left" ? S.left : S.right;
    return tile[0] === end || tile[1] === end;
  }
  function canPlayTile(tile) {
    if (!S.chain.length) return true;
    return tile[0] === S.left || tile[1] === S.left || tile[0] === S.right || tile[1] === S.right;
  }
  function hasMove(hand) {
    for (var i = 0; i < hand.length; i++) if (canPlayTile(hand[i])) return true;
    return false;
  }
  function indexOfTile(hand, tile) {
    for (var i = 0; i < hand.length; i++)
      if ((hand[i][0] === tile[0] && hand[i][1] === tile[1]) ||
          (hand[i][0] === tile[1] && hand[i][1] === tile[0])) return i;
    return -1;
  }

  /* ---------- Oyun / Əl ---------- */
  function newMatch() {
    firstGame = true;
    nextStarter = null;
    total.me = 0; total.bot = 0;
    newRound();
  }

  function newRound() {
    // Oyun artıq bitibsə (101-ə çatılıb) yeni əl açma — yekunu göstər
    if (total.me >= TARGET || total.bot >= TARGET) {
      var w = total.me >= TARGET ? "me" : "bot";
      showResult(
        w === "me" ? "🎉 Qalib gəldiniz!" : "Kompüter 101 xala çatdı",
        "Oyun bitdi. Yekun hesab — Siz: " + total.me + " · Kompüter: " + total.bot,
        true
      );
      return;
    }
    var deck = shuffle(fullSet());
    S = {
      me: deck.slice(0, 7),
      bot: deck.slice(7, 14),
      bone: deck.slice(14),
      chain: [],
      left: null, right: null,
      turn: null,
      over: false,
      passedInRow: 0,
    };
    picking = null;
    busy = false;
    resetOppVoid();
    resultEl.hidden = true;
    nextBtn.hidden = true;
    newBtn.hidden = true;
    drawBtn.hidden = true;
    passBtn.hidden = true;
    render();
    renderScore();

    if (firstGame || nextStarter === null) {
      // İlk oyun (və ya bərabərlikdən sonra): ən kiçik qoşa başlayır (avtomatik qoyulur)
      msg(firstGame ? "Oyun başladı — qoşa ilə açılır." : "Yeni əl — qoşa ilə açılır.");
      var starter = openingStarter();
      S.turn = starter.who;
      setTimeout(function () { placeOpening(starter); }, 350);
    } else {
      // Növbəti əllər: əvvəlki əli udan başlayır, istədiyi daşı qoyur
      S.turn = nextStarter;
      if (nextStarter === "me") {
        msg("Bu əli siz udmusunuz — başlayın, istədiyiniz daşı qoyun.");
        myTurnPrompt();
      } else {
        msg("Əvvəlki əli kompüter udmuşdu — o başlayır.");
        busy = true;
        setTimeout(botTurn, 500);
      }
    }
    firstGame = false;
  }

  function openingStarter() {
    // İlk əl: ən kiçik qoşası olan başlayır — əvvəlcə 1–1, sonra 2–2, 3–3 ... 6–6, axırda 0–0
    var order = [1, 2, 3, 4, 5, 6, 0];
    for (var k = 0; k < order.length; k++) {
      var d = order[k];
      var mi = indexOfTile(S.me, [d, d]);
      if (mi > -1) return { who: "me", idx: mi };
      var bi = indexOfTile(S.bot, [d, d]);
      if (bi > -1) return { who: "bot", idx: bi };
    }
    // heç kimdə qoşa yoxdursa (nadir hal) — ən ağır daş başlayır
    var best = -1, who = "me", idx = 0;
    S.me.forEach(function (t, i) { if (pip(t) > best) { best = pip(t); who = "me"; idx = i; } });
    S.bot.forEach(function (t, i) { if (pip(t) > best) { best = pip(t); who = "bot"; idx = i; } });
    return { who: who, idx: idx };
  }

  function placeOpening(starter) {
    var hand = starter.who === "me" ? S.me : S.bot;
    var tile = hand.splice(starter.idx, 1)[0];
    S.chain.push([tile[0], tile[1]]);
    S.left = tile[0]; S.right = tile[1];
    S.turn = starter.who === "me" ? "bot" : "me";
    msg((starter.who === "me" ? "Siz başladınız: " : "Kompüter başladı: ") + tile[0] + "–" + tile[1]);
    afterMove();
  }

  /* ---------- Gediş ---------- */
  function placeTile(tile, side) {
    if (!S.chain.length) { S.chain.push([tile[0], tile[1]]); S.left = tile[0]; S.right = tile[1]; return; }
    if (side === "right") {
      if (tile[0] === S.right) { S.chain.push([tile[0], tile[1]]); S.right = tile[1]; }
      else { S.chain.push([tile[1], tile[0]]); S.right = tile[0]; }
    } else {
      if (tile[1] === S.left) { S.chain.unshift([tile[0], tile[1]]); S.left = tile[0]; }
      else { S.chain.unshift([tile[1], tile[0]]); S.left = tile[1]; }
    }
  }

  function myPlay(idx, side) {
    if (busy || S.over || S.turn !== "me") return;
    stopTurnTimer();
    var tile = S.me[idx];
    if (!fits(tile, side)) return;
    S.me.splice(idx, 1);
    placeTile(tile, side);
    oppVoid[tile[0]] = false; oppVoid[tile[1]] = false; // bu dəyərlər rəqibdə var imiş — "boş" sayma
    picking = null;
    S.passedInRow = 0;
    S.turn = "bot";
    msg("Növbə kompüterdədir…");
    afterMove();
  }

  // Güclü qiymətləndirmə: bir gediş nə qədər yaxşıdır (böyük = yaxşı)
  function scoreBotMove(t, side) {
    var score = 0;
    var empty = !S.chain.length;
    var outer, otherEnd;
    if (empty) {
      outer = t[0]; otherEnd = t[1];
    } else if (side === "right") {
      outer = (t[0] === S.right) ? t[1] : t[0]; otherEnd = S.left;
    } else {
      outer = (t[1] === S.left) ? t[0] : t[1]; otherEnd = S.right;
    }

    // 1) Bloklama: hər iki uc rəqibin boş dəyəridirsə — pas verməyə məcbur olur (ən güclü)
    if (!empty && oppVoid[outer] && oppVoid[otherEnd]) score += 80;
    if (oppVoid[outer]) score += 24;                 // yeni ucu rəqibin boş rənginə çevir — təzyiq
    if (!empty && oppVoid[otherEnd]) score += 10;    // o biri uc da rəqibə bağlıdırsa — əlavə təzyiq

    // 2) Qıtlıq: yeni uc dəyəri az qalıbsa, rəqib ona çətin cavab verir
    var uns = empty ? Math.min(unseenOf(t[0]), unseenOf(t[1])) : unseenOf(outer);
    score += (8 - uns) * 3.0;

    // 3) Öz çevikliyini saxla: yaratdığın ucu özün hələ də tuta bilirsənmi
    var backup = empty ? 0 : (handCount(S.bot, outer) - (t[0] === outer || t[1] === outer ? 1 : 0));
    if (backup > 0) score += 5;
    else if (!empty) score -= 10;                    // cavabı qalmayan uc yaratma — özün ilişə bilərsən
    if (!empty && outer === otherEnd) score -= 6;    // hər iki ucu eyni etmə — çevikliyi azaldır

    // 4) Ağır daşı və qoşanı boşalt (xüsusən son mərhələdə) — bloklanmada az xal qalsın
    var endgame = S.bone.length <= RESERVE || S.bot.length <= 4;
    score += pip(t) * (endgame ? 1.1 : 0.5);
    if (isDouble(t)) score += 6 + (endgame ? pip(t) * 0.5 : 0);

    score += Math.random() * 0.4;                     // çox yüngül təsadüfilik — tam proqnozlaşan olmasın
    return score;
  }

  function botTurn() {
    if (S.over) return;
    busy = true;
    while (!hasMove(S.bot) && S.bone.length > RESERVE) S.bot.push(S.bone.shift());
    if (!hasMove(S.bot)) {
      S.passedInRow++;
      msg("Kompüter pas dedi.");
      S.turn = "me";
      busy = false;
      render();
      if (endIfBlocked()) return;   // iki tərəf də bağlıdırsa — xalı hesabla, əl bitir
      myTurnPrompt();               // yoxsa oyunçuya növbə (çək / pas)
      return;
    }
    var bestI = -1, bestScore = -Infinity, bestSide = "right";
    for (var i = 0; i < S.bot.length; i++) {
      var t = S.bot[i];
      ["left", "right"].forEach(function (side) {
        if (!fits(t, side)) return;
        var sc = scoreBotMove(t, side);
        if (sc > bestScore) { bestScore = sc; bestI = i; bestSide = side; }
      });
    }
    var tile = S.bot.splice(bestI, 1)[0];
    placeTile(tile, bestSide);
    S.passedInRow = 0;
    S.turn = "me";
    msg("Kompüter qoydu: " + tile[0] + "–" + tile[1]);
    busy = false;
    afterMove();
  }

  function afterMove() {
    render();
    if (S.me.length === 0) return endRound("me", false);
    if (S.bot.length === 0) return endRound("bot", false);
    if (S.turn === "bot") { busy = true; setTimeout(botTurn, 650); }
    else myTurnPrompt();
  }

  function myTurnPrompt() {
    busy = false;
    if (hasMove(S.me)) { drawBtn.hidden = true; passBtn.hidden = true; msg("Sizin növbənizdir — daş seçin."); }
    else if (S.bone.length > RESERVE) { drawBtn.hidden = false; passBtn.hidden = true; msg("Uyğun daşınız yoxdur — bazardan çəkin."); }
    else { drawBtn.hidden = true; passBtn.hidden = false; msg("Uyğun daş yoxdur, bazarda son 2 daş qalıb (çəkilmir) — pas verin."); }
    render();
    startTurnTimer(); // 30 saniyə geri sayım
  }

  function myDraw() {
    if (busy || S.over || S.turn !== "me" || S.bone.length <= RESERVE) return;
    S.me.push(S.bone.shift());
    msg("Bazardan daş çəkdiniz.");
    myTurnPrompt();
  }

  function myPass() {
    if (busy || S.over || S.turn !== "me") return;
    stopTurnTimer();
    // pas = hər iki açıq uca uyğun daş yoxdur → bu dəyərlərdən boşdur (bot bunu istifadə edir)
    if (S.chain.length) { oppVoid[S.left] = true; oppVoid[S.right] = true; }
    S.passedInRow++;
    S.turn = "bot";
    msg("Pas verdiniz.");
    render();
    if (endIfBlocked()) return;
    busy = true;
    setTimeout(botTurn, 650);
  }

  // Hər iki tərəf gedə bilmir və bazar bitib (RESERVE qalıb) — əl bağlıdır: az xallı udur
  function endIfBlocked() {
    if (hasMove(S.me) || hasMove(S.bot) || S.bone.length > RESERVE) return false;
    var mine = handPips(S.me), theirs = handPips(S.bot);
    if (mine < theirs) return endRound("me", true);
    if (theirs < mine) return endRound("bot", true);
    return endRound(null, true); // bərabərlik — xal yoxdur
  }

  /* ---------- Əlin sonu + 101 hesabı ---------- */
  function endRound(winner, blocked) {
    S.over = true;
    busy = true;
    stopTurnTimer();
    drawBtn.hidden = true;
    passBtn.hidden = true;
    render();
    msg(""); // əl bitəndə status sətrində heç nə qalmasın (nəticə pərdədə göstərilir)

    var pts = 0, title, note;
    if (winner === null) {
      title = "Əl bərabərə bitdi";
      note = "Heç kim xal almadı. Hesab dəyişmədi.";
    } else {
      var loser = winner === "me" ? S.bot : S.me;
      pts = handPips(loser);
      total[winner] += pts;
      if (winner === "me") {
        title = "Bu əli siz qazandınız! +" + pts + " xal";
        note = (blocked ? "Oyun bağlandı — sizdə az xal qaldı. " : "") + "Kompüterin əlində " + pts + " xal qaldı.";
      } else {
        title = "Bu əli kompüter qazandı (+" + pts + ")";
        note = (blocked ? "Oyun bağlandı — kompüterdə az xal qaldı. " : "") + "Sizin əldə " + pts + " xal qaldı.";
      }
    }
    renderScore();
    // növbəti əli bu əlin qalibi başlayır; bərabərlikdə (null) — qoşa ilə açılır
    nextStarter = winner;

    // 101-ə çatıldımı?
    if (winner && total[winner] >= TARGET) {
      if (winner === "me") {
        title = "🎉 Qalib gəldiniz!";
        note = "101 xala çatdınız. Yekun hesab — Siz: " + total.me + " · Kompüter: " + total.bot;
        showResult(title, note, true);
        reportMatch("win"); // bota qalib gəldiniz — balansa xal + liderlərə yazılır
      } else {
        title = "Kompüter 101 xala çatdı";
        note = "Bu dəfə uduzdunuz. Yekun hesab — Siz: " + total.me + " · Kompüter: " + total.bot;
        showResult(title, note, true);
        reportMatch("loss"); // uduzdunuz — liderlərə yazılır (xalsız)
      }
    } else {
      showResult(title + " · Hesab " + total.me + ":" + total.bot, note, false);
    }
    return true;
  }

  // Oyun nəticəsini serverə yaz (yalnız daxil olmuş istifadəçi): win/loss liderlər üçün, qalibdə balansa xal
  function reportMatch(result) {
    var url = root.dataset.winUrl, csrf = root.dataset.csrf, auth = root.dataset.auth === "1";
    if (!url || !auth) return;
    fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": csrf, "X-Requested-With": "XMLHttpRequest" },
      body: JSON.stringify({ result: result }),
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (!d) return;
      var noteEl = resultEl.querySelector(".dom-result-note");
      if (d.points > 0) noteEl.textContent += "  ✅ Balansınıza +" + d.points + " xal əlavə olundu.";
      else if (d.points < 0) noteEl.textContent += "  ➖ Balansınızdan " + Math.abs(d.points) + " xal çıxıldı.";
      else if (d.message) noteEl.textContent += "  (" + d.message + ")";
    }).catch(function () {});
  }

  function showResult(title, note, matchOver) {
    resultEl.querySelector(".dom-result-title").textContent = title;
    resultEl.querySelector(".dom-result-note").textContent = note;
    nextBtn.hidden = matchOver;    // oyun bitməyibsə növbəti əl
    newBtn.hidden = !matchOver;    // oyun bitibsə yeni oyun
    resultEl.hidden = false;
  }

  function msg(t) { if (msgEl) msgEl.textContent = t; }

  /* ---------- Növbə taymeri: 30 san oynamasa oyun bitir ---------- */
  function startTurnTimer() {
    stopTurnTimer();
    if (!S || S.over || S.turn !== "me") return;
    turnLeft = IDLE_SEC;
    paintTimer();
    turnTimer = setInterval(function () {
      turnLeft--;
      paintTimer();
      if (turnLeft <= 0) { stopTurnTimer(); timeoutEnd(); }
    }, 1000);
  }
  function stopTurnTimer() {
    if (turnTimer) { clearInterval(turnTimer); turnTimer = null; }
    if (timerEl) { timerEl.textContent = ""; timerEl.classList.remove("warn"); }
  }
  function paintTimer() {
    if (!timerEl) return;
    if (turnLeft > 10) { timerEl.textContent = ""; timerEl.classList.remove("warn"); return; } // yalnız son 10 saniyədə
    timerEl.textContent = "⚠ Tez olun — " + turnLeft + " saniyə qaldı!";
    timerEl.classList.add("warn");
  }
  function timeoutEnd() {
    if (!S || S.over) return;
    S.over = true;
    busy = true;
    drawBtn.hidden = true;
    passBtn.hidden = true;
    render();
    msg("");
    showResult("Vaxt bitdi ⏱", "30 saniyə ərzində gediş etmədiniz — oyun dayandırıldı. Hesab — Siz: " + total.me + " · Kompüter: " + total.bot, true);
    clearSave(); // bitmiş oyun yenilənəndə davam etməsin
  }

  /* ---------- Rəsm ---------- */
  var PIPS = {
    0: [], 1: [4], 2: [0, 8], 3: [0, 4, 8], 4: [0, 2, 6, 8],
    5: [0, 2, 4, 6, 8], 6: [0, 2, 3, 5, 6, 8],
  };
  function halfHTML(n) {
    var cells = "";
    for (var i = 0; i < 9; i++) cells += '<i class="' + (PIPS[n].indexOf(i) > -1 ? "on" : "") + '"></i>';
    return '<span class="dom-half">' + cells + "</span>";
  }
  // əldəki daşlar üçün (sadə üfüqi daş)
  function tileHTML(tile) {
    return '<span class="dom-tile' + (isDouble(tile) ? " dbl" : "") + '">' +
      halfHTML(tile[0]) + '<span class="dom-div"></span>' + halfHTML(tile[1]) + "</span>";
  }

  function renderScore() {
    if (scoreEl) scoreEl.innerHTML = "Siz <b>" + total.me + "</b> : <b>" + total.bot + "</b> Kompüter <span>/ " + TARGET + "</span>";
  }

  function render() {
    if (oppCountEl) oppCountEl.textContent = S.bot.length;
    if (boneEl) boneEl.textContent = S.bone.length;

    renderBoard();

    var canMove = !S.over && S.turn === "me" && !busy;
    handEl.innerHTML = S.me.map(function (t, i) {
      var ok = canMove && canPlayTile(t);
      return '<button type="button" class="dom-pick' + (ok ? " ok" : "") + '" data-idx="' + i + '" ' +
        (ok ? "" : "disabled") + ">" + tileHTML(t) + "</button>";
    }).join("");
    save(); // vəziyyəti yadda saxla (səhifə yenilənəndə davam etsin)
  }

  // Lövhə — dəqiq yerləşdirmə (absolute): daşlar bitişik gedir, ekranın sağ/sol kənarına
  // çatanda şaquli künc daşı ilə aşağı dönür və uc-uca birləşir.
  function renderBoard() {
    var n = S.chain.length;
    if (!n) { boardEl.innerHTML = ""; boardEl.style.height = ""; return; }
    var last = n - 1;
    var mobile = (window.innerWidth || 1000) < 560;
    var PAD = 6, GAP = 1;
    var L = mobile ? 52 : 72;   // yataq daşın uzunluğu
    var T = mobile ? 26 : 36;   // yataq daşın eni (= şaquli daşın eni)
    var BAND = L;               // sətir hündürlüyü (şaquli daş sığsın)
    var BW = Math.max(T + 10, (boardEl.clientWidth || 900) - PAD * 2);

    var x = 0, y = 0, dir = 1;  // dir: +1 sağa, -1 sola; x: cari kənar
    var out = "";
    function endCls(gi) {
      return (picking && gi === 0 ? " end-l" : "") + (picking && gi === last ? " end-r" : "");
    }
    function put(tile, left, top, vert, gi) {
      return '<span class="dom-tile laid' + (vert ? " vert" : "") + (isDouble(tile) ? " dbl" : "") + endCls(gi) +
        '" style="left:' + (left + PAD) + 'px;top:' + top + 'px">' +
        halfHTML(tile[0]) + '<span class="dom-div"></span>' + halfHTML(tile[1]) + "</span>";
    }

    for (var i = 0; i < n; i++) {
      var t = S.chain[i];
      var wantW = isDouble(t) ? T : L;  // üfüqi en (qoşa onsuz da dar/şaquli)
      // yataq üçün yer yoxdursa (künc daşı üçün də T qədər yer saxlanılır) — dönüş
      var fitRow = dir === 1 ? (x + wantW <= BW - T) : (x - wantW >= T);
      if (!fitRow) {
        // DÖNÜŞ — künc şaquli daş; masanın kənarını keçməsin deyə sağda BW-T ilə məhdudlaşır
        var cx = dir === 1 ? Math.min(x, BW - T) : Math.max(0, x - T);
        // künc şaquli daş sətir mərkəzindən başlayır (y+T) və aşağı sətrin mərkəzinə qədər uzanır — körpü
        out += put(t, cx, y + T, true, i);
        // cərgələr arası məsafə: qoşalar bir-birinə dəyməsin, amma künc daşı aşağı cərgəyə çatsın (T=L/2)
        y += L + (L - T) / 2;
        dir = -dir;
        // növbəti sətir küncün altından yox, yanından başlayır (üst-üstə düşməsin, L-künc kimi toxunsun)
        x = dir === 1 ? (cx + T) : cx;
        continue;
      }
      var vert = isDouble(t);
      var w = vert ? T : L;
      var left = dir === 1 ? x : (x - w);
      var top = y + (BAND - (vert ? L : T)) / 2;  // bənddə şaquli mərkəzlə
      var disp = dir === 1 ? t : [t[1], t[0]];     // sola gedəndə daş çevrilir ki, uclar uyğun gəlsin
      out += put(disp, left, top, vert, i);
      x = dir === 1 ? (x + w + GAP) : (x - w - GAP);
    }
    boardEl.innerHTML = out;
    boardEl.style.height = (y + L + T + 4) + "px";
  }

  /* ---------- Yaddaş (localStorage): səhifə yenilənəndə oyun davam etsin ---------- */
  var LS_KEY = "domino101:v1";
  function clearSave() { try { localStorage.removeItem(LS_KEY); } catch (e) {} }
  function save() {
    if (!S || (!S.turn && !S.over)) return;
    try {
      localStorage.setItem(LS_KEY, JSON.stringify({
        total: total, firstGame: firstGame, nextStarter: nextStarter,
        S: { me: S.me, bot: S.bot, bone: S.bone, chain: S.chain, left: S.left, right: S.right, turn: S.turn, over: S.over, passedInRow: S.passedInRow }
      }));
    } catch (e) {}
  }
  function load() {
    try {
      var raw = localStorage.getItem(LS_KEY);
      if (!raw) return false;
      var d = JSON.parse(raw);
      if (!d || !d.S || !Array.isArray(d.S.me) || !Array.isArray(d.S.chain)) return false;
      total = (d.total && typeof d.total.me === "number") ? d.total : { me: 0, bot: 0 };
      firstGame = !!d.firstGame;
      nextStarter = d.nextStarter || null;
      S = d.S;
      S.over = !!S.over;
      picking = null; busy = false;
      return true;
    } catch (e) { return false; }
  }
  function resumeSaved() {
    render();
    renderScore();
    if (S.over) {
      if (total.me >= TARGET || total.bot >= TARGET) {
        var w = total.me >= TARGET ? "me" : "bot";
        showResult(w === "me" ? "🎉 Qalib gəldiniz!" : "Kompüter 101 xala çatdı",
          "Yekun hesab — Siz: " + total.me + " · Kompüter: " + total.bot, true);
      } else {
        showResult("Əvvəlki əl bitdi · Hesab " + total.me + ":" + total.bot,
          "Davam etmək üçün «Növbəti əl» basın.", false);
      }
      return;
    }
    if (S.turn === "bot") { busy = true; setTimeout(botTurn, 600); }
    else myTurnPrompt();
  }

  /* ---------- Hadisələr ---------- */
  handEl.addEventListener("click", function (e) {
    var b = e.target.closest(".dom-pick"); if (!b || b.disabled) return;
    var idx = +b.dataset.idx;
    if (picking && picking.idx === idx) { picking = null; msg("Seçim ləğv olundu."); render(); return; } // təkrar klik — ləğv
    var tile = S.me[idx];
    var left = fits(tile, "left"), right = fits(tile, "right");
    if (!S.chain.length) { myPlay(idx, "right"); return; }
    if (left && right && S.left !== S.right) {
      picking = { idx: idx, tile: tile };
      msg("Daşı qoymaq üçün zəncirin işıqlanan ucuna (▲) klikləyin.");
      render();
      return;
    }
    myPlay(idx, left ? "left" : "right");
  });
  // seçim açıqkən birbaşa lövhənin ucuna klikləmək
  boardEl.addEventListener("click", function (e) {
    if (!picking) return;
    var t = e.target.closest(".dom-tile"); if (!t) return;
    if (t.classList.contains("end-l")) myPlay(picking.idx, "left");
    else if (t.classList.contains("end-r")) myPlay(picking.idx, "right");
  });
  drawBtn.addEventListener("click", myDraw);
  passBtn.addEventListener("click", myPass);
  if (nextBtn) nextBtn.addEventListener("click", newRound);
  if (newBtn) newBtn.addEventListener("click", newMatch);
  var restart = document.getElementById("domRestart");
  if (restart) restart.addEventListener("click", newMatch);
  window.addEventListener("resize", function () { if (S) renderBoard(); });

  /* ---------- Böyük (tam) ekran — stəkandakı kimi ---------- */
  var fullBtn = root.querySelector(".dom-full");
  function nativeFull() { return document.fullscreenElement || document.webkitFullscreenElement; }
  function setFull(on) {
    root.classList.toggle("is-full", on);
    document.body.classList.toggle("dom-no-scroll", on);
    if (fullBtn) {
      fullBtn.querySelector("i").className = on ? "fa fa-compress" : "fa fa-expand";
      fullBtn.title = on ? "Kiçik ekran" : "Böyük ekran";
      fullBtn.setAttribute("aria-label", fullBtn.title);
    }
    if (S) renderBoard(); // yeni enə görə lövhəni yenidən düz
  }
  function toggleFull() {
    var on = !root.classList.contains("is-full");
    if (on) {
      var req = root.requestFullscreen || root.webkitRequestFullscreen;
      if (req) { var p = req.call(root); if (p && p.catch) p.catch(function () {}); } // icazə olmasa da CSS rejimi işləyir
      setFull(true);
    } else {
      if (nativeFull()) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
      setFull(false);
    }
  }
  if (fullBtn) fullBtn.addEventListener("click", function () { toggleFull(); fullBtn.blur(); });
  var onFullChange = function () { if (!nativeFull() && root.classList.contains("is-full")) setFull(false); };
  document.addEventListener("fullscreenchange", onFullChange);
  document.addEventListener("webkitfullscreenchange", onFullChange);
  window.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && root.classList.contains("is-full") && !nativeFull()) setFull(false);
  });

  // ekrandakı "Yeni oyun" düyməsi (tam ekranda da işləsin)
  var fullNew = root.querySelector(".dom-newgame");
  if (fullNew) fullNew.addEventListener("click", function () { newMatch(); fullNew.blur(); });

  // saxlanmış oyun varsa davam et; yoxdursa yeni oyun
  if (load()) resumeSaved(); else newMatch();
})();
