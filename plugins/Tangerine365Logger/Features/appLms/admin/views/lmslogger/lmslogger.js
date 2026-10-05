(function () {
    'use strict';

    function ready() {
        var toggle = document.querySelector('[data-filter-toggle]'), filters = document.getElementById('audit-filters');
        if (toggle && filters) toggle.addEventListener('click', function () {
            var opening = filters.hasAttribute('hidden');
            filters.toggleAttribute('hidden');
            toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
        });
        document.querySelectorAll('[data-date-range]').forEach(function (button) {
            button.addEventListener('click', function () {
                var end = new Date(), start = new Date(), days = button.getAttribute('data-date-range');
                if (days !== 'today') start.setDate(end.getDate() - (parseInt(days, 10) - 1));
                var format = function (date) {
                    return date.toISOString().slice(0, 10);
                };
                document.querySelector('[name="start_date"]').value = format(start);
                document.querySelector('[name="end_date"]').value = format(end);
            });
        });
        var pageSize = document.querySelector('[data-page-size]');
        if (pageSize) pageSize.addEventListener('change', function () {
            var url = new URL(window.location.href);
            url.searchParams.set('limit', pageSize.value);
            url.searchParams.set('page', '1');
            window.location.assign(url.toString());
        });

        var drawerLayer = document.querySelector('[data-log-drawer]');
        var drawer = drawerLayer ? drawerLayer.querySelector('.audit-drawer') : null;
        var drawerBody = drawerLayer ? drawerLayer.querySelector('[data-drawer-body]') : null;
        var drawerLoading = drawerLayer ? drawerLayer.querySelector('[data-drawer-loading]') : null;
        var drawerError = drawerLayer ? drawerLayer.querySelector('[data-drawer-error]') : null;
        var drawerContent = drawerLayer ? drawerLayer.querySelector('[data-drawer-content]') : null;
        var drawerTrigger = null, activeLogId = null, drawerRequest = null, previousOverflow = '';
        var drawerData = {};

        function setDetail(selector, value) {
            var element = drawerLayer.querySelector(selector);
            if (element) element.textContent = value || 'Not recorded';
        }

        function normalizeDescription(value) {
            return String(value || '').replace(/<br\s*\/?\s*>/gi, '\n');
        }

        function copyText(value) {
            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(value);
            }
            return new Promise(function (resolve, reject) {
                var input = document.createElement('textarea');
                input.value = value;
                input.setAttribute('readonly', '');
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.appendChild(input);
                input.select();
                try {
                    if (!document.execCommand('copy')) throw new Error('Copy command failed');
                    resolve();
                } catch (error) {
                    reject(error);
                } finally {
                    document.body.removeChild(input);
                }
            });
        }

        var copyNoticeTimer;
        function showCopyFeedback(message) {
            if (window.toastr && typeof window.toastr.success === 'function') {
                window.toastr.success(message);
                return;
            }
            var notice = drawerLayer && drawerLayer.querySelector('[data-copy-notice]');
            if (!notice) return;
            clearTimeout(copyNoticeTimer);
            notice.textContent = message;
            notice.hidden = false;
            copyNoticeTimer = setTimeout(function () {
                notice.hidden = true;
            }, 1800);
        }

        function titleCase(value) {
            return value ? value.charAt(0).toUpperCase() + value.slice(1) : '';
        }

        function element(tag, className, text) {
            var node = document.createElement(tag);
            if (className) node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        }

        function fillList(container, rows) {
            container.textContent = '';
            (rows || []).forEach(function (row) {
                var wrap = element('div');
                wrap.appendChild(element('dt', '', row.label));
                var value = element('dd');
                value.appendChild(element('span', '', row.value === '' ? '—' : row.value));
                wrap.appendChild(value);
                container.appendChild(wrap);
            });
        }

        function toggleSection(selector, visible) {
            var section = drawerLayer.querySelector(selector);
            if (section) section.hidden = !visible;
        }

        function changeValue(value, kind) {
            var node = element('span', 'audit-change__value audit-change__value--' + kind, value === '' ? '(empty)' : value);
            if (value === '') node.classList.add('is-empty');
            return node;
        }

        function populateStructured(view) {
            view = view || {};
            var resourceFields = view.resource_fields || [], related = view.related || [], changes = view.changes || [], context = view.context || [];

            drawerLayer.querySelector('[data-detail-resource-type]').textContent = view.resource_type || 'Resource';
            fillList(drawerLayer.querySelector('[data-detail-resource]'), resourceFields);
            var relatedWrap = drawerLayer.querySelector('[data-detail-related-wrap]'), relatedList = drawerLayer.querySelector('[data-detail-related]');
            relatedList.textContent = '';
            related.forEach(function (item) {
                relatedList.appendChild(element('li', '', item));
            });
            if (view.related_total > related.length) relatedList.appendChild(element('li', 'audit-related__more', '… and ' + (view.related_total - related.length) + ' more'));
            drawerLayer.querySelector('[data-detail-related-label]').textContent = (view.related_label || 'Related') + ' (' + (view.related_total || related.length) + ')';
            relatedWrap.hidden = related.length === 0;
            toggleSection('[data-detail-resource-section]', resourceFields.length > 0 || related.length > 0);

            var changesBox = drawerLayer.querySelector('[data-detail-changes]');
            changesBox.textContent = '';
            changes.forEach(function (change) {
                var row = element('div', 'audit-change' + (change.redacted ? ' audit-change--redacted' : ''));
                row.appendChild(element('strong', 'audit-change__field', change.label));
                var values = element('div', 'audit-change__values');
                values.appendChild(changeValue(change.old, 'old'));
                values.appendChild(element('span', 'audit-change__arrow', '→'));
                values.appendChild(changeValue(change.new, 'new'));
                row.appendChild(values);
                changesBox.appendChild(row);
            });
            toggleSection('[data-detail-changes-section]', changes.length > 0);

            fillList(drawerLayer.querySelector('[data-detail-context]'), context);
            toggleSection('[data-detail-context-section]', context.length > 0);

            var outcomes = view.outcomes || [], outcomesBox = drawerLayer.querySelector('[data-detail-outcomes]');
            outcomesBox.textContent = '';
            outcomes.forEach(function (group) {
                var wrap = element('div', 'audit-related'), list = element('ul', '');
                wrap.appendChild(element('h4', '', group.label + ' (' + group.total + ')'));
                if (!group.items.length) list.appendChild(element('li', 'audit-related__more', 'None'));
                group.items.forEach(function (item) {
                    list.appendChild(element('li', '', item));
                });
                if (group.more > 0) list.appendChild(element('li', 'audit-related__more', '… and ' + group.more + ' more (not stored in the audit log)'));
                wrap.appendChild(list);
                outcomesBox.appendChild(wrap);
            });
            toggleSection('[data-detail-outcomes-section]', outcomes.length > 0);

            var resultRow = drawerLayer.querySelector('[data-detail-result-row]');
            resultRow.hidden = !view.result_label;
            drawerLayer.querySelector('[data-detail-result]').textContent = view.result_label || '';
        }

        function populateDrawer(log) {
            drawerData = log;
            populateStructured(log.presentation);
            setDetail('[data-detail-id]', String(log.id));
            setDetail('[data-detail-type-breadcrumb]', titleCase(log.logtype) + ' Logs');
            setDetail('[data-detail-action]', log.action);
            setDetail('[data-detail-action-row]', log.action);
            var presentation = log.presentation || {};
            setDetail('[data-detail-event-type]', presentation.resource_title ? (presentation.resource_type ? presentation.resource_type + ': ' : '') + presentation.resource_title : (log.event_type || titleCase(log.logtype) + ' event'));
            setDetail('[data-detail-date]', log.date);
            setDetail('[data-detail-date-row]', log.date);
            setDetail('[data-detail-user]', log.userid);
            setDetail('[data-detail-ip]', log.ip);
            setDetail('[data-detail-browser]', log.browser);
            setDetail('[data-detail-os]', log.osplatform);
            setDetail('[data-detail-type]', titleCase(log.logtype));
            setDetail('[data-detail-url]', log.url);
            setDetail('[data-detail-file]', log.originatingfile);
            setDetail('[data-detail-description]', normalizeDescription(log.detail || 'No description recorded.'));
            setDetail('[data-detail-debug]', log.debuginfo || 'No technical information recorded.');
            var severity = ['success', 'info', 'warning', 'error', 'critical', 'system'].indexOf(log.severity) !== -1 ? log.severity : 'info';
            var badge = drawerLayer.querySelector('[data-detail-status]');
            badge.className = 'audit-status audit-status--' + severity;
            badge.querySelector('span').textContent = titleCase(severity);
            drawerLayer.querySelector('[data-detail-pdf]').setAttribute('href', log.pdf_url);
            drawerLayer.querySelector('[data-detail-text]').setAttribute('href', log.text_url);
            drawerLayer.querySelector('.audit-technical').removeAttribute('open');
            if (window.lucide) window.lucide.createIcons();
        }

        function loadDrawer(id) {
            activeLogId = id;
            drawerLoading.hidden = false;
            drawerError.hidden = true;
            drawerContent.hidden = true;
            if (drawerRequest) drawerRequest.abort();
            drawerRequest = new AbortController();
            fetch('index.php?r=alms/lmslogger/logdetails&id=' + encodeURIComponent(id), {
                credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                signal: drawerRequest.signal
            })
                .then(function (response) {
                    if (!response.ok) throw new Error('Request failed');
                    return response.json();
                })
                .then(function (payload) {
                    if (!payload.ok || !payload.log) throw new Error('Invalid response');
                    populateDrawer(payload.log);
                    drawerLoading.hidden = true;
                    drawerContent.hidden = false;
                })
                .catch(function (error) {
                    if (error.name === 'AbortError') return;
                    drawerLoading.hidden = true;
                    drawerError.hidden = false;
                });
        }

        function openDrawer(trigger) {
            drawerTrigger = trigger;
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            drawerLayer.hidden = false;
            requestAnimationFrame(function () {
                drawerLayer.classList.add('is-open');
                drawerLayer.querySelector('[data-drawer-close]').focus();
            });
            loadDrawer(trigger.getAttribute('data-log-details'));
        }

        function closeDrawer() {
            if (!drawerLayer || drawerLayer.hidden) return;
            if (drawerRequest) drawerRequest.abort();
            drawerLayer.classList.remove('is-open');
            document.body.style.overflow = previousOverflow;
            setTimeout(function () {
                drawerLayer.hidden = true;
                if (drawerTrigger) drawerTrigger.focus();
            }, 220);
        }

        function trapDrawerFocus(event) {
            if (event.key !== 'Tab' || !drawerLayer || drawerLayer.hidden) return;
            var focusable = Array.prototype.slice.call(drawer.querySelectorAll('button:not([disabled]), a[href], summary, [tabindex]:not([tabindex="-1"])')).filter(function (element) {
                return !element.closest('[hidden]');
            });
            if (!focusable.length) {
                event.preventDefault();
                drawer.focus();
                return;
            }
            var first = focusable[0], last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }

        document.querySelectorAll('[data-log-details]').forEach(function (button) {
            button.addEventListener('click', function () {
                openDrawer(button);
            });
        });
        if (drawerLayer) {
            drawerLayer.querySelectorAll('[data-drawer-close]').forEach(function (button) {
                button.addEventListener('click', closeDrawer);
            });
            drawerLayer.querySelector('[data-drawer-retry]').addEventListener('click', function () {
                loadDrawer(activeLogId);
            });
            drawer.addEventListener('keydown', trapDrawerFocus);
            drawerLayer.querySelectorAll('[data-copy-field]').forEach(function (button) {
                button.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    var field = button.getAttribute('data-copy-field');
                    var value = drawerData[field] || '';
                    if (!value) return;
                    var messages = {
                        ip: 'IP address copied',
                        url: 'URL copied',
                        originatingfile: 'File path copied',
                        debuginfo: 'Technical information copied'
                    };
                    copyText(String(value)).then(function () {
                        showCopyFeedback(messages[field] || 'Copied');
                    }).catch(function () {
                        showCopyFeedback('Unable to copy');
                    });
                });
            });
        }
        var modal = document.querySelector('[data-clear-modal]'), opener = document.querySelector('[data-clear-open]'),
            closer = document.querySelector('[data-clear-close]');
        if (opener && modal) opener.addEventListener('click', function () {
            modal.hidden = false;
            closer.focus();
        });
        if (closer && modal) closer.addEventListener('click', function () {
            modal.hidden = true;
            opener.focus();
        });
        if (modal) modal.addEventListener('click', function (event) {
            if (event.target === modal) modal.hidden = true;
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && drawerLayer && !drawerLayer.hidden) closeDrawer(); else if (event.key === 'Escape' && modal && !modal.hidden) {
                modal.hidden = true;
                if (opener) opener.focus();
            }
        });
        document.querySelectorAll('[data-copy], [data-copy-target]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                var target = button.getAttribute('data-copy-target');
                var node = target ? document.getElementById(target) : null;
                var copyText = node ? node.textContent : button.getAttribute('data-copy');
                if (!copyText || !navigator.clipboard) return;
                navigator.clipboard.writeText(copyText).then(function () {
                    var old = button.innerHTML;
                    button.textContent = 'Copied';
                    setTimeout(function () {
                        button.innerHTML = old;
                        if (window.lucide) window.lucide.createIcons();
                    }, 1200);
                });
            });
        });
        if (window.lucide) window.lucide.createIcons();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
}());
