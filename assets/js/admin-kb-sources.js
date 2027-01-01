/* Plug ChatBot: "This site's pages and posts" in AI Builder, step Knowledge. */
(function () {
    'use strict';
    var cfg = window.nafcorpKbs || {};
    var t = cfg.i18n || {};
    var box = document.querySelector('[data-kbs]');
    if (!box || !cfg.ajaxUrl) return;

    var rows = box.querySelector('[data-kbs-rows]');
    var pager = box.querySelector('[data-kbs-pager]');
    var counts = box.querySelector('[data-kbs-counts]');
    var msg = box.querySelector('[data-kbs-msg]');
    var search = box.querySelector('[data-kbs-search]');
    var filter = box.querySelector('[data-kbs-filter]');
    var page = 1;
    var timer = null;
    var running = false;

    function fmt(s) {
        var args = Array.prototype.slice.call(arguments, 1);
        var i = 0;
        return String(s || '').replace(/%(\d+)\$s|%s/g, function (m, n) {
            return n ? String(args[n - 1]) : String(args[i++]);
        });
    }

    function post(action, data) {
        var body = new URLSearchParams();
        body.append('action', action);
        body.append('nonce', cfg.nonce);
        Object.keys(data || {}).forEach(function (k) {
            var v = data[k];
            if (Array.isArray(v)) v.forEach(function (x) { body.append(k + '[]', x); });
            else body.append(k, v);
        });
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.success) throw new Error((j && j.data && j.data.error) || t.error);
                return j.data;
            });
    }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined) n.textContent = text;
        return n;
    }

    var tone = { synced: 'is-good', failed: 'is-bad', queued: 'is-free', remove: 'is-free', skipped: '', excluded: '' };

    function render(d) {
        var c = d.counts || {};
        counts.textContent = fmt(t.counts, c.synced || 0, (c.queued || 0) + (c.remove || 0), c.failed || 0, c.skipped || 0, c.excluded || 0);
        rows.textContent = '';
        if (!d.items.length) {
            var tr = el('tr');
            var td = el('td', 'nafcorp-kbs-empty', t.empty);
            td.colSpan = 4;
            tr.appendChild(td);
            rows.appendChild(tr);
        }
        d.items.forEach(function (it) {
            var tr = el('tr');
            var c1 = el('td');
            var a = el('a', '', it.title);
            a.href = it.url;
            a.target = '_blank';
            a.rel = 'noopener';
            c1.appendChild(a);
            if (it.chars) c1.appendChild(el('small', 'nafcorp-kbs-sub', fmt(t.chars, Number(it.chars).toLocaleString())));
            if (it.error) c1.appendChild(el('small', 'nafcorp-kbs-sub is-error', it.error));
            var c2 = el('td');
            c2.appendChild(el('span', 'nafcorp-ui-pill ' + (tone[it.status] || ''), t[it.status] || it.status));
            if (it.edited) {
                c2.appendChild(document.createTextNode(' '));
                c2.appendChild(el('span', 'nafcorp-ui-pill is-high', t.edited));
            }
            var c3 = el('td', '', it.synced || t.never);
            var c4 = el('td', 'nafcorp-kbs-actions');
            function btn(label, op) {
                var b = el('button', 'nafcorp-ui-btn is-quiet', label);
                b.type = 'button';
                b.addEventListener('click', function () {
                    b.disabled = true;
                    post('nafcorp_kbs_item', { item: it.id, op: op, status: filter.value, page: page, search: search.value })
                        .then(function (d2) { render(d2); kick(); })
                        .catch(function (e) { msg.textContent = e.message; b.disabled = false; });
                });
                c4.appendChild(b);
            }
            if (window.nafcorpKbText && it.status !== 'remove') {
                var rb = el('button', 'nafcorp-ui-btn is-quiet', t.read);
                rb.type = 'button';
                rb.addEventListener('click', function () {
                    window.nafcorpKbText.open(it.id, function () { load(); kick(); });
                });
                c4.appendChild(rb);
            }
            if (it.excluded) btn(t.useAgain, 'include');
            else {
                if (it.status === 'synced' || it.status === 'failed') btn(t.resync, 'resync');
                btn(t.leaveOut, 'exclude');
            }
            tr.appendChild(c1); tr.appendChild(c2); tr.appendChild(c3); tr.appendChild(c4);
            rows.appendChild(tr);
        });
        var pages = Math.max(1, Math.ceil(d.total / d.per));
        pager.textContent = '';
        if (pages > 1) {
            var prev = el('button', 'nafcorp-ui-btn is-quiet', t.prev);
            var next = el('button', 'nafcorp-ui-btn is-quiet', t.next);
            prev.type = next.type = 'button';
            prev.disabled = d.page <= 1;
            next.disabled = d.page >= pages;
            prev.addEventListener('click', function () { page = d.page - 1; load(); });
            next.addEventListener('click', function () { page = d.page + 1; load(); });
            pager.appendChild(prev);
            pager.appendChild(el('span', '', fmt(t.page, d.page, pages)));
            pager.appendChild(next);
        }
        if (d.pending > 0) msg.textContent = fmt(t.working, d.pending);
        else if (running) msg.textContent = t.done;
        running = d.pending > 0;
    }

    function load() {
        return post('nafcorp_kbs_list', { status: filter.value, page: page, search: search.value })
            .then(render)
            .catch(function (e) { msg.textContent = e.message; });
    }

    // Sync in batches while the page is open, so it works without WP-Cron.
    function kick() {
        if (timer) return;
        timer = setTimeout(function step() {
            post('nafcorp_kbs_run', { status: filter.value, page: page, search: search.value })
                .then(function (d) {
                    render(d);
                    timer = d.pending > 0 ? setTimeout(step, 1500) : null;
                })
                .catch(function (e) { msg.textContent = e.message; timer = null; });
        }, 300);
    }

    box.querySelector('[data-kbs-save]').addEventListener('click', function (ev) {
        var b = ev.currentTarget;
        b.disabled = true;
        var types = Array.prototype.map.call(box.querySelectorAll('[data-kbs-type]:checked'), function (x) { return x.value; });
        post('nafcorp_kbs_save', { enabled: box.querySelector('[data-kbs-enabled]').checked ? 1 : '', types: types, status: filter.value, page: 1, search: search.value })
            .then(function (d) { page = 1; msg.textContent = t.saved; running = true; render(d); kick(); })
            .catch(function (e) { msg.textContent = e.message; })
            .then(function () { b.disabled = false; });
    });
    filter.addEventListener('change', function () { page = 1; load(); });
    var st = null;
    search.addEventListener('input', function () { clearTimeout(st); st = setTimeout(function () { page = 1; load(); }, 300); });
    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

    load().then(function () { if (running) kick(); });
})();
