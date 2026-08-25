/**
 * Knowledge Repository - admin behaviours.
 * Loaded by show / edit / categories / tags admin views.
 * Requires global krConfig = {ajaxUrl, authenticRequest, itemId, lang}.
 */
/*global krConfig, initTinyMCEAll, tinymce*/
(function ($) {
    'use strict';

    if (typeof krConfig === 'undefined') {
        return;
    }

    function post(task, data) {
        var fd = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData)) {
            Object.keys(data).forEach(function (k) {
                fd.append(k, data[k]);
            });
        }
        fd.append('authentic_request', krConfig.authenticRequest);

        return fetch(krConfig.ajaxUrl + '/' + task, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json();
        });
    }

    function flash(node, message) {
        var msg = node.querySelector('.kr-block__msg');
        if (!msg) {
            return;
        }
        msg.textContent = message || '';
        if (message) {
            window.setTimeout(function () {
                msg.textContent = '';
            }, 2500);
        }
    }

    function collectBlockData(block) {
        var id = block.getAttribute('data-id');
        var type = block.getAttribute('data-type');
        var data = {
            id: id,
            knowledge_item_id: krConfig.itemId,
            content_type: type,
            title: ''
        };

        if (tinymce && tinymce.triggerSave) {
            tinymce.triggerSave();
        }

        var titleEl = block.querySelector('[name="kr_title_' + id + '"]');
        if (titleEl) {
            data.title = titleEl.value;
        }

        var contentEl = block.querySelector('[name="kr_content_' + id + '"]');
        var questionEl = block.querySelector('[name="kr_question_' + id + '"]');
        var answerEl = block.querySelector('[name="kr_answer_' + id + '"]');

        if (type === 'faq') {
            data.question = questionEl ? questionEl.value : '';
            data.answer = answerEl ? answerEl.value : '';
        } else if (type !== 'file') {
            data.content = contentEl ? contentEl.value : '';
        }

        return data;
    }

    // ------------------------------------------------------------------ blocks

    $(document).on('click', '.kr-add-block', function () {
        var btn = this;
        post('addblock', {
            knowledge_item_id: krConfig.itemId,
            content_type: $(btn).data('type')
        }).then(function (json) {
            if (!json.success) {
                window.alert(krConfig.lang.uploadError);
                return;
            }
            var wrap = document.getElementById('kr_blocks');
            var tmp = document.createElement('div');
            tmp.innerHTML = json.html;
            var node = tmp.firstElementChild;
            wrap.appendChild(node);
            var empty = document.getElementById('kr_blocks_empty');
            if (empty) {
                empty.parentNode.removeChild(empty);
            }
            if (typeof initTinyMCEAll === 'function') {
                initTinyMCEAll();
            }
            node.scrollIntoView({behavior: 'smooth'});
        });
    });

    $(document).on('click', '.kr-save-block', function () {
        var block = this.closest('.kr-block');
        post('saveblock', collectBlockData(block)).then(function (json) {
            flash(block, json.success ? '\u2713' : krConfig.lang.uploadError);
        });
    });

    $(document).on('click', '.kr-move-up, .kr-move-down', function () {
        var block = this.closest('.kr-block');
        var up = this.classList.contains('kr-move-up');
        post('moveblock', {id: block.getAttribute('data-id'), direction: up ? 'up' : 'down'})
            .then(function (json) {
                if (!json.success) {
                    return;
                }
                if (up && block.previousElementSibling) {
                    block.parentNode.insertBefore(block, block.previousElementSibling);
                } else if (!up && block.nextElementSibling) {
                    block.parentNode.insertBefore(block.nextElementSibling, block);
                }
            });
    });

    $(document).on('click', '.kr-del-block', function () {
        var block = this.closest('.kr-block');
        if (!window.confirm(krConfig.lang.confirmDeleteBlock)) {
            return;
        }
        post('delblock', {id: block.getAttribute('data-id')}).then(function (json) {
            if (json.success) {
                block.parentNode.removeChild(block);
            } else {
                window.alert(krConfig.lang.uploadError);
            }
        });
    });

    // ------------------------------------------------------------- attachments

    $(document).on('change', '.kr-file-input', function () {
        var input = this;
        if (!input.files || !input.files.length) {
            return;
        }
        var fd = new FormData();
        fd.append('file', input.files[0]);
        fd.append('knowledge_item_id', krConfig.itemId);
        fd.append('content_id', input.getAttribute('data-content-id'));

        post('uploadattachment', fd).then(function (json) {
            input.value = '';
            if (!json.success) {
                window.alert(json.message || krConfig.lang.uploadError);
                return;
            }
            var listId = json.attachment.content_id > 0
                ? 'kr_block_' + json.attachment.content_id
                : 'kr_item_attachments';
            /* attachment rows live in .kr-attachments inside the block card */
            var host = document.getElementById(listId);
            var list = host ? host.querySelector('.kr-attachments') : null;
            if (!list) {
                list = document.getElementById('kr_item_attachments');
            }
            var row = document.createElement('div');
            row.className = 'kr-attachment';
            row.setAttribute('data-id', json.attachment.id);
            var a = document.createElement('a');
            a.href = json.attachment.download_url;
            a.textContent = json.attachment.original_filename;
            var del = document.createElement('button');
            del.type = 'button';
            del.className = 'kr-btn-icon kr-del-attachment';
            del.setAttribute('data-id', json.attachment.id);
            del.textContent = '\u2715';
            row.appendChild(a);
            row.appendChild(del);
            list.appendChild(row);
        });
    });

    $(document).on('click', '.kr-del-attachment', function () {
        var row = this.closest('.kr-attachment');
        post('delattachment', {id: this.getAttribute('data-id')}).then(function (json) {
            if (json.success) {
                row.parentNode.removeChild(row);
            } else {
                window.alert(krConfig.lang.uploadError);
            }
        });
    });

    // ---------------------------------------------------------------- show page

    $(document).on('click', '.kr-delete', function () {
        if (!window.confirm(krConfig.lang.confirmDeleteItem)) {
            return;
        }
        post('delete', {id: this.getAttribute('data-id')}).then(function () {
            window.location.reload();
        });
    });

    $(document).on('click', '.kr-publish, .kr-archive', function () {
        post('setstatus', {
            id: this.getAttribute('data-id'),
            status: this.classList.contains('kr-publish') ? 'published' : 'archived'
        }).then(function () {
            window.location.reload();
        });
    });

    // ---------------------------------------------------------- categories page

    $(document).on('click', '.kr-cat-edit', function () {
        var form = document.querySelector('.kr-category-form');
        if (!form) {
            return;
        }
        form.querySelector('[name="id"]').value = this.getAttribute('data-id');
        form.querySelector('[name="name"]').value = this.getAttribute('data-name');
        form.querySelector('[name="parent_id"]').value = this.getAttribute('data-parent') || '';
        form.querySelector('[name="description"]').value = this.getAttribute('data-description');
        form.scrollIntoView({behavior: 'smooth'});
    });

    $(document).on('click', '.kr-cat-move-up, .kr-cat-move-down', function () {
        post('movecategory', {
            id: this.getAttribute('data-id'),
            direction: this.classList.contains('kr-cat-move-up') ? 'up' : 'down'
        }).then(function () {
            window.location.reload();
        });
    });

    $(document).on('click', '.kr-cat-delete', function () {
        if (!window.confirm(krConfig.lang.confirmDelete)) {
            return;
        }
        post('delcategory', {id: this.getAttribute('data-id')}).then(function () {
            window.location.reload();
        });
    });

    // --------------------------------------------------------------- tags page

    $(document).on('click', '.kr-tag-edit', function () {
        var current = this.getAttribute('data-name');
        var name = window.prompt('', current);
        if (name === null || name.trim() === '' || name.trim() === current.trim()) {
            return;
        }
        post('renametag', {id: this.getAttribute('data-id'), name: name.trim()}).then(function () {
            window.location.reload();
        });
    });

    $(document).on('click', '.kr-tag-delete', function () {
        if (!window.confirm(krConfig.lang.confirmDelete)) {
            return;
        }
        post('deltag', {id: this.getAttribute('data-id')}).then(function () {
            window.location.reload();
        });
    });

})(jQuery);
