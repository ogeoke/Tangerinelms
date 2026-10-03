(function () {
    'use strict';

    function init() {
        var page = document.querySelector('.el-page');
        var modalEl = document.getElementById('elPreviewModal');
        if (!page || !modalEl) return;

        var i18n = JSON.parse(document.getElementById('el-i18n').textContent);
        var state = modalEl.querySelector('[data-preview-state]');
        var content = modalEl.querySelector('[data-preview-content]');
        var frame = modalEl.querySelector('[data-frame]');
        var textBody = modalEl.querySelector('[data-text]');
        var imagesNotice = modalEl.querySelector('[data-images-notice]');
        var current = null;
        var request = 0;

        function icons() {
            if (window.lucide) window.lucide.createIcons();
        }

        function field(name) {
            return modalEl.querySelectorAll('[data-field="' + name + '"]');
        }

        function setText(name, value) {
            field(name).forEach(function (el) { el.textContent = value || '—'; });
        }

        function selectTab(name) {
            modalEl.querySelectorAll('[data-tab]').forEach(function (tab) {
                tab.setAttribute('aria-selected', tab.dataset.tab === name ? 'true' : 'false');
            });
            modalEl.querySelectorAll('[data-panel]').forEach(function (panel) {
                panel.hidden = panel.dataset.panel !== name;
            });
        }

        // The body is already redacted and purified server-side. The iframe has no script permission,
        // links are inert and the CSP blocks remote resources (tracking pixels) until the admin opts in.
        function renderBody(allowRemoteImages) {
            var data = current;
            if (!data.is_html) {
                frame.hidden = true;
                imagesNotice.hidden = true;
                textBody.hidden = false;
                textBody.textContent = data.body || '—';
                return;
            }
            var csp = "default-src 'none'; style-src 'unsafe-inline'; img-src data:" + (allowRemoteImages ? ' https: http:' : '');
            imagesNotice.hidden = allowRemoteImages || !/<img[^>]+src=["']?https?:/i.test(data.body);
            textBody.hidden = true;
            frame.hidden = false;
            frame.style.height = '';
            frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8">'
                + '<meta http-equiv="Content-Security-Policy" content="' + csp + '">'
                + '<style>body{margin:0;padding:20px 24px;font:14px/1.6 -apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#1f2937;overflow-wrap:anywhere}'
                + 'img{max-width:100%;height:auto}table{max-width:100%}a{pointer-events:none;cursor:default}</style>'
                + '</head><body>' + data.body + '</body></html>';
        }

        frame.addEventListener('load', function () {
            try {
                frame.style.height = Math.max(120, Math.min(frame.contentDocument.body.scrollHeight + 8, 640)) + 'px';
            } catch (e) { /* keep the CSS height */ }
        });

        function renderInfo(info) {
            var list = field('info')[0];
            list.textContent = '';
            Object.keys(info || {}).forEach(function (key) {
                var value = info[key];
                var dt = document.createElement('dt');
                var dd = document.createElement('dd');
                dt.textContent = key.replace(/_/g, ' ');
                dd.textContent = typeof value === 'object' && value !== null ? JSON.stringify(value) : String(value);
                list.appendChild(dt);
                list.appendChild(dd);
            });
        }

        function render(data) {
            current = data;
            ['recipient', 'sender', 'subject', 'sent_at', 'error_message'].forEach(function (name) {
                setText(name, data[name]);
            });
            var ok = data.status === 'success';
            field('status').forEach(function (el) {
                el.textContent = ok ? i18n.success : i18n.failed;
                el.className = 'el-badge el-badge--' + (ok ? 'success' : 'failed');
            });
            modalEl.querySelector('.el-meta__icon--status').classList.toggle('is-failed', !ok);
            modalEl.querySelector('.el-meta__icon--error').classList.toggle('is-failed', !!data.error_message);
            setText('response', data.error_message);
            renderInfo(data.additional);

            // Only tabs with data are shown.
            modalEl.querySelector('[data-tab="response"]').hidden = !data.error_message;
            modalEl.querySelector('[data-tab="info"]').hidden = !data.additional || !Object.keys(data.additional).length;
            selectTab('content');
            renderBody(false);
            state.hidden = true;
            content.hidden = false;
        }

        function showState(message) {
            content.hidden = true;
            state.hidden = false;
            state.textContent = message;
        }

        function openPreview(id) {
            var token = ++request;
            showState(i18n.loading);
            $(modalEl).modal('show');
            fetch('ajax.adm_server.php?r=alms/emaillogger/getLog&id=' + encodeURIComponent(id), {
                credentials: 'same-origin',
                headers: {'X-Signature': page.dataset.signature, 'Accept': 'application/json'}
            })
                .then(function (response) { return response.json(); })
                .then(function (resp) {
                    if (token !== request) return;
                    if (resp && resp.success) render(resp.data);
                    else showState((resp && resp.message) || i18n.loadFailed);
                })
                .catch(function () {
                    if (token === request) showState(i18n.loadFailed);
                });
        }

        function copy(button) {
            var value = modalEl.querySelector('dd[data-field="' + button.dataset.copy + '"]').textContent;
            var done = function () {
                button.classList.add('is-copied');
                button.setAttribute('title', i18n.copied);
                button.dataset.feedback = i18n.copied;
                setTimeout(function () {
                    button.classList.remove('is-copied');
                    button.setAttribute('title', i18n.copy);
                }, 1500);
            };
            var fallback = function () {
                var area = document.createElement('textarea');
                area.value = value;
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.opacity = '0';
                modalEl.appendChild(area); // inside the modal, which traps focus
                area.select();
                if (document.execCommand('copy')) done();
                modalEl.removeChild(area);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(value).then(done, fallback);
            } else {
                fallback();
            }
        }

        document.addEventListener('click', function (event) {
            var target = event.target.closest('[data-preview-id],[data-delete-id],[data-tab],[data-copy],[data-load-images]');
            if (!target) return;
            if (target.dataset.previewId) {
                openPreview(target.dataset.previewId);
            } else if (target.dataset.deleteId) {
                document.querySelector('[data-delete-input]').value = target.dataset.deleteId;
                $('#elDeleteModal').modal('show');
            } else if (target.dataset.tab) {
                selectTab(target.dataset.tab);
            } else if (target.dataset.copy) {
                copy(target);
            } else if (target.hasAttribute('data-load-images')) {
                renderBody(true);
            }
        });

        icons();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
