/**
 * Plug ChatBot - front-end chat widget.
 */

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = (text === null || text === undefined) ? '' : String(text);
    return div.innerHTML;
}

function escAttr(text) {
    return escapeHtml(text).replace(/"/g, '&quot;');
}

function safeUrl(url, fallback) {
    try {
        const u = new URL(String(url || ''), window.location.origin);
        if (u.protocol === 'http:' || u.protocol === 'https:') {
            return u.href;
        }
    } catch (e) {}
    return fallback || '#';
}

function formatAssistantMessage(raw) {
    const text = (raw === null || raw === undefined) ? '' : String(raw);

    // ---- A) Normalize LLM output BEFORE escaping ----

    // 1) Convert any HTML anchors to Markdown style:
    // <a href="URL" ...>TEXT</a>  => [TEXT](URL)
    let normalized = text.replace(
        /<a\b[^>]*href\s*=\s*["']([^"']+)["'][^>]*>(.*?)<\/a>/gi,
        function(_, url, label) {
            // strip tags inside label if any
            const cleanLabel = String(label).replace(/<[^>]+>/g, '').trim() || 'link';
            return `[${cleanLabel}](${url})`;
        }
    );

    // 2) Fix broken markdown links: [here]\n(http://url) => [here](http://url)
    normalized = normalized.replace(/\]\s*\n\s*\((https?:\/\/[^\s)]+)\)/g, ']($1)');

    // 3) If model outputs "1. ... 2. ... 3. ..." in ONE line, insert newlines
    normalized = normalized.replace(/([^\n])\s(\d+)\.\s/g, '$1\n$2. ');

    // 4) Collapse too many blank lines (avoid huge gaps)
    normalized = normalized.replace(/\n{3,}/g, '\n\n');

    // ---- B) Escape for safety (XSS safe) ----
    let s = escapeHtml(normalized);

    // ---- C) Markdown bold **text** ----
    s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');

    // ---- D) Links: Markdown links and raw URLs in ONE pass ----
    // A single pass means a link we create is never scanned again, so URL
    // text can never end up inside an attribute (the old two-pass version
    // could be tricked with a newline in the label).
    // `s` is already escaped, so URLs contain entities such as &amp;.
    // Each href is decoded, checked with safeUrl() and escaped again.
    function decodeEntities(str) {
        const ta = document.createElement('textarea');
        ta.innerHTML = str;
        return ta.value;
    }

    function linkHtml(rawUrl, labelHtml) {
        const href = safeUrl(decodeEntities(rawUrl), '');
        if (!href) {
            return labelHtml;
        }
        // escapeHtml() does not escape quotes, so do it here for the attribute.
        const attr = escapeHtml(href).replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        return '<a href="' + attr + '" target="_blank" rel="noopener noreferrer">' + labelHtml + '</a>';
    }

    s = s.replace(
        /\[([^\]\n]{1,300})\]\((https?:\/\/[^\s)<]+)\)|(https?:\/\/[^\s<]+)/g,
        function(match, label, mdUrl, rawUrl) {
            if (mdUrl) {
                return linkHtml(mdUrl, label);
            }

            // Trim trailing punctuation and quotes (escaped as entities).
            let url = rawUrl;
            let tail = '';
            const trailing = url.match(/(?:[).,!?;:]|&quot;|&#0?39;)+$/);
            if (trailing) {
                tail = trailing[0];
                url = url.slice(0, -tail.length);
            }
            return url ? linkHtml(url, url) + tail : match;
        }
    );

    // ---- F) Build lists WITHOUT injecting <br> between tags ----
    const lines = s.split('\n');
    let htmlParts = [];
    let inUl = false, inOl = false;

    function closeLists() {
        if (inUl) { htmlParts.push('</ul>'); inUl = false; }
        if (inOl) { htmlParts.push('</ol>'); inOl = false; }
    }

    for (let line of lines) {
        const ol = line.match(/^\s*(\d+)\.\s+(.*)$/);
        if (ol) {
            if (!inOl) { closeLists(); htmlParts.push('<ol class="nafcorp-md-olist">'); inOl = true; }
            let item = ol[2];
            // bold name before dash/emdash
            item = item.replace(/^(.+?)(\s+—\s+|\s+-\s+)(.+)$/ , '<strong>$1</strong>$2$3');
            htmlParts.push(`<li>${item}</li>`);
            continue;
        }

        const ul = line.match(/^\s*[-*]\s+(.*)$/);
        if (ul) {
            if (!inUl) { closeLists(); htmlParts.push('<ul class="nafcorp-md-ulist">'); inUl = true; }
            let item = ul[1];
            item = item.replace(/^(.+?)(\s+—\s+|\s+-\s+)(.+)$/ , '<strong>$1</strong>$2$3');
            htmlParts.push(`<li>${item}</li>`);
            continue;
        }

        closeLists();

        // normal text lines
        if (line.trim() === '') {
            // one simple line break only
            htmlParts.push('<br>');
        } else {
            htmlParts.push(`<div>${line}</div>`);
        }
    }

    closeLists();

    // remove repeated <br><br><br> -> keep max two
    let out = htmlParts.join('');
    out = out.replace(/(<br>\s*){3,}/g, '<br><br>');

    return out;
}

jQuery(document).ready(function($) {

    function nafcorpLog() {
        if (window.console && typeof window.console.log === 'function') {
            window.console.log.apply(window.console, arguments);
        }
    }
    
    // ============================================
    // DYNAMIC CONFIGURATION
    // ============================================
    
    const config = window.nafcorpSettings || {};
    const legacyConfig = window.nafcorpAI || {};
    
    // Merge configs (new settings take priority)
    const ajaxUrl = config.ajax_url || legacyConfig.ajax_url;
    let chatNonce = config.nonce || legacyConfig.nonce || '';
    const legacyNonce = legacyConfig.nonce;
    const enableTts = config.enable_tts !== undefined ? config.enable_tts : (legacyConfig.enable_tts !== undefined ? legacyConfig.enable_tts : true);

    function isNonceFailure(xhr) {
        if (!xhr || Number(xhr.status) !== 403) {
            return false;
        }

        const responseText = String(xhr.responseText || '').trim();
        if (responseText === '-1') {
            return true;
        }

        const responseError = xhr.responseJSON && xhr.responseJSON.data
            ? String(xhr.responseJSON.data.error || '')
            : '';

        return /nonce|security check/i.test(responseError);
    }

    function refreshChatNonce() {
        const deferred = $.Deferred();

        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            dataType: 'json',
            cache: false,
            data: {
                action: 'nafcorp_get_chat_nonce',
                visitor_token: config.visitor_token || '',
                page_path: config.pagePath || ''
            }
        })
        .done(function(response) {
            const nonce = response && response.success && response.data
                ? String(response.data.nonce || '').trim()
                : '';

            if (!nonce) {
                deferred.reject();
                return;
            }

            chatNonce = nonce;
            deferred.resolve(nonce);
        })
        .fail(function(xhr, textStatus, errorThrown) {
            deferred.reject(xhr, textStatus, errorThrown);
        });

        return deferred.promise();
    }

    function postChatAjax(data, retryNonce) {
        const deferred = $.Deferred();
        const canRetry = retryNonce !== false;

        function sendRequest(allowRetry) {
            const payload = $.extend({}, data, {
                nonce: chatNonce
            });
            if (config.visitor_token) {
                payload.visitor_token = config.visitor_token;
                payload.page_path = config.pagePath || '';
            }

            $.ajax({
                url: ajaxUrl,
                method: 'POST',
                dataType: 'json',
                data: payload
            })
            .done(function(response, textStatus, xhr) {
                deferred.resolve(response, textStatus, xhr);
            })
            .fail(function(xhr, textStatus, errorThrown) {
                if (allowRetry && isNonceFailure(xhr)) {
                    refreshChatNonce()
                        .done(function() {
                            sendRequest(false);
                        })
                        .fail(function() {
                            deferred.reject(xhr, textStatus, errorThrown);
                        });
                    return;
                }

                deferred.reject(xhr, textStatus, errorThrown);
            });
        }

        sendRequest(canRetry);
        return deferred.promise();
    }

    // Chat replies can stream: the answer shows while the AI writes it.
    // Works like postChatAjax (same done/fail data). Without stream support,
    // or when the setting is off, it uses the normal request.
    function canStream() {
        return !!(config.streaming && window.fetch && window.TextDecoder && window.URLSearchParams &&
            window.ReadableStream && typeof window.Response === 'function' && 'body' in window.Response.prototype);
    }

    function postChatStream(data, onDelta, onReset) {
        if (!canStream()) {
            return postChatAjax(data);
        }
        const deferred = $.Deferred();

        function fakeXhr(status, text) {
            let json = null;
            try { json = JSON.parse(text); } catch (e) {}
            return { status: status, responseText: text, responseJSON: json };
        }

        // The last {"success":...} JSON in a stream that ended without "done"
        // (an error sent after the stream started).
        function trailingJson(text) {
            const at = text.lastIndexOf('{"success"');
            if (at < 0) return null;
            try { return JSON.parse(text.slice(at)); } catch (e) { return null; }
        }

        function readStream(res) {
            const reader = res.body.getReader();
            const decoder = new TextDecoder();
            let buf = '';
            let all = '';
            let finished = false;

            function handleBlock(block) {
                let name = 'message';
                let payload = '';
                block.split('\n').forEach(function(line) {
                    if (line.indexOf('event:') === 0) name = line.slice(6).trim();
                    else if (line.indexOf('data:') === 0) payload += line.slice(5).trim();
                });
                if (!payload) return;
                let parsed = null;
                try { parsed = JSON.parse(payload); } catch (e) { return; }
                if (name === 'delta' && parsed && typeof parsed.t === 'string') onDelta(parsed.t);
                else if (name === 'reset') onReset();
                else if (name === 'done' && parsed) { finished = true; deferred.resolve(parsed); }
            }

            function pump() {
                return reader.read().then(function(step) {
                    if (step.value) {
                        const chunk = decoder.decode(step.value, { stream: !step.done }).replace(/\r\n/g, '\n');
                        buf += chunk;
                        all += chunk;
                        let end;
                        while ((end = buf.indexOf('\n\n')) >= 0) {
                            handleBlock(buf.slice(0, end));
                            buf = buf.slice(end + 2);
                        }
                    }
                    if (!step.done) return pump();
                    if (buf.trim()) handleBlock(buf);
                    if (finished) return;
                    const tail = trailingJson(all);
                    if (tail) deferred.resolve(tail);
                    else deferred.reject(fakeXhr(0, ''));
                });
            }
            return pump();
        }

        function send(allowRetry) {
            const body = new URLSearchParams();
            const fields = $.extend({}, data, { nonce: chatNonce, stream: '1' });
            if (config.visitor_token) {
                fields.visitor_token = config.visitor_token;
                fields.page_path = config.pagePath || '';
            }
            Object.keys(fields).forEach(function(k) { body.append(k, fields[k]); });

            window.fetch(ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'text/event-stream, application/json' },
                body: body
            }).then(function(res) {
                const type = String(res.headers.get('Content-Type') || '');
                if (res.ok && type.indexOf('text/event-stream') >= 0 && res.body) {
                    return readStream(res);
                }
                return res.text().then(function(text) {
                    const xhr = fakeXhr(res.status, text);
                    if (res.ok && xhr.responseJSON) {
                        deferred.resolve(xhr.responseJSON);
                        return;
                    }
                    if (allowRetry && isNonceFailure(xhr)) {
                        refreshChatNonce()
                            .done(function() { send(false); })
                            .fail(function() { deferred.reject(xhr); });
                        return;
                    }
                    deferred.reject(xhr);
                });
            }).catch(function() {
                if (deferred.state() === 'pending') deferred.reject(fakeXhr(0, ''));
            });
        }

        send(true);
        return deferred.promise();
    }

    // Count one widget load per browser session for the dashboard funnel.
    // Only a counter is stored; no page address or visitor data is sent.
    (function countWidgetLoad() {
        let alreadyCounted = false;
        try {
            alreadyCounted = window.sessionStorage.getItem('nafcorp_widget_load') === '1';
            window.sessionStorage.setItem('nafcorp_widget_load', '1');
        } catch (e) {
            alreadyCounted = !!window.__nafcorpWidgetLoad;
        }
        window.__nafcorpWidgetLoad = true;
        if (!alreadyCounted) {
            postChatAjax({ action: 'nafcorp_log_frontend_event', event_name: 'widget_load' });
        }
    })();

    // Labels in the visitor's language (when it differs from the site's).
    let uiLabels = null;
    const t = (key, fallback) => {
        if (uiLabels && Object.prototype.hasOwnProperty.call(uiLabels, key)) {
            return String(uiLabels[key]);
        }
        if (config && config.strings && Object.prototype.hasOwnProperty.call(config.strings, key)) {
            return String(config.strings[key]);
        }
        return fallback;
    };

    // ============================================
    // VISITOR CAPTURE SETTINGS
    // ============================================

    const visitorCaptureEnabled = !!config.visitor_capture_enabled;
    const visitorCaptureMode = config.visitor_capture_mode || 'chat';
    const visitorCapturePrompt = config.visitor_capture_prompt || "Good day and welcome! 👋 It’s a pleasure to have you here. To help you better, could you please share your name and email address and phone number?";
    
    // Apply Dynamic CSS Variables (Brand Color, Position)
    if (config.primaryColor) {
        document.documentElement.style.setProperty('--nafcorp-accent-primary', config.primaryColor);
        document.documentElement.style.setProperty('--nafcorp-accent-glow', config.primaryColor + '99');

        // Text on the brand colour: black on light colours, white on dark ones.
        const hex = /^#([0-9a-f]{6})$/i.exec(config.primaryColor);
        if (hex) {
            const n = parseInt(hex[1], 16);
            const lum = (0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) / 255;
            document.documentElement.style.setProperty('--nafcorp-ink', lum > 0.6 ? '#000' : '#fff');
        }
    }
    
    // ============================================
    // CREATE UI ELEMENTS
    // ============================================
    
    // Update bot name in header
    const botName = config.botName || 'AI Assistant';
    
    // Bubble Button with animated icon
    const bubbleButton = $(`
        <div id="nafcorp-chat-bubble" role="button" aria-label="${escapeHtml(t('open_chat', 'Open chat'))}" aria-controls="nafcorp-chat-widget" aria-expanded="false" tabindex="0">
            <div class="nafcorp-bubble-icon">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M20 2H4C2.9 2 2 2.9 2 4V22L6 18H20C21.1 18 22 17.1 22 16V4C22 2.9 21.1 2 20 2Z" fill="currentColor"/>
                    <circle cx="8" cy="10" r="1.5" fill="#000"/>
                    <circle cx="12" cy="10" r="1.5" fill="#000"/>
                    <circle cx="16" cy="10" r="1.5" fill="#000"/>
                </svg>
            </div>
            <div class="nafcorp-bubble-notification" aria-hidden="true"></div>
        </div>
    `);
    
    // Main Chat Widget
    const chatWidget = $(`
        <div id="nafcorp-chat-widget" class="nafcorp-chat-closed" role="dialog" aria-label="${escapeHtml(t('chat_assistant', 'Chat assistant'))}">
            <div class="nafcorp-chat-header">
                <div class="nafcorp-header-content">
                    <div class="nafcorp-header-avatar" aria-hidden="true"></div>
                    <div class="nafcorp-header-info">
                        <h3>${escapeHtml(botName)}</h3>
                        <span class="nafcorp-status-text">${escapeHtml(t('status_online', 'Online'))}${enableTts ? ' · ' + escapeHtml(t('ai_voice_disclosure', 'AI-generated voice')) : ''}</span>
                    </div>
                </div>
                <button class="nafcorp-fullscreen-btn" aria-label="${escapeHtml(t('fullscreen', 'Fullscreen'))}" title="${escapeHtml(t('fullscreen', 'Fullscreen'))}">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M7 3H3V7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M17 3H21V7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M7 21H3V17" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M17 21H21V17" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
                <button class="nafcorp-close-btn" aria-label="${escapeHtml(t('close_chat', 'Close chat'))}">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </button>
            </div>

            <div id="nafcorp-chatbox" role="log" aria-live="polite" aria-relevant="additions"></div>

            <div class="nafcorp-input-area">
                <input type="text" id="nafcorp-chat-input" placeholder="${escapeHtml(t('type_your_message', 'Type your message...'))}" aria-label="${escapeHtml(t('chat_message_input', 'Chat message input'))}" autocomplete="off" />
                <button id="nafcorp-send-btn" aria-label="${escapeHtml(t('send_message', 'Send message'))}">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M22 2L11 13M22 2L15 22L11 13M22 2L2 9L11 13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>

            <div class="nafcorp-footer-controls">
                <button class="nafcorp-control-btn" id="nafcorp-theme-btn" aria-label="${escapeHtml(t('toggle_theme', 'Toggle theme'))}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 3V4M12 20V21M4 12H3M6.31 6.31L5.6 5.6M17.69 6.31L18.4 5.6M6.31 17.69L5.6 18.4M17.69 17.69L18.4 18.4M21 12H20M16 12C16 14.21 14.21 16 12 16C9.79 16 8 14.21 8 12C8 9.79 9.79 8 12 8C14.21 8 16 9.79 16 12Z" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                    ${escapeHtml(t('theme', 'Theme'))}
                </button>
                <button class="nafcorp-control-btn" id="nafcorp-reset-btn" aria-label="${escapeHtml(t('reset_conversation', 'Reset conversation'))}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M1 4V10H7M23 20V14H17M20.49 9C19.79 6.83 18.29 5.01 16.29 3.93C14.29 2.85 11.95 2.6 9.77 3.22C7.59 3.84 5.73 5.29 4.57 7.27C3.41 9.25 3.04 11.6 3.54 13.85M0.51 15.05C1.03 17.28 2.4 19.22 4.36 20.41C6.32 21.6 8.66 21.95 10.87 21.39C13.08 20.83 14.99 19.41 16.2 17.43C17.41 15.45 17.82 13.08 17.35 10.8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    ${escapeHtml(t('reset', 'Reset'))}
                </button>
                <button class="nafcorp-control-btn" id="nafcorp-export-btn" aria-label="${escapeHtml(t('export_conversation', 'Export conversation'))}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M21 15V19C21 19.53 20.79 20.04 20.41 20.41C20.04 20.79 19.53 21 19 21H5C4.47 21 3.96 20.79 3.59 20.41C3.21 20.04 3 19.53 3 19V15M7 10L12 15M12 15L17 10M12 15V3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    ${escapeHtml(t('export', 'Export'))}
                </button>
                <button class="nafcorp-control-btn" id="nafcorp-end-chat-btn" aria-label="${escapeHtml(t('end_chat', 'End Chat'))}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M18.36 6.64L5.64 19.36M5.64 6.64L18.36 19.36" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                    ${escapeHtml(t('end_chat', 'End Chat'))}
                </button>
            </div>
        </div>
    `);
    
    // Append to body
    $('body').append(bubbleButton, chatWidget);
    // A brand colour the business picked also wins over the light theme's green.
    if (config.primaryColor && String(config.primaryColor).toUpperCase() !== '#1DFF85') {
        chatWidget[0].style.setProperty('--nafcorp-accent-primary', config.primaryColor);
    }

    // AI Builder: chat size on computers (phones use the full-width CSS).
    if (config.widgetWidth && config.widgetHeight) {
        chatWidget[0].style.setProperty('--nafcorp-widget-w', parseInt(config.widgetWidth, 10) + 'px');
        chatWidget[0].style.setProperty('--nafcorp-widget-h', parseInt(config.widgetHeight, 10) + 'px');
    }

    // AI Builder: profile image in the header.
    if (config.avatarUrl && /^https?:\/\//i.test(config.avatarUrl)) {
        chatWidget.find('.nafcorp-header-avatar')
            .addClass('nafcorp-has-image')
            .css('background-image', 'url("' + String(config.avatarUrl).replace(/["\\]/g, '') + '")');
    }

    // AI Builder: profile image on the chat button; the chat icon comes back
    // if the image cannot load.
    if (config.launcherAvatar && config.avatarUrl && /^https?:\/\//i.test(config.avatarUrl)) {
        const launcherIcon = bubbleButton.find('.nafcorp-bubble-icon');
        const iconHtml = launcherIcon.html();
        const img = $('<img class="nafcorp-launcher-avatar" alt="">');
        img.on('error', function() {
            bubbleButton.removeClass('nafcorp-has-avatar');
            launcherIcon.html(iconHtml);
        });
        img.attr('src', String(config.avatarUrl));
        launcherIcon.empty().append(img);
        bubbleButton.addClass('nafcorp-has-avatar');
    }

    // AI Builder: greeting for this page (or the every-page bubble), next to
    // the closed chat button.
    // Closing it keeps it closed for this visit.
    const greetingKey = 'nafcorpGreetingClosed';
    let pageGreeting = null;
    (function renderPageGreeting() {
        let closed = false;
        try { closed = window.sessionStorage.getItem(greetingKey) === '1'; } catch (e) {}
        if (!config.pageGreeting || closed) return;

        const pos = ['right', 'left', 'top_right', 'top_left'].indexOf(config.position) >= 0 ? config.position : 'right';
        pageGreeting = $('<div id="nafcorp-page-greeting" role="status"></div>').addClass('nafcorp-greet-' + pos);
        const text = $('<button type="button" class="nafcorp-greeting-text"></button>')
            .text(String(config.pageGreeting))
            .attr('aria-label', t('open_chat', 'Open chat') + ': ' + String(config.pageGreeting));
        const close = $('<button type="button" class="nafcorp-greeting-close">&times;</button>')
            .attr('aria-label', t('dismiss', 'Dismiss'));
        pageGreeting.append(text, close).addClass('nafcorp-greeting-wait');
        $('body').append(pageGreeting);
        setTimeout(function() {
            if (pageGreeting) pageGreeting.removeClass('nafcorp-greeting-wait');
        }, 2500);

        function hideGreeting() {
            if (!pageGreeting) return;
            pageGreeting.remove();
            pageGreeting = null;
            try { window.sessionStorage.setItem(greetingKey, '1'); } catch (e) {}
        }
        text.on('click', function() {
            hideGreeting();
            if (!isChatOpen) toggleChat();
        });
        close.on('click', hideGreeting);
        // Opening the chat hides it for the rest of the visit.
        bubbleButton.on('click keypress', hideGreeting);
    })();

    // Fullscreen overlay (once)
    if (!$('#nafcorp-chat-overlay').length) {
        $('body').append('<div id="nafcorp-chat-overlay" class="nafcorp-chat-overlay" aria-hidden="true"></div>');
    }
    
    // Apply Widget Position (supports: right, left, top_right, top_left)
    (function applyWidgetPosition() {
        const $widget = $('#nafcorp-chat-widget');
        const $bubble = $('#nafcorp-chat-bubble');

        // reset to defaults (bottom right)
        $widget.removeClass('nafcorp-pos-top').css({
            top: 'auto', bottom: '100px',
            left: 'auto', right: '24px'
        });

        $bubble.css({
            top: 'auto', bottom: '24px',
            left: 'auto', right: '24px'
        });

        if (config.position === 'left') {
            // bottom-left
            $widget.css({ right: 'auto', left: '24px' });
            $bubble.css({ right: 'auto', left: '24px' });
            return;
        }

        if (config.position === 'top_right') {
            // top-right
            $widget.addClass('nafcorp-pos-top').css({ bottom: 'auto',  });
            $bubble.css({ bottom: 'auto', top: '24px' });
            return;
        }

        if (config.position === 'top_left') {
            // top-left
            $widget.addClass('nafcorp-pos-top').css({ bottom: 'auto',  right: 'auto', left: '24px' });
            $bubble.css({ bottom: 'auto', top: '24px', right: 'auto', left: '24px' });
            return;
        }

        // default: bottom-right (config.position === 'right' or anything else)
    })();
    
    // ============================================
    // ELEMENT REFERENCES
    // ============================================
    
    const chatBox = $('#nafcorp-chatbox');
    const inputBox = $('#nafcorp-chat-input');
    const sendButton = $('#nafcorp-send-btn');
    const resetButton = $('#nafcorp-reset-btn');
    const exportButton = $('#nafcorp-export-btn');
    const themeButton = $('#nafcorp-theme-btn');
    const closeButton = $('.nafcorp-close-btn');
    const fullscreenButton = $('.nafcorp-fullscreen-btn');
    
    // ============================================
    // STATE MANAGEMENT
    // ============================================
    
    let isChatOpen = false;
    let isFirstOpen = true;
    let isFullscreen = false;
    // Light or dark: the visitor's own choice on this device, else the
    // AI Builder setting (auto = follow the device).
    const THEME_KEY = 'nafcorp_theme';
    let isDarkMode = (function() {
        try {
            const saved = window.localStorage.getItem(THEME_KEY);
            if (saved === 'dark' || saved === 'light') return saved === 'dark';
        } catch (e) {}
        if (config.themeMode === 'light') return false;
        if (config.themeMode === 'auto') {
            return !(window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches);
        }
        return true;
    })();
    chatWidget.toggleClass('light-mode', !isDarkMode);
    let currentAudio = null; // Track current playing audio

    
    // ============================================
    // CONVERSATION STARTERS
    // ============================================
    
    // Questions the visitor may ask next, as buttons under the latest reply.
    function clearSuggestions() {
        chatBox.find('.nafcorp-suggestions').remove();
    }

    function showSuggestions(messageNode, list) {
        clearSuggestions();
        if (!messageNode || !Array.isArray(list) || !list.length) return;
        const wrap = $('<div class="nafcorp-starters nafcorp-suggestions" role="group"></div>').attr('aria-label', t('suggested_questions', 'Suggested questions'));
        list.slice(0, 3).forEach(function(question) {
            const text = String(question || '').slice(0, 80);
            if (!text) return;
            const btn = $('<button type="button" class="nafcorp-starter-btn"></button>').text(text);
            btn.on('click', function() {
                if (isSending) return;
                clearSuggestions();
                sendMessage(text);
            });
            wrap.append(btn);
        });
        if (wrap.children().length) messageNode.after(wrap);
    }

    function renderConversationStarters() {
        if (!config.starters || config.starters.length === 0) return;
        
        const starterContainer = $('<div class="nafcorp-starters"></div>');
        
        config.starters.forEach(text => {
            if (!text || text.trim() === '') return;
            
            const btn = $('<button class="nafcorp-starter-btn"></button>').text(text.trim());
            btn.on('click', function() {
                if (isSending) return;
                starterContainer.find('.nafcorp-starter-btn').prop('disabled', true);
                sendMessage(text.trim());
                starterContainer.fadeOut(300, function() {
                    $(this).remove();
                });
            });
            starterContainer.append(btn);
        });
        
        chatBox.append(starterContainer);
    }
    
    // ============================================
    // CHAT TOGGLE FUNCTIONALITY
    // ============================================

    // Fullscreen popup toggle (80% centered, mobile 90%)
    function setFullscreen(on) {
        isFullscreen = !!on;
        $('body').toggleClass('nafcorp-chat-fullscreen', isFullscreen);

        // If chat is closed while fullscreen is on, turn fullscreen off
        if (!isChatOpen && isFullscreen) {
            $('body').removeClass('nafcorp-chat-fullscreen');
            isFullscreen = false;
        }
    }
    
    function toggleChat() {
        isChatOpen = !isChatOpen;
        
        if (isChatOpen) {
            chatWidget.removeClass('nafcorp-chat-closed').addClass('nafcorp-chat-open');
            bubbleButton.addClass('nafcorp-bubble-hidden').attr('aria-expanded', 'true');
            if (pageGreeting) {
                pageGreeting.remove();
                pageGreeting = null;
            }
            
            // Focus input with delay for animation
            setTimeout(() => {
                inputBox.focus();
            }, 400);

            // Team replies sent while the chat was closed or on another page.
            if (typeof pollTeam === 'function') {
                setTimeout(pollTeam, 700);
            }

            // Visitor Capture (Popup Form mode): like the app, the form opens
            // after the first answer (capture_form), never on open.
            
            // Welcome message and starters on first open
            if (isFirstOpen) {
                isFirstOpen = false;
                loadMemoryBar();

                // LiveChat-style: send chat_opened event to webhook (non-blocking)
                // Note: We guard with a global flag so it fires once per page load.
                if (!window.__nafcorpChatOpened) {
                    window.__nafcorpChatOpened = true;
                    postChatAjax({
                        action: 'nafcorp_log_frontend_event',
                        event_name: 'chat_opened'
                    });
                }

                setTimeout(() => {
                    const welcomeMsg = config.openingMsg || t('opening_default', 'How can I help you today?');
                    addMessage(welcomeMsg, "bot");
                    
                    // Render conversation starters after welcome message
                    setTimeout(renderConversationStarters, 300);
                }, 600);
            }
        } else {
            chatWidget.removeClass('nafcorp-chat-open').addClass('nafcorp-chat-closed');
            bubbleButton.attr('aria-expanded', 'false');
            setTimeout(() => {
                bubbleButton.removeClass('nafcorp-bubble-hidden');
                // Keyboard users land back on the chat button.
                if (chatWidget[0].contains(document.activeElement) || document.activeElement === document.body) {
                    bubbleButton.trigger('focus');
                }
            }, 300);
            
            // Stop any playing audio when closing chat
            if (currentAudio) {
                currentAudio.pause();
                currentAudio = null;
            }
        }
    }
    
    // ============================================
    // STORE CARDS (products, compare, offer)
    // ============================================

    function storeString(key, fallback) {
        return (config.strings && config.strings[key]) || fallback;
    }

    function storeMoney(cents, currency) {
        const amount = (Number(cents) || 0) / 100;
        try {
            return new Intl.NumberFormat(undefined, { style: 'currency', currency: String(currency || 'USD') }).format(amount);
        } catch (e) {
            return amount.toFixed(2) + ' ' + String(currency || '');
        }
    }

    function storeHttps(url) {
        return /^https?:\/\//i.test(String(url || '')) ? String(url) : '';
    }

    // Shopping report: count a press on a card (no personal data).
    function storeEvent(name) {
        try { postChatAjax({ action: 'nafcorp_log_frontend_event', event_name: name }); } catch (e) { /* counting never blocks the shopper */ }
    }

    function storeLink(label, url, primary, eventName) {
        const link = $('<a class="nafcorp-store-btn" target="_blank" rel="noopener noreferrer"></a>')
            .toggleClass('is-primary', !!primary)
            .attr('href', url)
            .text(label);
        if (eventName) link.on('click', function() { storeEvent(eventName); });
        return link;
    }

    function productCard(item) {
        const card = $('<div class="nafcorp-store-card" role="listitem"></div>');
        const image = storeHttps(item.image);
        if (image) {
            card.append($('<img class="nafcorp-store-img" alt="" loading="lazy">').attr('src', image));
        } else {
            card.append('<div class="nafcorp-store-img is-empty" aria-hidden="true"></div>');
        }
        card.append($('<p class="nafcorp-store-title"></p>').text(item.title || ''));
        const price = $('<p class="nafcorp-store-price"></p>').text(storeMoney(item.price, item.currency));
        if (item.compareAt && item.compareAt > item.price) {
            price.append(' ', $('<s></s>').text(storeMoney(item.compareAt, item.currency)));
        }
        card.append(price);
        if (!item.inStock) {
            card.append($('<p class="nafcorp-store-stock"></p>').text(storeString('out_of_stock', 'Out of stock')));
        }
        const actions = $('<div class="nafcorp-store-actions"></div>');
        const url = storeHttps(item.url);
        if (url) actions.append(storeLink(storeString('view', 'View'), url, false, 'product_open'));
        const cart = storeHttps(item.addToCartUrl);
        if (cart) actions.append(storeLink(storeString('add_to_cart', 'Add to cart'), cart, true, 'add_to_cart'));
        if (!item.inStock && item.notifyMe && item.id) {
            const notify = $('<button type="button" class="nafcorp-store-btn is-primary"></button>').text(storeString('notify_me', 'Notify me'));
            notify.on('click', function() {
                actions.hide();
                card.append(stockForm(item, function() { actions.show(); }));
            });
            actions.append(notify);
        }
        card.append(actions);
        return card;
    }

    // Back in stock: the shopper leaves an email; the site checks the product.
    function stockForm(item, onCancel) {
        const form = $('<form class="nafcorp-stock-form" novalidate></form>');
        const id = 'nafcorp-stock-' + String(item.id).replace(/\D/g, '') + '-' + Date.now();
        form.append($('<label></label>').attr('for', id).text(storeString('notify_label', 'Email me when it is back')));
        const input = $('<input type="email" autocomplete="email" maxlength="190">').attr('id', id)
            .attr('placeholder', storeString('notify_placeholder', 'name@example.com'));
        const send = $('<button type="submit" class="nafcorp-store-btn is-primary"></button>').text(storeString('notify_me', 'Notify me'));
        const cancel = $('<button type="button" class="nafcorp-store-btn"></button>').text(storeString('appt_cancel', 'Cancel'));
        const note = $('<p class="nafcorp-stock-note" role="status"></p>');
        form.append(input, $('<div class="nafcorp-store-actions"></div>').append(send, cancel), note);
        cancel.on('click', function() { form.remove(); if (onCancel) onCancel(); });
        form.on('submit', function(e) {
            e.preventDefault();
            const email = String(input.val() || '').trim();
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                note.text(storeString('notify_bad_email', 'Please enter a valid email address.'));
                input.trigger('focus');
                return;
            }
            send.prop('disabled', true);
            postChatAjax({ action: 'nafcorp_stock_alert', product: String(item.id), email: email })
                .done(function(res) {
                    if (!res || !res.success) {
                        send.prop('disabled', false);
                        note.text((res && res.data && res.data.error) || storeString('appt_failed', 'Something went wrong. Please try again in the chat.'));
                        return;
                    }
                    form.empty().append($('<p class="nafcorp-stock-note is-done" role="status"></p>').text(res.data.message || ''));
                })
                .fail(function(xhr) {
                    send.prop('disabled', false);
                    note.text((xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) || storeString('appt_failed', 'Something went wrong. Please try again in the chat.'));
                });
        });
        setTimeout(function() { input.trigger('focus'); }, 0);
        return form;
    }

    function orderCard(o) {
        const card = $('<div class="nafcorp-order-card" role="group"></div>')
            .attr('aria-label', storeString('order_n', 'Order %s').replace('%s', o.number || ''));
        const head = $('<div class="nafcorp-order-head"></div>');
        head.append($('<p class="nafcorp-order-title"></p>').text(storeString('order_n', 'Order %s').replace('%s', o.number || '')));
        head.append($('<span class="nafcorp-order-status"></span>')
            .addClass('is-' + String(o.status || '').replace(/[^a-z0-9_-]/g, ''))
            .text(o.label || ''));
        card.append(head);
        if (o.date) card.append($('<p class="nafcorp-order-date"></p>').text(o.date));
        const items = $('<ul class="nafcorp-order-items"></ul>');
        (Array.isArray(o.items) ? o.items : []).slice(0, 10).forEach(function(item) {
            items.append($('<li></li>').append(
                $('<span></span>').text(item.name || ''),
                $('<span class="nafcorp-order-qty"></span>').text('× ' + (parseInt(item.qty, 10) || 0))
            ));
        });
        if (o.more > 0) items.append($('<li class="nafcorp-order-more"></li>').text(storeString('order_more', '+ %s more').replace('%s', o.more)));
        card.append(items);
        card.append($('<p class="nafcorp-order-total"></p>').append(
            $('<span></span>').text(storeString('order_total', 'Total')),
            $('<strong></strong>').text(o.total || '')
        ));
        const actions = $('<div class="nafcorp-store-actions"></div>');
        (Array.isArray(o.tracking) ? o.tracking : []).slice(0, 3).forEach(function(t) {
            const url = storeHttps(t.url);
            if (!url) return;
            const label = storeString('track_order', 'Track order') + (t.provider ? ' · ' + t.provider : '');
            actions.append(storeLink(label, url, true, 'order_tracking'));
        });
        const view = storeHttps(o.viewUrl);
        if (view) actions.append(storeLink(storeString('view_order', 'View order'), view, false));
        if (actions.children().length) card.append(actions);
        return card;
    }

    function orderCodeBox(c) {
        // The same box checks a customer look-up code (c.action, c.button).
        const action = (c && c.action) || 'nafcorp_order_code';
        const box = $('<form class="nafcorp-order-code" novalidate></form>');
        const id = 'nafcorp-order-code-' + Date.now();
        box.append($('<label></label>').attr('for', id).text(storeString('order_code_label', 'Enter the 6-digit code from the email')));
        const row = $('<div class="nafcorp-order-code-row"></div>');
        const input = $('<input type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*">').attr('id', id);
        const button = $('<button type="submit" class="nafcorp-store-btn is-primary"></button>').text((c && c.button) || storeString('order_code_check', 'Show my order'));
        const resend = c && c.resendAction ? $('<button type="button" class="nafcorp-store-btn"></button>').text(storeString('appt_verify_code_resend', 'Resend code')) : null;
        row.append(input, button);
        const note = $('<p class="nafcorp-order-note" role="status"></p>');
        box.append(row, note);
        if (resend) box.append(resend);
        if (c && c.test) {
            input.prop('disabled', true);
            button.prop('disabled', true);
            note.text(storeString('order_code_test', 'Test chat: no code email is sent.'));
            return box;
        }
        box.on('submit', function(e) {
            e.preventDefault();
            const code = String(input.val() || '').replace(/\D/g, '');
            if (code.length !== 6) {
                note.text(storeString('order_code_short', 'The code has 6 digits.'));
                input.trigger('focus');
                return;
            }
            button.prop('disabled', true);
            const request = { action: action, code: code };
            if (c && c.purpose) request.purpose = c.purpose;
            postChatAjax(request)
                .done(function(res) {
                    if (!res || !res.success) {
                        button.prop('disabled', false);
                        note.text((res && res.data && res.data.error) || storeString('appt_failed', 'Something went wrong. Please try again in the chat.'));
                        return;
                    }
                    box.remove();
                    if (c && typeof c.onSuccess === 'function') c.onSuccess(res.data);
                    if (res.data.message) addMessage(res.data.message, 'bot');
                    if (res.data.order) chatBox.append(orderCard(res.data.order));
                    if (res.data.customer) chatBox.append(customerCard(res.data.customer));
                    if (res.data.appointment) chatBox.append(apptCard(res.data.appointment));
                    if (Array.isArray(res.data.appt_list)) {
                        res.data.appt_list.slice(0, 5).forEach(function(item) { chatBox.append(apptCard(item)); });
                    }
                    chatBox.animate({ scrollTop: chatBox.prop('scrollHeight') }, 300);
                })
                .fail(function(xhr) {
                    const data = xhr && xhr.responseJSON && xhr.responseJSON.data;
                    const err = data && data.error;
                    if (data && data.terminal) {
                        box.remove();
                        if (c && typeof c.onTerminalError === 'function') c.onTerminalError(err || storeString('appt_failed', 'Something went wrong. Please try again in the chat.'));
                        return;
                    }
                    const codeName = String(data && data.code || '');
                    const locked = /^(locked|expired|gone)$/.test(codeName);
                    button.prop('disabled', !!locked);
                    input.prop('disabled', !!locked);
                    if (resend) resend.prop('disabled', /^(expired|gone)$/.test(codeName));
                    note.text(err || storeString('appt_failed', 'Something went wrong. Please try again in the chat.'));
                });
        });
        if (resend) {
            resend.on('click', function() {
                resend.prop('disabled', true);
                postChatAjax({ action: c.resendAction, token: String(c.token || ''), op: 'resend' })
                    .done(function(res) {
                        if (res && res.success) {
                            note.text(res.data.message || '');
                            input.prop('disabled', false);
                            button.prop('disabled', false);
                            input.val('').trigger('focus');
                            return;
                        }
                        resend.prop('disabled', false);
                        note.text((res && res.data && res.data.error) || storeString('appt_failed', 'Something went wrong. Please try again in the chat.'));
                    })
                    .fail(function(xhr) {
                        const data = xhr && xhr.responseJSON && xhr.responseJSON.data;
                        const codeName = String(data && data.code || '');
                        resend.prop('disabled', /^(expired|gone)$/.test(codeName));
                        note.text((data && data.error) || storeString('appt_failed', 'Something went wrong. Please try again in the chat.'));
                    });
            });
        }
        return box;
    }

    function renderStoreExtras(data) {
        if (!data) return;
        let added = false;

        if (data.order && data.order.number) {
            chatBox.append(orderCard(data.order));
            added = true;
        }
        if (data.order_code && (data.order_code.ask || data.order_code.test)) {
            chatBox.append(orderCodeBox(data.order_code));
            added = true;
        }

        if (Array.isArray(data.products) && data.products.length) {
            const list = $('<div class="nafcorp-store-list" role="list"></div>')
                .attr('aria-label', storeString('products', 'Products'));
            data.products.slice(0, 6).forEach(function(item) { list.append(productCard(item)); });
            chatBox.append(list);
            added = true;
        }

        if (data.compare && Array.isArray(data.compare.items) && data.compare.items.length === 2) {
            const items = data.compare.items;
            const cheaper = items[0].price === items[1].price ? -1 : (items[0].price < items[1].price ? 0 : 1);
            const box = $('<div class="nafcorp-store-compare"></div>');
            items.forEach(function(item, i) {
                const col = $('<div class="nafcorp-store-compare-col"></div>');
                const badges = $('<div class="nafcorp-store-badges"></div>');
                if (i === cheaper) badges.append($('<span class="nafcorp-store-badge"></span>').text(storeString('cheaper', 'Cheaper')));
                if (item.compareAt && item.compareAt > item.price) badges.append($('<span class="nafcorp-store-badge"></span>').text(storeString('on_sale', 'On sale')));
                col.append(productCard(item), badges);
                col.append($('<p class="nafcorp-store-stock is-plain"></p>').text(item.inStock ? storeString('in_stock', 'In stock') : storeString('out_of_stock', 'Out of stock')));
                if (item.summary) col.append($('<p class="nafcorp-store-summary"></p>').text(item.summary));
                box.append(col);
            });
            chatBox.append(box);
            added = true;
        }

        if (data.offer && data.offer.code) {
            const offer = data.offer;
            const card = $('<div class="nafcorp-store-offer"></div>');
            card.append($('<p class="nafcorp-store-offer-title"></p>').text(offer.title || ''));
            if (offer.note) card.append($('<p class="nafcorp-store-offer-note"></p>').text(offer.note));
            const row = $('<div class="nafcorp-store-offer-row"></div>');
            row.append($('<code class="nafcorp-store-code"></code>').text(offer.code));
            const copy = $('<button type="button" class="nafcorp-store-btn is-primary"></button>').text(storeString('copy_code', 'Copy code'));
            copy.on('click', function() {
                if (!copy.data('counted')) { copy.data('counted', 1); storeEvent('offer_copy'); }
                const done = function() { copy.text(storeString('copied', 'Copied')); };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(String(offer.code)).then(done, done);
                } else {
                    done();
                }
            });
            row.append(copy);
            card.append(row);
            if (offer.endsOn) {
                card.append($('<p class="nafcorp-store-offer-note"></p>').text(storeString('ends_on', 'Ends %s').replace('%s', offer.endsOn)));
            }
            chatBox.append(card);
            added = true;
        }

        if (added) {
            chatBox.animate({ scrollTop: chatBox.prop('scrollHeight') }, 300);
        }
    }

    // ============================================
    // APPOINTMENTS (free times, Confirm card, booking cards)
    // ============================================

    function apptCard(item) {
        const card = $('<div class="nafcorp-appt-card"></div>');
        card.append($('<p class="nafcorp-appt-when"></p>').text(item.when || ''));
        const meta = [item.service, item.staff, item.zone].filter(Boolean).join(' · ');
        if (meta) card.append($('<p class="nafcorp-appt-meta"></p>').text(meta));
        card.append($('<p class="nafcorp-appt-status"></p>')
            .addClass('is-' + String(item.status || '').replace(/[^a-z_]/g, ''))
            .text(item.label || ''));
        if (item.ref) {
            card.append($('<p class="nafcorp-appt-ref"></p>').text(storeString('appt_reference', 'Reference %s').replace('%s', item.ref)));
        }
        return card;
    }

    function apptSlots(slots) {
        const days = Array.isArray(slots.days) ? slots.days.slice(0, 7) : [];
        const staff = Array.isArray(slots.staff) ? slots.staff : [];
        const box = $('<div class="nafcorp-appt-slots" role="group"></div>')
            .attr('aria-label', storeString('appt_free_times', 'Free times'));
        box.append($('<p class="nafcorp-appt-kicker"></p>')
            .text(storeString('appt_free_times', 'Free times') + (slots.service ? ' · ' + slots.service : '')));
        let staffSelect = null;
        if (staff.length) {
            const picker = $('<label class="nafcorp-appt-staff-picker"></label>')
                .text(storeString('appt_choose_staff', 'Choose a staff member'));
            staffSelect = $('<select></select>').append(
                $('<option></option>').val('').text(storeString('appt_select_staff', 'Select a staff member'))
            );
            staff.forEach(function(person) {
                staffSelect.append($('<option></option>').val(person.id).text(person.name));
            });
            staffSelect.val(slots.selected_staff || '');
            picker.append(staffSelect);
            box.append(picker);
        }
        const tabs = $('<div class="nafcorp-appt-days" role="tablist"></div>');
        const times = $('<div class="nafcorp-appt-times" role="tabpanel"></div>');
        let activeDay = 0;

        function showDay(i) {
            activeDay = i;
            tabs.children().attr('aria-selected', 'false').attr('tabindex', '-1').removeClass('is-active');
            tabs.children().eq(i).attr('aria-selected', 'true').attr('tabindex', '0').addClass('is-active');
            times.empty();
            if (staff.length && !staffSelect.val()) {
                times.append($('<p class="nafcorp-appt-note"></p>')
                    .text(storeString('appt_select_staff_note', 'Choose a staff member to see their free times.')));
                return;
            }
            const selectedStaff = staffSelect ? staff.find(function(person) {
                return person.id === staffSelect.val();
            }) : null;
            (days[i].times || []).filter(function(t) {
                return !staff.length || (Array.isArray(t.staff) && t.staff.indexOf(staffSelect.val()) !== -1);
            }).slice(0, 12).forEach(function(t) {
                const button = $('<button type="button" class="nafcorp-appt-time"></button>').text(t.label || '');
                button.on('click', function() {
                    if (isSending) return;
                    box.find('button').prop('disabled', true);
                    button.addClass('is-picked');
                    const chosen = days[i].label + ', ' + t.label + (selectedStaff ? ' · ' + selectedStaff.name : '');
                    const text = storeString('appt_pick_text', 'I would like %s').replace('%s', chosen);
                    const pick = String(t.start || '') + (selectedStaff ? '|' + selectedStaff.id : '');
                    sendMessage(text, { appt_pick: pick });
                });
                times.append(button);
            });
            if (!times.children().length) {
                times.append($('<p class="nafcorp-appt-note"></p>')
                    .text(storeString('appt_no_staff_times', 'No free times for this staff member on this day.')));
            }
        }

        if (staffSelect) {
            staffSelect.on('change', function() { showDay(activeDay); });
        }
        days.forEach(function(day, i) {
            const tab = $('<button type="button" role="tab" class="nafcorp-appt-day"></button>').text(day.label || '');
            tab.on('click', function() { showDay(i); });
            tab.on('keydown', function(e) {
                if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                e.preventDefault();
                const next = (i + (e.key === 'ArrowRight' ? 1 : days.length - 1)) % days.length;
                showDay(next);
                tabs.children().eq(next).trigger('focus');
            });
            tabs.append(tab);
        });
        box.append(tabs, times);
        if (slots.zone) {
            box.append($('<p class="nafcorp-appt-zone"></p>').text(storeString('appt_times_in', 'Times in %s').replace('%s', slots.zone)));
        }
        if (days.length) showDay(0);
        return box;
    }

    function apptConfirm(c) {
        const card = $('<div class="nafcorp-appt-confirm" role="group"></div>').attr('aria-label', c.title || '');
        card.append($('<p class="nafcorp-appt-title"></p>').text(c.title || ''));
        const rows = $('<dl class="nafcorp-appt-rows"></dl>');
        (Array.isArray(c.rows) ? c.rows : []).forEach(function(r) {
            rows.append($('<dt></dt>').text(r[0] || ''), $('<dd></dd>').text(r[1] || ''));
        });
        card.append(rows);
        const actions = $('<div class="nafcorp-store-actions"></div>');
        const yes = $('<button type="button" class="nafcorp-store-btn is-primary"></button>').text(c.confirm || storeString('appt_confirm', 'Confirm'));
        const no = $('<button type="button" class="nafcorp-store-btn"></button>').text(storeString('appt_cancel', 'Cancel'));
        actions.append(yes, no);
        const note = $('<p class="nafcorp-appt-note" role="status"></p>');
        card.append(actions, note);

        function failed(res) {
            const msg = res && res.data && res.data.error;
            yes.prop('disabled', false);
            no.prop('disabled', false);
            note.text(msg || storeString('appt_failed', 'Something went wrong. Please try again in the chat.'));
        }

        function send(op) {
            yes.prop('disabled', true);
            no.prop('disabled', true);
            postChatAjax({ action: c.endpoint === 'nafcorp_action_confirm' ? 'nafcorp_action_confirm' : 'nafcorp_appt_confirm', token: String(c.token || ''), op: op })
                .done(function(res) {
                    if (!res || !res.success) { failed(res); return; }
                    if (res.data.appt_code && res.data.appt_code.ask && 'booking' === res.data.appt_code.purpose) {
                        yes.remove();
                        note.text(res.data.message || '');
                        card.append(orderCodeBox({
                            action: 'nafcorp_appt_code',
                            purpose: 'booking',
                            button: storeString('appt_verify_code_check', 'Verify and book'),
                            resendAction: 'nafcorp_appt_confirm',
                            token: String(c.token || ''),
                            onSuccess: function() {
                                card.addClass('is-done');
                                actions.remove();
                                note.text('');
                            },
                            onTerminalError: function(message) {
                                card.addClass('is-done');
                                actions.remove();
                                note.text('');
                                addMessage(message, 'bot');
                            }
                        }));
                        chatBox.animate({ scrollTop: chatBox.prop('scrollHeight') }, 300);
                        return;
                    }
                    card.addClass('is-done');
                    actions.remove();
                    card.find('.nafcorp-order-code').remove();
                    if (res.data.message) addMessage(res.data.message, 'bot');
                    if (res.data.appointment) chatBox.append(apptCard(res.data.appointment));
                    chatBox.animate({ scrollTop: chatBox.prop('scrollHeight') }, 300);
                })
                .fail(function(xhr) { failed(xhr && xhr.responseJSON); });
        }

        if (c.test) {
            yes.prop('disabled', true);
            note.text(c.endpoint ? storeString('action_test', 'Test chat: nothing is created.') : storeString('appt_test', 'Test chat: nothing is booked.'));
        }
        yes.on('click', function() { send('confirm'); });
        no.on('click', function() { send('dismiss'); });
        return card;
    }

    function customerCard(c) {
        const card = $('<div class="nafcorp-appt-confirm is-done nafcorp-customer-card" role="group"></div>').attr('aria-label', c.title || '');
        card.append($('<p class="nafcorp-appt-title"></p>').text(c.title || ''));
        const rows = $('<dl class="nafcorp-appt-rows"></dl>');
        (Array.isArray(c.rows) ? c.rows : []).slice(0, 8).forEach(function(r) {
            rows.append($('<dt></dt>').text(r[0] || ''), $('<dd></dd>').text(r[1] || ''));
        });
        return card.append(rows);
    }

    function renderApptExtras(data) {
        if (!data) return;
        let added = false;
        if (data.appt_slots && Array.isArray(data.appt_slots.days) && data.appt_slots.days.length) {
            chatBox.append(apptSlots(data.appt_slots));
            added = true;
        }
        if (Array.isArray(data.appt_list) && data.appt_list.length) {
            data.appt_list.slice(0, 5).forEach(function(item) { chatBox.append(apptCard(item)); });
            added = true;
        }
        if (data.appt_confirm && data.appt_confirm.token) {
            chatBox.append(apptConfirm(data.appt_confirm));
            added = true;
        }
        // Agent actions: ticket card with Confirm, look-up code box, customer card.
        if (data.action_confirm && data.action_confirm.token) {
            chatBox.append(apptConfirm(data.action_confirm));
            added = true;
        }
        if (data.appt_code && (data.appt_code.ask || data.appt_code.test)) {
            chatBox.append(orderCodeBox({
                action: 'nafcorp_appt_code',
                button: storeString('appt_code_check', 'Show my appointments'),
                ask: data.appt_code.ask,
                test: data.appt_code.test
            }));
            added = true;
        }
        if (data.lookup_code && (data.lookup_code.ask || data.lookup_code.test)) {
            chatBox.append(orderCodeBox({
                action: 'nafcorp_lookup_code',
                button: storeString('lookup_code_check', 'Show my details'),
                ask: data.lookup_code.ask,
                test: data.lookup_code.test
            }));
            added = true;
        }
        if (data.customer && Array.isArray(data.customer.rows)) {
            chatBox.append(customerCard(data.customer));
            added = true;
        }
        if (added) {
            chatBox.animate({ scrollTop: chatBox.prop('scrollHeight') }, 300);
        }
    }

    // ============================================
    // VISITOR MEMORY (consent bar, Forget me)
    // ============================================

    function memoryString(key, fallback) {
        return (config.strings && config.strings[key]) || fallback;
    }

    function renderMemoryBar(data) {
        $('#nafcorp-memory-bar').remove();
        if (!data || !data.status || data.status === 'off') return;

        const bar = $('<div id="nafcorp-memory-bar" class="nafcorp-memory-bar" role="region"></div>')
            .attr('aria-label', memoryString('remember_me', 'Remember me'));
        const text = $('<p class="nafcorp-memory-text"></p>');
        const actions = $('<div class="nafcorp-memory-actions"></div>');

        function button(label, op, granted, primary) {
            return $('<button type="button" class="nafcorp-memory-btn"></button>')
                .toggleClass('is-primary', !!primary)
                .text(label)
                .on('click', function() { sendMemory(op, granted); });
        }

        if (data.status === 'required') {
            text.text(data.disclosure || '');
            actions.append(button(memoryString('remember_me', 'Remember me'), 'consent', '1', true));
            actions.append(button(memoryString('no_thanks', 'No thanks'), 'consent', '0', false));
        } else if (data.status === 'notice') {
            text.text(data.disclosure || '');
            actions.append(button(memoryString('dont_remember_me', "Don't remember me"), 'forget', '', false));
        } else if (data.status === 'granted') {
            text.text(memoryString('memory_on', 'This chat remembers you to help next time.'));
            actions.append(button(memoryString('forget_me', 'Forget me'), 'forget', '', false));
        } else {
            return; // declined: show nothing
        }

        bar.append(text, actions);
        chatBox.before(bar);
    }

    // Keep consent changes in order: a slow opt-in must finish before Forget me.
    let memoryRequestQueue = $.Deferred().resolve().promise();
    function postMemory(data) {
        const request = memoryRequestQueue.then(function() { return postChatAjax(data); });
        memoryRequestQueue = request.then(function() {}, function() {});
        return request.then(function(response) {
            if (!response || !response.success || !response.data) {
                return $.Deferred().reject(response).promise();
            }
            return response;
        });
    }

    function sendMemory(op, granted) {
        $('#nafcorp-memory-bar button').prop('disabled', true);
        return postMemory({ action: 'nafcorp_memory', op: op, granted: granted || '' })
            .done(function(response) {
                if (response && response.success) {
                    if (op === 'forget') {
                        plugChatBotApi.memoryConsent = false;
                        try { window.sessionStorage.setItem('nafcorpMemoryConsent', '0'); } catch (e) { /* storage blocked */ }
                    }
                    if (response.data.status === 'declined') {
                        if (op !== 'forget') {
                            try { window.sessionStorage.removeItem('nafcorpMemoryConsent'); } catch (e) { /* storage blocked */ }
                        }
                        $('#nafcorp-memory-bar').remove();
                        addMessage(memoryString('memory_forgotten', 'Done. This chat will not remember you.'), 'system');
                        return;
                    }
                    renderMemoryBar(response.data);
                }
            })
            .always(function() {
                $('#nafcorp-memory-bar button').prop('disabled', false);
            });
    }

    // "Your website decides": the website's consent tool calls
    // window.PlugChatBot.setMemoryConsent(true | false), or sets
    // window.PlugChatBot = { memoryConsent: true } before the chat loads.
    function sendSiteConsent(granted) {
        let last = null;
        try { last = window.sessionStorage.getItem('nafcorpMemoryConsent'); } catch (e) { /* storage blocked */ }
        if (last === (granted ? '1' : '0')) return;
        return postMemory({ action: 'nafcorp_memory', op: 'consent', granted: granted ? '1' : '0' })
            .done(function(response) {
                if (!response || !response.success) return;
                try { window.sessionStorage.setItem('nafcorpMemoryConsent', granted ? '1' : '0'); } catch (e) { /* storage blocked */ }
                if (response.data.status === 'declined') {
                    $('#nafcorp-memory-bar').remove();
                } else if (!isFirstOpen) {
                    renderMemoryBar(response.data);
                }
            });
    }

    const plugChatBotApi = window.PlugChatBot = (window.PlugChatBot && typeof window.PlugChatBot === 'object') ? window.PlugChatBot : {};
    // Available in every consent mode, even when memory is currently disabled.
    plugChatBotApi.forgetMe = function() { return sendMemory('forget', ''); };
    if (config.memoryEnabled && config.memoryMode === 'site') {
        plugChatBotApi.setMemoryConsent = function(granted) { sendSiteConsent(!!granted); };
        if (typeof plugChatBotApi.memoryConsent === 'boolean') sendSiteConsent(plugChatBotApi.memoryConsent);
    }

    function loadMemoryBar() {
        if (!config.memoryEnabled) return;
        postChatAjax({ action: 'nafcorp_memory', op: 'status' })
            .done(function(response) {
                if (response && response.success) renderMemoryBar(response.data);
            });
    }

    // Event listeners for toggle
    bubbleButton.on('click keypress', function(e) {
        if (e.type === 'click' || e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            toggleChat();
            $('.nafcorp-bubble-notification').removeClass('show');
        }
    });
    
    // Close button: if fullscreen active, first minimize back (keep chat open)
    closeButton.on('click', function() {
        if (isFullscreen) {
            setFullscreen(false);
            return;
        }
        toggleChat();
    });

    // Fullscreen button (always visible): toggle fullscreen
    fullscreenButton.on('click', function() {
        // Only allow fullscreen when chat widget is open
        if (!isChatOpen) {
            toggleChat();
            // wait a tick for animation, then fullscreen
            setTimeout(() => setFullscreen(true), 50);
            return;
        }
        setFullscreen(!isFullscreen);
    });

    // Click outside (overlay) => minimize back
    $(document).on('click', '.nafcorp-chat-overlay', function() {
        if (isFullscreen) setFullscreen(false);
    });
    
    // Full screen is a modal: keep Tab inside the chat.
    chatWidget.on('keydown', function(e) {
        if (e.key !== 'Tab' || !isFullscreen) return;
        const items = chatWidget.find('button, [href], input, textarea, select, [tabindex]:not([tabindex="-1"])').filter(':visible:not(:disabled)');
        if (!items.length) return;
        const first = items[0];
        const last = items[items.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    });

    // Escape key to close
    $(document).on('keydown', function(e) {
        if (e.key === 'Escape') {
            if (isFullscreen) {
                setFullscreen(false);
                return;
            }
            if (isChatOpen) {
                toggleChat();
            }
        }
    });
    
    // ============================================
    // MESSAGE HANDLING
    // ============================================
    
    function addMessage(message, sender = 'user') {
        const timestamp = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

        const msg = $('<div class="nafcorp-message"></div>')
            .addClass(sender)
            .attr('data-time', timestamp);

        // IMPORTANT: user text stays plain (safe),
        // assistant/bot/system becomes formatted HTML (safe, escaped first)
        if (sender === 'user') {
            msg.text(message);
        } else {
            msg.html(formatAssistantMessage(message));
        }

        chatBox.append(msg);

        // Smooth scroll to bottom
        chatBox.animate({ scrollTop: chatBox.prop('scrollHeight') }, 300);

        // Show notification if chat is closed
        if (!isChatOpen && sender === 'bot') {
            $('.nafcorp-bubble-notification').addClass('show');
        }

        return msg;
    }

    
    /**
     * Play TTS audio response
     * @param {string} audioUrl URL to the audio file
     */

    function renderAudioPlaybackFallback(audioUrl) {
        if (!audioUrl) {
            return;
        }

        const wrap = $('<div class="nafcorp-audio-fallback"></div>');
        const btn = $('<button type="button" class="nafcorp-audio-play-btn"></button>').text(t('play_audio', 'Play audio'));

        btn.on('click', function() {
            try {
                if (currentAudio) {
                    currentAudio.pause();
                    currentAudio = null;
                }

                currentAudio = new Audio(audioUrl);
                currentAudio.volume = 0.8;
                currentAudio.preload = 'auto';

                currentAudio.addEventListener('ended', function() {
                    currentAudio = null;
                });

                currentAudio.addEventListener('error', function(e) {
                    nafcorpLog('Manual audio playback error:', e);
                    currentAudio = null;
                    addMessage(t('audio_failed', 'Audio could not be played.'), 'system');
                });

                const playPromise = currentAudio.play();

                if (playPromise !== undefined) {
                    playPromise
                        .then(function() {
                            btn.text(t('playing', 'Playing…'));
                            btn.prop('disabled', true);
                        })
                        .catch(function(err) {
                            nafcorpLog('Manual audio play failed:', err);
                            currentAudio = null;
                            addMessage(t('audio_failed', 'Audio could not be played.'), 'system');
                        });
                }
            } catch (err) {
                nafcorpLog('Manual audio initialization error:', err);
                currentAudio = null;
                addMessage(t('audio_failed', 'Audio could not be played.'), 'system');
            }
        });

        wrap.append(btn);
        chatBox.append(wrap);
        chatBox.animate({ scrollTop: chatBox.prop('scrollHeight') }, 300);
    }

    function playTtsAudio(audioUrl) {
        if (!audioUrl || !enableTts) {
            return;
        }

        if (currentAudio) {
            currentAudio.pause();
            currentAudio = null;
        }

        try {
            currentAudio = new Audio(audioUrl);
            currentAudio.volume = 0.8;
            currentAudio.preload = 'auto';

            currentAudio.addEventListener('ended', function() {
                currentAudio = null;
            });

            currentAudio.addEventListener('error', function(e) {
                nafcorpLog('Audio playback error:', e);
                currentAudio = null;
                renderAudioPlaybackFallback(audioUrl);
            });

            const playPromise = currentAudio.play();

            if (playPromise !== undefined) {
                playPromise.catch(function(err) {
                    nafcorpLog('Audio autoplay prevented:', err);
                    currentAudio = null;
                    renderAudioPlaybackFallback(audioUrl);
                });
            }
        } catch (err) {
            nafcorpLog('Audio initialization error:', err);
            currentAudio = null;
            renderAudioPlaybackFallback(audioUrl);
        }
    }


function showTypingIndicator() {
        const typing = $(`
            <div class="nafcorp-typing" role="status" aria-label="${escapeHtml(t('assistant_typing', 'Assistant is typing'))}">
                <span></span>
                <span></span>
                <span></span>
            </div>
        `);
        chatBox.append(typing);
        chatBox.animate({
            scrollTop: chatBox.prop('scrollHeight')
        }, 300);
        return typing;
    }
    
    function setLoadingState(isLoading) {
        sendButton.prop('disabled', isLoading).toggleClass('loading', isLoading);
        inputBox.prop('disabled', isLoading);
        
        if (isLoading) {
            sendButton.attr('aria-busy', 'true');
        } else {
            sendButton.removeAttr('aria-busy');
        }
    }
    
    // ============================================
    // API COMMUNICATION
    // ============================================
    
    // ============================================

    let isSending = false;

    function sendMessage(text, extra) {

    if (!text || !text.trim()) return;

    // One message at a time: starter buttons and Enter can't double-send.
    if (isSending) return;

    text = text.trim();
    isSending = true;
    clearSuggestions();
    personBar.find('.nafcorp-person-hint').remove();

    addMessage(text, 'user');
    inputBox.val('');
    setLoadingState(true);

    const typingIndicator = showTypingIndicator();

    // Streamed answer text, shown in a bot bubble while the AI writes.
    let streamText = '';
    let streamNode = null;
    let streamFrame = 0;

    function paintStream() {
        streamFrame = 0;
        if (!streamNode) return;
        streamNode.html(formatAssistantMessage(streamText));
        chatBox.scrollTop(chatBox.prop('scrollHeight'));
    }

    function onDelta(piece) {
        streamText += piece;
        if (!streamNode) {
            typingIndicator.remove();
            streamNode = addMessage('', 'bot').addClass('is-streaming').attr('aria-busy', 'true');
        }
        if (!streamFrame) {
            streamFrame = (window.requestAnimationFrame || window.setTimeout)(paintStream);
        }
    }

    function onReset() {
        streamText = '';
        if (streamNode) streamNode.html('');
    }

    function dropStream() {
        if (streamNode) streamNode.remove();
        streamNode = null;
    }

    postChatStream($.extend({}, extra || {}, {
        action: 'nafcorp_chat_message',
        message: text
    }), onDelta, onReset)

    .done(function(response) {

    typingIndicator.remove();
    setLoadingState(false);
    isSending = false;
    streamFrame = 0;
    const streamed = streamNode;
    streamNode = null;
    if (streamed && !(response && response.success && response.data && !response.data.require_capture && response.data.flow !== 'team')) {
        streamed.remove();
    }

    if (response.success) {

        // ✅ Handle visitor capture FIRST (chat + form both)
        if (response.data && response.data.lang) setUiLanguage(response.data.lang);
        if (response.data && response.data.require_capture) {

            // show reply
            addMessage(response.data.reply, 'bot');

            // ✅ PLAY TTS ALSO IN CAPTURE FLOW
            if (response.data.audio_url) {
                playTtsAudio(response.data.audio_url);
            }

            // chat mode: stop (no modal)
            if (visitorCaptureEnabled && visitorCaptureMode === 'chat') {
                return;
            }

            // form mode: open modal
            if (visitorCaptureEnabled && visitorCaptureMode === 'form') {
                showVisitorCaptureModal();
                return;
            }

            return;
        }

        // A team member has the chat: no AI reply, their answer arrives by polling.
        if (response.data && response.data.flow === 'team') {
            setTeamMode(true);
            scheduleTeamPoll(1500);
            return;
        }

        // ✅ Normal success flow (a streamed bubble gets the final answer)
        let botMessage;
        if (streamed) {
            botMessage = streamed.removeClass('is-streaming').removeAttr('aria-busy')
                .html(formatAssistantMessage(response.data.reply));
            chatBox.animate({ scrollTop: chatBox.prop('scrollHeight') }, 300);
        } else {
            botMessage = addMessage(response.data.reply, 'bot');
        }
        addFeedbackButtons(botMessage, response.data.reply_id);
        renderSources(botMessage, response.data.sources);
        rememberChat(response.data.chat_ref);
        showSuggestions(botMessage, response.data.suggestions);
        if (response.data.lang) setUiLanguage(response.data.lang);
        renderStoreExtras(response.data);
        renderApptExtras(response.data);
        if (response.data && response.data.offer_person) offerPerson(response.data.offer_reason);
        if (response.data && response.data.offer_ticket) offerTicket('message');
        if (response.data && response.data.offer_call) offerTicket('call');
        scheduleTeamPoll(teamMode ? 1500 : 8000);

        if (response.data.audio_url) {
            playTtsAudio(response.data.audio_url);
        }

        // Form mode: the first question was answered, now the details form.
        if (response.data.capture_form && visitorCaptureEnabled && visitorCaptureMode === 'form') {
            showVisitorCaptureModal();
        }

        return;
    }

    // Generic error
    addMessage(
        (response.data && response.data.error)
            ? response.data.error
            : t('error_generic', 'An error occurred. Please try again.'),
        'system'
    );
})

    .fail(function(xhr) {

        typingIndicator.remove();
        setLoadingState(false);
        isSending = false;
        dropStream();

        let message = t('error_later', 'An error occurred. Please try again later.');

        if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) {
            message = xhr.responseJSON.data.error;
        } else if (xhr && xhr.responseText) {
            try {
                const parsed = JSON.parse(xhr.responseText);
                if (parsed && parsed.data && parsed.data.error) {
                    message = parsed.data.error;
                }
            } catch (e) {}
        } else if (xhr && xhr.status === 429) {
            message = t('too_many', 'Too many requests. Please wait.');
        }

        if (window.console && typeof window.console.error === 'function') {
            console.error('nafcorp_chat_message failed', xhr && xhr.status, xhr && xhr.responseText);
        }

        addMessage(message, 'system');

    });
}

    // ============================================
    // RATINGS: rate the chat (Bad / Okay / Good) and mark AI answers
    // helpful or not helpful. Built with text only, no HTML from the server.
    // ============================================
    const RATE_REASONS = ['wrong_answer', 'too_slow', 'no_person', 'not_understood', 'other'];
    const RATE_FALLBACK = {
        bad: 'Bad', okay: 'Okay', good: 'Good',
        wrong_answer: 'Wrong answer', too_slow: 'Too slow', no_person: "Couldn't reach a person",
        not_understood: "Didn't understand me", other: 'Other'
    };

    function sendRating(rate, data) {
        return postChatAjax($.extend({ action: 'nafcorp_chat_rate', conv: rate.conv, token: rate.token }, data));
    }

    function showRatingCard(rate) {
        if (!rate || !rate.conv || !rate.token) return;
        chatBox.find('.nafcorp-rate-card').remove();
        const question = String(rate.question || '').slice(0, 120);
        const card = $('<div class="nafcorp-rate-card" role="group"></div>').attr('aria-label', question);
        const scores = $('<div class="nafcorp-rate-scores"></div>');
        const skip = $('<button type="button" class="nafcorp-rate-skip"></button>').text(t('rate_skip', 'Skip'));

        function thanks() {
            card.empty().append($('<p class="nafcorp-rate-thanks" role="status"></p>').text(t('rate_thanks', 'Thanks for your feedback!')));
        }

        function showMore(score) {
            card.find('.nafcorp-rate-more').remove();
            const more = $('<div class="nafcorp-rate-more"></div>');
            more.append($('<p class="nafcorp-rate-sub"></p>').text(score === 'bad' ? t('rate_wrong_title', 'What went wrong?') : t('rate_better_title', 'What could be better?')));
            let reason = '';
            if (score === 'bad') {
                const chips = $('<div class="nafcorp-rate-reasons"></div>');
                RATE_REASONS.forEach(function(key) {
                    const chip = $('<button type="button" class="nafcorp-rate-reason" aria-pressed="false"></button>').text(t('rate_reason_' + key, RATE_FALLBACK[key]));
                    chip.on('click', function() {
                        reason = key;
                        chips.find('button').removeClass('is-selected').attr('aria-pressed', 'false');
                        chip.addClass('is-selected').attr('aria-pressed', 'true');
                    });
                    chips.append(chip);
                });
                more.append(chips);
            }
            const comment = $('<textarea class="nafcorp-rate-comment" rows="2" maxlength="500"></textarea>')
                .attr('placeholder', t('rate_comment', 'Tell us more (optional)'))
                .attr('aria-label', t('rate_comment', 'Tell us more (optional)'));
            const send = $('<button type="button" class="nafcorp-rate-send"></button>').text(t('form_send', 'Send'));
            send.on('click', function() {
                const text = String(comment.val() || '').trim().slice(0, 500);
                if (!reason && !text) {
                    thanks();
                    return;
                }
                send.prop('disabled', true);
                // A comment on its own keeps the rating (and reason) saved before.
                sendRating(rate, reason ? { score: score, reason: reason, comment: text } : { score: '', comment: text }).always(thanks);
            });
            more.append(comment, send);
            skip.before(more);
        }

        ['bad', 'okay', 'good'].forEach(function(score) {
            const button = $('<button type="button" class="nafcorp-rate-btn" aria-pressed="false"></button>')
                .attr('data-score', score)
                .text(t('rate_' + score, RATE_FALLBACK[score]));
            button.on('click', function() {
                scores.find('button').prop('disabled', true);
                sendRating(rate, { score: score })
                    .done(function(response) {
                        scores.find('button').prop('disabled', false);
                        if (!response || !response.success) return;
                        scores.find('button').removeClass('is-selected').attr('aria-pressed', 'false');
                        button.addClass('is-selected').attr('aria-pressed', 'true');
                        if (score === 'good') {
                            thanks();
                            return;
                        }
                        showMore(score);
                    })
                    .fail(function() {
                        scores.find('button').prop('disabled', false);
                    });
            });
            scores.append(button);
        });
        skip.on('click', function() {
            card.remove();
            inputBox.trigger('focus');
        });

        card.append($('<p class="nafcorp-rate-q"></p>').text(question), scores, skip);
        chatBox.append(card);
        chatBox.animate({ scrollTop: chatBox.prop('scrollHeight') }, 300);
    }

    const THUMB_UP_ICON = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 10v11H4a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h3Zm0 0 4-7a2.5 2.5 0 0 1 3 2.6L13.4 10H19a2 2 0 0 1 2 2.3l-1.2 7A2 2 0 0 1 17.8 21H7" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>';
    const THUMB_DOWN_ICON = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M17 14V3h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1h-3Zm0 0-4 7a2.5 2.5 0 0 1-3-2.6l.6-4.4H5a2 2 0 0 1-2-2.3l1.2-7A2 2 0 0 1 6.2 3H17" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>';

    // Pressing the chosen one again takes the mark back.
    // Web pages behind an answer, as numbered links (as in the app). Only
    // sources with a web link are sent to visitors; file names never are.
    function renderSources(messageNode, sources) {
        if (!messageNode || !messageNode.length || !Array.isArray(sources) || messageNode.find('.nafcorp-sources').length) return;
        const row = $('<div class="nafcorp-sources"></div>');
        let n = 0;
        sources.forEach(function (source) {
            const url = source && typeof source.url === 'string' ? source.url : '';
            if (!/^https?:\/\//i.test(url) || n >= 6) return;
            n++;
            const title = String(source.title || url).slice(0, 120);
            const label = t('source_n', 'Source %1$s: %2$s (opens in a new tab)').replace('%1$s', String(n)).replace('%2$s', title);
            $('<a class="nafcorp-source-link" target="_blank" rel="noopener noreferrer nofollow"></a>')
                .attr('href', url)
                .attr('title', title)
                .attr('aria-label', label)
                .text(String(n))
                .appendTo(row);
        });
        if (!n) return;
        row.prepend($('<span class="nafcorp-sources-label"></span>').text(t('sources', 'Sources')));
        messageNode.append(row);
    }

    function addFeedbackButtons(messageNode, replyId) {
        replyId = parseInt(replyId, 10) || 0;
        if (!config.replyFeedback || !replyId || !messageNode || messageNode.find('.nafcorp-feedback').length) return;
        let current = 'none';
        const row = $('<div class="nafcorp-feedback"></div>');
        function paint() {
            row.children().each(function() {
                const on = $(this).attr('data-rating') === current;
                $(this).toggleClass('is-selected', on).attr('aria-pressed', on ? 'true' : 'false');
            });
        }
        [['up', THUMB_UP_ICON, t('helpful', 'Helpful')], ['down', THUMB_DOWN_ICON, t('not_helpful', 'Not helpful')]].forEach(function(item) {
            const button = $('<button type="button" class="nafcorp-feedback-btn" aria-pressed="false"></button>')
                .attr('data-rating', item[0])
                .attr('title', item[2])
                .attr('aria-label', item[2])
                .html(item[1]);
            button.on('click', function() {
                const previous = current;
                current = current === item[0] ? 'none' : item[0];
                paint();
                postChatAjax({ action: 'nafcorp_chat_feedback', reply_id: replyId, rating: current })
                    .done(function(response) {
                        if (!response || !response.success) {
                            current = previous;
                            paint();
                        }
                    })
                    .fail(function() {
                        current = previous;
                        paint();
                    });
            });
            row.append(button);
        });
        messageNode.append(row);
    }

    // ============================================
    // TEAM REPLIES (Conversations inbox)
    // ============================================
    const TEAM_KEY = 'nafcorp_team_seen';
    let teamMode = false;
    let teamTimer = null;
    let teamBusy = false;

    function teamSeen() {
        try {
            const v = JSON.parse(window.sessionStorage.getItem(TEAM_KEY) || '{}');
            return { c: parseInt(v.c, 10) || 0, id: parseInt(v.id, 10) || 0 };
        } catch (e) {
            return { c: 0, id: 0 };
        }
    }

    function saveTeamSeen(c, id) {
        try {
            window.sessionStorage.setItem(TEAM_KEY, JSON.stringify({ c: c, id: id }));
        } catch (e) {}
    }

    const personBar = $('<div class="nafcorp-person-bar"></div>');
    const personLabel = () => (config && config.personLabel ? String(config.personLabel) : t('talk_to_person', 'Talk to a person'));
    const personBtn = $('<button type="button" class="nafcorp-person-btn"></button>').text(personLabel());
    const teamBanner = $('<div class="nafcorp-team-banner" role="status"></div>').text(t('with_team', 'You are chatting with our team.')).hide();
    const leaveBtn = $('<button type="button" class="nafcorp-person-btn nafcorp-leave-btn"></button>').text(t('leave_message', 'Leave a message'));
    const callBtn = $('<button type="button" class="nafcorp-person-btn nafcorp-call-btn"></button>').text(t('request_call', 'Request a call')).hide();
    personBar.append(personBtn, leaveBtn, callBtn);
    // AI Builder: "Continue on WhatsApp / Messenger / Instagram".
    const channelHosts = { whatsapp: 'https://wa.me/', messenger: 'https://m.me/', instagram: 'https://ig.me/m/' };
    let hasChannels = false;
    let whatsappDialog = null;
    let whatsappConsent = null;
    let whatsappSubmit = null;
    let whatsappFallback = null;
    let whatsappReturnFocus = null;
    function closeWhatsappDialog() {
        if (!whatsappDialog) return;
        whatsappDialog.attr('hidden', 'hidden');
        if (whatsappReturnFocus) $(whatsappReturnFocus).trigger('focus');
    }
    function showWhatsappDialog(trigger) {
        if (!whatsappDialog) {
            const suffix = Date.now();
            const titleId = 'nafcorp-whatsapp-title-' + suffix;
            whatsappDialog = $('<div class="nafcorp-whatsapp-dialog" role="dialog" aria-modal="true"></div>').attr('aria-labelledby', titleId);
            const card = $('<div class="nafcorp-whatsapp-dialog-card"></div>');
            const close = $('<button type="button" class="nafcorp-whatsapp-close" aria-label=""></button>').text('×').attr('aria-label', t('whatsapp_cancel', 'Cancel'));
            const title = $('<strong></strong>').attr('id', titleId).text(t('whatsapp_title', 'Continue on WhatsApp'));
            const description = $('<p class="nafcorp-whatsapp-description"></p>').text(t('whatsapp_consent_copy', 'A short summary and temporary reference will be added to a WhatsApp message. It is shared only if you send the message.'));
            const consentLabel = $('<label class="nafcorp-whatsapp-consent"></label>');
            whatsappConsent = $('<input type="checkbox">');
            consentLabel.append(whatsappConsent, $('<span></span>').text(t('whatsapp_consent_check', 'I agree to share this chat summary with the business through WhatsApp.')));
            const error = $('<p class="nafcorp-whatsapp-error" role="alert"></p>').hide();
            whatsappSubmit = $('<button type="button" class="nafcorp-whatsapp-submit"></button>').text(t('whatsapp_open', 'Open WhatsApp'));
            const cancel = $('<button type="button" class="nafcorp-whatsapp-cancel"></button>').text(t('whatsapp_cancel', 'Cancel'));
            whatsappFallback = $('<a class="nafcorp-whatsapp-fallback" target="_blank" rel="noopener noreferrer"></a>').text(t('whatsapp_fallback', 'WhatsApp is ready. Click to open it.')).hide();
            close.on('click', closeWhatsappDialog);
            cancel.on('click', closeWhatsappDialog);
            whatsappDialog.on('click', function(event) {
                if (event.target === this) closeWhatsappDialog();
            }).on('keydown', function(event) {
                if ('Escape' === event.key) {
                    event.preventDefault();
                    closeWhatsappDialog();
                } else if ('Tab' === event.key) {
                    const focusable = whatsappDialog.find('button:visible, a:visible, input:visible');
                    const first = focusable[0];
                    const last = focusable[focusable.length - 1];
                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault();
                        $(last).trigger('focus');
                    } else if (!event.shiftKey && document.activeElement === last) {
                        event.preventDefault();
                        $(first).trigger('focus');
                    }
                }
            });
            whatsappSubmit.on('click', function() {
                if (!whatsappConsent.is(':checked')) {
                    error.text(t('whatsapp_consent_required', 'Please agree before continuing on WhatsApp.')).show();
                    whatsappConsent.trigger('focus');
                    return;
                }
                const popup = window.open('about:blank', '_blank');
                if (popup) popup.opener = null;
                whatsappSubmit.prop('disabled', true).text(t('whatsapp_preparing', 'Preparing…'));
                whatsappFallback.hide().removeAttr('href');
                error.hide().text('');
                postChatAjax({ action: 'nafcorp_whatsapp_handoff', consent: '1' })
                    .done(function(response) {
                        const url = response && response.success && response.data ? String(response.data.url || '') : '';
                        if (!url) {
                            if (popup && !popup.closed) popup.close();
                            const message = response && response.data && response.data.error ? response.data.error : t('whatsapp_prepare_failed', 'Could not prepare WhatsApp. Please try again.');
                            error.text(message).show();
                            return;
                        }
                        if (popup && !popup.closed) {
                            popup.location.href = url;
                            closeWhatsappDialog();
                            addMessage(t('whatsapp_ready', 'WhatsApp is ready. Send the prefilled message to continue.'), 'system');
                            return;
                        }
                        whatsappSubmit.hide();
                        whatsappFallback.attr('href', url).show().trigger('focus');
                        error.text(t('whatsapp_popup_blocked', 'Your browser blocked the new tab. Use the link below to open WhatsApp.')).show();
                    })
                    .fail(function(xhr) {
                        if (popup && !popup.closed) popup.close();
                        const message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error
                            ? xhr.responseJSON.data.error
                            : t('whatsapp_prepare_failed', 'Could not prepare WhatsApp. Please try again.');
                        error.text(message).show();
                    })
                    .always(function() {
                        whatsappSubmit.prop('disabled', false).text(t('whatsapp_open', 'Open WhatsApp'));
                    });
            });
            whatsappFallback.on('click', closeWhatsappDialog);
            card.append(close, title, description, consentLabel, error, whatsappSubmit, whatsappFallback, cancel);
            whatsappDialog.append(card).attr('hidden', 'hidden');
            chatBox.after(whatsappDialog);
        }
        whatsappReturnFocus = trigger;
        whatsappConsent.prop('checked', false);
        whatsappSubmit.show();
        whatsappFallback.hide().removeAttr('href');
        whatsappDialog.find('.nafcorp-whatsapp-error').hide().text('');
        whatsappDialog.removeAttr('hidden');
        whatsappConsent.trigger('focus');
    }
    (Array.isArray(config.continueLinks) ? config.continueLinks : []).forEach(function(link) {
        const prefix = link && channelHosts[link.channel];
        if (!prefix || typeof link.url !== 'string' || link.url.indexOf(prefix) !== 0) return;
        if ('whatsapp' === link.channel) {
            personBar.append(
                $('<button type="button" class="nafcorp-person-btn nafcorp-channel-link"></button>')
                    .addClass('nafcorp-channel-whatsapp')
                    .text(String(link.label || t('whatsapp_title', 'Continue on WhatsApp')))
                    .on('click', function() { showWhatsappDialog(this); })
            );
        } else {
            personBar.append(
                $('<a class="nafcorp-person-btn nafcorp-channel-link" target="_blank" rel="noopener noreferrer"></a>')
                    .addClass('nafcorp-channel-' + link.channel)
                    .attr('href', link.url)
                    .text(String(link.label || ''))
            );
        }
        hasChannels = true;
    });
    chatBox.after(teamBanner);
    personBtn.toggle(!!config.personEnabled);
    leaveBtn.toggle(!!(config.ticketsEnabled && config.teamOffline));
    if (config.personEnabled || config.ticketsEnabled || hasChannels) {
        teamBanner.after(personBar);
    }
    personBar.toggle(!!(config.personEnabled || hasChannels || (config.ticketsEnabled && config.teamOffline)));

    // Leave a message / Request a call: a small form inside the chat.
    let ticketForm = null;
    function openTicketForm(kind) {
        if (!config.ticketsEnabled) return;
        if (ticketForm) ticketForm.remove();
        const isCall = kind === 'call';
        const uid = 'nafcorp-tf-' + Date.now();
        const field = function(name, label, type, required, attrs) {
            const wrap = $('<label class="nafcorp-ticket-field"></label>');
            wrap.append($('<span></span>').text(label));
            const input = type === 'textarea' ? $('<textarea rows="3"></textarea>') : $('<input>').attr('type', type);
            input.attr($.extend({ name: name, id: uid + '-' + name }, attrs || {}));
            if (required) input.attr('required', 'required');
            wrap.append(input);
            return wrap;
        };
        ticketForm = $('<form class="nafcorp-ticket-form" novalidate></form>').attr('aria-label', isCall ? t('request_call', 'Request a call') : t('leave_message', 'Leave a message'));
        if (!isCall && config.offlineText) {
            ticketForm.append($('<p class="nafcorp-ticket-intro"></p>').text(config.offlineText));
        }
        ticketForm.append(
            field('name', t('form_name', 'Your name'), 'text', true, { maxlength: 191, autocomplete: 'name' }),
            isCall ? field('phone', t('form_phone', 'Phone'), 'tel', true, { maxlength: 40, autocomplete: 'tel' }) : field('email', t('form_email', 'Email'), 'email', true, { maxlength: 191, autocomplete: 'email' }),
            isCall ? field('email', t('form_email_optional', 'Email (optional)'), 'email', false, { maxlength: 191, autocomplete: 'email' }) : field('phone', t('form_phone_optional', 'Phone (optional)'), 'tel', false, { maxlength: 40, autocomplete: 'tel' })
        );
        if (isCall) ticketForm.append(field('best_time', t('form_best_time', 'Best time to call (optional)'), 'text', false, { maxlength: 120 }));
        ticketForm.append(field('message', isCall ? t('form_call_about', 'What is it about?') : t('form_message', 'Your message'), 'textarea', true, { maxlength: 2000 }));
        const consent = $('<label class="nafcorp-ticket-consent"></label>');
        consent.append($('<input type="checkbox" name="consent" value="1" required>'), $('<span></span>').text(t('form_consent', 'I agree that this business may contact me about this conversation.')));
        const error = $('<p class="nafcorp-ticket-error" role="alert"></p>').hide();
        const send = $('<button type="submit" class="nafcorp-ticket-send"></button>').text(t('form_send', 'Send'));
        const cancel = $('<button type="button" class="nafcorp-ticket-cancel"></button>').text(t('form_cancel', 'Cancel'));
        ticketForm.append(consent, error, $('<div class="nafcorp-ticket-actions"></div>').append(cancel, send));
        chatBox.append(ticketForm);
        chatBox.scrollTop(chatBox[0].scrollHeight);
        ticketForm.find('[name="name"]').trigger('focus');
        cancel.on('click', function() { ticketForm.remove(); ticketForm = null; inputBox.trigger('focus'); });
        ticketForm.on('submit', function(e) {
            e.preventDefault();
            const data = { action: 'nafcorp_chat_ticket', kind: isCall ? 'call' : 'message' };
            ticketForm.find('input[name], textarea[name]').each(function() {
                data[this.name] = this.type === 'checkbox' ? (this.checked ? '1' : '') : String(this.value || '').trim();
            });
            if (!data.consent) {
                error.text(t('form_consent', 'I agree that this business may contact me about this conversation.')).show();
                return;
            }
            send.prop('disabled', true).text(t('form_sending', 'Sending…'));
            error.hide();
            postChatAjax(data)
                .done(function(response) {
                    if (response && response.success) {
                        ticketForm.remove();
                        ticketForm = null;
                        addMessage(response.data.message, 'bot');
                        callBtn.hide();
                    } else {
                        error.text((response && response.data && response.data.error) || t('try_again', 'Please try again.')).show();
                    }
                })
                .fail(function(xhr) {
                    const d = xhr && xhr.responseJSON && xhr.responseJSON.data;
                    error.text((d && d.error) || t('try_again', 'Please try again.')).show();
                    if (d && d.field) ticketForm.find('[name="' + d.field + '"]').trigger('focus');
                })
                .always(function() {
                    if (ticketForm) send.prop('disabled', false).text(t('form_send', 'Send'));
                });
        });
    }
    leaveBtn.on('click', function() { openTicketForm('message'); });
    callBtn.on('click', function() { openTicketForm('call'); });

    function offerTicket(kind) {
        if (teamMode || !config.ticketsEnabled) return;
        const btn = kind === 'call' ? callBtn : leaveBtn;
        btn.show();
        personBar.show().addClass('is-offered');
        window.setTimeout(function() { personBar.removeClass('is-offered'); }, 6000);
    }

    // A skill, or the chatbot by itself (could not answer, upset, asked,
    // a chosen topic), offered a person: show the button and draw the eye to it.
    function offerPerson(reason) {
        if (teamMode || !config.personEnabled) return;
        personBar.find('.nafcorp-person-hint').remove();
        if (reason) {
            personBar.prepend($('<span class="nafcorp-person-hint" role="status"></span>').text(t('offer_person_hint', 'Want to talk to a person?')));
        }
        personBar.show().addClass('is-offered');
        window.setTimeout(function() { personBar.removeClass('is-offered'); }, 6000);
    }

    function setTeamMode(on) {
        teamMode = !!on;
        teamBanner.toggle(teamMode);
        personBar.toggle(!teamMode && !!(config.personEnabled || hasChannels || (config.ticketsEnabled && (config.teamOffline || callBtn.is(':visible') || leaveBtn.is(':visible')))));
    }

    function addTeamMessage(m) {
        if (chatBox.find('[data-team-id="' + m.id + '"]').length) {
            return;
        }
        if (m.sender === 'system') {
            addMessage(m.body, 'system').attr('data-team-id', m.id);
            return;
        }
        const msg = addMessage(m.body, 'bot').addClass('agent').attr('data-team-id', m.id);
        msg.prepend($('<span class="nafcorp-agent-name"></span>').text((m.who || t('team_member', 'Team')) + ' · ' + t('team_member', 'Team')));
    }

    // "Sam is typing…" while the team writes a reply.
    let visitorTypedAt = 0;
    const agentTyping = $('<div class="nafcorp-agent-typing" role="status"></div>').hide();
    function showAgentTyping(name) {
        if (!teamMode || !name) {
            agentTyping.hide();
            return;
        }
        agentTyping.text(t('is_typing', '%s is typing…').replace('%s', name));
        chatBox.append(agentTyping.show());
        chatBox.scrollTop(chatBox[0].scrollHeight);
    }
    inputBox.on('input', function() {
        if (!teamMode) return;
        if (!String(inputBox.val() || '').trim()) {
            visitorTypedAt = 0;
            return;
        }
        const first = Date.now() - visitorTypedAt > 5000;
        visitorTypedAt = Date.now();
        // Let the team see it soon, not only at the next regular poll.
        if (first && !teamBusy) scheduleTeamPoll(300);
    });

    function stopTeamPoll() {
        if (teamTimer) {
            window.clearTimeout(teamTimer);
            teamTimer = null;
        }
    }

    function scheduleTeamPoll(delay) {
        stopTeamPoll();
        teamTimer = window.setTimeout(pollTeam, delay);
    }

    function pollTeam() {
        teamTimer = null;
        if (teamBusy) {
            return;
        }
        // Closed chat and the AI answering: nothing to wait for.
        if (!isChatOpen && !teamMode) {
            return;
        }
        if (document.hidden) {
            scheduleTeamPoll(5000);
            return;
        }
        teamBusy = true;
        const seen = teamSeen();
        const typing = teamMode && Date.now() - visitorTypedAt < 5000 ? 1 : 0;
        postChatAjax({ action: 'nafcorp_chat_poll', conv: seen.c, after: seen.id, typing: typing })
            .done(function(response) {
                if (!response || !response.success) {
                    return;
                }
                const d = response.data || {};
                if (!d.conversation) {
                    setTeamMode(false);
                    if (d.closed) {
                        // The team closed the chat: say so once and ask for a rating.
                        saveTeamSeen(0, 0);
                        showAgentTyping('');
                        addMessage(t('team_closed', 'The team closed this chat. Write again any time.'), 'system');
                        showRatingCard(d.rate);
                    }
                    return;
                }
                (d.messages || []).forEach(addTeamMessage);
                showAgentTyping(d.typing || '');
                saveTeamSeen(d.conversation, d.lastId || 0);
                setTeamMode(!!d.team);
                scheduleTeamPoll(teamMode ? (isChatOpen ? 4000 : 10000) : 12000);
            })
            .fail(function() {
                scheduleTeamPoll(20000);
            })
            .always(function() {
                teamBusy = false;
            });
    }

    personBtn.on('click', function() {
        personBtn.prop('disabled', true);
        postChatAjax({ action: 'nafcorp_chat_person' })
            .done(function(response) {
                if (response && response.success) {
                    addMessage(response.data.message, 'bot');
                    setTeamMode(true);
                    scheduleTeamPoll(2000);
                } else {
                    addMessage((response && response.data && response.data.error) || t('try_again', 'Please try again.'), 'system');
                }
            })
            .fail(function(xhr) {
                const d = xhr && xhr.responseJSON && xhr.responseJSON.data;
                // The team went offline: offer to leave a message instead.
                if (d && d.offline && config.ticketsEnabled) {
                    addMessage(d.error, 'bot');
                    personBtn.hide();
                    offerTicket('message');
                    openTicketForm('message');
                    return;
                }
                addMessage((d && d.error) || t('try_again', 'Please try again.'), 'system');
            })
            .always(function() {
                personBtn.prop('disabled', false);
            });
    });

    document.addEventListener('visibilitychange', function() {
        if (!document.hidden && (isChatOpen || teamMode) && !teamTimer && !teamBusy) {
            pollTeam();
        }
    });

    // ============================================
    // EVENT HANDLERS
    // ============================================
    
    // Send button
    sendButton.on('click', function() {
        const text = inputBox.val().trim();
        if (text) {
            sendMessage(text);
        }
    });
    
    // Enter key to send
    inputBox.on('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendButton.click();
        }
        });
    
    // Theme toggle
    themeButton.on('click', function() {
        isDarkMode = !isDarkMode;
        chatWidget.toggleClass('light-mode', !isDarkMode);
        try {
            window.localStorage.setItem(THEME_KEY, isDarkMode ? 'dark' : 'light');
        } catch (e) {}
    });
    
    // Reset chat
    // ============================================
    // YOUR CHATS (past chats, kept in this browser)
    // ============================================

    const CHATS_KEY = 'nafcorp_chats_v1';
    let currentChatId = 0;
    let chatListView = 'active';
    const pendingChatActions = {};

    function storedChats() {
        try {
            const list = JSON.parse(window.localStorage.getItem(CHATS_KEY) || '[]');
            return Array.isArray(list) ? list.filter(function(c) {
                return c && parseInt(c.id, 10) > 0 && /^[a-f0-9]{32}$/.test(String(c.token || ''));
            }).slice(0, 20) : [];
        } catch (e) {
            return [];
        }
    }

    function saveChats(list) {
        try { window.localStorage.setItem(CHATS_KEY, JSON.stringify(list.slice(0, 20))); } catch (e) { /* storage blocked */ }
    }

    // A chat the server signed for this browser goes to the top of the list.
    function rememberChat(ref) {
        if (!config.chatListEnabled || !ref || !(parseInt(ref.id, 10) > 0) || !/^[a-f0-9]{32}$/.test(String(ref.token || ''))) return;
        const id = parseInt(ref.id, 10);
        currentChatId = id;
        const list = storedChats();
        const old = list.filter(function(c) { return parseInt(c.id, 10) === id; })[0] || {};
        saveChats([{ id: id, token: ref.token, title: old.title || '' }].concat(list.filter(function(c) { return parseInt(c.id, 10) !== id; })));
    }

    const chatsButton = $('<button type="button" class="nafcorp-chats-btn"></button>')
        .attr({ 'aria-label': t('your_chats', 'Your chats'), title: t('your_chats', 'Your chats'), 'aria-expanded': 'false' })
        .html('<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>');
    const chatsPanel = $('<div class="nafcorp-chats-panel" role="region" hidden></div>').attr('aria-label', t('your_chats', 'Your chats'));
    if (config.chatListEnabled) {
        chatWidget.find('.nafcorp-chat-header').append(chatsButton);
        chatWidget.append(chatsPanel);
    }

    function closeChats() {
        chatsPanel.attr('hidden', true);
        chatsButton.attr('aria-expanded', 'false').trigger('focus');
    }

    function renderChats(rows, knownIds) {
        const list = storedChats();
        const titles = {};
        list.forEach(function(c) { titles[parseInt(c.id, 10)] = String(c.title || ''); });
        const alive = {};
        (knownIds || []).forEach(function(id) { alive[parseInt(id, 10)] = true; });
        saveChats(list.filter(function(c) { return alive[parseInt(c.id, 10)]; }));

        const isTrash = chatListView === 'trash';
        const head = $('<div class="nafcorp-chats-head"></div>').append(
            $('<strong></strong>').text(isTrash ? t('trash_title', 'Trash') : t('your_chats', 'Your chats')),
            $('<button type="button" class="nafcorp-chats-view-toggle"></button>')
                .text(isTrash ? t('back_to_chats', 'Back to chats') : t('view_chat_trash', 'View trash'))
                .attr('aria-label', isTrash ? t('back_to_chats', 'Back to chats') : t('view_chat_trash', 'View trash'))
                .on('click', function() {
                    chatListView = isTrash ? 'active' : 'trash';
                    loadChats();
                }),
            $('<button type="button" class="nafcorp-chats-new"></button>').toggle(!isTrash).text('+ ' + t('new_chat', 'New chat')).on('click', function() {
                closeChats();
                resetButton.trigger('click');
            }),
            $('<button type="button" class="nafcorp-chats-close">&times;</button>').attr('aria-label', t('close_list', 'Close list')).on('click', closeChats)
        );
        const ul = $('<ul class="nafcorp-chats-list"></ul>');
        rows.forEach(function(r) {
            const ref = list.filter(function(c) { return parseInt(c.id, 10) === r.id; })[0];
            const li = $('<li class="nafcorp-chats-item"></li>')
                .toggleClass('is-current', !isTrash && r.id === currentChatId)
                .toggleClass('is-trash', isTrash);
            const open = $('<button type="button" class="nafcorp-chats-open"></button>')
                .append($('<span class="nafcorp-chats-title"></span>').text(titles[r.id] || r.title))
                .append($('<span class="nafcorp-chats-date"></span>').text(!isTrash && r.id === currentChatId ? t('current_chat', 'Current') : r.at));
            if (isTrash) {
                open.prop('disabled', true);
                const restore = $('<button type="button" class="nafcorp-chats-action"></button>').text(t('restore_chat', 'Restore'));
                const erase = $('<button type="button" class="nafcorp-chats-action is-danger"></button>').text(t('delete_chat_permanently', 'Delete for good'));
                restore.on('click', function() { changeChatState('restore', r.id, ref); });
                erase.on('click', function() {
                    if (window.confirm(t('delete_chat_permanently_confirm', 'Delete this chat from your chat history for good? The business keeps its copy.'))) {
                        changeChatState('delete', r.id, ref);
                    }
                });
                ul.append(li.append(open, restore, erase));
            } else {
                open.on('click', function() { openChat(r.id); });
                const rename = $('<button type="button" class="nafcorp-chats-icon">&#9998;</button>').attr('aria-label', t('rename_chat', 'Rename')).attr('title', t('rename_chat', 'Rename'));
                const remove = $('<button type="button" class="nafcorp-chats-icon">&times;</button>').attr('aria-label', t('remove_chat', 'Move to trash')).attr('title', t('remove_chat', 'Move to trash'));
                rename.on('click', function() {
                    const input = $('<input type="text" class="nafcorp-chats-rename" maxlength="60">').val(titles[r.id] || r.title).attr('aria-label', t('rename_chat', 'Rename'));
                    open.replaceWith(input);
                    input.trigger('focus').trigger('select');
                    function done(save) {
                        const value = String(input.val() || '').trim().slice(0, 60);
                        if (save) {
                            saveChats(storedChats().map(function(c) {
                                if (parseInt(c.id, 10) === r.id) c.title = value;
                                return c;
                            }));
                        }
                        loadChats();
                    }
                    input.on('keydown', function(e) {
                        if (e.key === 'Enter') { e.preventDefault(); done(true); }
                        if (e.key === 'Escape') { e.preventDefault(); done(false); }
                    }).on('blur', function() { done(true); });
                });
                remove.on('click', function() {
                    if (!window.confirm(t('remove_chat_confirm', 'Move this chat to Trash? You can restore it within 30 days. The business keeps its copy.'))) return;
                    changeChatState('trash', r.id, ref);
                });
                ul.append(li.append(open, rename, remove));
            }
        });
        chatsPanel.empty().append(head);
        chatsPanel.append(rows.length ? ul : $('<p class="nafcorp-chats-empty"></p>').text(isTrash ? t('trash_empty', 'Trash is empty.') : t('no_chats', 'No past chats yet.')));
        chatsPanel.append($('<p class="nafcorp-chats-note"></p>').text(isTrash ? t('trash_note', 'Chats stay in Trash for 30 days. The business keeps its copy.') : t('chats_note', 'Kept in this browser only.')));
    }

    function showChatListError() {
        chatsPanel.find('.nafcorp-chats-error').remove();
        chatsPanel.prepend($('<p class="nafcorp-chats-error" role="alert"></p>').text(t('chat_list_action_failed', 'Could not update your chats. Please try again.')));
    }

    function changeChatState(action, id, ref) {
        if (!ref) {
            showChatListError();
            return;
        }
        const requestKey = action + ':' + id;
        if (pendingChatActions[requestKey]) return;
        pendingChatActions[requestKey] = true;
        postChatAjax({ action: 'nafcorp_chat_list', op: action, id: id, token: ref.token })
            .done(function(response) {
                if (!response || !response.success) {
                    showChatListError();
                    return;
                }
                if ('delete' === action) {
                    saveChats(storedChats().filter(function(c) { return parseInt(c.id, 10) !== id; }));
                }
                if ('trash' === action && currentChatId === id) {
                    resetButton.trigger('click');
                }
                loadChats();
            })
            .fail(showChatListError)
            .always(function() { delete pendingChatActions[requestKey]; });
    }

    function loadChats(again) {
        const refs = storedChats().map(function(c) { return { id: parseInt(c.id, 10), token: c.token }; });
        postChatAjax({ action: 'nafcorp_chat_list', op: 'list', view: chatListView, refs: JSON.stringify(refs) })
            .done(function(response) {
                if (!response || !response.success) {
                    showChatListError();
                    return;
                }
                if (response.data.current) {
                    const known = refs.some(function(c) { return c.id === parseInt(response.data.current.id, 10); });
                    rememberChat(response.data.current);
                    if (!known && !again) { loadChats(true); return; }
                }
                renderChats(response.data.chats || [], response.data.known || []);
            })
            .fail(showChatListError);
    }

    function openChat(id) {
        const ref = storedChats().filter(function(c) { return parseInt(c.id, 10) === id; })[0];
        if (!ref) return;
        postChatAjax({ action: 'nafcorp_chat_list', op: 'open', id: id, token: ref.token })
            .done(function(response) {
                if (!response || !response.success) {
                    addMessage(t('chat_unavailable', 'This chat is no longer available.'), 'system');
                    return;
                }
                const d = response.data;
                stopTeamPoll();
                setTeamMode(false);
                chatBox.find('.nafcorp-message, .nafcorp-typing, .nafcorp-starters').remove();
                (d.messages || []).forEach(function(m) {
                    if (m.role === 'team') {
                        addTeamMessage({ id: m.id, sender: 'agent', who: m.who, body: m.text });
                    } else {
                        addMessage(m.text, m.role === 'user' ? 'user' : 'bot');
                    }
                });
                rememberChat(d.ref);
                saveTeamSeen(id, d.lastId || 0);
                scheduleTeamPoll(500);
                closeChats();
                chatBox.scrollTop(chatBox.prop('scrollHeight'));
            })
            .fail(function() {
                addMessage(t('chat_unavailable', 'This chat is no longer available.'), 'system');
            });
    }

    chatsButton.on('click', function() {
        if (!chatsPanel.attr('hidden')) { closeChats(); return; }
        chatsPanel.removeAttr('hidden').empty().append($('<p class="nafcorp-chats-empty"></p>').text('…'));
        chatsButton.attr('aria-expanded', 'true');
        loadChats();
    });
    chatsPanel.on('keydown', function(e) {
        if (e.key === 'Escape' && !$(e.target).is('.nafcorp-chats-rename')) closeChats();
    });

    resetButton.on('click', function() {
        // Stop any playing audio
        if (currentAudio) {
            currentAudio.pause();
            currentAudio = null;
        }
        
        postChatAjax({
            action: 'nafcorp_ai_reset_chat'
        })
        .done(function(response) {
            if (response.success) {
                stopTeamPoll();
                setTeamMode(false);
                saveTeamSeen(0, 0);
                currentChatId = 0;
                personBar.removeClass('is-offered').find('.nafcorp-person-hint').remove();
                chatBox.find('.nafcorp-message').remove();
                chatBox.find('.nafcorp-typing').remove();
                chatBox.find('.nafcorp-starters').remove();
                addMessage(t('chat_reset', 'New chat started. How can I help you?'), "bot");
                // Re-render conversation starters
                setTimeout(renderConversationStarters, 300);
            } else {
                addMessage(t('chat_not_reset', 'A new chat could not be started. Please try again.'), 'system');
            }
        }).fail(function(xhr) {
            // For example the limit of 3 new chats in 5 minutes (429).
            let message = t('chat_not_reset', 'A new chat could not be started. Please try again.');
            if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) {
                message = xhr.responseJSON.data.error;
            }
            addMessage(message, 'system');
        });
    });
    
    // Export chat
    exportButton.on('click', function() {
        postChatAjax({
            action: 'nafcorp_ai_export_chat'
        })
        .done(function(response) {
            if (response.success) {
                const exportData = {
                    exported_at: new Date().toISOString(),
                    conversation: response.data.conversation
                };
                
                const blob = new Blob([JSON.stringify(exportData, null, 2)], { type: 'application/json' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `chat-export-${Date.now()}.json`;
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(url);
                
                addMessage(t('chat_exported', 'Chat exported.'), "system");
            }
        });
    });
    
    // ============================================
    // RESPONSIVE HANDLING
    // ============================================
    
    function handleResize() {
        const isMobile = $(window).width() < 480;
        chatWidget.toggleClass('nafcorp-mobile', isMobile);
    }
    
    $(window).on('resize', handleResize);
    handleResize();

    // ============================================
    // VISITOR CAPTURE (POPUP FORM MODE)
    // ============================================

    let visitorCaptureModal = null;
    let visitorCaptureActive = false;

    function setChatInputEnabled(on) {
        const enabled = !!on;
        inputBox.prop('disabled', !enabled);
        sendButton.prop('disabled', !enabled);
    }

    // Lead form report: count "shown" and "started typing" once per visit.
    function captureEventOnce(name) {
        try {
            const key = 'nafcorp_' + name;
            if (window.sessionStorage.getItem(key)) return;
            window.sessionStorage.setItem(key, '1');
        } catch (e) { /* no storage: count anyway */ }
        storeEvent(name);
    }

    function showVisitorCaptureModal() {
        if (!visitorCaptureModal) return;
        captureEventOnce('capture_shown');
        visitorCaptureActive = true;
        visitorCaptureModal.addClass('active');
        setChatInputEnabled(false);
        // Keep focus inside modal
        setTimeout(() => {
            visitorCaptureModal.find('#nafcorp-vc-name').focus();
        }, 100);
    }

    function hideVisitorCaptureModal() {
        if (!visitorCaptureModal) return;
        visitorCaptureActive = false;
        visitorCaptureModal.removeClass('active');
        setChatInputEnabled(true);
        setTimeout(() => inputBox.focus(), 50);
    }

    // Create modal (only when enabled + form mode)
    if (visitorCaptureEnabled && visitorCaptureMode === 'form') {
        visitorCaptureModal = $(
            `<div class="nafcorp-visitor-capture-modal" role="dialog" aria-label="${escAttr(t('visitor_details_form', 'Visitor details form'))}" aria-modal="true">
                <h4 class="nafcorp-modal-title">${escapeHtml(t('visitor_details', 'Visitor Details'))}</h4>
                <p class="nafcorp-modal-text">${escapeHtml(visitorCapturePrompt)}</p>
                <input type="text" id="nafcorp-vc-name" placeholder="${escAttr(t('your_name', 'Your name'))}"
                       class="nafcorp-modal-input" autocomplete="name">

                <input type="email" id="nafcorp-vc-email" placeholder="${escAttr(t('email_address', 'Email address'))}"
                       class="nafcorp-modal-input" autocomplete="email">

                <input type="tel" id="nafcorp-vc-phone" placeholder="${escAttr(t('phone_number_optional', 'Phone number (optional)'))}"
                       class="nafcorp-modal-input" autocomplete="tel">

                <div class="nafcorp-modal-btns">
                    <button type="button" class="nafcorp-modal-btn confirm">${escapeHtml(t('submit', 'Submit'))}</button>
                </div>
            </div>`
        );
        $('#nafcorp-chat-widget').append(visitorCaptureModal);
        visitorCaptureModal.find('input').on('input', function() { captureEventOnce('capture_started'); });

        visitorCaptureModal.find('.confirm').on('click', function() {
            const name = String($('#nafcorp-vc-name').val() || '').trim();
            const email = String($('#nafcorp-vc-email').val() || '').trim();
            const phone = String($('#nafcorp-vc-phone').val() || '').trim();

            // Very light validation to reduce server round-trips
            if (!name) {
                alert(t('name_required', 'Please enter your name.'));
                $('#nafcorp-vc-name').focus().css('border-color', '#ff3366');
                return;
            }
            if (!email || !email.includes('@')) {
                alert(t('email_required', 'Please enter a valid email.'));
                $('#nafcorp-vc-email').focus().css('border-color', '#ff3366');
                return;
            }
            const digits = phone.replace(/\D/g, '');
            if (phone && digits.length < 7) {
                alert(t('phone_invalid', 'Please enter a valid phone number or leave the field blank.'));
                $('#nafcorp-vc-phone').focus().css('border-color', '#ff3366');
                return;
            }

            // Lock UI while submitting
            visitorCaptureModal.find('button').prop('disabled', true);

            postChatAjax({
                action: 'nafcorp_visitor_capture_submit',
                name: name,
                email: email,
                phone: phone
            })
            .done(function(resp) {
                visitorCaptureModal.find('button').prop('disabled', false);
                if (resp && resp.success) {
                    hideVisitorCaptureModal();
                    // The form opens after the first answer, so only confirm the save.
                    addMessage(t('details_saved', 'Thank you! Your details are saved.'), 'bot');
                } else {
                    const err = (resp && resp.data && resp.data.error) ? resp.data.error : t('details_failed', 'Could not save your details. Please try again.');
                    alert(err);
                    showVisitorCaptureModal();
                }
            })
            .fail(function(xhr) {
                visitorCaptureModal.find('button').prop('disabled', false);

                let message = t('connection_error', 'Connection error. Please try again.');

                if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) {
                    message = xhr.responseJSON.data.error;
                } else if (xhr && xhr.responseText) {
                    try {
                        const parsed = JSON.parse(xhr.responseText);
                        if (parsed && parsed.data && parsed.data.error) {
                            message = parsed.data.error;
                        }
                    } catch (e) {}
                } else if (xhr && xhr.status === 429) {
                    message = t('too_many', 'Too many requests. Please wait.');
                }

                if (window.console && typeof window.console.error === 'function') {
                    console.error('nafcorp_visitor_capture_submit failed', xhr && xhr.status, xhr && xhr.responseText);
                }

                alert(message);
                showVisitorCaptureModal();
            });
        });
    }

    // ============================================
    // EMAIL MODAL & END CHAT LOGIC
    // ============================================

    // 1. Create and Append Modal
    const emailModal = $(`
        <div class="nafcorp-email-modal">
            <h4 class="nafcorp-modal-title">${escapeHtml(t('chat_transcript', 'Chat Transcript'))}</h4>
            <p class="nafcorp-modal-text">
                ${escapeHtml(t('transcript_help', 'Enter your email address if you want a copy of this conversation. A copy may also go to the business.'))}
            </p>

            <input
                type="email"
                id="nafcorp-visitor-email"
                placeholder="name@example.com"
                class="nafcorp-modal-input"
                autocomplete="email"
            />

            <div class="nafcorp-modal-btns">
                <button type="button" class="nafcorp-modal-btn confirm">${escapeHtml(t('send_now', 'Send Now'))}</button>
                <button type="button" class="nafcorp-modal-btn cancel">${escapeHtml(t('cancel', 'Cancel'))}</button>
            </div>
        </div>
    `);
    
    // Mount modal to chat widget
    $('#nafcorp-chat-widget').append(emailModal);

    // 2. Handle End Chat Click (Delegated Event for Dynamic Elements)
    $(document).on('click', '#nafcorp-end-chat-btn', function(e) {
        e.preventDefault();
        emailModal.addClass('active');
    });

    // 3. Modal Actions
    // Close Modal
    emailModal.find('.cancel').on('click', function() {
        emailModal.removeClass('active');
    });

    // Send Email & Reset
    emailModal.find('.confirm').on('click', function() {
        const userEmail = $('#nafcorp-visitor-email').val().trim();

        if (userEmail !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(userEmail)) {
            alert(t('email_invalid', 'Please enter a valid email address or leave the field blank.'));
            $('#nafcorp-visitor-email').focus().css('border-color', '#ff3366');
            return;
        }

        emailModal.removeClass('active');

        if (userEmail !== '') {
            addMessage(t('ending_chat_email', 'Ending chat and sending the transcript to %s.').replace('%s', userEmail), 'system');
        } else {
            addMessage(t('ending_chat', 'Ending chat.'), 'system');
        }

        postChatAjax({
            action: 'nafcorp_ai_end_chat',
            visitor_email: userEmail
        }).done(function(response) {
            if (response && response.success && response.data) {
                stopTeamPoll();
                setTeamMode(false);
                saveTeamSeen(0, 0);
                // The ended chat is no longer "Current" in Your chats, and the
                // person bar starts fresh (same as New chat).
                currentChatId = 0;
                personBar.removeClass('is-offered').find('.nafcorp-person-hint').remove();
                // Clear first, then confirm, so the confirmation stays visible.
                chatBox.empty();

                addMessage(response.data.message || t('chat_ended', 'Chat ended.'), 'system');
                showRatingCard(response.data.rate);

                if (response.data.opening) {
                    setTimeout(function() {
                        addMessage(response.data.opening, 'bot');
                        setTimeout(renderConversationStarters, 300);
                    }, 250);
                }
            } else {
                addMessage(t('chat_not_ended', 'Chat could not be ended. Please try again.'), 'system');
            }
        }).fail(function(xhr) {
            let message = t('chat_not_ended', 'Chat could not be ended. Please try again.');
            if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) {
                message = xhr.responseJSON.data.error;
            }
            addMessage(message, 'system');
        });
    });
    
    // ============================================
    // VISITOR LANGUAGE: the buttons, forms and rating card follow the
    // language the visitor writes in (14 languages), starting from the
    // browser's language. The words come from the site, once per language.
    // ============================================
    const VISITOR_LANGS = ['en', 'es', 'fr', 'de', 'pt', 'it', 'id', 'vi', 'ar', 'bn', 'hi', 'zh', 'ja', 'ko'];
    const siteLang = String(config.siteLang || 'en').toLowerCase().slice(0, 2);
    const labelCache = {};
    let uiLang = siteLang;

    function relabelWidget() {
        personBtn.text(personLabel());
        leaveBtn.text(t('leave_message', 'Leave a message'));
        callBtn.text(t('request_call', 'Request a call'));
        teamBanner.text(t('with_team', 'You are chatting with our team.'));
        inputBox.attr('placeholder', t('type_your_message', 'Type your message...'));
        chatBox.find('.nafcorp-feedback-btn').each(function() {
            const label = $(this).attr('data-rating') === 'up' ? t('helpful', 'Helpful') : t('not_helpful', 'Not helpful');
            $(this).attr('title', label).attr('aria-label', label);
        });
    }

    function setUiLanguage(lang) {
        lang = String(lang || '').toLowerCase().slice(0, 2);
        if (VISITOR_LANGS.indexOf(lang) === -1 || lang === uiLang) return;
        uiLang = lang;
        if (lang === siteLang) {
            uiLabels = null;
            relabelWidget();
            return;
        }
        if (labelCache[lang]) {
            uiLabels = labelCache[lang];
            relabelWidget();
            return;
        }
        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'nafcorp_widget_labels',
                lang: lang,
                visitor_token: config.visitor_token || '',
                page_path: config.pagePath || ''
            }
        })
            .done(function(response) {
                if (!response || !response.success || !response.data || typeof response.data.labels !== 'object') return;
                labelCache[lang] = response.data.labels;
                if (uiLang === lang) {
                    uiLabels = labelCache[lang];
                    relabelWidget();
                }
            });
    }

    try {
        setUiLanguage((navigator.languages && navigator.languages[0]) || navigator.language || '');
    } catch (e) {}

    // ============================================
    // INITIALIZATION COMPLETE
    // ============================================
    
    nafcorpLog('Plug ChatBot widget initialized');
});
