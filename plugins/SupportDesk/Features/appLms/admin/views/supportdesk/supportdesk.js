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
