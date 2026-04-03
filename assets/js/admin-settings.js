/**
 * Admin settings page scripts.
 */

(function(){
    function setActive(tab){
        var btns = document.querySelectorAll('.nafcorp-chatlogs-subtabs .nafcorp-subtab-btn');
        var panels = {
            logs: document.getElementById('nafcorp-chatlogs-panel-logs'),
            email: document.getElementById('nafcorp-chatlogs-panel-email')
        };
        btns.forEach(function(b){
            var is = b.getAttribute('data-tab') === tab;
            b.classList.toggle('is-active', is);
            b.setAttribute('aria-selected', is ? 'true' : 'false');
        });
        Object.keys(panels).forEach(function(k){
            if (panels[k]) panels[k].classList.toggle('is-active', k === tab);
        });

        try {
            var url = new URL(window.location.href);
            url.searchParams.set('chatlogs_tab', tab);
            window.history.replaceState({}, '', url.toString());
        } catch(e) {}
    }

    document.addEventListener('click', function(e){
        var btn = e.target.closest('.nafcorp-chatlogs-subtabs .nafcorp-subtab-btn');
        if (!btn) return;
        e.preventDefault();
        setActive(btn.getAttribute('data-tab'));
    });
})();

// TAB SWITCHING LOGIC (NO RELOAD)
function switchTab(evt, tabId) {
    if (evt) evt.preventDefault();

    var contents = document.getElementsByClassName('nafcorp-tab-content');
    for (var i = 0; i < contents.length; i++) { contents[i].style.display = 'none'; }

    var tabs = document.getElementsByClassName('nav-tab');
    for (var j = 0; j < tabs.length; j++) { tabs[j].className = tabs[j].className.replace(' nav-tab-active', ''); }

    var panel = document.getElementById('tab-' + tabId);
    if (panel) panel.style.display = 'block';

    if (evt && evt.currentTarget) {
        evt.currentTarget.className += ' nav-tab-active';
    } else {
        var navLink = document.getElementById('nav-' + tabId);
        if (navLink) { navLink.className += ' nav-tab-active'; }
    }

    var last = document.getElementById('nafcorp_last_tab');
    if (last) last.value = tabId;

    localStorage.setItem('nafcorp_active_tab', tabId);
}

document.addEventListener('DOMContentLoaded', function () {
    var forcedTab = (window.nafcorpAdminPage && window.nafcorpAdminPage.forcedTab) ? window.nafcorpAdminPage.forcedTab : '';
    var lastTab = forcedTab || localStorage.getItem('nafcorp_active_tab') || 'general';

    // 1) Open last/forced main tab
    switchTab(null, lastTab);

    
});

// ===============================
// Knowledge Base (OpenAI Storage)
// ===============================
(function($){
    const kbNonce = (window.nafcorpAdminPage && window.nafcorpAdminPage.kbNonce) ? window.nafcorpAdminPage.kbNonce : '';
    let   kbAllFiles = [];
    let   kbPollTimer = null;

    /* ── Toast notifications ── */
    function kbToast(msg, type, duration) {
        const wrap = $('#nafcorp-kb-toast');
        if (!wrap.length) return;
        duration = duration || 3500;
        const item = $('<div class="nafcorp-kb-toast-item is-' + (type||'info') + '">'
            + '<span>' + msg + '</span>'
            + '</div>');
        wrap.append(item);
        setTimeout(function(){
            item.addClass('is-fade');
            setTimeout(function(){ item.remove(); }, 400);
        }, duration);
    }

    /* ── Date formatter ── */
    function kbFmtDate(ts) {
        try {
            if (!ts) return '—';
            const d = String(ts).match(/^\d+$/)
                ? new Date(parseInt(ts, 10) * 1000)
                : new Date(ts);
            if (!isNaN(d.getTime())) {
                return d.toLocaleDateString(undefined, {year:'numeric',month:'short',day:'numeric'})
                     + ' ' + d.toLocaleTimeString(undefined, {hour:'2-digit',minute:'2-digit'});
            }
        } catch(e){}
        return String(ts || '—');
    }

    /* ── File-type icon ── */
    function kbFileIcon(name) {
        const ext = (name||'').split('.').pop().toLowerCase();
        const map = { pdf:'📕', doc:'📘', docx:'📘', txt:'📄', md:'📝', json:'🗂️', csv:'📊', xls:'📊', xlsx:'📊', ppt:'📙', pptx:'📙', zip:'🗜️' };
        return map[ext] || '📄';
    }

    /* ── HTML escape ── */
    function kbE(s) { return $('<div/>').text(String(s||'')).html(); }

    /* ── Human-readable size ── */
    function kbFmtSize(bytes) {
        if (!bytes) return '—';
        if (bytes >= 1048576) return (bytes/1048576).toFixed(1) + ' MB';
        if (bytes >= 1024)    return (bytes/1024).toFixed(1) + ' KB';
        return bytes + ' B';
    }

    /* ── Render file list ── */
    function kbRender(files, vsId) {
        kbAllFiles = files || [];

        // Stats bar
        if (kbAllFiles.length) {
            const ragCount  = kbAllFiles.filter(function(f){ return f.in_vs; }).length;
            const totalSize = kbAllFiles.reduce(function(a,f){ return a + (f.size||0); }, 0);
            $('#nafcorp-kb-stat-total').text(kbAllFiles.length);
            $('#nafcorp-kb-stat-rag').text(ragCount);
            $('#nafcorp-kb-stat-size').text(kbFmtSize(totalSize));
            if (vsId) {
                $('#nafcorp-kb-stat-vs').html('Vector Store: <code>' + kbE(vsId) + '</code>');
            } else {
                $('#nafcorp-kb-stat-vs').text('');
            }
            $('#nafcorp-kb-stats').show();
        } else {
            $('#nafcorp-kb-stats').hide();
        }

        kbApplyFilter($('#nafcorp-kb-search').val() || '');
    }

    function kbApplyFilter(q) {
        const list    = $('#nafcorp-kb-file-list');
        const loading = $('#nafcorp-kb-loading');
        const empty   = $('#nafcorp-kb-empty');

        loading.hide();

        // Remove old rows
        list.find('.nafcorp-kb-row').remove();

        const lower   = q.toLowerCase();
        const visible = kbAllFiles.filter(function(f){
            if (!lower) return true;
            return (f.file_name||'').toLowerCase().includes(lower)
                || (f.file_id  ||'').toLowerCase().includes(lower);
        });

        if (!visible.length) {
            empty.show();
            return;
        }
        empty.hide();

        visible.forEach(function(f) {
            const fileId   = String(f.file_id   || '');
            const fileName = String(f.file_name || f.filename || fileId);
            const dateStr  = kbFmtDate(f.upload_date || f.created_at);
            const sizeStr  = f.size_str || kbFmtSize(f.size);
            const inVS     = !!f.in_vs;
            const vsStatus = f.vs_status || '';
            const icon     = kbFileIcon(fileName);
            const fidAttr  = kbE(fileId);

            let ragBadge = '';
            if (inVS) {
                if (vsStatus === 'in_progress') {
                    ragBadge = '<span class="nafcorp-kb-badge nafcorp-kb-badge-processing">⏳ Processing</span>';
                } else if (vsStatus === 'failed') {
                    ragBadge = '<span class="nafcorp-kb-badge nafcorp-kb-badge-failed">✗ Failed</span>';
                } else {
                    ragBadge = '<span class="nafcorp-kb-badge nafcorp-kb-badge-rag">✓ RAG</span>';
                }
            }

            // Action buttons
            let actionBtns = '';
            if (inVS) {
                // Detach from RAG button (does not delete the file)
                actionBtns += '<button type="button" class="nafcorp-kb-row-detach" data-file-id="' + fidAttr + '" title="Remove from Knowledge Base (file stays in OpenAI)">'
                    + '<span class="dashicons dashicons-migrate"></span>'
                    + '<span class="nafcorp-btn-label"> Remove from RAG</span>'
                    + '</button>';
            } else {
                // Attach to RAG button
                actionBtns += '<button type="button" class="nafcorp-kb-row-attach" data-file-id="' + fidAttr + '" title="Add to RAG Knowledge Base">'
                    + '<span class="dashicons dashicons-plus-alt2"></span>'
                    + '<span class="nafcorp-btn-label"> Add to RAG</span>'
                    + '</button>';
            }
            // Delete button (permanently deletes from OpenAI)
            actionBtns += '<button type="button" class="nafcorp-kb-row-del" data-file-id="' + fidAttr + '" title="Permanently delete from OpenAI">'
                + '<span class="dashicons dashicons-trash"></span>'
                + '</button>';

            const row = $(
                '<div class="nafcorp-kb-row' + (inVS ? ' is-in-vs' : '') + '" data-file-id="' + fidAttr + '">'
                + '<span class="nafcorp-kb-row-icon">' + icon + '</span>'
                + '<div class="nafcorp-kb-row-info">'
                +   '<span class="nafcorp-kb-row-name" title="' + fidAttr + '">' + kbE(fileName) + '</span>'
                +   '<div class="nafcorp-kb-row-meta">'
                +     '<span>' + kbE(sizeStr) + '</span>'
                +     '<span>' + kbE(dateStr) + '</span>'
                +     (ragBadge ? '<span>' + ragBadge + '</span>' : '')
                +   '</div>'
                + '</div>'
                + '<div class="nafcorp-kb-row-actions">'
                + actionBtns
                + '</div>'
                + '</div>'
            );
            list.append(row);
        });
    }

    /* ── Vector Store selector ── */
    let kbVsList      = [];
    let kbCurrentVsId = '';

    function kbLoadVectorStores() {
        const select     = $('#nafcorp-kb-vs-select');
        const refreshBtn = $('#nafcorp-kb-vs-refresh');
        select.prop('disabled', true).html('<option value="">\u2014 Loading\u2026 \u2014</option>');
        refreshBtn.addClass('is-spinning');
        $('#nafcorp-kb-vs-save').prop('disabled', true);

        $.post(ajaxurl, { action:'nafcorp_kb_list_vector_stores', nonce:kbNonce })
        .done(function(r) {
            if (r && r.success && r.data) {
                kbVsList      = r.data.stores      || [];
                kbCurrentVsId = r.data.selected_id || '';
                kbRenderVSSelector(kbVsList, kbCurrentVsId);
            } else {
                select.html('<option value="">\u2014 Could not load \u2014</option>');
                kbToast((r && r.data && r.data.error) || 'Failed to load Vector Stores.', 'error');
            }
        })
        .fail(function() {
            select.html('<option value="">\u2014 Network error \u2014</option>');
            kbToast('Network error loading Vector Stores.', 'error');
        })
        .always(function() {
            select.prop('disabled', false);
            refreshBtn.removeClass('is-spinning');
        });
    }

    function kbRenderVSSelector(stores, selectedId) {
        const select = $('#nafcorp-kb-vs-select');
        select.empty();
        if (!stores.length) {
            select.append($('<option>').val('').text('\u2014 No Vector Stores found \u2014'));
        } else {
            stores.forEach(function(vs) {
                const fileWord = vs.file_count === 1 ? 'file' : 'files';
                const label    = (vs.name || 'Unnamed') + '  (' + (vs.file_count || 0) + ' ' + fileWord + ')';
                const opt      = $('<option>').val(vs.id).text(label);
                if (vs.id === selectedId) opt.prop('selected', true);
                select.append(opt);
            });
        }
        kbUpdateVSInfo(select.val() || selectedId);
        $('#nafcorp-kb-vs-save').prop('disabled', select.val() === selectedId || !select.val());
    }

    function kbUpdateVSInfo(vsId) {
        const info = $('#nafcorp-kb-vs-info');
        if (!vsId) { info.hide(); return; }
        const vs = kbVsList.find(function(v){ return v.id === vsId; });
        if (!vs) { info.hide(); return; }
        const fileWord = vs.file_count === 1 ? 'file' : 'files';
        info.html(
            '<code>' + kbE(vs.id) + '</code>'
            + ' &nbsp;&middot;&nbsp; ' + (vs.file_count || 0) + ' ' + fileWord
            + (vs.status ? ' &nbsp;&middot;&nbsp; ' + kbE(vs.status) : '')
        ).show();
    }

    function kbSaveVectorStore(vsId) {
        if (!vsId) return;
        const saveBtn = $('#nafcorp-kb-vs-save');
        saveBtn.prop('disabled', true);
        saveBtn.find('.dashicons').attr('class', 'dashicons dashicons-update nafcorp-kb-spin-icon');

        $.post(ajaxurl, { action:'nafcorp_kb_select_vector_store', nonce:kbNonce, vs_id:vsId })
        .done(function(r) {
            if (r && r.success) {
                kbCurrentVsId = vsId;
                saveBtn.find('.dashicons').attr('class', 'dashicons dashicons-yes-alt');
                kbToast('Vector Store updated. Reloading files…', 'success');
                kbUpdateVSInfo(vsId);
                kbLoadFiles();
            } else {
                const err = (r && r.data && r.data.error) || 'Failed to save Vector Store.';
                kbToast(err, 'error');
                saveBtn.find('.dashicons').attr('class', 'dashicons dashicons-yes-alt');
            }
        })
        .fail(function() {
            kbToast('Network error saving Vector Store.', 'error');
            saveBtn.find('.dashicons').attr('class', 'dashicons dashicons-yes-alt');
        })
        .always(function() { saveBtn.prop('disabled', false); });
    }

    function kbCreateVectorStore(name) {
        const confirmBtn = $('#nafcorp-kb-vs-create-confirm');
        confirmBtn.prop('disabled', true);

        $.post(ajaxurl, {
            action:      'nafcorp_kb_select_vector_store',
            nonce:       kbNonce,
            action_type: 'create_new',
            vs_name:     name,
        })
        .done(function(r) {
            if (r && r.success && r.data && r.data.vs_id) {
                const vsName = r.data.vs_name || name || 'New Store';
                kbToast('Vector Store \u201c' + vsName + '\u201d created and selected.', 'success');
                $('#nafcorp-kb-vs-create-form').slideUp(150);
                $('#nafcorp-kb-vs-new-name').val('');
                kbLoadVectorStores();
                kbLoadFiles();
            } else {
                const err = (r && r.data && r.data.error) || 'Failed to create Vector Store.';
                kbToast(err, 'error');
            }
        })
        .fail(function() { kbToast('Network error creating Vector Store.', 'error'); })
        .always(function() { confirmBtn.prop('disabled', false); });
    }

    /* ── Refresh state ── */
    function kbSetRefreshing(on) {
        const btn = $('#nafcorp_kb_refresh_btn');
        btn.prop('disabled', on);
        if (on) {
            btn.addClass('is-spinning');
            btn.find('.nafcorp-btn-label').text('Refreshing…');
        } else {
            btn.removeClass('is-spinning');
            btn.find('.nafcorp-btn-label').text('Refresh');
        }
    }

    /* ── Load from API ── */
    function kbLoadFiles() {
        if (!$('#nafcorp-kb-file-list').length) return;

        // Clear any existing poll timer
        if (kbPollTimer) { clearInterval(kbPollTimer); kbPollTimer = null; }

        kbSetRefreshing(true);
        $('#nafcorp-kb-loading').show();
        $('#nafcorp-kb-empty').hide();
        $('#nafcorp-kb-file-list .nafcorp-kb-row').remove();

        var showAll = $('#nafcorp-kb-show-all').is(':checked') ? '1' : '0';

        $.post(ajaxurl, { action:'nafcorp_kb_list_files', nonce:kbNonce, show_all:showAll })
        .done(function(r) {
            if (r && r.success && r.data) {
                kbRender(r.data.files || [], r.data.vector_store_id || '');
                if ((r.data.files||[]).length) {
                    kbToast((r.data.files.length) + ' file(s) loaded.', 'success', 2500);
                }
                // Auto-poll if any files are still processing
                if (r.data.has_processing) {
                    kbPollTimer = setInterval(function() {
                        kbLoadFilesSilent();
                    }, 10000);
                }
            } else {
                kbRender([], '');
                kbToast((r && r.data && r.data.error) || 'Failed to load files.', 'error');
            }
        })
        .fail(function() {
            kbRender([], '');
            kbToast('Network error — could not reach OpenAI.', 'error');
        })
        .always(function() { kbSetRefreshing(false); });
    }

    /* ── Silent reload (no toast, for auto-poll) ── */
    function kbLoadFilesSilent() {
        var showAll = $('#nafcorp-kb-show-all').is(':checked') ? '1' : '0';
        $.post(ajaxurl, { action:'nafcorp_kb_list_files', nonce:kbNonce, show_all:showAll })
        .done(function(r) {
            if (r && r.success && r.data) {
                kbRender(r.data.files || [], r.data.vector_store_id || '');
                // Stop polling when nothing is processing
                if (!r.data.has_processing && kbPollTimer) {
                    clearInterval(kbPollTimer);
                    kbPollTimer = null;
                    kbToast('All files finished processing.', 'success', 3000);
                }
            }
        });
    }

    /* ── Drop zone & file input logic ── */
    function kbShowPreview(file) {
        const zone    = $('#nafcorp-kb-dropzone');
        const inner   = $('#nafcorp-kb-drop-inner');
        const preview = $('#nafcorp-kb-file-preview');
        const nameEl  = $('#nafcorp-kb-preview-name');
        const sizeEl  = $('#nafcorp-kb-preview-size');
        const iconEl  = $('#nafcorp-kb-preview-icon');

        if (!file) {
            zone.removeClass('has-file');
            inner.show();
            preview.hide();
            $('#nafcorp_kb_upload_btn').prop('disabled', true);
            return;
        }

        iconEl.text(kbFileIcon(file.name));
        nameEl.text(file.name);
        sizeEl.text(kbFmtSize(file.size));
        inner.hide();
        preview.css('display','flex');
        zone.addClass('has-file');
        $('#nafcorp_kb_upload_btn').prop('disabled', false);
    }

    /* ── Progress animation ── */
    function kbSetProgress(pct, label) {
        const wrap = $('#nafcorp-kb-progress-wrap');
        const fill = $('#nafcorp-kb-progress-fill');
        const lbl  = $('#nafcorp-kb-progress-label');
        if (pct === false) { wrap.hide(); fill.css('width','0%'); return; }
        wrap.show();
        fill.css('width', pct + '%');
        lbl.text(label || 'Uploading…');
    }

    /* ── Upload ── */
    function kbUploadFile() {
        const input = document.getElementById('nafcorp_kb_file');
        if (!input || !input.files || !input.files.length) {
            kbToast('Please choose a file first.', 'error');
            return;
        }
        const file = input.files[0];
        const fd   = new FormData();
        fd.append('action',         'nafcorp_kb_upload_file');
        fd.append('nonce',          kbNonce);
        fd.append('knowledge_file', file);

        $('#nafcorp_kb_upload_btn').prop('disabled', true);
        kbSetProgress(15, 'Sending to OpenAI…');

        const xhr = new XMLHttpRequest();
        xhr.open('POST', ajaxurl);

        xhr.upload.onprogress = function(e) {
            if (e.lengthComputable) {
                const pct = Math.round((e.loaded / e.total) * 75); // up to 75% during upload
                kbSetProgress(pct, 'Uploading ' + Math.round((e.loaded/e.total)*100) + '%…');
            }
        };

        xhr.onload = function() {
            kbSetProgress(90, 'Processing…');
            let r;
            try { r = JSON.parse(xhr.responseText); } catch(e) { r = null; }

            if (r && r.success) {
                kbSetProgress(100, 'Done!');
                kbToast('"' + file.name + '" uploaded successfully.', 'success');
                input.value = '';
                kbShowPreview(null);
                setTimeout(function() { kbSetProgress(false); kbLoadFiles(); }, 600);
            } else {
                kbSetProgress(false);
                const err = (r && r.data && r.data.error) ? r.data.error : 'Upload failed.';
                kbToast(err, 'error', 5000);
                $('#nafcorp_kb_upload_btn').prop('disabled', false);
            }
        };

        xhr.onerror = function() {
            kbSetProgress(false);
            kbToast('Network error during upload.', 'error');
            $('#nafcorp_kb_upload_btn').prop('disabled', false);
        };

        xhr.send(fd);
    }

    /* ── Delete ── */
    function kbDeleteFile(fileId, btn) {
        if (!fileId) return;
        const fileName = $(btn).closest('.nafcorp-kb-row').find('.nafcorp-kb-row-name').text() || fileId;
        if (!confirm('Delete "' + fileName + '" from OpenAI?\n\nThis cannot be undone.')) return;

        if (btn) $(btn).prop('disabled', true);
        kbToast('Deleting…', 'info', 8000);

        $.post(ajaxurl, { action:'nafcorp_kb_delete_file', nonce:kbNonce, file_id:fileId })
        .done(function(r) {
            if (r && r.success) {
                kbToast('"' + fileName + '" deleted.', 'success');
                kbLoadFiles();
            } else {
                const err = (r && r.data && r.data.error) ? r.data.error : 'Delete failed.';
                kbToast(err, 'error', 5000);
                if (btn) $(btn).prop('disabled', false);
            }
        })
        .fail(function() {
            kbToast('Network error during delete.', 'error');
            if (btn) $(btn).prop('disabled', false);
        });
    }

    function kbAttachFile(fileId, btn) {
        if (!fileId) return;
        const fileName = $(btn).closest('.nafcorp-kb-row').find('.nafcorp-kb-row-name').text() || fileId;

        if (btn) { $(btn).prop('disabled', true); $(btn).find('.nafcorp-btn-label').text(' Adding…'); }
        kbToast('Adding "' + fileName + '" to RAG…', 'info', 8000);

        $.post(ajaxurl, { action:'nafcorp_kb_attach_file', nonce:kbNonce, file_id:fileId })
        .done(function(r) {
            if (r && r.success) {
                kbToast('"' + fileName + '" added to RAG Knowledge Base.', 'success');
                kbLoadFiles();
            } else {
                const err = (r && r.data && r.data.error) ? r.data.error : 'Failed to add to RAG.';
                kbToast(err, 'error', 5000);
                if (btn) {
                    $(btn).prop('disabled', false);
                    $(btn).find('.nafcorp-btn-label').text(' Add to RAG');
                }
            }
        })
        .fail(function() {
            kbToast('Network error while adding to RAG.', 'error');
            if (btn) {
                $(btn).prop('disabled', false);
                $(btn).find('.nafcorp-btn-label').text(' Add to RAG');
            }
        });
    }

    /* ── Event bindings ── */
    $(function() {
        const zone  = $('#nafcorp-kb-dropzone');
        const input = document.getElementById('nafcorp_kb_file');

        if (!zone.length) return;

        // Browse link click → trigger input
        $(document).on('click', '#nafcorp-kb-browse-link', function(e) {
            e.stopPropagation();
            $(input).trigger('click');
        });

        // Clear button
        $(document).on('click', '#nafcorp-kb-clear-btn', function(e) {
            e.stopPropagation();
            if (input) input.value = '';
            kbShowPreview(null);
        });

        // File input change
        $(input).on('change', function() {
            kbShowPreview(this.files && this.files[0] ? this.files[0] : null);
        });

        // Drag events
        zone.on('dragover dragenter', function(e) {
            e.preventDefault(); e.stopPropagation();
            zone.addClass('is-over');
        }).on('dragleave dragend drop', function(e) {
            e.preventDefault(); e.stopPropagation();
            zone.removeClass('is-over');
        }).on('drop', function(e) {
            const files = e.originalEvent.dataTransfer.files;
            if (files && files[0]) {
                // Assign to file input via DataTransfer
                try {
                    const dt = new DataTransfer();
                    dt.items.add(files[0]);
                    input.files = dt.files;
                } catch(ex) {}
                kbShowPreview(files[0]);
            }
        });

        // Upload button
        $(document).on('click', '#nafcorp_kb_upload_btn', function() { kbUploadFile(); });

        // Refresh button
        $(document).on('click', '#nafcorp_kb_refresh_btn', function() { kbLoadFiles(); });

        // Delete buttons
        $(document).on('click', '.nafcorp-kb-row-del', function() {
            kbDeleteFile($(this).data('file-id'), this);
        });

        // Add to RAG buttons (for files not yet in Vector Store)
        $(document).on('click', '.nafcorp-kb-row-attach', function() {
            kbAttachFile($(this).data('file-id'), this);
        });

        // Detach from RAG buttons (remove from VS but keep in OpenAI)
        $(document).on('click', '.nafcorp-kb-row-detach', function() {
            var fileId = $(this).data('file-id');
            var btn = this;
            if (!confirm('Remove this file from the Knowledge Base?\n\nThe file will remain in your OpenAI account but will no longer be used by the chatbot for RAG responses.')) return;
            $(btn).prop('disabled', true).find('.nafcorp-btn-label').text(' Removing…');
            $.post(ajaxurl, { action:'nafcorp_kb_detach_file', nonce:kbNonce, file_id:fileId })
            .done(function(r) {
                if (r && r.success) {
                    kbToast('File removed from Knowledge Base.', 'success');
                    kbLoadFiles();
                } else {
                    kbToast((r && r.data && r.data.error) || 'Failed to detach file.', 'error');
                    $(btn).prop('disabled', false).find('.nafcorp-btn-label').text(' Remove from RAG');
                }
            })
            .fail(function() {
                kbToast('Network error — could not detach file.', 'error');
                $(btn).prop('disabled', false).find('.nafcorp-btn-label').text(' Remove from RAG');
            });
        });

        // Show-all toggle
        $(document).on('change', '#nafcorp-kb-show-all', function() {
            kbLoadFiles();
        });

        // Auto-save AI Capabilities toggles via AJAX (so user doesn't need to submit main form)
        $(document).on('change', '.nafcorp-kb-toggle-chk', function() {
            var fileSearch = $('input[name="enable_file_search"]').is(':checked') ? '1' : '';
            var codeInterp = $('input[name="enable_code_interpreter"]').is(':checked') ? '1' : '';
            $.post(ajaxurl, {
                action: 'nafcorp_kb_save_tool_toggles',
                nonce: kbNonce,
                enable_file_search: fileSearch,
                enable_code_interpreter: codeInterp
            }).done(function(r) {
                if (r && r.success) {
                    kbToast('Tool settings saved.', 'success', 2000);
                } else {
                    kbToast('Failed to save tool settings.', 'error');
                }
            }).fail(function() {
                kbToast('Network error saving tool settings.', 'error');
            });
        });

        // VS selector: change → enable save if different from current
        $(document).on('change', '#nafcorp-kb-vs-select', function() {
            const selected = $(this).val();
            $('#nafcorp-kb-vs-save').prop('disabled', selected === kbCurrentVsId || !selected);
            kbUpdateVSInfo(selected);
        });

        // VS save (use this store)
        $(document).on('click', '#nafcorp-kb-vs-save', function() {
            kbSaveVectorStore($('#nafcorp-kb-vs-select').val());
        });

        // VS refresh button
        $(document).on('click', '#nafcorp-kb-vs-refresh', function() {
            kbLoadVectorStores();
        });

        // Toggle create-new form
        $(document).on('click', '#nafcorp-kb-vs-create-btn', function() {
            $('#nafcorp-kb-vs-create-form').slideToggle(150);
            setTimeout(function(){ $('#nafcorp-kb-vs-new-name').focus(); }, 160);
        });

        // Cancel create
        $(document).on('click', '#nafcorp-kb-vs-create-cancel', function() {
            $('#nafcorp-kb-vs-create-form').slideUp(150);
            $('#nafcorp-kb-vs-new-name').val('');
        });

        // Confirm create — button
        $(document).on('click', '#nafcorp-kb-vs-create-confirm', function() {
            const name = $('#nafcorp-kb-vs-new-name').val().trim();
            kbCreateVectorStore(name);
        });

        // Confirm create — Enter key
        $(document).on('keydown', '#nafcorp-kb-vs-new-name', function(e) {
            if (e.key === 'Enter') { e.preventDefault(); $('#nafcorp-kb-vs-create-confirm').trigger('click'); }
        });

        // Auto-load on page ready
        kbLoadFiles();
        kbLoadVectorStores();
    });

})(jQuery);