/* Plug ChatBot: "Other websites" in AI Builder, step Knowledge. */
(function () {
    'use strict';
    var cfg = window.nafcorpKbs || {};
    var t = (cfg.i18n && cfg.i18n.w) || {};
    var box = document.querySelector('[data-kbw]');
    if (!box || !cfg.ajaxUrl) return;

    var list = box.querySelector('[data-kbw-list]');
    var review = box.querySelector('[data-kbw-review]');
    var msg = box.querySelector('[data-kbw-msg]');
    var timer = null;
    var openReview = 0;

    function fmt(s) {
        var args = Array.prototype.slice.call(arguments, 1);
        var i = 0;
        return String(s || '').replace(/%(\d+)\$s|%s/g, function (m, n) { return n ? String(args[n - 1]) : String(args[i++]); });
    }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined) n.textContent = text;
        return n;
    }

    function call(data) {
        var body = new URLSearchParams();
        body.append('action', 'nafcorp_kbw');
        body.append('nonce', cfg.nonce);
        Object.keys(data).forEach(function (k) {
            var v = data[k];
            if (Array.isArray(v)) v.forEach(function (x) { body.append(k + '[]', x); });
            else body.append(k, v);
        });
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.success) throw new Error((j && j.data && j.data.error) || (cfg.i18n && cfg.i18n.error));
                return j.data;
            });
    }

    var tone = { ready: 'is-good', review: 'is-high', failed: 'is-bad', scanning: 'is-free', removing: 'is-free' };

    function render(d) {
        list.textContent = '';
        if (!d.sources.length) {
            list.appendChild(el('p', 'nafcorp-kbs-empty', t.empty));
        }
        d.sources.forEach(function (s) {
            var row = el('div', 'nafcorp-kbw-row');
            var info = el('div', 'nafcorp-kbw-info');
            var a = el('a', '', s.url);
            a.href = s.url; a.target = '_blank'; a.rel = 'noopener';
            info.appendChild(a);
            var c = s.counts || {};
            info.appendChild(el('small', 'nafcorp-kbs-sub', fmt(t.summary, c.synced + c.queued, c.found, c.excluded, c.skipped + c.failed)));
            var when = [];
            if (s.last) when.push(fmt(t.last, s.last));
            if (s.next) when.push(fmt(t.next, s.next));
            if (when.length) info.appendChild(el('small', 'nafcorp-kbs-sub', when.join(' · ')));
            if (s.error) info.appendChild(el('small', 'nafcorp-kbs-sub is-error', s.error));
            row.appendChild(info);
            row.appendChild(el('span', 'nafcorp-ui-pill ' + (tone[s.status] || ''), t[s.status] || s.status));
            var acts = el('div', 'nafcorp-kbs-actions');
            function btn(label, fn, cls) {
                var b = el('button', 'nafcorp-ui-btn ' + (cls || 'is-quiet'), label);
                b.type = 'button';
                b.addEventListener('click', function () { fn(b); });
                acts.appendChild(b);
            }
            if (s.status === 'review' || s.status === 'ready') btn(t.pages, function () { showPages(s.id); }, s.status === 'review' ? 'nafcorp-ui-btn-primary' : 'is-quiet');
            if (s.status !== 'scanning' && s.status !== 'removing') btn(t.refresh, function (b) { act({ op: 'refresh', source: s.id }, b); });
            if (s.status !== 'removing') btn(t.remove, function (b) { if (window.confirm(t.confirm)) act({ op: 'remove', source: s.id }, b); }, 'is-quiet is-danger');
            row.appendChild(acts);
            list.appendChild(row);
            if (s.status === 'review' && !openReview && !review.dataset.closed) showPages(s.id);
        });
        if (d.pending > 0) kick();
    }

    function act(data, b) {
        if (b) b.disabled = true;
        msg.textContent = '';
        return call(data).then(function (d) { render(d); kick(); }).catch(function (e) { msg.textContent = e.message; if (b) b.disabled = false; });
    }

    function kick() {
        if (timer) return;
        timer = setTimeout(function step() {
            call({ op: 'run' }).then(function (d) {
                render(d);
                timer = d.pending > 0 ? setTimeout(step, 1500) : null;
                if (!timer) document.dispatchEvent(new CustomEvent('nafcorp-kb-changed'));
            }).catch(function (e) { msg.textContent = e.message; timer = null; });
        }, 400);
    }

    function showPages(id) {
        openReview = id;
        call({ op: 'pages', source: id }).then(function (d) {
            review.textContent = '';
            review.hidden = false;
            review.appendChild(el('h4', '', fmt(t.reviewT, d.source.url)));
            review.appendChild(el('p', 'nafcorp-ui-help', t.reviewH));
            var tools = el('p', 'nafcorp-kbw-tools');
            var all = el('button', 'nafcorp-ui-btn is-quiet', t.all);
            var none = el('button', 'nafcorp-ui-btn is-quiet', t.none);
            all.type = none.type = 'button';
            tools.appendChild(all); tools.appendChild(none);
            review.appendChild(tools);
            var ul = el('ul', 'nafcorp-kbw-pages');
            var boxes = [];
            d.pages.forEach(function (p) {
                var li = el('li');
                var usable = ['found', 'queued', 'synced', 'excluded'].indexOf(p.status) >= 0;
                var label = el('label');
                var cb = el('input');
                cb.type = 'checkbox';
                cb.value = p.id;
                cb.disabled = !usable;
                cb.checked = usable && (p.status === 'found' ? true : p.status !== 'excluded');
                if (usable) boxes.push(cb);
                label.appendChild(cb);
                var txt = el('span');
                txt.appendChild(el('strong', '', p.title || p.url));
                var sub = p.url;
                if (usable && Number(p.chars)) sub += ' · ' + fmt(cfg.i18n.chars, Number(p.chars).toLocaleString());
                if (!usable) sub += ' · ' + t.skipped + (p.error && t.why[p.error] ? ': ' + t.why[p.error] : '');
                txt.appendChild(el('small', 'nafcorp-kbs-sub', sub));
                label.appendChild(txt);
                li.appendChild(label);
                if (p.edited) li.appendChild(el('span', 'nafcorp-ui-pill is-high', cfg.i18n.edited));
                if (usable && window.nafcorpKbText && (p.status === 'synced' || p.status === 'queued' || p.status === 'excluded' || p.status === 'failed')) {
                    var rb = el('button', 'nafcorp-ui-btn is-quiet', cfg.i18n.read);
                    rb.type = 'button';
                    rb.addEventListener('click', function () {
                        window.nafcorpKbText.open(p.id, function () { kick(); });
                    });
                    li.appendChild(rb);
                }
                if (!usable) li.className = 'is-off';
                ul.appendChild(li);
            });
            review.appendChild(ul);
            all.addEventListener('click', function () { boxes.forEach(function (x) { x.checked = true; }); });
            none.addEventListener('click', function () { boxes.forEach(function (x) { x.checked = false; }); });
            var bar = el('p', 'nafcorp-kbw-tools');
            var save = el('button', 'nafcorp-ui-btn nafcorp-ui-btn-primary', t.save);
            var close = el('button', 'nafcorp-ui-btn is-quiet', t.cancel);
            save.type = close.type = 'button';
            save.addEventListener('click', function () {
                var chosen = boxes.filter(function (x) { return x.checked; }).map(function (x) { return x.value; });
                act({ op: 'select', source: id, pages: chosen.length ? chosen : ['0'] }, save).then(function () {
                    review.hidden = true; openReview = 0; review.dataset.closed = '1'; msg.textContent = t.saved;
                });
            });
            close.addEventListener('click', function () { review.hidden = true; openReview = 0; review.dataset.closed = '1'; });
            bar.appendChild(save); bar.appendChild(close);
            review.appendChild(bar);
            review.scrollIntoView({ block: 'nearest' });
        }).catch(function (e) { msg.textContent = e.message; openReview = 0; });
    }

    box.querySelector('[data-kbw-add]').addEventListener('click', function (ev) {
        var b = ev.currentTarget;
        var url = box.querySelector('[data-kbw-url]');
        delete review.dataset.closed;
        act({ op: 'add', url: url.value, max: box.querySelector('[data-kbw-max]').value, refresh: box.querySelector('[data-kbw-refresh]').value }, b)
            .then(function () { if (!msg.textContent) { msg.textContent = t.added; url.value = ''; } b.disabled = false; });
    });
    box.querySelector('[data-kbw-url]').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); box.querySelector('[data-kbw-add]').click(); }
    });

    call({ op: 'list' }).then(render).catch(function (e) { msg.textContent = e.message; });
})();
