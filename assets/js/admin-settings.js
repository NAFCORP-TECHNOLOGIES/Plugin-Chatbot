(function () {
    'use strict';

    var config = window.nafcorpAdminPage || {};
    var ajaxUrl = config.ajaxUrl || window.ajaxurl || '';
    // Texts come translated from PHP (nafcorpAdminPage.strings); English is the fallback.
    var strings = config.strings || {};
    function L(key, fallback) {
        return strings[key] || fallback;
    }

    function qs(selector, context) {
        return (context || document).querySelector(selector);
    }

    function qsa(selector, context) {
        return Array.prototype.slice.call((context || document).querySelectorAll(selector));
    }

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
        } else {
            callback();
        }
    }

    function setText(element, text) {
        if (element) {
            element.textContent = String(text || '');
        }
    }

    function formatBytes(bytes) {
        var value = Number(bytes || 0);
        if (!Number.isFinite(value) || value <= 0) {
            return '0 KB';
        }
        var units = ['B', 'KB', 'MB', 'GB'];
        var index = Math.min(Math.floor(Math.log(value) / Math.log(1024)), units.length - 1);
        return (value / Math.pow(1024, index)).toFixed(index === 0 ? 0 : 1) + ' ' + units[index];
    }

    function postAjax(action, payload, file) {
        if (!ajaxUrl) {
            return Promise.reject(new Error(L('ajax_missing', 'This page could not reach the server. Please reload the page.')));
        }

        var body = new FormData();
        body.append('action', action);
        body.append('nonce', String(config.kbNonce || ''));

        Object.keys(payload || {}).forEach(function (key) {
            body.append(key, String(payload[key]));
        });

        if (file) {
            body.append('knowledge_file', file, file.name);
        }

        return window.fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: body
        }).then(function (response) {
            if (!response.ok) {
                throw new Error(L('bad_response', 'The server returned an unexpected response.'));
            }
            return response.json();
        }).then(function (response) {
            if (!response || response.success !== true) {
                var error = response && response.data && response.data.error ? response.data.error : L('request_failed', 'The request could not be completed.');
                throw new Error(String(error));
            }
            return response.data || {};
        });
    }

    function initializeSettingsTabs() {
        var buttons = qsa('[data-nafcorp-tab]');
        var panels = qsa('[data-nafcorp-panel]');
        var lastTab = qs('#nafcorp-last-tab');

        if (!buttons.length || !panels.length) {
            return;
        }

        function activate(tab) {
            buttons.forEach(function (button) {
                var active = button.getAttribute('data-nafcorp-tab') === tab;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            panels.forEach(function (panel) {
                panel.classList.toggle('is-active', panel.getAttribute('data-nafcorp-panel') === tab);
            });
            if (lastTab) {
                lastTab.value = tab;
            }
            try {
                var currentUrl = new window.URL(window.location.href);
                currentUrl.searchParams.set('nafcorp_tab', tab);
                window.history.replaceState({}, '', currentUrl.toString());
            } catch (error) {
                // Browser history is optional; tab navigation still works without it.
            }
        }

        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                activate(button.getAttribute('data-nafcorp-tab'));
            });
        });
    }

    function initializeProviderSelection() {
        var radios = qsa('input[name="ai_provider"]');
        if (!radios.length) {
            return;
        }

        function apply(provider) {
            qsa('[data-provider-card]').forEach(function (card) {
                card.classList.toggle('is-selected', card.getAttribute('data-provider-card') === provider);
            });
            qsa('[data-openai-only]').forEach(function (element) {
                element.hidden = provider !== 'openai';
            });
            qsa('[data-grok-note]').forEach(function (element) {
                element.hidden = provider !== 'xai';
            });
            document.dispatchEvent(new window.CustomEvent('nafcorpProviderChanged', {
                detail: { provider: provider }
            }));
        }

        radios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (radio.checked) {
                    apply(radio.value === 'xai' ? 'xai' : 'openai');
                }
            });
        });

        var selected = radios.find(function (radio) { return radio.checked; });
        if (selected) {
            apply(selected.value === 'xai' ? 'xai' : 'openai');
        }
    }

    function initializeLivePreview() {
        var colorText = qs('#nafcorp-primary-color');
        var colorPicker = qs('#nafcorp-primary-color-picker');
        var nameInput = qs('#nafcorp-bot-name');
        var messageInput = qs('#nafcorp-opening-message');
        var positionInput = qs('#nafcorp-position');
        var ttsInput = qs('#nafcorp-enable-tts');
        var widget = qs('.nafcorp-preview-widget');
        var stage = qs('.nafcorp-preview-stage');
        var previewName = qs('#nafcorp-preview-name');
        var previewOpening = qs('#nafcorp-preview-opening');
        var previewStatusText = qs('#nafcorp-preview-status-text');

        if (!widget) {
            return;
        }

        function validHex(value) {
            return /^#[0-9a-f]{6}$/i.test(String(value || '').trim());
        }

        function updateColor(value, source) {
            var normalized = String(value || '').trim();
            if (!validHex(normalized)) {
                return;
            }
            widget.style.setProperty('--nafcorp-preview-color', normalized);
            if (source !== colorText && colorText) {
                colorText.value = normalized.toUpperCase();
            }
            if (source !== colorPicker && colorPicker) {
                colorPicker.value = normalized;
            }
        }

        function updateVoiceStatus(provider) {
            var selectedRadio = qs('input[name="ai_provider"]:checked');
            var selectedProvider = provider || (selectedRadio && selectedRadio.value === 'xai' ? 'xai' : 'openai');
            var voiceEnabled = selectedProvider === 'openai' && ttsInput && ttsInput.checked;
            setText(previewStatusText, voiceEnabled ? L('online_voice', 'Online · AI-generated voice') : L('online', 'Online'));
        }

        if (colorText) {
            colorText.addEventListener('input', function () { updateColor(colorText.value, colorText); });
            colorText.addEventListener('blur', function () {
                if (!validHex(colorText.value)) {
                    colorText.value = colorPicker ? colorPicker.value.toUpperCase() : '#1DFF85';
                }
                updateColor(colorText.value, colorText);
            });
        }
        if (colorPicker) {
            colorPicker.addEventListener('input', function () { updateColor(colorPicker.value, colorPicker); });
        }
        if (nameInput) {
            nameInput.addEventListener('input', function () {
                setText(previewName, nameInput.value.trim() || L('assistant', 'AI Assistant'));
            });
        }
        if (messageInput) {
            messageInput.addEventListener('input', function () {
                setText(previewOpening, messageInput.value.trim() || L('opening', 'Hello! How can I help you today?'));
            });
        }
        if (positionInput && stage) {
            positionInput.addEventListener('change', function () {
                stage.setAttribute('data-preview-position', positionInput.value);
            });
        }
        if (ttsInput) {
            ttsInput.addEventListener('change', function () { updateVoiceStatus(); });
        }
        document.addEventListener('nafcorpProviderChanged', function (event) {
            updateVoiceStatus(event && event.detail ? event.detail.provider : '');
        });

        updateVoiceStatus();
    }

    function initializeRangeOutput() {
        var range = qs('#nafcorp-temperature');
        var output = qs('#nafcorp-temperature-output');
        if (!range || !output) {
            return;
        }
        range.addEventListener('input', function () {
            output.textContent = Number(range.value).toFixed(1);
        });
    }

    function initializeKnowledgeBase() {
        var providerButtons = qsa('[data-kb-provider]');
        var filesContainer = qs('#nafcorp-kb-files');
        var statusContainer = qs('#nafcorp-kb-status');
        var showAll = qs('#nafcorp-kb-show-all');
        var refreshButton = qs('#nafcorp-kb-refresh');
        var fileInput = qs('#nafcorp-kb-file');
        var dropzone = qs('#nafcorp-kb-dropzone');
        var browseButton = qs('#nafcorp-kb-browse');
        var uploadButton = qs('#nafcorp-kb-upload');
        var uploadSummary = qs('#nafcorp-kb-upload-summary');
        var selectedName = qs('#nafcorp-kb-selected-name');
        var selectedSize = qs('#nafcorp-kb-selected-size');
        var fileSearch = qs('#nafcorp-kb-file-search');
        var codeInterpreter = qs('#nafcorp-kb-code-interpreter');
        var provider = String(config.selectedProvider || 'openai') === 'xai' ? 'xai' : 'openai';
        var selectedFile = null;
        var pollingTimer = null;
        var providerTools = config.providerTools || {};

        if (!filesContainer || !providerButtons.length) {
            return;
        }

        function status(message, tone) {
            statusContainer.textContent = '';
            if (!message) {
                return;
            }
            var box = document.createElement('div');
            box.className = 'nafcorp-callout ' + (tone === 'warning' ? 'is-warning' : 'is-info');
            var icon = document.createElement('span');
            icon.className = 'dashicons ' + (tone === 'warning' ? 'dashicons-warning' : 'dashicons-info-outline');
            icon.setAttribute('aria-hidden', 'true');
            var content = document.createElement('div');
            var paragraph = document.createElement('p');
            paragraph.textContent = message;
            content.appendChild(paragraph);
            box.appendChild(icon);
            box.appendChild(content);
            statusContainer.appendChild(box);
        }

        function setLoading() {
            filesContainer.textContent = '';
            var loader = document.createElement('div');
            loader.className = 'nafcorp-loading-state';
            var spinner = document.createElement('span');
            spinner.className = 'spinner is-active';
            loader.appendChild(spinner);
            loader.appendChild(document.createTextNode(L('loading_files', 'Loading your business files…')));
            filesContainer.appendChild(loader);
        }

        function updateProviderUI() {
            providerButtons.forEach(function (button) {
                var active = button.getAttribute('data-kb-provider') === provider;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            var tools = providerTools[provider] || {};
            if (fileSearch && typeof tools.fileSearch !== 'undefined') {
                fileSearch.checked = Boolean(tools.fileSearch);
            }
            if (codeInterpreter && typeof tools.codeInterpreter !== 'undefined') {
                codeInterpreter.checked = Boolean(tools.codeInterpreter);
            }
        }

        function fileStatus(file) {
            var statusValue = String(file.vs_status || file.status || '').toLowerCase();
            if (file.in_vs && (statusValue === 'completed' || statusValue === 'processed' || statusValue === 'ready')) {
                return { text: L('ready', 'Ready for answers'), className: 'is-ready' };
            }
            if (file.in_vs && (statusValue === 'failed' || statusValue === 'error')) {
                return { text: L('attention', 'Needs attention'), className: 'is-error' };
            }
            if (file.in_vs) {
                return { text: L('preparing', 'Preparing'), className: 'is-processing' };
            }
            return { text: L('unused', 'Not used in answers'), className: 'is-unused' };
        }

        function makeButton(label, className, handler) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = className;
            button.textContent = label;
            button.addEventListener('click', handler);
            return button;
        }

        function runFileAction(action, file, button) {
            var messages = {
                nafcorp_kb_attach_file: L('attaching', 'Adding the file to customer answers…'),
                nafcorp_kb_detach_file: L('detaching', 'Removing the file from customer answers…'),
                nafcorp_kb_delete_file: L('deleting', 'Deleting the file…')
            };
            button.disabled = true;
            status(messages[action] || L('updating', 'Updating the file…'), 'info');
            postAjax(action, { provider: provider, file_id: file.file_id }).then(function () {
                status(action === 'nafcorp_kb_delete_file' ? L('deleted', 'The file was deleted.') : L('updated', 'The file setting was updated.'), 'info');
                loadFiles();
            }).catch(function (error) {
                button.disabled = false;
                status(error.message, 'warning');
            });
        }

        function renderFiles(data) {
            var files = Array.isArray(data.files) ? data.files : [];
            filesContainer.textContent = '';
            // Tell the "All knowledge" overview how many files are in use.
            try {
                var used = files.filter(function (f) { return f.in_vs; });
                document.dispatchEvent(new CustomEvent('nafcorp-kb-files', { detail: {
                    used: used.length,
                    failed: used.filter(function (f) { return fileStatus(f).className === 'is-error'; }).map(function (f) { return String(f.file_name || L('business_file', 'Business file')); })
                } }));
            } catch (e) {}

            if (!files.length) {
                var empty = document.createElement('div');
                empty.className = 'nafcorp-empty-state';
                var icon = document.createElement('span');
                icon.className = 'dashicons dashicons-media-document';
                icon.setAttribute('aria-hidden', 'true');
                var heading = document.createElement('h2');
                heading.textContent = showAll && showAll.checked ? L('none_account', 'No files were found in this account') : L('none_yet', 'No business files are connected yet');
                var copy = document.createElement('p');
                copy.textContent = showAll && showAll.checked ? L('none_account_help', 'Upload a file here or check that the selected provider key has access to the expected account.') : L('none_yet_help', 'Upload a current service guide, FAQ, policy, price list, or support document to get started.');
                empty.appendChild(icon);
                empty.appendChild(heading);
                empty.appendChild(copy);
                filesContainer.appendChild(empty);
                return;
            }

            var list = document.createElement('div');
            list.className = 'nafcorp-kb-file-list';

            files.forEach(function (file) {
                var row = document.createElement('div');
                row.className = 'nafcorp-kb-file-row';

                var info = document.createElement('div');
                info.className = 'nafcorp-kb-file-info';
                var icon = document.createElement('span');
                icon.className = 'nafcorp-kb-file-icon';
                icon.innerHTML = '<span class="dashicons dashicons-media-document" aria-hidden="true"></span>';
                var details = document.createElement('div');
                details.className = 'nafcorp-kb-file-details';
                var name = document.createElement('strong');
                name.textContent = String(file.file_name || L('business_file', 'Business file'));
                name.title = name.textContent;
                var meta = document.createElement('div');
                meta.className = 'nafcorp-kb-file-meta';
                var size = document.createElement('span');
                size.textContent = String(file.size_str || formatBytes(file.size));
                var statusInfo = fileStatus(file);
                var badge = document.createElement('span');
                badge.className = 'nafcorp-kb-file-status ' + statusInfo.className;
                badge.textContent = statusInfo.text;
                meta.appendChild(size);
                meta.appendChild(badge);
                details.appendChild(name);
                details.appendChild(meta);
                info.appendChild(icon);
                info.appendChild(details);

                var actions = document.createElement('div');
                actions.className = 'nafcorp-kb-file-actions';
                if (file.in_vs) {
                    actions.appendChild(makeButton(L('stop_using', 'Stop using'), 'button button-small', function (event) {
                        runFileAction('nafcorp_kb_detach_file', file, event.currentTarget);
                    }));
                } else {
                    actions.appendChild(makeButton(L('use_for_answers', 'Use for answers'), 'button button-small', function (event) {
                        runFileAction('nafcorp_kb_attach_file', file, event.currentTarget);
                    }));
                }
                actions.appendChild(makeButton(L('delete', 'Delete'), 'button-link button-link-delete', function (event) {
                    if (window.confirm(L('delete_confirm', 'Delete this file from the connected AI account? This cannot be undone.'))) {
                        runFileAction('nafcorp_kb_delete_file', file, event.currentTarget);
                    }
                }));

                row.appendChild(info);
                row.appendChild(actions);
                list.appendChild(row);
            });

            filesContainer.appendChild(list);

            window.clearTimeout(pollingTimer);
            if (data.has_processing) {
                pollingTimer = window.setTimeout(loadFiles, 7000);
            }
        }

        function loadFiles() {
            window.clearTimeout(pollingTimer);
            setLoading();
            postAjax('nafcorp_kb_list_files', {
                provider: provider,
                show_all: showAll && showAll.checked ? '1' : '0'
            }).then(function (data) {
                renderFiles(data);
            }).catch(function (error) {
                filesContainer.textContent = '';
                var empty = document.createElement('div');
                empty.className = 'nafcorp-empty-state';
                var heading = document.createElement('h2');
                heading.textContent = L('load_failed', 'Business files could not be loaded');
                var copy = document.createElement('p');
                copy.textContent = error.message;
                empty.appendChild(heading);
                empty.appendChild(copy);
                filesContainer.appendChild(empty);
            });
        }

        function selectFile(file) {
            selectedFile = file || null;
            if (!selectedFile) {
                uploadSummary.hidden = true;
                return;
            }
            var allowed = /\.(pdf|txt|doc|docx|md|json)$/i.test(selectedFile.name || '');
            if (!allowed) {
                selectedFile = null;
                fileInput.value = '';
                uploadSummary.hidden = true;
                status(L('bad_type', 'Please choose a PDF, TXT, DOC, DOCX, MD, or JSON file.'), 'warning');
                return;
            }
            if (selectedFile.size > 10 * 1024 * 1024) {
                selectedFile = null;
                fileInput.value = '';
                uploadSummary.hidden = true;
                status(L('too_big', 'The selected file is larger than 10 MB.'), 'warning');
                return;
            }
            setText(selectedName, selectedFile.name);
            setText(selectedSize, formatBytes(selectedFile.size));
            uploadSummary.hidden = false;
            status('', 'info');
        }

        function uploadSelectedFile() {
            if (!selectedFile) {
                status(L('choose_file', 'Choose a file before uploading.'), 'warning');
                return;
            }
            uploadButton.disabled = true;
            uploadButton.textContent = L('uploading', 'Uploading…');
            status(L('uploading_status', 'Uploading and preparing the file for customer answers…'), 'info');
            postAjax('nafcorp_kb_upload_file', { provider: provider }, selectedFile).then(function () {
                selectedFile = null;
                fileInput.value = '';
                uploadSummary.hidden = true;
                uploadButton.disabled = false;
                uploadButton.textContent = L('upload_button', 'Upload business file');
                status(L('uploaded', 'The file was uploaded. It may take a short time before it is ready for answers.'), 'info');
                loadFiles();
            }).catch(function (error) {
                uploadButton.disabled = false;
                uploadButton.textContent = L('upload_button', 'Upload business file');
                status(error.message, 'warning');
            });
        }

        function saveTools() {
            var currentTools = providerTools[provider] || {};
            currentTools.fileSearch = Boolean(fileSearch && fileSearch.checked);
            currentTools.codeInterpreter = Boolean(codeInterpreter && codeInterpreter.checked);
            providerTools[provider] = currentTools;

            postAjax('nafcorp_kb_save_tool_toggles', {
                provider: provider,
                enable_file_search: currentTools.fileSearch ? '1' : '0',
                enable_code_interpreter: currentTools.codeInterpreter ? '1' : '0'
            }).then(function () {
                status('AI answering tools saved automatically.', 'info');
                window.setTimeout(function () { status('', 'info'); }, 2500);
            }).catch(function (error) {
                status(error.message, 'warning');
            });
        }

        providerButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                provider = button.getAttribute('data-kb-provider') === 'xai' ? 'xai' : 'openai';
                updateProviderUI();
                loadFiles();
            });
        });
        if (showAll) {
            showAll.addEventListener('change', loadFiles);
        }
        if (refreshButton) {
            refreshButton.addEventListener('click', loadFiles);
        }
        if (browseButton && fileInput) {
            browseButton.addEventListener('click', function (event) {
                event.stopPropagation();
                fileInput.click();
            });
            fileInput.addEventListener('change', function () {
                selectFile(fileInput.files && fileInput.files[0]);
            });
        }
        if (dropzone && fileInput) {
            dropzone.addEventListener('click', function (event) {
                if (event.target !== browseButton) {
                    fileInput.click();
                }
            });
            dropzone.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    fileInput.click();
                }
            });
            ['dragenter', 'dragover'].forEach(function (type) {
                dropzone.addEventListener(type, function (event) {
                    event.preventDefault();
                    dropzone.classList.add('is-dragging');
                });
            });
            ['dragleave', 'drop'].forEach(function (type) {
                dropzone.addEventListener(type, function (event) {
                    event.preventDefault();
                    dropzone.classList.remove('is-dragging');
                });
            });
            dropzone.addEventListener('drop', function (event) {
                selectFile(event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files[0]);
            });
        }
        if (uploadButton) {
            uploadButton.addEventListener('click', uploadSelectedFile);
        }

        // Write a knowledge page (notes -> AI draft -> review -> add).
        var notesField = qs('#nafcorp-kb-notes');
        var writeButton = qs('#nafcorp-kb-write-ai');
        var pageTitle = qs('#nafcorp-kb-page-title');
        var pageText = qs('#nafcorp-kb-page-text');
        var saveTextButton = qs('#nafcorp-kb-save-text');
        var missingBox = qs('#nafcorp-kb-missing');

        if (writeButton && notesField && pageTitle && pageText) {
            writeButton.addEventListener('click', function () {
                var label = writeButton.innerHTML;
                writeButton.disabled = true;
                writeButton.textContent = L('writing', 'Writing…');
                status(L('writing_status', 'Your AI service is writing the page from your notes…'), 'info');
                postAjax('nafcorp_kb_write_ai', { notes: notesField.value }).then(function (draft) {
                    pageTitle.value = draft.title || '';
                    pageText.value = draft.text || '';
                    var list = missingBox ? missingBox.querySelector('ul') : null;
                    if (list) {
                        list.textContent = '';
                        (draft.missing || []).forEach(function (item) {
                            var li = document.createElement('li');
                            li.textContent = item;
                            list.appendChild(li);
                        });
                        missingBox.hidden = !(draft.missing || []).length;
                    }
                    status(L('draft_ready', 'Draft ready. Check it, change anything that is wrong, then click Add to knowledge.'), 'info');
                    pageText.focus();
                }).catch(function (error) {
                    status(error.message, 'warning');
                }).then(function () {
                    writeButton.disabled = false;
                    writeButton.innerHTML = label;
                });
            });
        }

        if (saveTextButton && pageTitle && pageText) {
            saveTextButton.addEventListener('click', function () {
                saveTextButton.disabled = true;
                status(L('adding_page', 'Adding the page to your knowledge…'), 'info');
                postAjax('nafcorp_kb_save_text', { provider: provider, title: pageTitle.value, text: pageText.value }).then(function () {
                    pageTitle.value = '';
                    pageText.value = '';
                    if (notesField) {
                        notesField.value = '';
                    }
                    if (missingBox) {
                        missingBox.hidden = true;
                    }
                    status(L('page_added', 'The page was added. It may take a short time before it is ready for answers.'), 'info');
                    loadFiles();
                }).catch(function (error) {
                    status(error.message, 'warning');
                }).then(function () {
                    saveTextButton.disabled = false;
                });
            });
        }
        if (fileSearch) {
            fileSearch.addEventListener('change', saveTools);
        }
        if (codeInterpreter) {
            codeInterpreter.addEventListener('change', saveTools);
        }

        // Inside the AI Builder the Knowledge step may be hidden: list the
        // files only when it is shown, and keep Enter from saving the builder.
        if (config.embedded) {
            qsa('[data-kb-embed] input:not([type="checkbox"]):not([type="file"])').forEach(function (input) {
                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                    }
                });
            });
        }

        updateProviderUI();
        if (config.embedded && 'IntersectionObserver' in window) {
            var observer = new window.IntersectionObserver(function (entries) {
                if (entries.some(function (entry) { return entry.isIntersecting; })) {
                    observer.disconnect();
                    loadFiles();
                }
            }, { rootMargin: '100000px 0px' }); // a hidden step never intersects, a shown one always does
            observer.observe(filesContainer);
        } else {
            loadFiles();
        }
    }

    ready(function () {
        if (config.embedded) {
            initializeKnowledgeBase();
            return;
        }
        initializeSettingsTabs();
        initializeProviderSelection();
        initializeLivePreview();
        initializeRangeOutput();
        initializeKnowledgeBase();
    });
}());
