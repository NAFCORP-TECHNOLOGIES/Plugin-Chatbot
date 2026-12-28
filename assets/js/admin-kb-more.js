/* Plug ChatBot: "All knowledge" overview and "Read or edit" for learned pages (AI Builder, step Knowledge). */
(function () {
    'use strict';
    var cfg = window.nafcorpKbs || {};
    var t = (cfg.i18n && cfg.i18n.k) || {};
    if (!cfg.ajaxUrl) return;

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
        body.append('action', 'nafcorp_kb_more');
        body.append('nonce', cfg.nonce);
        Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.success) throw new Error((j && j.data && j.data.error) || (cfg.i18n && cfg.i18n.error));
                return j.data;
            });
    }

    function num(n) { return Number(n || 0).toLocaleString(); }

    /* ---------------------------------------------------------- overview */

    var box = document.querySelector('[data-kbo]');
    var files = null;
    var last = null;

    function rowText(key, parts) {
        var row = box && box.querySelector('[data-kbo-row="' + key + '"] [data-kbo-count]');
        if (row) row.textContent = parts.filter(Boolean).join(' · ');
    }

    function counts(c) {
        return [fmt(t.rowCount, num(c.learned), num(c.waiting)), c.failed ? fmt(t.nFailed, num(c.failed)) : '', c.edited ? fmt(t.nEdited, num(c.edited)) : ''];
    }

    function render(d) {
        if (!box) return;
        last = d;
        rowText('site', counts(d.site));
        rowText('web', [fmt(t.sites, num(d.web.sites))].concat(counts(d.web)));
        rowText('answers', counts(d.answers).concat(d.templates.learned + d.templates.waiting + d.templates.failed ? [fmt(t.tplAns, num(d.templates.learned + d.templates.waiting + d.templates.failed))] : []));
        if (files) rowText('files', [files.used ? fmt(t.files, num(files.used)) : t.filesNone, files.failed.length ? fmt(t.nFailed, num(files.failed.length)) : '']);

        var total = d.total + (files ? files.failed.length : 0);
        var attn = box.querySelector('[data-kbo-attn]');
        var list = box.querySelector('[data-kbo-list]');
        attn.hidden = false;
        attn.className = 'nafcorp-kbo-attn ' + (total ? 'is-bad' : 'is-good');
        attn.textContent = total ? fmt(t.attn, num(total)) : t.allGood;
        list.textContent = '';
        list.hidden = !total;
        if (!total) return;
        var ul = el('ul');
        (files ? files.failed : []).forEach(function (name) {
            var li = el('li');
            var info = el('div');
            info.appendChild(el('strong', '', name));
            info.appendChild(el('small', 'nafcorp-kbs-sub', t.filesWhere + ' · ' + t.fileErr));
            li.appendChild(info);
            var a = el('a', 'nafcorp-ui-btn is-quiet', t.open);
            a.href = '#nafcorp-kb-files-card';
            li.appendChild(a);
            ul.appendChild(li);
        });
        d.attention.forEach(function (x) {
            var li = el('li');
            var info = el('div');
            info.appendChild(el('strong', '', x.title));
            info.appendChild(el('small', 'nafcorp-kbs-sub', x.where));
            info.appendChild(el('small', 'nafcorp-kbs-sub is-error', x.error));
            li.appendChild(info);
            var b = el('button', 'nafcorp-ui-btn is-quiet', t.retry);
            b.type = 'button';
            b.addEventListener('click', function () {
                b.disabled = true;
                call({ op: 'retry', type: x.type, item: x.id }).then(function (d2) {
                    render(d2);
                    document.dispatchEvent(new CustomEvent('nafcorp-kb-changed'));
                }).catch(function (e) { b.disabled = false; b.title = e.message; });
            });
            li.appendChild(b);
            ul.appendChild(li);
        });
        list.appendChild(ul);
    }

    function load() {
        if (!box) return;
        call({ op: 'overview' }).then(render).catch(function (e) { rowText('site', [e.message]); });
    }

    document.addEventListener('nafcorp-kb-files', function (e) {
        files = e.detail || { used: 0, failed: [] };
        if (last) render(last);
        else rowText('files', [files.used ? fmt(t.files, num(files.used)) : t.filesNone]);
    });
    var again = null;
    document.addEventListener('nafcorp-kb-changed', function () {
        clearTimeout(again);
        again = setTimeout(load, 500);
    });
    load();

    /* ---------------------------------------------------------- read or edit */

    var dlg = null;

    function build() {
        dlg = el('dialog', 'nafcorp-kbt');
        dlg.setAttribute('aria-labelledby', 'nafcorp-kbt-title');
        var head = el('div', 'nafcorp-kbt-head');
        var h = el('h3', '', t.title);
        h.id = 'nafcorp-kbt-title';
        head.appendChild(h);
        var x = el('button', 'nafcorp-ui-btn is-quiet', t.close);
        x.type = 'button';
        x.addEventListener('click', function () { dlg.close(); });
        head.appendChild(x);
        dlg.appendChild(head);
        dlg.appendChild(el('p', 'nafcorp-kbt-page'));
        dlg.appendChild(el('p', 'nafcorp-ui-help', t.help));
        var label = el('label', 'screen-reader-text', t.title);
        label.htmlFor = 'nafcorp-kbt-text';
        dlg.appendChild(label);
        var area = el('textarea');
        area.id = 'nafcorp-kbt-text';
        area.rows = 16;
        dlg.appendChild(area);
        var foot = el('div', 'nafcorp-kbt-foot');
        foot.appendChild(el('small', 'nafcorp-kbs-sub nafcorp-kbt-count'));
        foot.appendChild(el('span', 'nafcorp-kbs-msg nafcorp-kbt-msg'));
        var reset = el('button', 'nafcorp-ui-btn is-quiet nafcorp-kbt-reset', t.reset);
        reset.type = 'button';
        var save = el('button', 'nafcorp-ui-btn nafcorp-ui-btn-primary nafcorp-kbt-save', t.save);
        save.type = 'button';
        foot.appendChild(reset);
        foot.appendChild(save);
        dlg.appendChild(foot);
        dlg.querySelector('.nafcorp-kbt-msg').setAttribute('role', 'status');
        (document.querySelector('.nafcorp-ui-wrap') || document.body).appendChild(dlg);
        area.addEventListener('input', function () { count(); });
    }

    var current = null;
    var after = null;

    function count() {
        var area = dlg.querySelector('textarea');
        dlg.querySelector('.nafcorp-kbt-count').textContent = fmt(t.count, num(area.value.length), num(current ? current.max : 0));
    }

    function show(v) {
        current = v;
        var page = dlg.querySelector('.nafcorp-kbt-page');
        page.textContent = '';
        page.appendChild(el('strong', '', v.title));
        if (v.url) {
            var a = el('a', '', t.open);
            a.href = v.url; a.target = '_blank'; a.rel = 'noopener';
            page.appendChild(document.createTextNode(' · '));
            page.appendChild(a);
        }
        if (v.edited) {
            page.appendChild(document.createTextNode(' · '));
            page.appendChild(el('span', 'nafcorp-ui-pill is-high', v.editedAt ? fmt(t.editedOn, v.editedAt) : (cfg.i18n.edited || '')));
        }
        var area = dlg.querySelector('textarea');
        area.value = v.text;
        area.maxLength = v.max;
        dlg.querySelector('.nafcorp-kbt-reset').hidden = !v.edited;
        count();
    }

    function act(op, extra) {
        var msg = dlg.querySelector('.nafcorp-kbt-msg');
        var btns = dlg.querySelectorAll('.nafcorp-kbt-foot button');
        Array.prototype.forEach.call(btns, function (b) { b.disabled = true; });
        msg.textContent = '';
        var data = { op: op, item: current.id };
        Object.keys(extra || {}).forEach(function (k) { data[k] = extra[k]; });
        return call(data).then(function (v) {
            show(v);
            msg.textContent = 'save' === op ? (v.edited ? t.saved : t.resetDone) : t.resetDone;
            if (after) after();
            document.dispatchEvent(new CustomEvent('nafcorp-kb-changed'));
        }).catch(function (e) { msg.textContent = e.message; })
            .then(function () { Array.prototype.forEach.call(btns, function (b) { b.disabled = false; }); });
    }

    window.nafcorpKbText = {
        open: function (id, onChange) {
            if (!dlg) {
                build();
                dlg.querySelector('.nafcorp-kbt-save').addEventListener('click', function () { act('save', { text: dlg.querySelector('textarea').value }); });
                dlg.querySelector('.nafcorp-kbt-reset').addEventListener('click', function () { if (window.confirm(t.resetQ)) act('reset'); });
            }
            after = onChange || null;
            dlg.querySelector('.nafcorp-kbt-msg').textContent = t.loading;
            dlg.querySelector('textarea').value = '';
            if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
            call({ op: 'get', item: id }).then(function (v) {
                show(v);
                dlg.querySelector('.nafcorp-kbt-msg').textContent = v.edited ? t.keep : '';
                dlg.querySelector('textarea').focus();
            }).catch(function (e) { dlg.querySelector('.nafcorp-kbt-msg').textContent = e.message; });
        }
    };
})();
