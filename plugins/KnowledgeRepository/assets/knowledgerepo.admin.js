/**
 * Knowledge Repository – admin behaviours (redesigned).
 * Loaded by show / edit / categories / tags admin views.
 * Requires global krConfig = {ajaxUrl, authenticRequest, itemId, lang}.
 */
/*global krConfig, initTinyMCEAll, tinymce*/
(function ($) {
    'use strict';

    if (typeof krConfig === 'undefined') { return; }

    // Bootstrap appends modal backdrops to <body>. Keep the category and tag
    // dialogs at the same DOM level so a page-level stacking context cannot
    // place the backdrop above the dialog.
    $('.kr-category-modal').appendTo(document.body);

    // ------------------------------------------------------------------ helpers

    function post(task, data) {
        var fd = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData)) {
            Object.keys(data).forEach(function (k) {
                if (Array.isArray(data[k])) {
                    data[k].forEach(function (v) { fd.append(k + '[]', v); });
                } else {
                    fd.append(k, data[k]);
                }
            });
        }
        fd.append('authentic_request', krConfig.authenticRequest);
        return fetch(krConfig.ajaxUrl + '/' + task, {
            method: 'POST', body: fd, credentials: 'same-origin'
        }).then(function (response) {
            return response.text().then(function (raw) {
                var result;
                try {
                    result = raw ? JSON.parse(raw) : null;
                } catch (error) {
                    console.error('Invalid Knowledge Repository server response:', raw);
                    throw new Error('The server returned an invalid response.');
                }
                if (!result) {
                    console.error('Empty Knowledge Repository server response. HTTP status:', response.status);
                    throw new Error('The server returned an empty response.');
                }
                if (!response.ok && !result.message) {
                    throw new Error('The server could not complete the request.');
                }
                return result;
            });
        });
    }

    // ------------------------------------------------------------ notifications
    // All user feedback goes through SweetAlert2 (loaded globally for the admin theme) so it matches the LMS;
    // the plugin never uses the browser's native alert()/confirm()/prompt().
    var krConfirmClasses = { confirmButton: 'btn btn-danger btn-sm me-2', cancelButton: 'btn btn-outline-secondary btn-sm' };

    function krNotify(type, message, title) {
        if (!message) { return; }
        if (typeof Swal === 'undefined') {
            // no dialog library on this page: report inline, never natively
            var live = document.querySelector('.kr-block-save-status');
            if (live) { live.textContent = message; }
            if (window.console) { console.warn('Knowledge Repository [' + type + ']: ' + message); }
            return;
        }
        if (type === 'success' || type === 'info') {
            Swal.fire({ toast: true, position: 'top-end', icon: type, title: message, showConfirmButton: false, timer: 3500, timerProgressBar: true });
            return;
        }
        Swal.fire({
            icon: type === 'warning' ? 'warning' : 'error',
            title: title || (type === 'warning' ? 'Please check' : 'Something went wrong'),
            text: message,
            buttonsStyling: false,
            customClass: { confirmButton: 'btn btn-primary btn-sm' }
        });
    }

    /** Resolves true when the user confirms. options: {title, text, confirmButtonText, icon} */
    function krConfirm(options) {
        if (typeof Swal === 'undefined') {
            krNotify('warning', 'The confirmation dialog could not be loaded. Please refresh the page and try again.');
            return Promise.resolve(false);
        }
        return Swal.fire({
            title: options.title || 'Are you sure?',
            text: options.text || '',
            icon: options.icon || 'warning',
            showCancelButton: true,
            confirmButtonText: options.confirmButtonText || krConfig.lang.deleteAction,
            cancelButtonText: krConfig.lang.cancelAction,
            buttonsStyling: false,
            customClass: krConfirmClasses
        }).then(function (result) { return !!result.isConfirmed; });
    }

    function escHtml(s) {
        var d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    // Icons are Lucide: <i data-lucide> placeholders become <svg> only when createIcons() runs, so markup added
    // or changed after page load must be refreshed, and an icon is changed by swapping its placeholder.
    function refreshIcons(root) {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            try { window.lucide.createIcons({ root: root || document }); } catch (e) { /* icons are decorative */ }
        }
    }

    function setIcon(host, name) {
        if (!host) { return; }
        var placeholder = document.createElement('i');
        placeholder.setAttribute('data-lucide', name);
        var current = host.querySelector('svg, i');
        if (current) { current.replaceWith(placeholder); } else { host.appendChild(placeholder); }
        refreshIcons(host);
    }

    function debounce(fn, ms) {
        var t;
        return function () {
            clearTimeout(t);
            t = setTimeout(fn, ms);
        };
    }

    // ================================================================== SHOW PAGE

    // The responsive table must retain overflow-x:auto, so its visible action
    // menu is rendered once at body level and positioned in viewport coordinates.
    var floatingActionMenu = null;
    var activeActionToggle = null;

    function closeFloatingActionMenu() {
        if (floatingActionMenu) {
            floatingActionMenu.remove();
            floatingActionMenu = null;
        }
        if (activeActionToggle) {
            activeActionToggle.setAttribute('aria-expanded', 'false');
            activeActionToggle = null;
        }
    }

    function positionFloatingActionMenu(toggle, menu) {
        var rect = toggle.getBoundingClientRect();
        var gap = 6;
        var viewportGap = 8;
        var menuWidth = menu.offsetWidth;
        var menuHeight = menu.offsetHeight;
        var left = rect.right - menuWidth;
        var spaceBelow = window.innerHeight - rect.bottom;
        var spaceAbove = rect.top;
        var top = rect.bottom + gap;

        if (spaceBelow < menuHeight + gap && spaceAbove >= menuHeight + gap) {
            top = rect.top - menuHeight - gap;
        }
        left = Math.max(viewportGap, Math.min(left, window.innerWidth - menuWidth - viewportGap));
        menu.style.setProperty('left', Math.round(left) + 'px', 'important');
        menu.style.setProperty('top', Math.round(top) + 'px', 'important');
        menu.style.visibility = 'visible';
    }

    $(document).on('click', '.kr-actions-cell .kr-action-btn', function (event) {
        event.preventDefault();
        event.stopPropagation();
        var toggle = this;
        var source = toggle.parentNode.querySelector('.kr-action-menu-source');
        if (!source) { return; }
        if (activeActionToggle === toggle) {
            closeFloatingActionMenu();
            return;
        }

        closeFloatingActionMenu();
        floatingActionMenu = document.createElement('ul');
        floatingActionMenu.className = 'kr-dropdown-menu knr-floating-action-menu';
        floatingActionMenu.setAttribute('role', 'menu');
        floatingActionMenu.innerHTML = source.innerHTML;
        floatingActionMenu.style.visibility = 'hidden';
        floatingActionMenu.style.display = 'block';
        document.body.appendChild(floatingActionMenu);
        activeActionToggle = toggle;
        toggle.setAttribute('aria-expanded', 'true');
        positionFloatingActionMenu(toggle, floatingActionMenu);
    });

    $(document).on('click', function (event) {
        if (!floatingActionMenu || floatingActionMenu.contains(event.target)) { return; }
        closeFloatingActionMenu();
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            var toggle = activeActionToggle;
            closeFloatingActionMenu();
            if (toggle) { toggle.focus(); }
        }
    });
    $(document).on('click', '.knr-floating-action-menu .dropdown-item', function () {
        setTimeout(closeFloatingActionMenu, 0);
    });
    window.addEventListener('scroll', closeFloatingActionMenu, true);
    window.addEventListener('resize', closeFloatingActionMenu);

    $(document).on('click', '.kr-delete', function () {
        var id = this.getAttribute('data-id');
        krConfirm({ title: krConfig.lang.confirmDeleteItem }).then(function (confirmed) {
            if (!confirmed) { return; }
            post('delete', { id: id }).then(function () { window.location.reload(); }).catch(function (error) {
                krNotify('error', error.message || 'The knowledge item could not be deleted.');
            });
        });
    });

    $(document).on('click', '.kr-publish, .kr-archive', function () {
        var btn = this;
        post('setstatus', {
            id: btn.getAttribute('data-id'),
            status: btn.classList.contains('kr-publish') ? 'published' : 'archived'
        }).then(function () { window.location.reload(); });
    });

    // ============================================================= EDIT – SAVE BUTTONS

    var statusSelect = document.getElementById('kr_status_select');
    if (statusSelect) {
        statusSelect.addEventListener('change', function () {
            var hidden = document.getElementById('kr_status_hidden');
            if (hidden) { hidden.value = statusSelect.value; }
        });
    }

    var knowledgeTitle = document.getElementById('kr_title_input');
    var knowledgeSlug = document.getElementById('kr_slug_input');
    if (knowledgeTitle && knowledgeSlug) {
        knowledgeTitle.addEventListener('input', function () {
            if (knowledgeSlug.dataset.manual === '1') { return; }
            knowledgeSlug.value = knowledgeTitle.value.toLowerCase().trim()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .substring(0, 255);
        });
        knowledgeSlug.addEventListener('input', function () {
            knowledgeSlug.dataset.manual = knowledgeSlug.value.trim() === '' ? '0' : '1';
        });
    }

    function editorValue(field) {
        if (!field) { return ''; }
        if (typeof tinymce !== 'undefined') {
            var editors = tinymce.editors || [];
            for (var i = 0; i < editors.length; i += 1) {
                if (editors[i].targetElm === field) { return editors[i].getContent(); }
            }
        }
        return field.value || '';
    }

    function richTextValue(html) {
        var node = document.createElement('div');
        node.innerHTML = html || '';
        return (node.textContent || '').replace(/\u00a0/g, ' ').trim();
    }

    function validateContentBlock(block, type, field) {
        var errors = {};
        if (!editorValue(field('kr_title_')).trim()) { errors.title = 'Title is required.'; }
        if (type === 'html' && !richTextValue(editorValue(field('kr_content_')))) {
            errors.content = 'Content is required.';
        } else if (type === 'file') {
            var uploader = block.querySelector('.knr-file-upload');
            var input = block.querySelector('.knr-file-input');
            if (uploader && uploader.getAttribute('data-has-existing') !== '1' && (!input.files || !input.files[0])) {
                errors.file = 'A file is required.';
            }
        } else if (type === 'faq') {
            var items = block.querySelectorAll('.kr-faq-item');
            var meaningfulItems = 0;
            items.forEach(function (item, index) {
                var question = item.querySelector('.kr-faq-question').value.trim();
                var answer = richTextValue(editorValue(item.querySelector('.kr-faq-answer')));
                if (!question && !answer) { return; }
                meaningfulItems += 1;
                if (!question) { errors['faq_items.' + index + '.question'] = 'Question ' + (index + 1) + ' is required.'; }
                if (!answer) { errors['faq_items.' + index + '.answer'] = 'Answer for question ' + (index + 1) + ' is required.'; }
            });
            if (!meaningfulItems) { errors.faq_items = 'At least one FAQ item is required.'; }
        } else if (type === 'link') {
            var link = editorValue(field('kr_content_')).trim();
            if (!link) { errors.url = 'URL is required.'; }
            else if (!/^https?:\/\//i.test(link)) { errors.url = 'Only HTTP and HTTPS links are allowed.'; }
            else if (!validExternalUrl(link)) { errors.url = 'Please enter a valid URL.'; }
        } else if (type === 'video') {
            var source = block.querySelector('.kr-video-source:checked');
            if (!source) { errors.source_type = 'Please select a video source.'; }
            else if (source.value === 'external') {
                var video = editorValue(field('kr_content_')).trim();
                if (!video) { errors.video_url = 'Video URL is required.'; }
                else if (!validExternalUrl(video)) { errors.video_url = 'Please enter a valid video URL.'; }
                else if (!videoEmbedUrl(video)) { errors.video_url = 'Only YouTube and Vimeo URLs are supported.'; }
            } else {
                var videoUploader = block.querySelector('.knr-video-upload');
                var videoInput = videoUploader.querySelector('.knr-file-input');
                if (videoUploader.getAttribute('data-has-existing') !== '1' && (!videoInput.files || !videoInput.files[0])) {
                    errors.video_file = 'A video file is required.';
                }
            }
        }
        return errors;
    }

    function showBlockErrors(block, errors) {
        block.querySelectorAll('.kr-field-validation').forEach(function (node) { node.remove(); });
        var fileErrorHost = block.querySelector('.knr-file-error');
        var linkErrorHost = block.querySelector('.kr-link-validation');
        if (fileErrorHost) { fileErrorHost.textContent = ''; }
        if (linkErrorHost) { linkErrorHost.textContent = ''; }
        var status = block.querySelector('.kr-block-save-status');
        var firstMessage = '';
        Object.keys(errors || {}).forEach(function (key) {
            var message = errors[key];
            if (!firstMessage) { firstMessage = message; }
            if (key === 'file' || key === 'video_file') {
                var fileError = block.querySelector('.knr-file-error');
                if (fileError) { fileError.textContent = message; }
                return;
            }
            if (key === 'url') {
                var linkError = block.querySelector('.kr-link-validation');
                if (linkError) { linkError.textContent = message; }
                return;
            }
            var faqMatch = key.match(/^faq_items\.(\d+)\.(question|answer)$/);
            var target = null;
            if (faqMatch) {
                var faqItem = block.querySelectorAll('.kr-faq-item')[parseInt(faqMatch[1], 10)];
                target = faqItem ? faqItem.querySelector(faqMatch[2] === 'question' ? '.kr-faq-question' : '.kr-faq-answer') : null;
            } else if (key === 'title') {
                target = block.querySelector('.kr-block-title-input');
            } else if (key === 'video_url') {
                target = block.querySelector('[name^="kr_content_"]');
            } else if (key === 'content') {
                target = block.querySelector('[name^="kr_content_"]');
            } else if (key === 'description') {
                target = block.querySelector('[name^="kr_description_"]');
            }
            if (target) {
                var errorNode = document.createElement('small');
                errorNode.className = 'kr-field-validation';
                errorNode.textContent = message;
                target.parentNode.insertBefore(errorNode, target.nextSibling);
            }
        });
        if (status) { status.textContent = firstMessage; }
        return firstMessage || 'Unable to save this content block.';
    }

    function saveBlock(block) {
        var id = block.getAttribute('data-id');
        var type = block.getAttribute('data-type');
        var field = function (prefix) { return block.querySelector('[name="' + prefix + id + '"]'); };
        var status = block.querySelector('.kr-block-save-status');
        if (status) { status.textContent = 'Saving…'; }

        if (type === 'faq') {
            if (typeof tinymce !== 'undefined' && typeof tinymce.triggerSave === 'function') {
                tinymce.triggerSave();
            }
            normalizeFaqFields(block);
        }

        var clientErrors = validateContentBlock(block, type, field);
        if (Object.keys(clientErrors).length) {
            return Promise.reject(new Error(showBlockErrors(block, clientErrors)));
        }

        var payload = new FormData();
        payload.append('id', id);
        payload.append('knowledge_item_id', krConfig.itemId);
        payload.append('content_type', type);
        payload.append('title', editorValue(field('kr_title_')));
        payload.append('description', editorValue(field('kr_description_')));
        payload.append('content', editorValue(field('kr_content_')));
        if (type === 'video') {
            var sourceInput = block.querySelector('.kr-video-source:checked');
            var selectedSource = sourceInput ? sourceInput.value : '';
            payload.append('source_type', selectedSource);
            if (selectedSource === 'upload') {
                payload.set('content', '');
                var videoInput = block.querySelector('.knr-video-upload .knr-file-input');
                if (videoInput && videoInput.files && videoInput.files[0]) { payload.append('file', videoInput.files[0]); }
            }
        }
        if (type === 'faq') {
            block.querySelectorAll('.kr-faq-item [name]').forEach(function (control) {
                payload.append(control.name, control.value);
            });
        }
        if (type === 'file') {
            var fileInput = block.querySelector('.knr-file-input');
            if (fileInput && fileInput.files && fileInput.files[0]) {
                payload.append('file', fileInput.files[0]);
            }
        }

        return post('saveblock', payload).then(function (json) {
            if (!json.success) {
                var blockMessage = showBlockErrors(block, json.errors || {});
                var hasFieldErrors = json.errors && Object.keys(json.errors).length > 0;
                throw new Error(hasFieldErrors || !json.message ? blockMessage : json.message);
            }
            showBlockErrors(block, {});
            if (status) {
                status.textContent = 'Saved';
                setTimeout(function () { status.textContent = ''; }, 1800);
            }
            if (type === 'faq' && json.block) {
                var title = block.querySelector('.kr-block-summary strong');
                var summary = block.querySelector('.kr-block-summary small');
                if (title) { title.textContent = json.block.title || 'FAQ'; }
                if (summary) {
                    var count = json.block.faq_count || 0;
                    summary.textContent = count ? count + ' ' + (count === 1 ? 'question' : 'questions') : 'No questions added';
                }
                block.querySelectorAll('.kr-faq-item').forEach(function (item, index) {
                    if (json.block.faq_items[index]) {
                        item.setAttribute('data-faq-id', json.block.faq_items[index].id);
                        item.querySelector('.kr-faq-id').value = json.block.faq_items[index].id;
                    }
                });
                normalizeFaqFields(block);
            }
            if (type === 'file') {
                var uploader = block.querySelector('.knr-file-upload');
                var attachment = json.attachments && json.attachments[0] ? json.attachments[0] : null;
                if (uploader && attachment) {
                    uploader._existingFile = attachment;
                    uploader.setAttribute('data-has-existing', '1');
                    uploader.querySelector('.knr-file-input').value = '';
                    renderFileState(uploader, attachment, false);
                    var fileSummary = block.querySelector('.kr-block-summary small');
                    if (fileSummary) { fileSummary.textContent = attachment.original_filename + ' • ' + attachment.formatted_size; }
                    var fileTitle = block.querySelector('.kr-block-summary strong');
                    if (fileTitle && json.block) { fileTitle.textContent = json.block.title || 'File'; }
                }
            }
            if (type === 'link' && json.block) {
                var linkTitle = block.querySelector('.kr-block-summary strong');
                var linkSummary = block.querySelector('.kr-block-summary small');
                if (linkTitle) { linkTitle.textContent = json.block.title || 'Link'; }
                if (linkSummary) { linkSummary.textContent = json.block.description || json.block.content; }
            }
            if (type === 'video' && json.block) {
                var videoTitle = block.querySelector('.kr-block-summary strong');
                var videoSummary = block.querySelector('.kr-block-summary small');
                var videoUploader = block.querySelector('.knr-video-upload');
                var videoAttachment = json.attachments && json.attachments[0] ? json.attachments[0] : null;
                if (videoTitle) { videoTitle.textContent = json.block.title || 'Video'; }
                if (videoSummary) { videoSummary.textContent = json.block.description || (json.block.source_type === 'upload' && videoAttachment ? videoAttachment.original_filename + ' • ' + videoAttachment.formatted_size : 'YouTube / Vimeo • ' + json.block.content); }
                if (videoUploader && videoAttachment) {
                    videoUploader._existingFile = videoAttachment;
                    videoUploader.setAttribute('data-has-existing', '1');
                    videoUploader.querySelector('.knr-file-input').value = '';
                    renderFileState(videoUploader, videoAttachment, false);
                } else if (videoUploader && json.block.source_type === 'external') {
                    videoUploader._existingFile = null;
                    videoUploader.setAttribute('data-has-existing', '0');
                }
            }
            return json;
        }).catch(function (error) {
            if (status) { status.textContent = error.message || krConfig.lang.saveError; }
            throw error;
        });
    }

    var savingAll = false;

    function setSavingState(saving) {
        savingAll = saving;
        document.querySelectorAll('.kr-save-btn').forEach(function (button) {
            button.disabled = saving;
            button.classList.toggle('is-saving', saving);
            button.setAttribute('aria-busy', saving ? 'true' : 'false');
            if (saving) {
                button.setAttribute('data-label', button.innerHTML);
                button.textContent = 'Saving…';
            } else if (button.hasAttribute('data-label')) {
                button.innerHTML = button.getAttribute('data-label');
                button.removeAttribute('data-label');
                if (window.lucide && window.lucide.createIcons) { window.lucide.createIcons({ root: button }); }
            }
        });
    }

    function blockLabel(block) {
        var title = block.querySelector('.kr-block-summary strong');
        var type = block.getAttribute('data-type') || 'content';
        var name = title && title.textContent.trim();
        return name ? '"' + name + '"' : 'the ' + type + ' block';
    }

    $(document).on('click', '.kr-save-btn', function () {
        if (savingAll) { return; }
        var status = this.getAttribute('data-status');
        var hidden = document.getElementById('kr_status_hidden');
        if (hidden) { hidden.value = status; }
        var form = document.getElementById('kr_edit_form');
        if (!form) { return; }
        var blocks = Array.from(document.querySelectorAll('.kr-block'));
        var failures = [];
        setSavingState(true);

        // Blocks are saved one after another: each request re-indexes the item and reorders its attachments, so
        // running them in parallel made them compete, and a single failure used to hide behind one generic alert.
        blocks.reduce(function (chain, block) {
            return chain.then(function () {
                return saveBlock(block).catch(function (error) {
                    failures.push({ block: block, message: error && error.message ? error.message : '' });
                });
            });
        }, Promise.resolve()).then(function () {
            if (!failures.length) {
                form.submit();
                return;
            }
            setSavingState(false);
            var first = failures[0];
            first.block.classList.remove('collapsed-block');
            first.block.scrollIntoView({ behavior: 'smooth', block: 'center' });
            var saved = blocks.length - failures.length;
            krNotify('error',
                'Unable to save ' + blockLabel(first.block) + ': ' + (first.message || krConfig.lang.saveError) +
                (failures.length > 1 ? ' (' + failures.length + ' blocks could not be saved.)' : '') +
                (saved > 0 ? ' The other blocks were saved.' : ''),
                'Content not saved');
        }).catch(function (error) {
            setSavingState(false);
            krNotify('error', (error && error.message) || krConfig.lang.saveError, 'Content not saved');
        });
    });

    // The edit page reloads after a successful save with success=1 in the address.
    (function () {
        try {
            var params = new URLSearchParams(window.location.search);
            if (params.get('success') && document.getElementById('kr_edit_form')) {
                krNotify('success', 'Knowledge content saved successfully.');
                params.delete('success');
                var query = params.toString();
                window.history.replaceState(null, '', window.location.pathname + (query ? '?' + query : '') + window.location.hash);
            }
        } catch (e) { /* the notice is optional */ }
    }());

    // ============================================================= EDIT – BLOCKS

    $(document).on('click', '.kr-add-block-btn', function () {
        var type = this.getAttribute('data-type');
        post('addblock', { knowledge_item_id: krConfig.itemId, content_type: type })
            .then(function (json) {
                if (!json.success) { krNotify('error', json.message || 'Unable to add the content block. Please try again.'); return; }
                var wrap = document.getElementById('kr_blocks');
                var empty = document.getElementById('kr_blocks_empty');
                if (empty) { empty.hidden = true; }
                var tmp = document.createElement('div');
                tmp.innerHTML = json.html;
                var node = tmp.firstElementChild;
                wrap.appendChild(node);
                node.classList.remove('collapsed-block');
                setIcon(node.querySelector('[data-action="toggle-block"]'), 'x');
                refreshIcons(node);
                if (typeof initTinyMCEAll === 'function') { initTinyMCEAll(); }
                var fileUploader = node.querySelector('.knr-file-upload');
                if (fileUploader) { initFileContentUploader(fileUploader); }
                node.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }).catch(function (error) {
                krNotify('error', error.message || 'Unable to add the content block. Please try again.');
            });
    });

    $(document).on('click', '[data-action="toggle-block"]', function () {
        var block = this.closest('.kr-block');
        block.classList.toggle('collapsed-block');
        setIcon(this, block.classList.contains('collapsed-block') ? 'pencil' : 'x');
    });

    $(document).on('click', '.kr-save-block', function () {
        var block = this.closest('.kr-block');
        saveBlock(block).then(function () {
            block.classList.add('collapsed-block');
            setIcon(block.querySelector('[data-action="toggle-block"]'), 'pencil');
        }).catch(function () {});
    });

    function validExternalUrl(value) {
        try {
            var parsed = new URL(value);
            return parsed.protocol === 'http:' || parsed.protocol === 'https:';
        } catch (ignore) {
            return false;
        }
    }

    function videoEmbedUrl(value) {
        if (!validExternalUrl(value)) { return ''; }
        var parsed = new URL(value);
        var host = parsed.hostname.toLowerCase();
        var id = '';
        if (host === 'youtu.be' || host.endsWith('.youtu.be')) { id = parsed.pathname.split('/')[1] || ''; }
        else if (host === 'youtube.com' || host.endsWith('.youtube.com')) {
            id = parsed.searchParams.get('v') || ((parsed.pathname.match(/^\/(?:embed|shorts)\/([A-Za-z0-9_-]{6,})/) || [])[1] || '');
        } else if (host === 'vimeo.com' || host.endsWith('.vimeo.com')) {
            id = (parsed.pathname.match(/\/(\d+)/) || [])[1] || '';
            return id ? 'https://player.vimeo.com/video/' + id : '';
        }
        return /^[A-Za-z0-9_-]{6,}$/.test(id) ? 'https://www.youtube.com/embed/' + id : '';
    }

    function updateVideoSource(block) {
        var source = block.querySelector('.kr-video-source:checked');
        var value = source ? source.value : 'external';
        block.querySelectorAll('.kr-video-source-card').forEach(function (card) { card.classList.toggle('is-selected', card.querySelector('input').checked); });
        block.querySelector('.kr-video-external').classList.toggle('d-none', value !== 'external');
        block.querySelector('.kr-video-upload').classList.toggle('d-none', value !== 'upload');
    }
    $(document).on('change', '.kr-video-source', function () { updateVideoSource(this.closest('.kr-block')); });
    $(document).on('input', '.kr-video-description', function () {
        var counter = this.parentNode.querySelector('.kr-video-description-count');
        if (counter) { counter.textContent = this.value.length + '/500'; }
    });
    $(document).on('click', '.kr-preview-video', function () {
        var block = this.closest('.kr-block');
        var input = block.querySelector('.kr-video-url');
        var validation = block.querySelector('.kr-video-validation');
        var preview = block.querySelector('.kr-video-editor-preview');
        var embed = videoEmbedUrl(input.value.trim());
        if (!embed) { validation.textContent = input.value.trim() ? 'Only YouTube and Vimeo URLs are supported.' : 'Video URL is required.'; preview.classList.add('d-none'); preview.innerHTML = ''; return; }
        validation.textContent = '';
        preview.innerHTML = '<div class="kr-video-embed"><iframe src="' + escHtml(embed) + '" allowfullscreen title="Video preview"></iframe></div>';
        preview.classList.remove('d-none');
    });

    $(document).on('input', '.kr-link-description', function () {
        var counter = this.parentNode.querySelector('.kr-link-description-count');
        if (counter) { counter.textContent = this.value.length + '/500'; }
    });
    $(document).on('input', '.kr-link-url', function () {
        var group = this.closest('.kr-link-url-group');
        var button = group.querySelector('.kr-open-link');
        var validation = group.querySelector('.kr-link-validation');
        button.disabled = !validExternalUrl(this.value.trim());
        validation.textContent = this.value.trim() && button.disabled ? 'Please enter a valid URL.' : '';
    });
    $(document).on('click', '.kr-open-link', function () {
        var group = this.closest('.kr-link-url-group');
        var input = group.querySelector('.kr-link-url');
        var validation = group.querySelector('.kr-link-validation');
        var url = input.value.trim();
        if (!url) { validation.textContent = 'Enter a URL first.'; return; }
        if (!validExternalUrl(url)) { validation.textContent = 'Please enter a valid URL.'; return; }
        validation.textContent = '';
        var opened = window.open(url, '_blank', 'noopener,noreferrer');
        if (opened) { opened.opener = null; }
    });

    function normalizeFaqFields(block) {
        block.querySelectorAll('.kr-faq-item').forEach(function (item, index) {
            item.querySelector('.kr-faq-item-number').textContent = index + 1;
            var question = item.querySelector('.kr-faq-question');
            item.querySelector('.kr-faq-item-summary').textContent = question && question.value.trim() ? question.value.trim() : 'New FAQ item';
            item.querySelector('.kr-faq-id').name = 'faq_items[' + index + '][id]';
            item.querySelector('.kr-faq-sort-order').name = 'faq_items[' + index + '][sort_order]';
            item.querySelector('.kr-faq-sort-order').value = index + 1;
            question.name = 'faq_items[' + index + '][question]';
            item.querySelector('.kr-faq-answer').name = 'faq_items[' + index + '][answer]';
        });
    }

    var knowledgeForm = document.getElementById('kr_edit_form');
    if (knowledgeForm) {
        knowledgeForm.addEventListener('submit', function () {
            if (typeof tinymce !== 'undefined' && typeof tinymce.triggerSave === 'function') {
                tinymce.triggerSave();
            }
            knowledgeForm.querySelectorAll('.kr-block[data-type="faq"]').forEach(normalizeFaqFields);
        });
    }

    function createFaqItem(question, answer) {
        var uid = 'kr_faq_answer_' + Date.now() + '_' + Math.floor(Math.random() * 100000);
        var item = document.createElement('div');
        item.className = 'kr-faq-item is-open';
        item.setAttribute('data-faq-id', '0');
        item.setAttribute('draggable', 'true');
        item.innerHTML = '<input type="hidden" class="kr-faq-id" value="" />' +
            '<input type="hidden" class="kr-faq-sort-order" value="" />' +
            '<div class="kr-faq-item-header">' +
            '<span class="kr-faq-item-drag" title="Drag to reorder"><i data-lucide="grip-vertical"></i></span>' +
            '<span class="kr-faq-item-number"></span><strong class="kr-faq-item-summary">' + escHtml(question || 'New FAQ item') + '</strong>' +
            '<button type="button" class="kr-btn-icon" data-faq-action="up" title="Move up"><i data-lucide="arrow-up"></i></button>' +
            '<button type="button" class="kr-btn-icon" data-faq-action="down" title="Move down"><i data-lucide="arrow-down"></i></button>' +
            '<button type="button" class="kr-btn-icon" data-faq-action="toggle" title="Expand or collapse"><i data-lucide="chevron-up"></i></button>' +
            '<button type="button" class="kr-btn-icon" data-faq-action="duplicate" title="Duplicate"><i data-lucide="copy"></i></button>' +
            '<button type="button" class="kr-btn-icon kr-del" data-faq-action="delete" title="Delete"><i data-lucide="trash-2"></i></button></div>' +
            '<div class="kr-faq-item-body"><label class="form-label fw-bold">Question *</label>' +
            '<input type="text" class="form-control kr-faq-question" maxlength="1000" value="' + escHtml(question || '') + '" />' +
            '<label class="form-label fw-bold mt-3">Answer *</label><textarea id="' + uid + '" class="tinymce_simple kr-faq-answer" rows="7" style="width:100%">' + escHtml(answer || '') + '</textarea></div>';
        refreshIcons(item);
        return item;
    }

    $(document).on('input', '.kr-faq-question', function () { normalizeFaqFields(this.closest('.kr-block')); });
    $(document).on('click', '.kr-add-faq-item', function () {
        var block = this.closest('.kr-block');
        var item = createFaqItem('', '');
        block.querySelector('.kr-faq-items').appendChild(item);
        normalizeFaqFields(block);
        if (typeof initTinyMCEAll === 'function') { initTinyMCEAll(); }
        item.querySelector('.kr-faq-question').focus();
    });

    // -------------------------------------------------------- FAQ bulk import
    $('.kr-faq-import-modal').appendTo(document.body);

    var faqImportTargetBlock = null;
    var faqImportParsedItems = [];

    function faqImportModal() { return document.getElementById('krFaqImportModal'); }

    function normalizeFaqQuestion(value) {
        return (value || '').replace(/\s+/g, ' ').trim().toLowerCase();
    }

    function existingFaqQuestions(block) {
        var set = {};
        block.querySelectorAll('.kr-faq-question').forEach(function (field) {
            var key = normalizeFaqQuestion(field.value);
            if (key) { set[key] = true; }
        });
        return set;
    }

    function setFaqImportBusy(busy, message) {
        var modal = faqImportModal();
        var loading = modal.querySelector('.kr-faq-import-loading');
        loading.classList.toggle('d-none', !busy);
        if (busy) { loading.querySelector('.kr-faq-import-loading-text').textContent = message || 'Working…'; }
        modal.querySelectorAll('.modal-footer button').forEach(function (btn) { btn.disabled = busy; });
    }

    function showFaqImportAlert(type, message) {
        var modal = faqImportModal();
        var success = modal.querySelector('.kr-faq-import-success');
        var error = modal.querySelector('.kr-faq-import-error');
        success.classList.add('d-none');
        error.classList.add('d-none');
        if (!message) { return; }
        var target = type === 'success' ? success : error;
        target.textContent = message;
        target.classList.remove('d-none');
    }

    function showFaqImportStep(step) {
        var modal = faqImportModal();
        modal.querySelectorAll('.kr-faq-import-step').forEach(function (node) {
            node.classList.toggle('d-none', node.getAttribute('data-step') !== step);
        });
        modal.querySelector('.kr-faq-import-cancel').classList.toggle('d-none', step === 'result');
        modal.querySelector('.kr-faq-import-parse').classList.toggle('d-none', step !== 'source');
        modal.querySelector('.kr-faq-import-confirm').classList.toggle('d-none', step !== 'preview');
        modal.querySelector('.kr-faq-import-done').classList.toggle('d-none', step !== 'result');
    }

    function resetFaqImportModal() {
        var modal = faqImportModal();
        if (!modal) { return; }
        modal.querySelector('.kr-faq-import-file').value = '';
        modal.querySelector('.kr-faq-import-text').value = '';
        modal.querySelector('.kr-faq-import-preview-list').innerHTML = '';
        showFaqImportAlert(null, '');
        setFaqImportBusy(false);
        showFaqImportStep('source');
        faqImportParsedItems = [];
    }

    $(document).on('click', '.kr-faq-bulk-import', function () {
        faqImportTargetBlock = this.closest('.kr-block');
        resetFaqImportModal();
    });

    $(document).on('click', '.kr-faq-import-parse', function () {
        var modal = faqImportModal();
        var fileInput = modal.querySelector('.kr-faq-import-file');
        var text = modal.querySelector('.kr-faq-import-text').value;
        var file = fileInput.files && fileInput.files[0];
        var payload = new FormData();
        if (file) {
            payload.append('file', file);
        } else if (text.trim()) {
            payload.append('text', text);
        } else {
            showFaqImportAlert('error', 'Please choose a file or paste some text.');
            return;
        }
        showFaqImportAlert(null, '');
        setFaqImportBusy(true, 'Parsing your file…');
        post('importfaqpreview', payload).then(function (json) {
            setFaqImportBusy(false);
            if (!json.success) {
                showFaqImportAlert('error', json.message || 'Unable to parse the provided content.');
                return;
            }
            faqImportParsedItems = json.items || [];
            renderFaqImportPreview(json);
        }).catch(function (error) {
            setFaqImportBusy(false);
            showFaqImportAlert('error', error.message || 'Unable to parse the provided content.');
        });
    });

    function renderFaqImportPreview(json) {
        var modal = faqImportModal();
        var list = modal.querySelector('.kr-faq-import-preview-list');
        list.innerHTML = '';
        var existing = existingFaqQuestions(faqImportTargetBlock);
        var alreadyInBlock = 0;
        var seenInBatch = {};

        faqImportParsedItems.forEach(function (item, index) {
            var key = normalizeFaqQuestion(item.question);
            var isDuplicate = !!existing[key] || !!seenInBatch[key];
            seenInBatch[key] = true;
            if (isDuplicate) { alreadyInBlock += 1; }

            var row = document.createElement('label');
            row.className = 'kr-faq-import-preview-item' + (isDuplicate ? ' is-duplicate' : '');
            var preview = richTextValue(item.answer).substring(0, 140);
            var badge = isDuplicate ? '<span class="kr-faq-import-duplicate-badge">Already added</span>' : '';
            row.innerHTML = '<input type="checkbox" data-index="' + index + '"' + (isDuplicate ? ' disabled' : ' checked') + ' />' +
                '<span><strong>' + escHtml(item.question) + badge + '</strong><small>' + escHtml(preview) + '</small></span>';
            list.appendChild(row);
        });

        modal.querySelector('.kr-faq-import-count').textContent = faqImportParsedItems.length - alreadyInBlock;

        var notes = [];
        if (json.duplicates) { notes.push(json.duplicates + ' repeated question(s) in your file were merged.'); }
        if (alreadyInBlock) { notes.push(alreadyInBlock + ' question(s) already exist in this FAQ and are excluded.'); }
        if (json.skipped) { notes.push(json.skipped + ' line(s) could not be parsed and were skipped.'); }
        var existingNote = list.parentNode.querySelector('.kr-faq-import-notes');
        if (existingNote) { existingNote.remove(); }
        if (notes.length) {
            var note = document.createElement('p');
            note.className = 'kr-help-text kr-faq-import-notes';
            note.textContent = notes.join(' ');
            list.parentNode.insertBefore(note, list);
        }

        showFaqImportStep('preview');
    }

    $(document).on('click', '.kr-faq-import-confirm', function () {
        var modal = faqImportModal();
        var checked = Array.prototype.slice.call(modal.querySelectorAll('.kr-faq-import-preview-list input:checked'));
        if (!checked.length || !faqImportTargetBlock) { return; }

        setFaqImportBusy(true, 'Adding questions…');

        // Defer to the next frame so the loading state actually paints before
        // the (potentially heavy, for large imports) synchronous DOM work below.
        setTimeout(function () {
            try {
                var container = faqImportTargetBlock.querySelector('.kr-faq-items');
                var existingItems = container.querySelectorAll('.kr-faq-item');
                if (existingItems.length === 1) {
                    var onlyQuestion = existingItems[0].querySelector('.kr-faq-question').value.trim();
                    var onlyAnswer = editorValue(existingItems[0].querySelector('.kr-faq-answer')).trim();
                    if (!onlyQuestion && !onlyAnswer) {
                        destroyFaqEditor(existingItems[0]);
                        existingItems[0].remove();
                    }
                }

                var existingQuestions = existingFaqQuestions(faqImportTargetBlock);
                var addedCount = 0;
                var duplicateCount = 0;
                checked.forEach(function (checkbox) {
                    var item = faqImportParsedItems[parseInt(checkbox.getAttribute('data-index'), 10)];
                    if (!item) { return; }
                    var key = normalizeFaqQuestion(item.question);
                    if (existingQuestions[key]) {
                        duplicateCount += 1;
                        return;
                    }
                    existingQuestions[key] = true;
                    var node = createFaqItem(item.question, item.answer);
                    node.classList.remove('is-open');
                    container.appendChild(node);
                    addedCount += 1;
                });
                normalizeFaqFields(faqImportTargetBlock);
                if (typeof initTinyMCEAll === 'function') { initTinyMCEAll(); }

                setFaqImportBusy(false);
                var message = addedCount
                    ? 'Added ' + addedCount + ' question(s) to this FAQ block. Click "Save Content" on the block to keep your changes.'
                    : 'No new questions were added — the selected question(s) already exist in this FAQ.';
                if (duplicateCount) { message += ' ' + duplicateCount + ' duplicate(s) were skipped.'; }
                showFaqImportResult(!!addedCount, message);
                if (addedCount) { faqImportTargetBlock.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
            } catch (e) {
                setFaqImportBusy(false);
                showFaqImportResult(false, 'Something went wrong while adding these questions. Please try again.');
            }
        }, 30);
    });

    function showFaqImportResult(success, message) {
        var modal = faqImportModal();
        modal.querySelector('.kr-faq-import-result-text').textContent = message;
        modal.querySelector('.kr-faq-import-result-icon--success').classList.toggle('d-none', !success);
        modal.querySelector('.kr-faq-import-result-icon--error').classList.toggle('d-none', success);
        showFaqImportStep('result');
    }

    // Confirmation dialog used by the FAQ actions (same SweetAlert2 dialog as every other confirmation).
    function krConfirmDialog(options, onConfirm) {
        krConfirm({
            title: options.title || 'Are you sure?',
            text: options.text || '',
            confirmButtonText: options.confirmButtonText || 'Yes, delete it',
            icon: options.type || 'warning'
        }).then(function (confirmed) { if (confirmed) { onConfirm(); } });
    }

    function destroyFaqEditor(item) {
        var field = item.querySelector('.kr-faq-answer');
        var editor = field && typeof tinymce !== 'undefined' ? tinymce.get(field.id) : null;
        if (editor) { editor.remove(); }
    }

    $(document).on('click', '[data-faq-action]', function () {
        var action = this.getAttribute('data-faq-action');
        var item = this.closest('.kr-faq-item');
        var block = this.closest('.kr-block');
        if (action === 'toggle') {
            item.classList.toggle('is-open');
            setIcon(this, item.classList.contains('is-open') ? 'chevron-up' : 'chevron-down');
        } else if (action === 'up' && item.previousElementSibling) {
            item.parentNode.insertBefore(item, item.previousElementSibling);
        } else if (action === 'down' && item.nextElementSibling) {
            item.parentNode.insertBefore(item.nextElementSibling, item);
        } else if (action === 'duplicate') {
            var copy = createFaqItem(item.querySelector('.kr-faq-question').value, editorValue(item.querySelector('.kr-faq-answer')));
            item.parentNode.insertBefore(copy, item.nextElementSibling);
            if (typeof initTinyMCEAll === 'function') { initTinyMCEAll(); }
        } else if (action === 'delete') {
            krConfirmDialog({
                title: 'Delete this FAQ item?',
                text: 'This cannot be undone.',
                confirmButtonText: 'Yes, delete it'
            }, function () {
                destroyFaqEditor(item);
                item.remove();
                normalizeFaqFields(block);
            });
            return;
        }
        normalizeFaqFields(block);
    });

    $(document).on('click', '.kr-faq-delete-all', function () {
        var block = this.closest('.kr-block');
        var items = block.querySelectorAll('.kr-faq-item');
        if (!items.length) { return; }

        krConfirmDialog({
            title: 'Delete all FAQ items?',
            text: 'This will remove all ' + items.length + ' question(s) from this FAQ block. This cannot be undone.',
            confirmButtonText: 'Yes, delete all'
        }, function () {
            items.forEach(destroyFaqEditor);
            block.querySelector('.kr-faq-items').innerHTML = '';
            var placeholder = createFaqItem('', '');
            block.querySelector('.kr-faq-items').appendChild(placeholder);
            normalizeFaqFields(block);
            if (typeof initTinyMCEAll === 'function') { initTinyMCEAll(); }
        });
    });

    (function () {
        var draggedFaq = null;
        $(document).on('dragstart', '.kr-faq-item', function (e) {
            if (!e.target.closest('.kr-faq-item-drag')) { e.preventDefault(); return; }
            draggedFaq = this;
            e.originalEvent.stopPropagation();
        });
        $(document).on('dragover', '.kr-faq-item', function (e) { if (draggedFaq) { e.preventDefault(); e.stopPropagation(); } });
        $(document).on('drop', '.kr-faq-item', function (e) {
            if (!draggedFaq || draggedFaq === this) { return; }
            e.preventDefault(); e.stopPropagation();
            var items = Array.from(this.parentNode.children);
            this.parentNode.insertBefore(draggedFaq, items.indexOf(draggedFaq) < items.indexOf(this) ? this.nextSibling : this);
            normalizeFaqFields(this.closest('.kr-block'));
            draggedFaq = null;
        });
        $(document).on('dragend', '.kr-faq-item', function () { draggedFaq = null; });
    })();

    $(document).on('click', '[data-action="move-up"]', function () {
        var block = this.closest('.kr-block');
        if (block.previousElementSibling) {
            post('moveblock', { id: block.getAttribute('data-id'), direction: 'up' })
                .then(function (json) {
                    if (json.success) { block.parentNode.insertBefore(block, block.previousElementSibling); }
                });
        }
    });

    $(document).on('click', '[data-action="move-down"]', function () {
        var block = this.closest('.kr-block');
        if (block.nextElementSibling) {
            post('moveblock', { id: block.getAttribute('data-id'), direction: 'down' })
                .then(function (json) {
                    if (json.success) { block.parentNode.insertBefore(block.nextElementSibling, block); }
                });
        }
    });

    $(document).on('click', '[data-action="delete-block"]', function () {
        var block = this.closest('.kr-block');
        var doDelete = function () {
            post('delblock', { id: block.getAttribute('data-id') }).then(function (json) {
                if (json.success) {
                    block.style.opacity = '0';
                    block.style.transform = 'translateX(20px)';
                    block.style.transition = 'all .2s ease';
                    setTimeout(function () {
                        block.parentNode.removeChild(block);
                        var wrap = document.getElementById('kr_blocks');
                        if (wrap && !wrap.querySelector('.kr-block')) {
                            var empty = document.getElementById('kr_blocks_empty');
                            if (empty) { empty.hidden = false; }
                        }
                    }, 200);
                } else {
                    krNotify('error', json.message || 'Unable to delete the content block. Please try again.');
                }
            }).catch(function (error) {
                krNotify('error', error.message || 'Unable to delete the content block. Please try again.');
            });
        };
        krConfirm({ title: krConfig.lang.confirmDeleteBlock }).then(function (confirmed) { if (confirmed) { doDelete(); } });
    });

    // ============================================================= EDIT – DRAG AND DROP SORT

    (function () {
        var dragSrc = null;

        $(document).on('dragstart', '.kr-block-drag', function (e) {
            var block = this.closest('.kr-block');
            dragSrc = block;
            block.style.opacity = '0.4';
            e.originalEvent.dataTransfer.effectAllowed = 'move';
        });

        $(document).on('dragend', '.kr-block-drag', function () {
            this.closest('.kr-block').style.opacity = '1';
            $('.kr-block').removeClass('kr-drag-over');
        });

        $(document).on('dragover', '.kr-block', function (e) {
            e.preventDefault();
            e.originalEvent.dataTransfer.dropEffect = 'move';
            $(this).addClass('kr-drag-over');
        });

        $(document).on('dragleave', '.kr-block', function () {
            $(this).removeClass('kr-drag-over');
        });

        $(document).on('drop', '.kr-block', function (e) {
            e.preventDefault();
            $(this).removeClass('kr-drag-over');
            if (dragSrc === this) { return; }
            var wrapper = this.parentNode;
            var allBlocks = Array.from(wrapper.querySelectorAll('.kr-block'));
            var srcIdx = allBlocks.indexOf(dragSrc);
            var destIdx = allBlocks.indexOf(this);
            if (srcIdx < destIdx) {
                wrapper.insertBefore(dragSrc, this.nextSibling);
            } else {
                wrapper.insertBefore(dragSrc, this);
            }
            // persist new order
            var order = Array.from(wrapper.querySelectorAll('.kr-block')).map(function (b) {
                return b.getAttribute('data-id');
            });
            post('reorderblocks', { ids: order });
        });
    })();

    // ============================================================= EDIT – FILE CONTENT UPLOADER

    var allowedFileExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip', 'jpg', 'jpeg', 'png', 'gif', 'txt', 'csv'];
    var maxFileSize = 50 * 1024 * 1024;

    function formatFileSize(bytes) {
        if (bytes >= 1024 * 1024) { return (Math.round(bytes / 1024 / 1024 * 10) / 10) + ' MB'; }
        if (bytes >= 1024) { return (Math.round(bytes / 1024 * 10) / 10) + ' KB'; }
        return bytes + ' B';
    }

    function fileExtension(name) {
        var cleanName = String(name || '').split(/[\\/]/).pop();
        var dot = cleanName.lastIndexOf('.');
        return dot > -1 ? cleanName.substring(dot + 1).toLowerCase() : '';
    }

    function fileIcon(extension) {
        if (extension === 'pdf') { return 'file-text'; }
        if (['doc', 'docx'].indexOf(extension) !== -1) { return 'file-text'; }
        if (['xls', 'xlsx', 'csv'].indexOf(extension) !== -1) { return 'file-spreadsheet'; }
        if (['ppt', 'pptx'].indexOf(extension) !== -1) { return 'presentation'; }
        if (extension === 'zip') { return 'file-archive'; }
        if (['jpg', 'jpeg', 'png', 'gif'].indexOf(extension) !== -1) { return 'file-image'; }
        if (extension === 'txt') { return 'file-text'; }
        if (['mp4', 'webm', 'mov'].indexOf(extension) !== -1) { return 'file-video'; }
        return 'file';
    }

    function validatePendingFile(file, uploader) {
        var extension = fileExtension(file.name);
        if (uploader.classList.contains('knr-video-upload')) {
            if (['mp4', 'webm', 'mov'].indexOf(extension) === -1) { return 'This video format is not supported.'; }
            if (file.size > parseInt(uploader.getAttribute('data-max-size'), 10)) { return 'The selected video exceeds the maximum file size.'; }
            return '';
        }
        if (allowedFileExtensions.indexOf(extension) === -1) { return 'This file type is not allowed.'; }
        if (file.size > maxFileSize) { return 'The selected file exceeds the maximum allowed size of 50 MB.'; }
        return '';
    }

    function renderFileState(uploader, fileData, pending) {
        var empty = uploader.querySelector('.knr-file-empty-state');
        var selected = uploader.querySelector('.knr-file-selected-state');
        var download = uploader.querySelector('.knr-file-download');
        var remove = uploader.querySelector('.knr-file-remove');
        var extension = pending ? fileExtension(fileData.name) : String(fileData.extension || fileExtension(fileData.original_filename)).toLowerCase();
        var name = pending ? fileData.name.split(/[\\/]/).pop() : fileData.original_filename;
        var size = pending ? formatFileSize(fileData.size) : fileData.formatted_size;
        empty.classList.add('d-none');
        selected.classList.remove('d-none');
        setIcon(selected.querySelector('.knr-selected-file-icon'), fileIcon(extension));
        selected.querySelector('.knr-selected-file-name').textContent = name;
        selected.querySelector('.knr-selected-file-meta').textContent = extension.toUpperCase() + ' • ' + size;
        download.classList.toggle('d-none', pending || !fileData.download_url);
        if (!pending && fileData.download_url) { download.href = fileData.download_url; }
        remove.classList.toggle('d-none', !pending);
    }

    function initFileContentUploader(uploader) {
        if (!uploader || uploader.dataset.init) { return; }
        uploader.dataset.init = '1';
        var input = uploader.querySelector('.knr-file-input');
        var empty = uploader.querySelector('.knr-file-empty-state');
        var selected = uploader.querySelector('.knr-file-selected-state');
        var error = uploader.querySelector('.knr-file-error');
        if (uploader.getAttribute('data-has-existing') === '1') {
            uploader._existingFile = {
                original_filename: selected.querySelector('.knr-selected-file-name').textContent,
                extension: selected.querySelector('.knr-selected-file-meta').textContent.split(' • ')[0],
                formatted_size: selected.querySelector('.knr-selected-file-meta').textContent.split(' • ')[1] || '',
                download_url: selected.querySelector('.knr-file-download').href
            };
        }

        function selectFile(file) {
            var validationError = validatePendingFile(file, uploader);
            if (validationError) {
                input.value = '';
                error.textContent = validationError;
                if (uploader._existingFile) { renderFileState(uploader, uploader._existingFile, false); }
                else { selected.classList.add('d-none'); empty.classList.remove('d-none'); }
                return;
            }
            error.textContent = '';
            renderFileState(uploader, file, true);
        }

        input.addEventListener('change', function () {
            if (this.files && this.files[0]) { selectFile(this.files[0]); }
        });
        uploader.querySelector('.knr-file-replace').addEventListener('click', function () { input.click(); });
        uploader.querySelector('.knr-file-remove').addEventListener('click', function () {
            input.value = '';
            error.textContent = '';
            if (uploader._existingFile) { renderFileState(uploader, uploader._existingFile, false); }
            else { selected.classList.add('d-none'); empty.classList.remove('d-none'); }
        });
        empty.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); input.click(); }
        });
        ['dragover', 'dragleave', 'drop'].forEach(function (eventName) {
            uploader.addEventListener(eventName, function (event) {
                event.preventDefault();
                if (eventName === 'dragover') { empty.classList.add('dragover'); }
                else { empty.classList.remove('dragover'); }
                if (eventName === 'drop' && event.dataTransfer.files.length) {
                    try { input.files = event.dataTransfer.files; } catch (ignore) {}
                    if (input.files && input.files[0]) { selectFile(input.files[0]); }
                }
            });
        });
    }

    document.querySelectorAll('.knr-file-upload').forEach(initFileContentUploader);

    // Item-level attachments retain their existing immediate-upload workflow.

    function initDropzone(dropzone) {
        if (!dropzone || dropzone.dataset.init) { return; }
        dropzone.dataset.init = '1';
        var contentId = dropzone.getAttribute('data-content-id');
        var fileInput = dropzone.parentNode.querySelector('.kr-file-input[data-content-id="' + contentId + '"]');
        if (!fileInput && contentId === '0') {
            fileInput = document.getElementById('kr_item_file_input');
        }

        dropzone.addEventListener('click', function () {
            if (fileInput) { fileInput.click(); }
        });

        dropzone.addEventListener('dragover', function (e) {
            e.preventDefault();
            dropzone.classList.add('dragover');
        });
        dropzone.addEventListener('dragleave', function () {
            dropzone.classList.remove('dragover');
        });
        dropzone.addEventListener('drop', function (e) {
            e.preventDefault();
            dropzone.classList.remove('dragover');
            if (e.dataTransfer.files.length && fileInput) {
                fileInput.files = e.dataTransfer.files;
                fileInput.dispatchEvent(new Event('change'));
            }
        });
    }

    document.querySelectorAll('.kr-file-dropzone').forEach(initDropzone);

    // ============================================================= EDIT – ATTACHMENTS

    $(document).on('change', '#kr_item_file_input', function () {
        var input = this;
        if (!input.files || !input.files.length) { return; }
        var fd = new FormData();
        fd.append('file', input.files[0]);
        fd.append('knowledge_item_id', krConfig.itemId);
        fd.append('content_id', input.getAttribute('data-content-id'));

        post('uploadattachment', fd).then(function (json) {
            input.value = '';
            if (!json.success) {
                krNotify('error', json.message || krConfig.lang.uploadError);
                return;
            }
            var contentId = json.attachment.content_id;
            var host;
            if (contentId > 0) {
                host = document.getElementById('kr_block_' + contentId);
            }
            var list = host
                ? host.querySelector('.kr-attachments')
                : document.getElementById('kr_item_attachments');
            if (!list) { list = document.getElementById('kr_item_attachments'); }

            var row = document.createElement('div');
            row.className = 'kr-file-item';
            row.setAttribute('data-id', json.attachment.id);
            row.innerHTML =
                '<div class="kr-file-icon"><i data-lucide="file"></i></div>' +
                '<div class="kr-file-info">' +
                    '<div class="kr-file-name">' + escHtml(json.attachment.original_filename) + '</div>' +
                    '<div class="kr-file-meta">' + (json.attachment.file_size || '') + '</div>' +
                '</div>' +
                '<div class="kr-file-actions">' +
                    '<a href="' + json.attachment.download_url + '" class="btn btn-sm btn-outline-secondary" title="Download"><i data-lucide="download"></i></a>' +
                    '<button type="button" class="btn btn-sm btn-outline-danger kr-del-attachment" data-id="' + json.attachment.id + '" title="Delete"><i data-lucide="x"></i></button>' +
                '</div>';
            list.appendChild(row);
            refreshIcons(row);
        });
    });

    $(document).on('click', '.kr-del-attachment', function () {
        var row = this.closest('.kr-file-item');
        post('delattachment', { id: this.getAttribute('data-id') }).then(function (json) {
            if (json.success && row) { row.remove(); }
        });
    });

    // ============================================================= EDIT – TAG INPUT

    (function () {
        var input = $('#kr_tag_input');
        var hidden = document.getElementById('kr_tags_hidden');
        if (!input.length || !hidden || !$.fn.select2) { return; }

        input.select2({
            width: '100%',
            tags: input.attr('data-allow-new') === '1',
            tokenSeparators: [','],
            placeholder: 'Type a tag...',
            closeOnSelect: false
        });

        function syncHidden() {
            hidden.value = (input.val() || []).filter(function (tag, index, values) {
                return tag && values.indexOf(tag) === index;
            }).join(', ');
        }

        input.on('change', syncHidden);
        syncHidden();
    })();

    // ============================================================= EDIT – RELATED ITEMS

    (function () {
        var input = document.getElementById('kr_related_input');
        var results = document.getElementById('kr_related_results');
        var selected = document.getElementById('kr_related_selected');
        var hidden = document.getElementById('kr_related_hidden');
        if (!input || !hidden) { return; }

        var addButton = document.getElementById('kr_related_add');
        if (addButton) {
            addButton.addEventListener('click', function () { input.focus(); });
        }

        var selectedIds = [];
        var selectedItems = {};

        // load existing
        if (hidden.value) {
            hidden.value.split(',').forEach(function (id) {
                id = parseInt(id, 10);
                if (id > 0 && selectedIds.indexOf(id) === -1) {
                    selectedIds.push(id);
                }
            });
        }

        function syncHidden() {
            hidden.value = selectedIds.join(',');
        }

        function humanizeRelatedValue(value) {
            var labels = { sop: 'SOP', faq: 'FAQ', product: 'Product', policy: 'Policy', general: 'General', draft: 'Draft', published: 'Published', archived: 'Archived' };
            return labels[value] || (value ? value.charAt(0).toUpperCase() + value.slice(1) : '');
        }

        function renderRelatedItems() {
            selected.innerHTML = '';
            selectedIds.forEach(function (id) {
                var item = selectedItems[id];
                var title = item ? item.title : 'Item #' + id;
                var typeLabel = humanizeRelatedValue(item ? item.type : '');
                var statusLabel = humanizeRelatedValue(item ? item.status : '');
                var row = document.createElement('div');
                row.className = 'knr-related-item';
                row.innerHTML =
                    '<span class="knr-related-item__icon" aria-hidden="true"><i data-lucide="file-text"></i></span>' +
                    '<span class="knr-related-item__content">' +
                        '<span class="knr-related-item__title">' + escHtml(title) + '</span>' +
                        '<span class="knr-related-item__meta">' + escHtml([typeLabel, statusLabel].filter(Boolean).join(' • ')) + '</span>' +
                    '</span>' +
                    '<button type="button" class="knr-related-item__remove" data-id="' + id + '" aria-label="Remove ' + escHtml(title) + '" title="Remove"><i data-lucide="x" aria-hidden="true"></i></button>';
                selected.appendChild(row);
                refreshIcons(row);
            });
        }

        // try to populate labels from relatedOptions passed to template
        if (typeof krRelatedItems !== 'undefined') {
            krRelatedItems.forEach(function (item) {
                if (selectedIds.indexOf(item.id) !== -1) {
                    selectedItems[item.id] = item;
                }
            });
            renderRelatedItems();
        }

        selected.addEventListener('click', function (e) {
            var btn = e.target.closest('.knr-related-item__remove');
            if (!btn) { return; }
            var id = parseInt(btn.getAttribute('data-id'), 10);
            selectedIds = selectedIds.filter(function (i) { return i !== id; });
            delete selectedItems[id];
            syncHidden();
            renderRelatedItems();
        });

        input.addEventListener('input', debounce(function () {
            var q = input.value.trim();
            if (q.length < 2) { results.style.display = 'none'; return; }
            post('searchitem', { q: q, exclude: krConfig.itemId }).then(function (json) {
                if (!json.success || !json.items || !json.items.length) {
                    results.innerHTML = '';
                    results.style.display = 'none';
                    return;
                }
                var html = '';
                json.items.forEach(function (item) {
                    if (selectedIds.indexOf(item.id) === -1) {
                        html += '<div class="kr-result-item" data-id="' + item.id + '" data-title="' + escHtml(item.title) + '" data-type="' + escHtml(item.type) + '" data-status="' + escHtml(item.status || '') + '">' +
                            '<span>' + escHtml(item.title) + '</span>' +
                            '<span class="kr-result-meta">' + escHtml(item.type) + (item.category ? ' / ' + escHtml(item.category) : '') + '</span>' +
                        '</div>';
                    }
                });
                results.innerHTML = html;
                results.style.display = html ? 'block' : 'none';
            });
        }, 300));

        results.addEventListener('click', function (e) {
            var el = e.target.closest('.kr-result-item');
            if (!el) { return; }
            var id = parseInt(el.getAttribute('data-id'), 10);
            if (selectedIds.indexOf(id) === -1) {
                selectedIds.push(id);
                selectedItems[id] = { id: id, title: el.getAttribute('data-title'), type: el.getAttribute('data-type'), status: el.getAttribute('data-status') };
                syncHidden();
                renderRelatedItems();
            }
            input.value = '';
            results.style.display = 'none';
        });

        input.addEventListener('blur', function () {
            setTimeout(function () { results.style.display = 'none'; }, 200);
        });
    })();

    // ============================================================= CATEGORIES PAGE

    function slugifyCategory(value) {
        return value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    }

    function resetCategoryModal() {
        var form = document.querySelector('.kr-category-form');
        if (!form) { return; }
        form.reset();
        form.querySelector('[name="id"]').value = '0';
        form.querySelector('[name="sort_order"]').value = '0';
        form.querySelector('[name="slug"]').dataset.manual = '0';
        document.getElementById('krCategoryModalTitle').textContent = 'New Category';
        form.querySelector('.kr-category-save span').textContent = 'Save Category';
        form.querySelector('.kr-category-errors').classList.add('d-none');
        Array.from(form.querySelector('[name="parent_id"]').options).forEach(function (option) {
            option.disabled = false;
        });
    }

    $(document).on('click', '.kr-new-category', resetCategoryModal);

    $(document).on('click', '.kr-cat-edit', function () {
        var form = document.querySelector('.kr-category-form');
        if (!form) { return; }
        var id = this.getAttribute('data-id');
        form.querySelector('[name="id"]').value = id;
        form.querySelector('[name="name"]').value = this.getAttribute('data-name');
        form.querySelector('[name="slug"]').value = this.getAttribute('data-slug') || '';
        form.querySelector('[name="slug"]').dataset.manual = '1';
        form.querySelector('[name="parent_id"]').value = this.getAttribute('data-parent') || '';
        form.querySelector('[name="description"]').value = this.getAttribute('data-description') || '';
        form.querySelector('[name="sort_order"]').value = this.getAttribute('data-sort-order') || '0';
        var status = form.querySelector('[name="status"][value="' + (this.getAttribute('data-status') || 'active') + '"]');
        if (status) { status.checked = true; }
        var globalBox = form.querySelector('[name="is_global"]');
        if (globalBox) { globalBox.checked = this.getAttribute('data-global') === '1'; }
        Array.from(form.querySelector('[name="parent_id"]').options).forEach(function (option) {
            option.disabled = option.value === id;
        });
        document.getElementById('krCategoryModalTitle').textContent = 'Edit Category';
        form.querySelector('.kr-category-save span').textContent = 'Save Changes';
        form.querySelector('.kr-category-errors').classList.add('d-none');
    });

    $(document).on('input', '.kr-category-form [name="name"]', function () {
        var slug = this.form.querySelector('[name="slug"]');
        if (slug.dataset.manual !== '1') { slug.value = slugifyCategory(this.value); }
    });

    $(document).on('input', '.kr-category-form [name="slug"]', function () {
        this.dataset.manual = this.value ? '1' : '0';
    });

    $(document).on('submit', '.kr-category-form', function (event) {
        event.preventDefault();
        var form = this;
        var errors = form.querySelector('.kr-category-errors');
        var name = form.querySelector('[name="name"]').value.trim();
        if (!name) {
            errors.textContent = 'Category name is required.';
            errors.classList.remove('d-none');
            form.querySelector('[name="name"]').focus();
            return;
        }
        var saveButton = form.querySelector('.kr-category-save');
        saveButton.disabled = true;
        var payload = {
            id: form.querySelector('[name="id"]').value,
            name: name,
            slug: form.querySelector('[name="slug"]').value,
            parent_id: form.querySelector('[name="parent_id"]').value,
            status: form.querySelector('[name="status"]:checked').value,
            sort_order: form.querySelector('[name="sort_order"]').value,
            description: form.querySelector('[name="description"]').value
        };
        // present only for the platform administrator of a cloud installation
        var globalBox = form.querySelector('[name="is_global"]');
        if (globalBox) { payload.is_global = globalBox.checked ? '1' : '0'; }
        post('savecategoryajax', payload).then(function (json) {
            if (json.success) { window.location.reload(); return; }
            errors.textContent = json.errors && json.errors.length ? json.errors.join(' ') : 'The category could not be saved.';
            errors.classList.remove('d-none');
            saveButton.disabled = false;
        }).catch(function () {
            errors.textContent = 'The category could not be saved.';
            errors.classList.remove('d-none');
            saveButton.disabled = false;
        });
    });

    $(document).on('click', '.kr-category-caret', function () {
        var parentId = this.getAttribute('data-category-id');
        var collapsed = this.getAttribute('aria-expanded') === 'true';
        var descendants = [parentId];
        document.querySelectorAll('.kr-category-row').forEach(function (row) {
            if (descendants.indexOf(row.getAttribute('data-parent-id')) !== -1) {
                descendants.push(row.getAttribute('data-id'));
                row.classList.toggle('kr-category-collapsed', collapsed);
            }
        });
        this.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        this.setAttribute('aria-label', (collapsed ? 'Expand ' : 'Collapse ') + this.closest('tr').querySelector('.kr-category-name span:last-child').textContent);
        setIcon(this, collapsed ? 'chevron-right' : 'chevron-down');
    });

    $(document).on('click', '.kr-cat-move-up, .kr-cat-move-down', function () {
        post('movecategory', {
            id: this.getAttribute('data-id'),
            direction: this.classList.contains('kr-cat-move-up') ? 'up' : 'down'
        }).then(function () { window.location.reload(); });
    });

    $(document).on('click', '.kr-cat-delete', function () {
        var btn = this;
        var message = 'Are you sure you want to delete "' + btn.getAttribute('data-name') + '"? This action cannot be undone.';
        krConfirm({ title: 'Delete Category', text: message, confirmButtonText: 'Delete' }).then(function (confirmed) {
            if (!confirmed) { return; }
            post('delcategory', { id: btn.getAttribute('data-id') }).then(function (json) {
                if (json.success) { window.location.reload(); return; }
                krNotify('error', json.message || 'The category could not be deleted.');
            }).catch(function (error) {
                krNotify('error', error.message || 'The category could not be deleted.');
            });
        });
    });

    // ================================================================ TAGS PAGE

    function resetTagModal() {
        var form = document.querySelector('.knr-tag-form');
        if (!form) { return; }
        form.reset();
        form.querySelector('[name="id"]').value = '0';
        form.querySelector('[name="slug"]').dataset.manual = '0';
        form.querySelector('.knr-tag-errors').classList.add('d-none');
        document.getElementById('knrTagModalTitle').textContent = 'New Tag';
        form.querySelector('.knr-tag-save span').textContent = 'Save Tag';
    }

    $(document).on('click', '.knr-new-tag', resetTagModal);

    $(document).on('click', '.knr-tag-edit', function () {
        var form = document.querySelector('.knr-tag-form');
        if (!form) { return; }
        form.querySelector('[name="id"]').value = this.getAttribute('data-id');
        form.querySelector('[name="name"]').value = this.getAttribute('data-name') || '';
        form.querySelector('[name="slug"]').value = this.getAttribute('data-slug') || '';
        form.querySelector('[name="slug"]').dataset.manual = '1';
        form.querySelector('.knr-tag-errors').classList.add('d-none');
        document.getElementById('knrTagModalTitle').textContent = 'Edit Tag';
        form.querySelector('.knr-tag-save span').textContent = 'Save Changes';
    });

    $(document).on('input', '.knr-tag-form [name="name"]', function () {
        var slug = this.form.querySelector('[name="slug"]');
        if (slug.dataset.manual !== '1') { slug.value = slugifyCategory(this.value).substring(0, 100); }
    });

    $(document).on('input', '.knr-tag-form [name="slug"]', function () {
        this.dataset.manual = this.value ? '1' : '0';
    });

    $(document).on('submit', '.knr-tag-form', function (event) {
        event.preventDefault();
        var form = this;
        var errors = form.querySelector('.knr-tag-errors');
        var name = form.querySelector('[name="name"]').value.trim();
        if (!name) {
            errors.textContent = 'Tag name is required.';
            errors.classList.remove('d-none');
            form.querySelector('[name="name"]').focus();
            return;
        }
        var saveButton = form.querySelector('.knr-tag-save');
        saveButton.disabled = true;
        post('savetagajax', { id: form.querySelector('[name="id"]').value, name: name, slug: form.querySelector('[name="slug"]').value.trim() })
            .then(function (json) {
                if (json.success) { window.location.reload(); return; }
                errors.textContent = json.errors && json.errors.length ? json.errors.join(' ') : 'The tag could not be saved.';
                errors.classList.remove('d-none');
                saveButton.disabled = false;
            }).catch(function () {
                errors.textContent = 'The tag could not be saved.';
                errors.classList.remove('d-none');
                saveButton.disabled = false;
            });
    });

    $(document).on('click', '.knr-tag-delete', function () {
        var btn = this;
        var count = parseInt(btn.getAttribute('data-count'), 10) || 0;
        var assignmentText = count === 1 ? '1 knowledge item' : count + ' knowledge items';
        var message = 'Are you sure you want to delete "' + btn.getAttribute('data-name') + '"? This tag is currently assigned to ' + assignmentText + '. Deleting it will remove the tag association from those items.';
        krConfirm({ title: 'Delete Tag', text: message, confirmButtonText: 'Delete' }).then(function (confirmed) {
            if (!confirmed) { return; }
            post('deltag', { id: btn.getAttribute('data-id') }).then(function (json) {
                if (json.success) { window.location.reload(); return; }
                krNotify('error', json.message || 'The tag could not be deleted.');
            }).catch(function (error) {
                krNotify('error', error.message || 'The tag could not be deleted.');
            });
        });
    });

})(jQuery);
