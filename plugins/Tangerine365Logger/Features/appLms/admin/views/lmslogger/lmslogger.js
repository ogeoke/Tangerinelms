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

        function populateDrawer(log) {
            drawerData = log;
            setDetail('[data-detail-id]', String(log.id));
            setDetail('[data-detail-type-breadcrumb]', titleCase(log.logtype) + ' Logs');
            setDetail('[data-detail-action]', log.action);
            setDetail('[data-detail-action-row]', log.action);
            setDetail('[data-detail-event-type]', log.event_type || titleCase(log.logtype) + ' event');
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
