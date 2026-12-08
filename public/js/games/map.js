/*
 * Xəritə savaşı (oyunlar/xerite-savasi).
 * Xəritə altıbucaqlı xanalardan qurulur (SVG), bölgə sahibinin rəngi ilə boyanır.
 * Komanda adları istifadəçilər tərəfindən yazılır — hər yerdə yalnız textContent ilə göstərilir.
 * Hücumun düz cavabları serverdədir: brauzer yalnız seçilən variantın nömrəsini göndərir.
 */
(function () {
    'use strict';

    var root = document.getElementById('mw');
    if (!root) return;
    var cfg = JSON.parse(root.dataset.map);
    var board = cfg.board, me = cfg.me;
    var token = document.querySelector('meta[name="csrf-token"]').content;
    var selected = null;
    var busy = false, inAttack = false;

    var SVGNS = 'http://www.w3.org/2000/svg';

    function $(id) { return document.getElementById(id); }
    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text != null) e.textContent = text;
        return e;
    }
    function svg(tag, attrs) {
        var e = document.createElementNS(SVGNS, tag);
        for (var k in attrs) e.setAttribute(k, attrs[k]);
        return e;
    }
    function teamById(id) {
        for (var i = 0; i < board.teams.length; i++) if (board.teams[i].id === id) return board.teams[i];
        return null;
    }
    function dot(color) {
        var d = el('span', 'mw-dot');
        d.style.background = color;
        return d;
    }

    /* ---------- sorğular ---------- */

    function send(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            credentials: 'same-origin',
            body: JSON.stringify(body || {})
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (data) {
                if (!r.ok) {
                    var msg = data.message || 'Xəta baş verdi. Yenidən cəhd edin.';
                    if (data.errors) { var k = Object.keys(data.errors)[0]; if (k) msg = data.errors[k][0]; }
                    if (r.status === 419) msg = 'Səhifənin vaxtı bitib — səhifəni yeniləyin.';
                    throw new Error(msg);
                }
                return data;
            });
        });
    }

    function apply(data) {
        if (data.board) board = data.board;
        if (data.me) me = data.me;
        render();
    }

    var toastTimer;
    function toast(msg, bad) {
        var t = $('mwToast');
        if (!t) { t = el('div', 'mw-toast'); t.id = 'mwToast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
        t.textContent = msg;
        t.classList.toggle('bad', !!bad);
        t.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { t.classList.remove('show'); }, 3800);
    }

    function act(url, body) {
        if (busy) return Promise.resolve();
        busy = true;
        return send(url, body).then(function (data) {
            apply(data);
            if (data.message) toast(data.message);
            return data;
        }).catch(function (e) { toast(e.message, true); }).then(function (d) { busy = false; return d; });
    }

    /* ---------- xəritə ---------- */

    function renderMap() {
        var map = $('mwMap');
        var size = cfg.size || [1196, 840];
        map.setAttribute('viewBox', '0 0 ' + size[0] + ' ' + size[1]);
        map.textContent = '';
        // xəritənin özü şəkildir (bölgə adları da onun üstündədir); zonalar onun üstündə kliklənir və tutan komandanın rənginə boyanır
        map.appendChild(svg('image', { href: cfg.image, x: 0, y: 0, width: size[0], height: size[1] }));
        var shapes = svg('g'), labels = svg('g'), chosen = null;

        board.regions.forEach(function (r) {
            var team = r.owner ? teamById(r.owner) : null;
            var g = svg('g', { 'class': 'mw-zone' + (team ? ' is-owned' : '') + (selected === r.key ? ' is-selected' : '') + (team && me.team === team.id ? ' is-mine' : ''), tabindex: '0', role: 'button' });
            g.setAttribute('aria-label', r.name + (team ? ', ' + team.name + ' komandasınındır' : ', boşdur'));
            g.appendChild(svg('polygon', { points: r.points, fill: team ? team.color : 'transparent' }));
            var pick = function () { selected = r.key; renderMap(); renderRegion(); };
            g.addEventListener('click', pick);
            g.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
            if (selected === r.key) chosen = g; else shapes.appendChild(g);

            // bölgənin adı (Azərbaycan dilində, SVG mətni — kəskin görünür) və altında gücü
            var lines = r.label || [r.name];
            var lh = 32, top = r.ly - (lines.length - 1) * lh / 2 + 10;
            var t = svg('text', { x: r.lx, y: top, 'class': 'mw-zone-name' + (team ? ' on-team' : '') });
            lines.forEach(function (line, i) {
                var s = svg('tspan', { x: r.lx, dy: i ? lh : 0 });
                s.textContent = line;
                t.appendChild(s);
            });
            labels.appendChild(t);
            if (r.powers.length) {
                var label = '⚡' + r.powers[0].power;
                var w = 26 + label.length * 13, by = top + (lines.length - 1) * lh + 30;
                var badge = svg('g', { 'class': 'mw-zone-badge' });
                badge.appendChild(svg('rect', { x: r.lx - w / 2, y: by, width: w, height: 34, rx: 17, fill: team ? team.color : '#3a2a24' }));
                var p = svg('text', { x: r.lx, y: by + 25 });
                p.textContent = label;
                badge.appendChild(p);
                labels.appendChild(badge);
            }
        });
        if (chosen) shapes.appendChild(chosen); // seçilmiş bölgənin haşiyəsi qonşuların altında qalmasın
        map.appendChild(shapes);
        map.appendChild(labels);
    }

    function renderRegion() {
        var box = $('mwRegion');
        if (!selected) return;
        var r = board.regions.filter(function (x) { return x.key === selected; })[0];
        if (!r) return;
        box.textContent = '';
        var head = el('div', 'mw-region-head');
        head.appendChild(el('h4', null, r.name));
        var owner = r.owner ? teamById(r.owner) : null;
        var who = el('span', 'mw-owner');
        if (owner) { who.appendChild(dot(owner.color)); who.appendChild(document.createTextNode(owner.name)); }
        else who.textContent = 'Heç kimin deyil';
        head.appendChild(who);
        box.appendChild(head);

        if (r.powers.length) {
            var max = r.powers[0].power;
            var list = el('div', 'mw-powers');
            r.powers.forEach(function (p) {
                var t = teamById(p.team);
                if (!t) return;
                var row = el('div', 'mw-power-row');
                var lbl = el('span', 'mw-power-name');
                lbl.appendChild(dot(t.color));
                lbl.appendChild(document.createTextNode(t.name));
                var bar = el('span', 'mw-power-bar');
                var fill = el('i');
                fill.style.width = Math.max(6, p.power / max * 100) + '%';
                fill.style.background = t.color;
                bar.appendChild(fill);
                row.appendChild(lbl);
                row.appendChild(bar);
                row.appendChild(el('b', null, p.power));
                list.appendChild(row);
            });
            box.appendChild(list);
        }

        var btn = el('button', 'btn btn-primary mw-attack-btn');
        btn.type = 'button';
        var mine = owner && owner.id === me.team;
        btn.innerHTML = '<i class="fa fa-crosshairs me-2"></i>';
        btn.appendChild(document.createTextNode(mine ? 'Gücləndir' : (owner ? 'Hücum et' : 'Tut')));
        var why = attackBlocker();
        if (why) {
            btn.disabled = true;
            box.appendChild(btn);
            box.appendChild(el('p', 'mw-hint', why));
        } else {
            btn.addEventListener('click', function () { startAttack(r.key); });
            box.appendChild(btn);
            box.appendChild(el('p', 'mw-hint', 'Qalan hücum: ' + me.attacksLeft + ' · ' + cfg.perAttack + ' sual, hər birinə ' + cfg.seconds + ' saniyə'));
        }
    }

    function attackBlocker() {
        if (me.guest) return 'Hücum etmək üçün daxil olun.';
        if (!me.canPlay && !me.verified) return 'Hücum etmək üçün hesabınızı təsdiqləyin.';
        if (!me.canPlay) return 'Ofisiantlar oyuna baxa bilər, amma oynamır.';
        if (!me.team) return 'Əvvəlcə komanda yaradın və ya dəvətlə birinə qoşulun.';
        if (me.attacksLeft <= 0) return 'Bu günün hücumları bitdi — sabah yenə gəlin!';
        return null;
    }

    /* ---------- mənim panelim ---------- */

    function renderMe() {
        var box = $('mwMe');
        box.textContent = '';
        var h = el('h5');
        h.innerHTML = '<i class="fa fa-users me-2 text-primary"></i>';
        h.appendChild(document.createTextNode('Mənim komandam'));
        box.appendChild(h);

        if (me.guest) {
            box.appendChild(el('p', 'text-muted', 'Komanda yaratmaq və hücum etmək üçün daxil olun.'));
            var a = el('a', 'btn btn-primary me-2', 'Daxil ol'); a.href = cfg.urls.login; box.appendChild(a);
            var b = el('a', 'btn btn-ghost-dark', 'Qeydiyyat'); b.href = cfg.urls.register; box.appendChild(b);
            return;
        }
        if (!me.canPlay && !me.verified) {
            box.appendChild(el('p', 'text-muted', 'Oynamaq üçün hesabınızı təsdiqləyin.'));
            var v = el('a', 'btn btn-primary', 'Hesabı təsdiqlə'); v.href = cfg.urls.verify; box.appendChild(v);
            return;
        }
        if (!me.canPlay) {
            box.appendChild(el('p', 'text-muted mb-0', 'Ofisiantlar oyuna baxa bilər, amma komandaya qoşulmur.'));
            return;
        }
        if (me.noPoints) box.appendChild(el('p', 'mw-hint mb-2', 'Admin kimi oynayırsınız — qələbə xalı sizə yazılmır, komandanızın üzvlərinə yazılır.'));

        var team = me.team ? teamById(me.team) : null;
        if (!team) {
            if (me.request) {
                var pend = el('div', 'mw-pending');
                pend.appendChild(el('b', null, '«' + me.request.team + '»'));
                pend.appendChild(document.createTextNode(' komandasına sorğunuz ' + me.request.inviter + ' tərəfindən təsdiq gözləyir.'));
                box.appendChild(pend);
                var c = el('button', 'btn btn-sm btn-ghost-dark mb-3', 'Sorğunu ləğv et');
                c.type = 'button';
                c.addEventListener('click', function () { act(cfg.urls.cancel); });
                box.appendChild(c);
            }
            if (me.rejoinAt) {
                // komandadan çıxıb — yeni komandaya yalnız növbəti həftə
                box.appendChild(el('p', 'mw-hint', 'Komandadan çıxdığınız üçün yeni komanda yarada və ya başqa komandaya qoşula bilərsiniz: ' + me.rejoinAt + ' (həftə yeni başlayanda).'));
                return;
            }
            box.appendChild(el('p', 'small text-muted', 'Yeni komanda yaradın və dostlarınızı dəvət edin. Başqa komandaya qoşulmaq üçün onun üzvündən dəvət linki istəyin.'));
            var f = el('form', 'mw-create');
            var inp = el('input', 'form-control');
            inp.name = 'name'; inp.required = true; inp.maxLength = cfg.nameMax; inp.minLength = cfg.nameMin;
            inp.placeholder = 'Komandanın adı'; inp.setAttribute('aria-label', 'Komandanın adı');
            var sb = el('button', 'btn btn-primary', 'Yarat'); sb.type = 'submit';
            f.appendChild(inp); f.appendChild(sb);
            f.addEventListener('submit', function (e) { e.preventDefault(); act(cfg.urls.create, { name: inp.value }); });
            box.appendChild(f);
            return;
        }

        var tn = el('div', 'mw-myteam');
        tn.appendChild(dot(team.color));
        tn.appendChild(el('b', null, team.name));
        box.appendChild(tn);
        var stats = el('div', 'mw-stats');
        [[team.regions, 'bölgə'], [team.members + '/' + cfg.maxMembers, 'üzv'], [me.power, 'mənim gücüm']].forEach(function (s) {
            var d = el('div'); d.appendChild(el('b', null, s[0])); d.appendChild(el('span', null, s[1])); stats.appendChild(d);
        });
        box.appendChild(stats);
        var att = el('p', 'mw-attacks');
        att.appendChild(document.createTextNode('Bugünkü hücumlar: '));
        for (var i = 0; i < cfg.attacksPerDay; i++) att.appendChild(el('i', 'mw-pip' + (i < me.attacksLeft ? ' on' : '')));
        box.appendChild(att);

        // dəvət linki (komanda dolubsa — link əvəzinə xəbərdarlıq)
        if (team.members >= cfg.maxMembers) {
            box.appendChild(el('p', 'mw-hint', 'Komanda doludur (' + team.members + '/' + cfg.maxMembers + ' nəfər) — yeni üzv dəvət etmək olmur.'));
        }
        var inv = el('div', 'mw-invite-link');
        if (team.members >= cfg.maxMembers) inv.hidden = true;
        inv.appendChild(el('label', 'small text-muted', 'Dəvət linkiniz — linklə gələnləri yalnız siz təsdiqləyirsiniz'));
        var row = el('div', 'd-flex gap-2');
        var li = el('input', 'form-control form-control-sm'); li.readOnly = true; li.value = me.inviteUrl; li.setAttribute('aria-label', 'Dəvət linki');
        var cp = el('button', 'btn btn-sm btn-wine', 'Kopyala'); cp.type = 'button';
        cp.addEventListener('click', function () {
            (navigator.clipboard ? navigator.clipboard.writeText(me.inviteUrl) : Promise.reject()).then(function () { toast('Link kopyalandı — dostunuza göndərin.'); })
                .catch(function () { li.select(); document.execCommand('copy'); toast('Link kopyalandı.'); });
        });
        row.appendChild(li); row.appendChild(cp);
        inv.appendChild(row);
        box.appendChild(inv);

        // mənə gələn sorğular
        if (me.requests.length) {
            var rq = el('div', 'mw-requests');
            rq.appendChild(el('b', 'd-block mb-2', 'Qoşulmaq istəyənlər'));
            me.requests.forEach(function (q) {
                var r = el('div', 'mw-request');
                r.appendChild(el('span', null, q.name));
                var ok = el('button', 'btn btn-sm btn-success', 'Təsdiqlə'); ok.type = 'button';
                ok.addEventListener('click', function () { act(cfg.urls.decide.replace('__ID__', q.id), { approve: true }); });
                var no = el('button', 'btn btn-sm btn-outline-danger', 'Rədd et'); no.type = 'button';
                no.addEventListener('click', function () { act(cfg.urls.decide.replace('__ID__', q.id), { approve: false }); });
                r.appendChild(ok); r.appendChild(no);
                rq.appendChild(r);
            });
            box.appendChild(rq);
        }

        var lv = el('button', 'btn btn-sm btn-link text-muted p-0 mt-2', 'Komandadan çıx'); lv.type = 'button';
        if (me.switchAt) { lv.disabled = true; lv.textContent = 'Komandadan ' + me.switchAt + '-dən sonra çıxmaq olar'; }
        lv.addEventListener('click', function () { if (confirm('Komandadan çıxırsınız? Yeni komandaya yalnız gələn həftə (bazar ertəsi) qoşula bilərsiniz, qoşulmaq üçün də yenə dəvət lazım olacaq.')) act(cfg.urls.leave); });
        box.appendChild(lv);
    }

    /* ---------- cədvəllər ---------- */

    function renderTeams() {
        var ol = $('mwTeams');
        ol.textContent = '';
        board.teams.slice(0, 10).forEach(function (t) {
            var li = el('li', me.team === t.id ? 'me' : '');
            var n = el('span', 'mw-tname'); n.appendChild(dot(t.color)); n.appendChild(el('span', null, t.name));
            li.appendChild(n);
            li.appendChild(el('span', 'mw-tstat', t.regions + ' bölgə · ' + t.members + '/' + cfg.maxMembers + ' üzv'));
            ol.appendChild(li);
        });
        $('mwTeamsEmpty').classList.toggle('d-none', board.teams.length > 0);

        var top = $('mwTop');
        top.textContent = '';
        board.top.forEach(function (p) {
            var li = el('li');
            var n = el('span', 'mw-tname');
            if (p.color) n.appendChild(dot(p.color));
            n.appendChild(el('span', null, p.name));
            li.appendChild(n);
            li.appendChild(el('span', 'mw-tstat', '⚡' + p.power));
            top.appendChild(li);
        });
        $('mwTopEmpty').classList.toggle('d-none', board.top.length > 0);
    }

    function renderBanners() {
        var inv = $('mwInvite');
        inv.textContent = '';
        if (cfg.invite && !me.team && !me.request) {
            inv.appendChild(dot(cfg.invite.color));
            var t = el('span');
            t.appendChild(el('b', null, cfg.invite.inviter));
            t.appendChild(document.createTextNode(' sizi '));
            t.appendChild(el('b', null, '«' + cfg.invite.team + '»'));
            t.appendChild(document.createTextNode(' komandasına dəvət edir.'));
            inv.appendChild(t);
            if (me.canPlay && me.rejoinAt) {
                inv.appendChild(el('span', 'small', 'Sorğunu ' + me.rejoinAt + ' göndərə bilərsiniz.'));
            } else if (me.canPlay) {
                var b = el('button', 'btn btn-primary btn-sm', 'Qoşulma sorğusu göndər'); b.type = 'button';
                b.addEventListener('click', function () { act(cfg.urls.request).then(function () { cfg.invite = null; renderBanners(); }); });
                inv.appendChild(b);
            } else if (me.guest) {
                var a = el('a', 'btn btn-primary btn-sm', 'Daxil olun'); a.href = cfg.urls.login; inv.appendChild(a);
            }
            inv.classList.remove('d-none');
        } else inv.classList.add('d-none');

        var last = $('mwLast');
        last.textContent = '';
        if (board.last) {
            last.appendChild(el('i', 'fa fa-trophy'));
            var s = el('span');
            s.appendChild(document.createTextNode('Keçən həftənin qalibi: '));
            var b2 = el('b', null, '«' + board.last.name + '»'); b2.style.color = board.last.color;
            s.appendChild(b2);
            s.appendChild(document.createTextNode(' — ' + board.last.regions + ' bölgə'));
            last.appendChild(s);
            last.classList.remove('d-none');
        } else last.classList.add('d-none');
    }

    function renderEnds() {
        var ms = new Date(board.endsAt).getTime() - Date.now();
        if (ms < 0) { $('mwEnds').textContent = 'Həftə bitdi — yeni xəritə hazırlanır'; return; }
        var d = Math.floor(ms / 864e5), h = Math.floor(ms % 864e5 / 36e5), m = Math.floor(ms % 36e5 / 6e4);
        $('mwEnds').textContent = 'Həftənin sonuna: ' + (d ? d + ' gün ' : '') + h + ' saat' + (d ? '' : ' ' + m + ' dəq');
    }

    function render() {
        renderMap();
        renderRegion();
        renderMe();
        renderTeams();
        renderBanners();
        renderEnds();
    }

    /* ---------- hücum ---------- */

    var modal = $('mwModal'), timerBar = $('mwTimer'), tick = null, deadline = 0, answered = false;

    function regionName(key) {
        var r = board.regions.filter(function (x) { return x.key === key; })[0];
        return r ? r.name : key;
    }

    function startAttack(key) {
        if (busy) return;
        busy = true;
        send(cfg.urls.attack, { region: key }).then(function (data) {
            inAttack = true;
            modal.classList.remove('d-none');
            $('mwResult').classList.add('d-none');
            $('mwQuestionBox').classList.remove('d-none');
            showQuestion(data.attack);
        }).catch(function (e) { toast(e.message, true); }).then(function () { busy = false; });
    }

    function showQuestion(a) {
        answered = false;
        $('mwModalTitle').textContent = regionName(a.region) + ' uğrunda';
        $('mwQCount').textContent = 'Sual ' + (a.index + 1) + ' / ' + a.total;
        $('mwQuestion').textContent = a.question;
        var box = $('mwOptions');
        box.textContent = '';
        a.options.forEach(function (o, i) {
            var b = el('button', 'mw-option', o); b.type = 'button';
            b.addEventListener('click', function () { answer(i, b); });
            box.appendChild(b);
        });
        box.firstChild && box.firstChild.focus();
        deadline = Date.now() + a.left * 1000;
        clearInterval(tick);
        tick = setInterval(function () {
            var left = Math.max(0, deadline - Date.now()) / 1000;
            timerBar.style.transform = 'scaleX(' + (left / a.seconds) + ')';
            timerBar.classList.toggle('is-low', left < 3);
            if (left <= 0) { clearInterval(tick); answer(null, null); }
        }, 100);
    }

    function answer(choice, btn) {
        if (answered) return;
        answered = true;
        clearInterval(tick);
        var buttons = $('mwOptions').querySelectorAll('button');
        buttons.forEach(function (b) { b.disabled = true; });
        send(cfg.urls.answer, { choice: choice }).then(function (data) {
            if (buttons[data.answer]) buttons[data.answer].classList.add('right');
            if (btn && !data.right) btn.classList.add('wrong');
            setTimeout(function () {
                if (data.done) finish(data);
                else showQuestion(data.attack);
            }, 900);
        }).catch(function (e) { toast(e.message, true); close(); });
    }

    function finish(data) {
        apply(data);
        var d = data.done, box = $('mwResult');
        $('mwQuestionBox').classList.add('d-none');
        box.textContent = '';
        box.appendChild(el('div', 'mw-result-score', d.correct + ' / ' + d.total));
        var msg;
        if (d.captured) msg = regionName(d.region) + ' artıq sizindir! 🎉';
        else if (d.power > 0) msg = '+' + d.power + ' güc ' + regionName(d.region) + ' bölgəsinə əlavə olundu.';
        else msg = 'Bu dəfə alınmadı — düz cavab olmadı.';
        box.appendChild(el('p', 'mw-result-text', msg));
        var ok = el('button', 'btn btn-primary px-5', 'Davam et'); ok.type = 'button';
        ok.addEventListener('click', close);
        box.appendChild(ok);
        box.classList.remove('d-none');
        ok.focus();
    }

    function close() {
        clearInterval(tick);
        modal.classList.add('d-none');
        inAttack = false;
    }

    /* ---------- başlanğıc və yenilənmə ---------- */

    render();
    setInterval(renderEnds, 30000);
    setInterval(function () {
        if (document.hidden || inAttack || busy) return;
        fetch(cfg.urls.state, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || inAttack || busy) return;
                // istifadəçi formada yazırsa paneli yenidən qurmuruq
                var typing = document.activeElement && document.activeElement.closest && document.activeElement.closest('#mwMe');
                board = data.board; me = data.me;
                renderMap(); renderRegion(); renderTeams(); renderBanners();
                if (!typing) renderMe();
            }).catch(function () {});
    }, 20000);
})();
