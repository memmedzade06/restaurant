/**
 * "Qum saatı": balans rəqəmlərini canlı azaldır. Server son azalmanın vaxtını (window.POINTS_DECAY.at, ms)
 * və gündəlik sürəti (perDay) verir; səhifədəki balans həmin vaxta qədər artıq azaldılıb.
 *  [data-live-points] — balans (3 onluq rəqəmlə), [data-points-ends] — balansın bitməsinə qalan vaxt.
 */
(function () {
    var cfg = window.POINTS_DECAY;
    if (!cfg || !(cfg.perDay > 0)) return;
    var DAY = 86400000;
    var loaded = Date.now();
    // serverin saatı ilə brauzerin saatı fərqlənə bilər: keçən müddəti səhifə açılandan sayırıq
    var since = Math.max(0, (cfg.now || loaded) - cfg.at);

    function left(base) {
        var spent = (since + Date.now() - loaded) / DAY * cfg.perDay;
        return Math.max(0, base - spent);
    }
    function num(v) {
        return v.toFixed(3).replace('.', ',');
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function duration(points) {
        var s = Math.floor(points / cfg.perDay * 86400);
        var d = Math.floor(s / 86400); s -= d * 86400;
        var h = Math.floor(s / 3600); s -= h * 3600;
        var m = Math.floor(s / 60); s -= m * 60;
        return (d ? d + ' gün ' : '') + pad(h) + ':' + pad(m) + ':' + pad(s);
    }
    function tick() {
        document.querySelectorAll('[data-live-points]').forEach(function (el) {
            el.textContent = num(left(parseFloat(el.dataset.livePoints) || 0));
        });
        document.querySelectorAll('[data-points-ends]').forEach(function (el) {
            var v = left(parseFloat(el.dataset.pointsEnds) || 0);
            el.textContent = v > 0 ? duration(v) : 'indi';
        });
    }
    tick();
    setInterval(tick, 1000);
})();
