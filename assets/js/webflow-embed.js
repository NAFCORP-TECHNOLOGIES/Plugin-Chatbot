(function() {
    'use strict';

    const tag = document.currentScript;
    if (!tag || window.nafcorpWebflowEmbedLoaded) return;
    window.nafcorpWebflowEmbedLoaded = true;

    const endpoint = String(tag.getAttribute('data-endpoint') || '');
    const key = String(tag.getAttribute('data-key') || '');
    let endpointUrl;
    try {
        endpointUrl = new URL(endpoint, window.location.href);
    } catch (error) {
        console.error('Plug ChatBot embed: invalid WordPress endpoint.');
        return;
    }
    if (endpointUrl.protocol !== 'https:' || !/^[a-f0-9]{64}$/.test(key)) {
        console.error('Plug ChatBot embed: use the HTTPS embed code from the Plug ChatBot AI Builder.');
        return;
    }

    const storageKey = 'nafcorp_webflow_' + key + '_' + window.location.origin;
    let visitorToken = '';
    try {
        visitorToken = window.localStorage.getItem(storageKey) || '';
    } catch (error) {
        console.warn('Plug ChatBot embed: browser storage is unavailable; this chat may not be remembered after a reload.');
    }

    const configRequest = new URLSearchParams({
        action: 'nafcorp_webflow_config',
        key: key,
        page_path: window.location.pathname
    });
    if (visitorToken) configRequest.set('visitor_token', visitorToken);

    function loadScript(src) {
        return new Promise(function(resolve, reject) {
            const script = document.createElement('script');
            script.src = src;
            script.onload = resolve;
            script.onerror = function() { reject(new Error('Could not load chatbot script.')); };
            document.head.appendChild(script);
        });
    }

    function start(config) {
        if (!config || !config.settings || !config.ai || !config.script_url || !config.style_url || !config.settings.visitor_token) {
            throw new Error('The WordPress site returned an incomplete chatbot configuration.');
        }
        try {
            window.localStorage.setItem(storageKey, config.settings.visitor_token);
        } catch (error) {
            console.warn('Plug ChatBot embed: browser storage is unavailable; this chat may not be remembered after a reload.');
        }

        function isHttpsUrl(value) {
            try {
                return new URL(value, endpointUrl).protocol === 'https:';
            } catch (error) {
                return false;
            }
        }
        if (!isHttpsUrl(config.jquery_url) || !isHttpsUrl(config.script_url) || !isHttpsUrl(config.style_url)) {
            throw new Error('The WordPress site returned an insecure asset URL. Use HTTPS for the WordPress site.');
        }

        const style = document.createElement('link');
        style.rel = 'stylesheet';
        style.href = config.style_url;
        document.head.appendChild(style);

        const wrapper = document.createElement('div');
        wrapper.id = 'nafcorp-ai-intake-wrapper';
        document.body.appendChild(wrapper);
        window.nafcorpSettings = config.settings;
        window.nafcorpAI = config.ai;

        const ready = window.jQuery ? Promise.resolve() : loadScript(config.jquery_url);
        return ready.then(function() {
            return loadScript(config.script_url);
        });
    }

    fetch(endpointUrl.toString(), {
        method: 'POST',
        credentials: 'omit',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
        },
        body: configRequest.toString(),
        mode: 'cors'
    })
        .then(function(response) {
            if (!response.ok) throw new Error('The WordPress site rejected this website address (' + response.status + ').');
            return response.json();
        })
        .then(function(response) {
            if (!response || !response.success) {
                const message = response && response.data && response.data.error;
                throw new Error(message || 'The WordPress site could not configure this chatbot.');
            }
            return start(response.data);
        })
        .catch(function(error) {
            console.error('Plug ChatBot embed:', error.message || error);
        });
})();
