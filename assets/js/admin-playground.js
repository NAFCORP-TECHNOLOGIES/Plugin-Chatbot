/* Plug ChatBot Playground: test chat, preview width and test questions. */
(function () {
    'use strict';

    var cfg = window.nafcorpPlayground;
    var root = document.querySelector('.nafcorp-pg');
    if (!cfg || !root) {
        return;
    }
    var t = cfg.i18n || {};
    var msgs = root.querySelector('[data-pg-msgs]');
    var form = root.querySelector('[data-pg-form]');
    var input = form.querySelector('input');
    var startersBox = root.querySelector('[data-pg-starters]');
    var frame = root.querySelector('[data-pg-frame]');
    var questions = Array.isArray(cfg.questions) ? cfg.questions : [];
    var session = newSession();
    var busy = false;
    var ended = false;
    var transcript = [];

    function newSession() {
        var a = new Uint8Array(12);
        (window.crypto || window.msCrypto).getRandomValues(a);
        return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    function fmt(str) {
        var args = Array.prototype.slice.call(arguments, 1);
        var i = 0;
        return String(str).replace(/%(\d)\$[sd]|%[sd]/g, function (m, n) {
            return String(n ? args[Number(n) - 1] : args[i++]);
        });
    }

    function el(tag, cls, text) {
        var node = document.createElement(tag);
        if (cls) {
            node.className = cls;
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    function post(data) {
        var body = new URLSearchParams();
        body.append('pg_nonce', cfg.nonce);
        body.append('nonce', cfg.chatNonce || '');
        body.append('template', cfg.template);
        Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
        return fetch(cfg.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString()
        }).then(function (res) {
            return res.json().catch(function () { return { success: false, data: {} }; }).then(function (json) {
                if (!json || !json.success) {
                    var err = new Error((json && json.data && json.data.error) || t.error);
                    err.status = res.status;
                    throw err;
                }
                return json.data || {};
            });
        });
    }

    /* ------------------------------------------------------------ chat */

    function scrollDown() {
        msgs.scrollTop = msgs.scrollHeight;
    }

    function addMessage(kind, text) {
        var li = el('li', 'nafcorp-pg-msg is-' + kind);
        li.appendChild(el('p', '', text));
        if (kind === 'user' || kind === 'bot') {
            transcript.push({ who: kind === 'user' ? (t.you || 'You') : (cfg.botName || 'Bot'), text: String(text), at: new Date() });
        }
        msgs.appendChild(li);
        scrollDown();
        return li;
    }

    function addExtras(li, data) {
        var sources = Array.isArray(data.sources) ? data.sources : [];
        if (sources.length) {
            var row = el('div', 'nafcorp-pg-sources');
            row.appendChild(el('span', 'nafcorp-pg-sources-label', sources.length > 1 ? t.sources : t.source));
            sources.forEach(function (s) {
                var chip;
                if (s.url) {
                    chip = el('a', 'nafcorp-pg-chip', s.title);
                    chip.href = s.url;
                    chip.target = '_blank';
                    chip.rel = 'noopener noreferrer nofollow';
                } else {
                    // Uploaded files: visitors never see their names.
                    chip = el('span', 'nafcorp-pg-chip' + (s.private ? ' is-private' : ''), s.title + (s.private ? ' · ' + t.onlyYou : ''));
                    if (s.private) chip.title = t.onlyYouHelp;
                }
                row.appendChild(chip);
            });
            li.appendChild(row);
        }
        var products = Array.isArray(data.products) ? data.products : [];
        if (products.length) {
            var names = products.map(function (p) { return p && p.name ? p.name : ''; }).filter(Boolean).join(', ');
            li.appendChild(el('p', 'nafcorp-pg-hint', t.products + ' ' + names));
        }
        // Appointments: what the visitor would see (nothing is booked here).
        if (data.appt_slots && Array.isArray(data.appt_slots.days) && data.appt_slots.days.length) {
            var days = data.appt_slots.days.map(function (d) { return d.label + ' (' + (d.times || []).length + ')'; }).join(', ');
            li.appendChild(el('p', 'nafcorp-pg-hint', t.apptSlots + ' ' + days));
        }
        if (data.appt_confirm && data.appt_confirm.title) {
            li.appendChild(el('p', 'nafcorp-pg-hint', t.apptConfirm + ' ' + data.appt_confirm.title));
        }
        if (Array.isArray(data.appt_list) && data.appt_list.length) {
            li.appendChild(el('p', 'nafcorp-pg-hint', t.apptList + ' ' + data.appt_list.map(function (a) { return a.ref; }).join(', ')));
        }
        [['no_answer', t.noAnswer], ['offer_ticket', t.offerTicket], ['offer_call', t.offerCall], ['offer_person', t.offerPerson]].forEach(function (pair) {
            if (data[pair[0]]) {
                li.appendChild(el('p', 'nafcorp-pg-hint', pair[1]));
            }
        });
        // Suggested next questions (only under the latest answer).
        Array.prototype.forEach.call(msgs.querySelectorAll('.nafcorp-pg-suggest'), function (n) { n.remove(); });
        var next = Array.isArray(data.suggestions) ? data.suggestions.slice(0, 3) : [];
        if (next.length) {
            var box = el('div', 'nafcorp-pg-suggest');
            next.forEach(function (q) {
                var b = el('button', 'nafcorp-pg-starter', String(q).slice(0, 80));
                b.type = 'button';
                b.addEventListener('click', function () { send(String(q).slice(0, 80)); });
                box.appendChild(b);
            });
            li.appendChild(box);
        }
    }

    var lastQuestion = '';

    // Form mode: the widget shows a details form before the chat starts.
    function captureForm() {
        if (msgs.querySelector('.nafcorp-pg-capture')) {
            return;
        }
        var li = el('li', 'nafcorp-pg-msg is-bot nafcorp-pg-capture');
        var f = el('form');
        [['name', t.formName, 'text', true], ['email', t.formEmail, 'email', true], ['phone', t.formPhone, 'tel', false]].forEach(function (row) {
            var label = el('label', '', row[1]);
            var inputEl = el('input');
            inputEl.type = row[2];
            inputEl.name = row[0];
            inputEl.required = row[3];
            inputEl.maxLength = 191;
            label.appendChild(inputEl);
            f.appendChild(label);
        });
        var err = el('p', 'nafcorp-pg-error');
        err.setAttribute('role', 'alert');
        err.hidden = true;
        var go = el('button', 'nafcorp-ui-btn nafcorp-ui-btn-primary', t.formSend);
        go.type = 'submit';
        f.appendChild(err);
        f.appendChild(go);
        function field(n) { return f.elements.namedItem(n); }
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            go.disabled = true;
            post({ action: 'nafcorp_playground_capture', session: session, name: field('name').value, email: field('email').value, phone: field('phone').value })
                .then(function () {
                    li.remove();
                    if (lastQuestion) {
                        send(lastQuestion, true);
                    }
                })
                .catch(function (error) {
                    err.textContent = error.message || t.error;
                    err.hidden = false;
                    go.disabled = false;
                });
        });
        li.appendChild(f);
        msgs.appendChild(li);
        scrollDown();
        field('name').focus();
    }

    function send(text, again) {
        text = String(text || '').trim();
        if (!text || busy || ended) {
            return;
        }
        busy = true;
        lastQuestion = text;
        startersBox.hidden = true;
        if (!again) {
            addMessage('user', text);
        }
        var wait = addMessage('bot is-wait', t.thinking);
        form.querySelector('button').disabled = true;
        post({ action: 'nafcorp_playground_chat', session: session, message: text })
            .then(function (data) {
                wait.remove();
                var li = addMessage('bot', data.reply || '…');
                addVoice(li, data.audio_url);
                addExtras(li, data);
                if (data.require_capture && data.capture_step === 'form') {
                    captureForm();
                }
            })
            .catch(function (err) {
                wait.remove();
                addMessage('error', err.message || t.error);
            })
            .then(function () {
                busy = false;
                form.querySelector('button').disabled = false;
                input.focus();
            });
    }

    function reset() {
        session = newSession();
        ended = false;
        transcript = [];
        input.disabled = false;
        form.querySelector('button').disabled = false;
        msgs.textContent = '';
        if (cfg.opening) {
            addMessage('bot', cfg.opening);
        }
        startersBox.hidden = !startersBox.children.length;
        input.value = '';
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var text = input.value;
        input.value = '';
        send(text);
    });
    startersBox.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pg-starter]');
        if (b) {
            send(b.textContent);
        }
    });
    root.querySelectorAll('[data-pg-fill]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            input.value = btn.getAttribute('data-pg-fill');
            input.focus();
        });
    });
    root.querySelector('[data-pg-reset]').addEventListener('click', function () {
        if (!busy) {
            reset();
            input.focus();
        }
    });

    /* ------------------------------------------------------------ voice, export, end chat, theme */

    // Voice reply: the same audio file the widget plays (made only when voice replies are on).
    function addVoice(li, url) {
        url = String(url || '');
        if (!/^(https?:\/\/|data:audio\/[a-z0-9.+-]+;base64,)/i.test(url)) {
            return;
        }
        var audio = el('audio', 'nafcorp-pg-audio');
        audio.controls = true;
        audio.preload = 'none';
        audio.src = url;
        audio.setAttribute('aria-label', t.voiceLabel);
        li.appendChild(audio);
    }

    function pad(n) {
        return ('0' + n).slice(-2);
    }

    function exportChat() {
        if (!transcript.length) {
            addMessage('note', t.nothing);
            return;
        }
        var now = new Date();
        var day = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
        var lines = [t.transcript + ' · ' + (cfg.botName || '') + ' · ' + day, ''];
        transcript.forEach(function (m) {
            lines.push('[' + pad(m.at.getHours()) + ':' + pad(m.at.getMinutes()) + '] ' + m.who + ': ' + m.text);
        });
        var blob = new Blob([lines.join('\r\n') + '\r\n'], { type: 'text/plain;charset=utf-8' });
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = (String(cfg.botName || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'chatbot') + '-test-chat-' + day + '.txt';
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
        addMessage('note', t.exported);
    }

    function newChatButton(li) {
        var again = el('button', 'nafcorp-ui-btn', t.newChat);
        again.type = 'button';
        again.addEventListener('click', function () {
            reset();
            input.focus();
        });
        li.appendChild(again);
    }

    // End chat: shows the rating question visitors get. Nothing is saved here.
    function endChat() {
        if (busy || ended) {
            return;
        }
        ended = true;
        input.disabled = true;
        form.querySelector('button').disabled = true;
        startersBox.hidden = true;
        var rating = cfg.rating || {};
        var li = el('li', 'nafcorp-pg-msg is-bot nafcorp-pg-rate');
        if (!rating.on) {
            li.appendChild(el('p', 'nafcorp-pg-hint', t.rateOff));
            newChatButton(li);
            msgs.appendChild(li);
            scrollDown();
            return;
        }
        li.appendChild(el('p', '', rating.question));
        var row = el('div', 'nafcorp-pg-rate-row');
        row.setAttribute('role', 'group');
        row.setAttribute('aria-label', rating.question);
        [['bad', t.rateBad], ['okay', t.rateOkay], ['good', t.rateGood]].forEach(function (pair) {
            var b = el('button', 'nafcorp-pg-rate-btn is-' + pair[0], pair[1]);
            b.type = 'button';
            b.addEventListener('click', function () {
                row.querySelectorAll('button').forEach(function (x) {
                    x.disabled = true;
                    x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
                });
                li.appendChild(el('p', 'nafcorp-pg-hint', t.rateTest));
                newChatButton(li);
                scrollDown();
            });
            row.appendChild(b);
        });
        li.appendChild(row);
        msgs.appendChild(li);
        scrollDown();
    }

    var themeBtn = root.querySelector('[data-pg-theme]');
    function setTheme(dark) {
        frame.classList.toggle('is-dark', dark);
        themeBtn.textContent = dark ? t.light : t.dark;
        themeBtn.setAttribute('aria-pressed', dark ? 'true' : 'false');
        try { window.localStorage.setItem('nafcorp_pg_theme', dark ? 'dark' : 'light'); } catch (e) { /* private mode */ }
    }
    themeBtn.addEventListener('click', function () { setTheme(!frame.classList.contains('is-dark')); });
    try { setTheme(window.localStorage.getItem('nafcorp_pg_theme') === 'dark'); } catch (e) { setTheme(false); }
    root.querySelector('[data-pg-export]').addEventListener('click', exportChat);
    root.querySelector('[data-pg-end]').addEventListener('click', endChat);

    root.querySelectorAll('[data-pg-device]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            frame.setAttribute('data-device', btn.getAttribute('data-pg-device'));
            root.querySelectorAll('[data-pg-device]').forEach(function (other) {
                var on = other === btn;
                other.classList.toggle('is-current', on);
                other.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        });
    });

    var pick = root.querySelector('[data-pg-autosubmit]');
    if (pick) {
        pick.addEventListener('change', function () { pick.form.submit(); });
    }

    /* ------------------------------------------------------------ tabs */

    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-pg-tab]'));
    function selectTab(tab, focus) {
        tabs.forEach(function (other) {
            var on = other === tab;
            other.classList.toggle('is-current', on);
            other.setAttribute('aria-selected', on ? 'true' : 'false');
            other.tabIndex = on ? 0 : -1;
            document.getElementById(other.getAttribute('aria-controls')).hidden = !on;
        });
        if (focus) {
            tab.focus();
        }
    }
    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { selectTab(tab); });
        tab.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                e.preventDefault();
                selectTab(tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length], true);
            }
        });
    });

    /* ------------------------------------------------------------ quick edit */

    var edit = root.querySelector('[data-pg-edit]');
    if (edit) {
        var editErr = edit.querySelector('.nafcorp-pg-error');
        var editBtn = edit.querySelector('button[type="submit"]');
        var editLabel = editBtn.textContent;
        if (/[?#&]pg_saved=1/.test(window.location.href)) {
            selectTab(tabs.filter(function (x) { return x.getAttribute('data-pg-tab') === 'edit'; })[0]);
            var ok = el('p', 'nafcorp-pg-saved', t.saved);
            ok.setAttribute('role', 'status');
            edit.insertBefore(ok, edit.firstChild);
        }
        edit.addEventListener('submit', function (e) {
            e.preventDefault();
            editErr.hidden = true;
            editBtn.disabled = true;
            editBtn.textContent = t.saving;
            var f = edit.elements;
            post({
                action: 'nafcorp_playground_save',
                bot_name: f.namedItem('bot_name').value,
                opening_message: f.namedItem('opening_message').value,
                starters: f.namedItem('starters').value,
                system_prompt: f.namedItem('system_prompt').value,
                primary_color: f.namedItem('primary_color').value,
                enable_tts: f.namedItem('enable_tts').checked ? '1' : '',
                voice: f.namedItem('voice').value
            }).then(function () {
                // Reload so the header, starters and checklist use the saved settings.
                window.location.href = cfg.pageUrl + '&pg_saved=1';
            }).catch(function (err) {
                editErr.textContent = err.message || t.error;
                editErr.hidden = false;
                editBtn.disabled = false;
                editBtn.textContent = editLabel;
            });
        });
    }

    /* ------------------------------------------------------------ test questions */

    var list = root.querySelector('[data-pg-tests]');
    var summary = root.querySelector('[data-pg-summary]');
    var runBtn = root.querySelector('[data-pg-run]');
    var addForm = root.querySelector('[data-pg-add]');
    var addError = addForm.querySelector('.nafcorp-pg-error');
    var mustWrap = addForm.querySelector('[data-pg-must-wrap]');
    var running = false;

    function renderTests(statusFor) {
        list.textContent = '';
        if (!questions.length) {
            list.appendChild(el('li', 'nafcorp-pg-empty', t.none));
        }
        var passed = 0;
        var ran = 0;
        questions.forEach(function (q) {
            var li = el('li', 'nafcorp-pg-test');
            var state = statusFor && statusFor[q.id] ? 'running' : (q.last_passed === null || q.last_passed === undefined ? 'none' : (q.last_passed ? 'pass' : 'fail'));
            if (state === 'pass') { passed++; }
            if (state === 'pass' || state === 'fail') { ran++; }
            li.classList.add('is-' + state);
            var top = el('div', 'nafcorp-pg-test-top');
            top.appendChild(el('strong', '', q.question));
            top.appendChild(el('span', 'nafcorp-pg-badge', state === 'running' ? t.running : state === 'pass' ? t.passed : state === 'fail' ? t.failed : t.notRun));
            li.appendChild(top);
            li.appendChild(el('span', 'nafcorp-pg-expect', q.expect === 'fallback' ? t.expectNo : (q.must_mention ? fmt(t.expectMust, q.must_mention) : t.expectAnswer)));
            if (q.last_answer) {
                var det = el('details', 'nafcorp-pg-last');
                det.appendChild(el('summary', '', t.lastAnswer));
                det.appendChild(el('p', '', q.last_answer));
                li.appendChild(det);
            }
            var rm = el('button', 'nafcorp-pg-remove', t.remove);
            rm.type = 'button';
            rm.setAttribute('aria-label', fmt(t.removeLabel, q.question));
            rm.disabled = running;
            rm.addEventListener('click', function () {
                post({ action: 'nafcorp_playground_tests', op: 'remove', id: q.id }).then(function (data) {
                    questions = data.questions || [];
                    renderTests();
                }).catch(function (err) { showAddError(err.message); });
            });
            li.appendChild(rm);
            list.appendChild(li);
        });
        summary.textContent = ran ? fmt(t.summary, passed, questions.length) : fmt(t.count, questions.length, cfg.max);
        runBtn.disabled = running || !questions.length;
        addForm.querySelector('button[type=submit]').disabled = running || questions.length >= cfg.max;
    }

    function showAddError(msg) {
        addError.textContent = msg || '';
        addError.hidden = !msg;
    }

    addForm.expect.addEventListener('change', function () {
        mustWrap.hidden = addForm.expect.value === 'fallback';
    });
    addForm.addEventListener('submit', function (e) {
        e.preventDefault();
        showAddError('');
        post({
            action: 'nafcorp_playground_tests',
            op: 'add',
            question: addForm.question.value,
            expect: addForm.expect.value,
            must_mention: addForm.expect.value === 'fallback' ? '' : addForm.must_mention.value
        }).then(function (data) {
            questions = data.questions || [];
            addForm.question.value = '';
            addForm.must_mention.value = '';
            renderTests();
            addForm.question.focus();
        }).catch(function (err) { showAddError(err.message); });
    });

    function runOne(q) {
        return post({ action: 'nafcorp_playground_chat', session: newSession(), message: q.question, test: '1' })
            .then(function (reply) {
                if (reply.flow === 'not_ready') {
                    var e = new Error(t.notReady);
                    e.stop = true;
                    throw e;
                }
                return post({
                    action: 'nafcorp_playground_tests',
                    op: 'result',
                    id: q.id,
                    answer: reply.reply || '',
                    no_answer: reply.no_answer ? '1' : '0'
                });
            });
    }

    runBtn.addEventListener('click', function () {
        if (running || !questions.length) {
            return;
        }
        running = true;
        showAddError('');
        runBtn.querySelector('span').textContent = t.running;
        var ids = questions.map(function (q) { return q.id; });
        var i = 0;
        function next() {
            if (i >= ids.length) {
                return Promise.resolve();
            }
            var q = questions.filter(function (x) { return x.id === ids[i]; })[0];
            i++;
            if (!q) {
                return next();
            }
            var status = {};
            status[q.id] = true;
            renderTests(status);
            return runOne(q).then(function (data) {
                questions = data.questions || questions;
                return next();
            });
        }
        next().catch(function (err) {
            showAddError(err.message || t.error);
        }).then(function () {
            running = false;
            runBtn.querySelector('span').textContent = t.runAll;
            renderTests();
        });
    });

    reset();
    renderTests();
})();
