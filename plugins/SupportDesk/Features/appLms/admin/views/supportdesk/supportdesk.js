$(function () {
    'use strict'
    $('.support-table:not(.support-categories-table)').dataTable({
        "sort": false,
        "responsive": false,
        "lengthChange": false,
        "paging": false,
        "info": false,
        "searching": false
    });

    $('.support-categories-table').dataTable({"iDisplayLength" : 25});

    $(".select2").select2();

    $('#categoryModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var category_id = button.data('catid');
        var category_name = button.data('catname');
        var sla = button.data('sla');
        var priority = button.data('priority');
        var title = button.data('title') ?? 'Edit Category';

        var modal = $(this);
        modal.find('input, select').not('#authentic_request_create_category_form').val('');
        modal.find('.modal-content #categoryModalTitle').text(title);
        modal.find('.modal-body #icategory_id').val(category_id);
        modal.find('.modal-body #icategory_name').val(category_name);
        modal.find('.modal-body #isla').val(sla);
        modal.find('.modal-body #ipriority').val(priority).change();
    });

    $('#supportEmailModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var email_id = button.data('id');
        var email = button.data('email');
        var title = button.data('title') ?? 'Edit Support Email';

        var modal = $(this);
        modal.find('input, select').not('#authentic_request_create_support_email_form').val('');
        modal.find('.modal-content #supportEmailModalTitle').text(title);
        modal.find('.modal-body #iemail_id').val(email_id);
        modal.find('.modal-body #iemail').val(email);
    });

});

document.addEventListener('DOMContentLoaded', () => {
    'use strict';

    /* ---------- Create ticket: attachments dropzone ---------- */
    const dropzone = document.getElementById('sd-dropzone');
    const fileInput = document.getElementById('attachment');
    const chipsWrap = document.getElementById('sd-selected-files');
    const fileCounter = document.getElementById('sd-file-counter');
    const addMoreBtn = document.getElementById('add-attachment-btn');

    if (!dropzone || !fileInput) {
        return;
    }

    const MAX_FILES = 5;
    const MAX_FILE_SIZE = 5 * 1024 * 1024;
    const ALLOWED_EXTS = ['jpeg', 'jpg', 'png', 'pdf'];

    let selectedFiles = [];

    function formatSize(bytes) {
        if (bytes < 1024) {
            return bytes + ' B';
        }
        if (bytes < 1048576) {
            return (bytes / 1024).toFixed(1) + ' KB';
        }
        return (bytes / 1048576).toFixed(1) + ' MB';
    }

    function fileIcon(name) {
        const ext = (name.split('.').pop() || '').toUpperCase();
        if (ext === 'PDF') {
            return 'bi-file-earmark-pdf';
        }
        if (ext === 'PNG' || ext === 'JPG' || ext === 'JPEG') {
            return 'bi-file-earmark-image';
        }
        return 'bi-file-earmark';
    }

    function notify(message) {
        if (typeof alert === 'function') {
            alert(message);
        }
    }

    function addFiles(files) {
        if (!files || !files.length) {
            return;
        }

        const remaining = MAX_FILES - selectedFiles.length;
        if (remaining <= 0) {
            notify('You can attach a maximum of 5 files.');
            return;
        }

        const accepted = [];
        Array.prototype.forEach.call(files, (file) => {
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            if (!ALLOWED_EXTS.includes(ext)) {
                notify('Invalid file type: ' + file.name + '. Allowed types: JPEG, JPG, PNG, PDF.');
                return;
            }
            if (file.size > MAX_FILE_SIZE) {
                notify('File too large: ' + file.name + '. Maximum size is 5MB.');
                return;
            }
            const isDuplicate = selectedFiles.some((f) => f.name === file.name && f.size === file.size);
            if (isDuplicate) {
                notify('Duplicate file: ' + file.name + ' is already attached.');
                return;
            }
            accepted.push(file);
        });

        if (!accepted.length) {
            return;
        }

        if (accepted.length > remaining) {
            notify('You can attach a maximum of 5 files. Only the first ' + remaining + ' were added.');
        }

        selectedFiles = selectedFiles.concat(accepted.slice(0, remaining));
        syncFileInput();
        renderChips();
    }

    function syncFileInput() {
        const dt = new DataTransfer();
        selectedFiles.forEach((file) => dt.items.add(file));
        fileInput.files = dt.files;
    }

    function renderChips() {
        if (!chipsWrap) {
            return;
        }

        chipsWrap.innerHTML = '';

        selectedFiles.forEach((file, index) => {
            const chip = document.createElement('span');
            chip.className = 'sd-file-chip';
            chip.setAttribute('title', file.name);

            const icon = document.createElement('i');
            icon.className = 'bi ' + fileIcon(file.name);

            const name = document.createElement('span');
            name.className = 'sd-file-chip__name';
            name.textContent = file.name;

            const size = document.createElement('span');
            size.className = 'sd-file-chip__size';
            size.textContent = formatSize(file.size);

            const remove = document.createElement('span');
            remove.className = 'sd-file-chip__remove';
            remove.setAttribute('aria-label', 'Remove ' + file.name);
            remove.innerHTML = '<i class="bi bi-x-circle"></i>';
            remove.addEventListener('click', () => {
                selectedFiles.splice(index, 1);
                syncFileInput();
                renderChips();
            });

            chip.appendChild(icon);
            chip.appendChild(name);
            chip.appendChild(size);
            chip.appendChild(remove);
            chipsWrap.appendChild(chip);
        });

        if (fileCounter) {
            const label = selectedFiles.length === 1 ? 'file' : 'files';
            fileCounter.textContent = selectedFiles.length + ' / ' + MAX_FILES + ' ' + label;
        }
    }

    function openFilePicker() {
        if (selectedFiles.length >= MAX_FILES) {
            notify('You can attach a maximum of 5 files.');
            return;
        }
        fileInput.click();
    }

    dropzone.addEventListener('click', (event) => {
        if (event.target === fileInput) {
            return;
        }
        openFilePicker();
    });

    dropzone.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            openFilePicker();
        }
    });

    ['dragenter', 'dragover'].forEach((evt) => {
        dropzone.addEventListener(evt, (event) => {
            event.preventDefault();
            event.stopPropagation();
            dropzone.classList.add('is-dragover');
        });
    });

    ['dragleave', 'dragend', 'drop'].forEach((evt) => {
        dropzone.addEventListener(evt, (event) => {
            event.preventDefault();
            event.stopPropagation();
            dropzone.classList.remove('is-dragover');
        });
    });

    dropzone.addEventListener('drop', (event) => {
        const files = event.dataTransfer && event.dataTransfer.files;
        if (files && files.length) {
            addFiles(files);
        }
    });

    fileInput.addEventListener('change', (event) => {
        addFiles(event.target.files);
        fileInput.value = '';
        syncFileInput();
    });

    if (addMoreBtn) {
        addMoreBtn.addEventListener('click', (event) => {
            event.preventDefault();
            openFilePicker();
        });
    }

    renderChips();
});

function deleteCategory(element) {
    if (confirm('Are you sure you want to delete this category?')) {
        var form = $(element).closest('form');
        form.submit();
    }
}

function deleteEmail(element) {
    if (confirm('Are you sure you want to delete this email?')) {
        var form = $(element).closest('form');
        form.submit();
    }
}

document.addEventListener('DOMContentLoaded', () => {
    'use strict';

    /*
     * Bootstrap's modal focus trap can steal focus back from TinyMCE. TinyMCE
     * renders parts of the editor (and its dialogs) outside the modal and uses
     * an iframe for the editable document, so the trap made the reply editor
     * appear read-only and also prevented keyboard paste.
     */
    const replyModal = document.getElementById('replyTicketModal');
    if (replyModal) {
        document.addEventListener('focusin', (event) => {
            if (!replyModal.classList.contains('show')) {
                return;
            }

            const target = event.target;
            if (target && target.closest && target.closest('.tox-tinymce, .tox-tinymce-aux, .tox-dialog, .moxman-window, .tam-assetmanager-root')) {
                event.stopImmediatePropagation();
            }
        });

        replyModal.addEventListener('shown.bs.modal', () => {
            if (typeof tinymce === 'undefined') {
                const response = document.getElementById('description');
                if (response) {
                    response.focus();
                }
                return;
            }

            if (!tinymce.get('description')) {
                replyModal.querySelectorAll('textarea.sd-deferred-editor').forEach((textarea) => {
                    textarea.classList.add('tinymce_complex');
                });
                tinymce.remove('.tinymce_complex');
                tinymce.init({
                    mode: 'textareas',
                    theme: 'silver',
                    branding: false,
                    editor_selector: 'tinymce_complex',
                    forced_root_block: false,
                    force_p_newlines: false,
                    force_br_newlines: true,
                    relative_urls: true,
                    remove_script_host: false,
                    removed_menuitems: 'newdocument',
                    valid_elements: '*[*]',
                    plugins: [
                        'advlist autolink lists link image charmap print preview hr anchor pagebreak',
                        'searchreplace wordcount visualblocks visualchars code fullscreen',
                        'insertdatetime media nonbreaking save table contextmenu directionality',
                        'emoticons template paste textcolor colorpicker textpattern imagetools'
                    ],
                    toolbar1: 'insertfile undo redo | bold italic | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image | formatselect fontsizeselect',
                    toolbar2: 'media | forecolor backcolor emoticons',
                    image_advtab: true,
                    templates: [
                        {title: 'Test template 1', content: 'Test 1'},
                        {title: 'Test template 2', content: 'Test 2'}
                    ],
                    theme_advanced_buttons1: 'code,newdocument,|,bold,italic,underline,strikethrough,|,justifyleft,justifycenter,justifyright,justifyfull,styleselect,formatselect,fontselect,fontsizeselect',
                    theme_advanced_buttons2: 'cut,copy,paste,pastetext,pasteword,|,bullist,numlist,|,outdent,indent,|,undo,redo,|,link,unlink,anchor,image,cleanup,|,forecolor,backcolor,removeformat,|,charmap,emotions,iespell,media,|,fullscreen,attribs',
                    theme_advanced_buttons3: '',
                    theme_advanced_toolbar_location: 'top',
                    theme_advanced_toolbar_align: 'center',
                    style_formats: [
                        {title: 'Bold text', inline: 'b'},
                        {title: 'Red text', inline: 'span', styles: {color: '#ff0000'}},
                        {title: 'Red header', block: 'h1', styles: {color: '#ff0000'}},
                        {title: 'Example 1', inline: 'span', classes: 'example1'},
                        {title: 'Example 2', inline: 'span', classes: 'example2'},
                        {title: 'Table styles'},
                        {title: 'Table row 1', selector: 'tr', classes: 'tablerow1'}
                    ],
                    height: '350px',
                    width: '100%',
                    file_browser_callback: function (field_name, url, type, win) {
                        tinymce.activeEditor.windowManager.open(
                            {
                                title: 'My file browser',
                                url: '../appCore/addons/mod_media/index_tiny.php' + '?type=' + type,
                                width: 800,
                                height: 600
                            },
                            {
                                window: win,
                                input: field_name
                            }
                        );
                    },
                    setup: (editor) => {
                        if (editor.id === 'description') {
                            editor.on('init', () => editor.focus());
                        }
                    }
                });
            }

            /* TinyMCE finishes creating its iframe asynchronously. */
            const focusResponseEditor = () => {
                const editor = tinymce.get('description');
                if (editor && editor.initialized) {
                    editor.focus();
                    return;
                }

                const response = document.getElementById('description');
                if (response && response.offsetParent !== null) {
                    response.focus();
                }
            };

            window.setTimeout(focusResponseEditor, 50);
            window.setTimeout(focusResponseEditor, 250);
        });

        const replyForm = document.getElementById('reply_ticket_form');
        if (replyForm) {
            replyForm.addEventListener('submit', () => {
                if (typeof tinymce !== 'undefined') {
                    tinymce.triggerSave();
                }
            });
        }
    }

    /* ---------- Ticket view: tabs ---------- */
    const tabs = document.querySelectorAll('.sd-tab');
    if (tabs.length) {
        const panels = document.querySelectorAll('.sd-tabpanel');

        tabs.forEach((tab) => {
            tab.addEventListener('click', () => {
                activateTab(tab);
            });

            tab.addEventListener('keydown', (event) => {
                const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
                if (keys.indexOf(event.key) === -1) {
                    return;
                }

                event.preventDefault();
                const currentIndex = Array.prototype.indexOf.call(tabs, tab);
                let nextIndex = currentIndex;

                if (event.key === 'ArrowRight') {
                    nextIndex = (currentIndex + 1) % tabs.length;
                } else if (event.key === 'ArrowLeft') {
                    nextIndex = (currentIndex - 1 + tabs.length) % tabs.length;
                } else if (event.key === 'Home') {
                    nextIndex = 0;
                } else if (event.key === 'End') {
                    nextIndex = tabs.length - 1;
                }

                const nextTab = tabs[nextIndex];
                activateTab(nextTab);
                nextTab.focus();
            });
        });

        const activateTab = (tab) => {
            const targetId = tab.getAttribute('data-tab-target');
            const panel = document.getElementById(targetId);
            if (!panel) {
                return;
            }

            tabs.forEach((t) => {
                t.classList.remove('is-active');
                t.setAttribute('aria-selected', 'false');
            });
            panels.forEach((p) => p.classList.remove('is-active'));

            tab.classList.add('is-active');
            tab.setAttribute('aria-selected', 'true');
            panel.classList.add('is-active');
        };
    }

    /* ---------- Ticket view: scrollable description fade ---------- */
    document.querySelectorAll('.sd-description-scroll').forEach((el) => {
        const body = el.closest('.sd-card__body');
        if (!body) {
            return;
        }

        const update = () => {
            const overflow = el.scrollHeight > el.clientHeight + 1;
            const atBottom = overflow && el.scrollTop + el.clientHeight >= el.scrollHeight - 4;
            const atTop = el.scrollTop <= 4;
            body.classList.toggle('has-overflow', overflow);
            body.classList.toggle('is-scrolled-end', atBottom);
            body.classList.toggle('has-scrolled-top', overflow && !atTop);
        };

        update();
        el.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
    });

    /* ---------- Ticket view: reply modal resolution summary ---------- */
    const replyStatus = document.querySelector('#replyTicketModal select[name="status"]');
    const resolutionField = document.getElementById('resolutionSummaryField');
    if (replyStatus && resolutionField) {
        const resolutionInput = resolutionField.querySelector('textarea[name="resolution_summary"]');

        const toggleResolution = () => {
            const show = replyStatus.value === 'Resolved';
            resolutionField.style.display = show ? '' : 'none';
            if (resolutionInput) {
                if (show) {
                    resolutionInput.setAttribute('required', 'required');
                } else {
                    resolutionInput.removeAttribute('required');
                }
            }
        };

        replyStatus.addEventListener('change', toggleResolution);
        toggleResolution();
    }
});


/* ---- Suggested answers on a ticket: knowledge base articles, and an optional AI draft for the reply -------------------------------------------- */
(function () {
    'use strict';
    // the script is loaded before the page body: start when the page is there
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', startSuggestions); } else { startSuggestions(); }

    function startSuggestions() {
    var box = document.getElementById('sdSuggest');
    if (!box) { return; }
    var note = document.getElementById('sdSuggestNote');
    var list = document.getElementById('sdSuggestList');
    var draftBtn = document.getElementById('sdDraftBtn');

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (text) { e.textContent = text; }
        return e;
    }

    // put some HTML into the reply editor, opening the reply window first
    function insertIntoReply(html, replace) {
        var opener = document.querySelector('.sd-reply-open');
        if (opener) { opener.click(); }
        var tries = 0;
        var timer = setInterval(function () {
            tries++;
            var editor = (typeof tinymce !== 'undefined') ? tinymce.get('description') : null;
            if (editor && editor.initialized) {
                clearInterval(timer);
                if (replace && !editor.getContent({format: 'text'}).trim()) { editor.setContent(html); } else { editor.insertContent(html); }
            } else if (tries > 40) {
                clearInterval(timer);
                var area = document.getElementById('description');
                if (area) { area.value += html; }
            }
        }, 150);
    }

    function render(data) {
        list.innerHTML = '';
        if (!data.articles.length) {
            note.textContent = 'No matching article was found in the knowledge base.';
        } else {
            note.textContent = 'These knowledge base articles match this ticket. Open one to check it, or add its link to your reply.';
        }
        data.articles.forEach(function (a) {
            var li = el('li', 'sd-suggest__item');
            var head = el('div', 'sd-suggest__head');
            head.appendChild(el('strong', 'sd-suggest__title', a.title));
            head.appendChild(el('span', 'sd-suggest__tag', a.faq ? 'FAQ' : (a.type ? a.type.charAt(0).toUpperCase() + a.type.slice(1) : 'Article')));
            li.appendChild(head);
            if (a.snippet) { li.appendChild(el('p', 'sd-suggest__snippet', a.snippet)); }
            var actions = el('div', 'sd-suggest__actions');
            var open = el('a', 'sd-btn sd-btn--ghost sd-btn--sm', 'Open');
            open.href = a.url; open.target = '_blank'; open.rel = 'noopener';
            var add = el('button', 'sd-btn sd-btn--outline sd-btn--sm', 'Add link to reply');
            add.type = 'button';
            add.addEventListener('click', function () {
                var p = document.createElement('p');
                p.appendChild(document.createTextNode('You can find more information here: '));
                var link = document.createElement('a'); link.href = a.url; link.setAttribute('data-mce-href', a.url); link.textContent = a.title;   // data-mce-href: the editor keeps the complete address
                p.appendChild(link);
                insertIntoReply(p.outerHTML, false);
            });
            actions.appendChild(open); actions.appendChild(add);
            li.appendChild(actions);
            list.appendChild(li);
        });
        if (data.ai && data.articles.length) { draftBtn.hidden = false; }
    }

    fetch(box.getAttribute('data-url'), {credentials: 'same-origin'})
        .then(function (r) { return r.json(); })
        .then(function (data) { if (data && data.success) { render(data); } else { note.textContent = 'Suggestions are not available now.'; } })
        .catch(function () { note.textContent = 'Suggestions are not available now.'; });

    draftBtn.addEventListener('click', function () {
        draftBtn.disabled = true;
        var old = draftBtn.innerHTML;
        draftBtn.textContent = 'Writing a draft...';
        var body = new FormData();
        body.append('ticket_id', box.getAttribute('data-ticket'));
        body.append('authentic_request', box.getAttribute('data-signature'));
        fetch(box.getAttribute('data-draft-url'), {method: 'POST', body: body, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.success) {
                    insertIntoReply(data.html, true);
                    note.textContent = 'A draft was written by AI from these articles and put in your reply. Please read it and correct it before you send it.';
                } else {
                    note.textContent = (data && data.message) || 'No draft could be made now.';
                }
            })
            .catch(function () { note.textContent = 'No draft could be made now.'; })
            .then(function () { draftBtn.disabled = false; draftBtn.innerHTML = old; });
    });
    }
})();
