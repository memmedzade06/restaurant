/*
 * Domino "Dostla oyna" paneli (bot səhifəsinin yanında) — yalnız təsdiqlənmiş istifadəçilər.
 * Saytdakı oyunçuları göstərir, dəvət göndərir. Qəbul/rədd və oyuna keçid domino-inbox.js-dədir.
 */
(function () {
    'use strict';

    const panel = document.getElementById('dominoFriends');
    if (!panel) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const listEl = panel.querySelector('.dom-players');
    const emptyEl = panel.querySelector('.np-empty');
    const waitEl = panel.querySelector('.np-wait');
    let waitingId = null; // göndərdiyim dəvətin id-si

    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    async function post(url, body) {
        const r = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest'},
            body: JSON.stringify(body || {}),
        });
        return {ok: r.ok, data: await r.json().catch(() => ({}))};
    }

    function showWaiting(name) {
        waitEl.hidden = false;
        waitEl.innerHTML = `<i class="fa fa-spinner fa-spin me-2"></i><b>${esc(name)}</b> gözlənilir… <button type="button" class="btn btn-ghost-dark btn-sm ms-2 np-cancel">Ləğv</button>`;
        listEl.hidden = true;
        emptyEl.hidden = true;
    }
    function clearWaiting(note) {
        waitingId = null;
        waitEl.hidden = true;
        waitEl.innerHTML = '';
        listEl.hidden = false;
        if (note) { emptyEl.hidden = false; emptyEl.textContent = note; setTimeout(() => { emptyEl.textContent = 'Hazırda saytda başqa oyunçu yoxdur.'; }, 4000); }
    }

    async function loadPlayers() {
        if (waitingId || document.hidden) return;
        try {
            const r = await fetch(panel.dataset.playersUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json'}});
            if (!r.ok) return;
            const d = await r.json();
            const players = d.players || [];
            emptyEl.hidden = players.length > 0;
            listEl.innerHTML = players.map(p => `<li>
                <span class="np-name">${esc(p.name)}</span>
                ${p.busy
                    ? '<span class="badge bg-secondary">oyunda</span>'
                    : `<button type="button" class="btn btn-primary btn-sm np-invite" data-uid="${p.id}" data-name="${esc(p.name)}">Dəvət et</button>`}
            </li>`).join('');
        } catch (e) { /* növbəti dəfə */ }
    }

    panel.addEventListener('click', async e => {
        const inv = e.target.closest('.np-invite');
        if (inv) {
            inv.disabled = true;
            const r = await post(panel.dataset.inviteUrl, {user_id: +inv.dataset.uid});
            if (r.ok && r.data.invite) {
                waitingId = r.data.invite.id;
                showWaiting(inv.dataset.name);
                if (window.dominoInboxCheck) window.dominoInboxCheck();
            } else {
                inv.disabled = false;
                clearWaiting(r.data.message || 'Dəvət göndərilmədi.');
            }
            return;
        }
        if (e.target.closest('.np-cancel') && waitingId) {
            post(panel.dataset.cancelUrl.replace('__ID__', waitingId)).catch(() => {});
            clearWaiting();
            loadPlayers();
        }
    });

    // inbox göndərdiyim dəvətin vəziyyətini bildirir (qəbul → inbox özü oyuna keçir)
    document.addEventListener('domino:inbox', e => {
        const o = e.detail && e.detail.outgoing;
        if (!waitingId) return;
        if (!o || o.id !== waitingId) return;
        if (o.status === 'declined') clearWaiting('Dəvət rədd edildi.');
        else if (o.status === 'expired' || o.status === 'cancelled') clearWaiting('Dəvətin vaxtı keçdi.');
        // accepted → domino-inbox.js oyuna yönləndirir
    });

    setInterval(loadPlayers, 5000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) loadPlayers(); });
    loadPlayers();
})();
