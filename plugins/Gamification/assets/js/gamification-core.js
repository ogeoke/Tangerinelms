/**
 * LMS Gamification — shared runtime.
 * Reusable helpers used by every Gamification screen: icon refresh, tab
 * switching, modal open/close, and the shared toast notifications. Loaded
 * before gamification-admin.js / gamification-learner.js, which only
 * add screen-specific behaviour on top of window.Gamification.
 */
(function () {
    'use strict';

    function refreshIcons() {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    }

    // ---------------------------------------------------------------- Tabs
    function initTabs(root) {
        root.querySelectorAll('[data-gmf-tabs]').forEach(function (nav) {
            nav.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-gmf-tab]');
                if (!trigger || !nav.contains(trigger)) return;
                event.preventDefault();
                var group = nav.getAttribute('data-gmf-tabs');
                var target = trigger.getAttribute('data-gmf-tab');
                nav.querySelectorAll('[data-gmf-tab]').forEach(function (btn) {
                    btn.classList.toggle('is-active', btn === trigger);
                });
                document.querySelectorAll('[data-gmf-tab-panel="' + group + '"]').forEach(function (panel) {
                    panel.classList.toggle('is-active', panel.getAttribute('data-gmf-panel') === target);
                    panel.hidden = panel.getAttribute('data-gmf-panel') !== target;
                });
            });
        });
    }

    // --------------------------------------------------------------- Modal
    // Modals can stack (e.g. the icon picker opened from the Level modal):
    // openModals is kept in open order, Escape closes only the topmost one,
    // and each closed modal returns focus to whatever opened it.
    var openModals = [];

    function openModal(id) {
        var overlay = document.getElementById(id);
        if (!overlay || !overlay.hidden) return;
        overlay.gmfReturnFocus = document.activeElement;
        overlay.hidden = false;
        overlay.style.zIndex = openModals.length ? String(5000 + openModals.length * 10) : '';
        openModals.push(overlay);
        refreshIcons();
        var focusable = overlay.querySelector('[data-gmf-autofocus]') || overlay.querySelector('input, select, textarea, button');
        if (focusable) focusable.focus();
        if (openModals.length === 1) document.addEventListener('keydown', escHandler);
    }

    function closeModal(idOrEl) {
        var overlay = typeof idOrEl === 'string' ? document.getElementById(idOrEl) : idOrEl;
        if (!overlay || overlay.hidden) return;
        overlay.hidden = true;
        overlay.style.zIndex = '';
        openModals = openModals.filter(function (el) { return el !== overlay; });
        if (!openModals.length) document.removeEventListener('keydown', escHandler);
        var returnTo = overlay.gmfReturnFocus;
        overlay.gmfReturnFocus = null;
        // Opened from a row "..." menu item (now hidden)? Return to its trigger.
        var rowMenu = returnTo && returnTo.closest ? returnTo.closest('.gmf-row-menu') : null;
        if (rowMenu) returnTo = rowMenu.parentElement.querySelector('[data-gmf-row-menu-trigger]') || returnTo;
        if (returnTo && document.contains(returnTo) && typeof returnTo.focus === 'function') returnTo.focus();
        overlay.dispatchEvent(new CustomEvent('gmf:modal-closed'));
    }

    // Modals opened with gmf_modal_open(..., ['static' => true]) carry
    // data-gmf-backdrop="static" / data-gmf-keyboard="false" (the Bootstrap
    // backdrop: 'static' / keyboard: false equivalents): the backdrop and
    // Escape never dismiss them - only an explicit close control does.
    function escHandler(event) {
        if (event.key !== 'Escape' || !openModals.length) return;
        event.preventDefault();
        var top = openModals[openModals.length - 1];
        if (top.getAttribute('data-gmf-keyboard') === 'false') return;
        closeModal(top);
    }

    // X / Cancel ([data-gmf-close-modal]) first fire a cancelable
    // "gmf:modal-close-request" so a modal can intercept it (e.g. to confirm
    // discarding unsaved changes). closeModal() itself always closes.
    function requestClose(overlay) {
        var request = new CustomEvent('gmf:modal-close-request', { cancelable: true });
        if (overlay.dispatchEvent(request)) closeModal(overlay);
    }

    function initModals(root) {
        root.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-open-modal]');
            if (opener) {
                event.preventDefault();
                openModal(opener.getAttribute('data-gmf-open-modal'));
                return;
            }
            var closer = event.target.closest('[data-gmf-close-modal]');
            if (closer) {
                event.preventDefault();
                requestClose(closer.closest('.gmf-modal-overlay'));
                return;
            }
            if (event.target.classList.contains('gmf-modal-overlay') && event.target.getAttribute('data-gmf-backdrop') !== 'static') {
                closeModal(event.target);
            }
        });
    }

    // --------------------------------------------------------------- Toasts
    // One reusable toast for every Gamification notification (admin and
    // learner): white card, semantic left accent, tinted icon circle, title +
    // message, close button. Call Gamification.toast({ type, icon, title,
    // message, duration, dismissible, celebrate }). Types: success (default),
    // info, warning, error, demo. The container (#gmf-toast-stack, output by
    // _page-close.php) carries the configured position and point terminology.
    var TOAST_TYPES = {
        success: { icon: 'circle-check', duration: 6000 },
        info: { icon: 'info', duration: 6000 },
        warning: { icon: 'triangle-alert', duration: 8000 },
        error: { icon: 'circle-x', duration: 8000 },
        demo: { icon: 'zap', duration: 6000 }
    };
    var TOAST_POSITIONS = ['top-right', 'top-left', 'bottom-right', 'bottom-left'];
    var TOAST_MAX_VISIBLE = 4;
    var toastStack = null;
    var toastQueue = [];

    function ensureStack() {
        if (toastStack && document.body.contains(toastStack)) return toastStack;
        toastStack = document.getElementById('gmf-toast-stack');
        if (!toastStack) {
            toastStack = document.createElement('div');
            toastStack.id = 'gmf-toast-stack';
            document.body.appendChild(toastStack);
        }
        setToastPosition(toastStack.getAttribute('data-position'));
        return toastStack;
    }

    function setToastPosition(position) {
        var stack = toastStack || ensureStack();
        if (TOAST_POSITIONS.indexOf(position) === -1) position = 'top-right';
        stack.setAttribute('data-position', position);
        stack.className = 'gmf-toast-container gmf-toast-container--' + position;
    }

    function pushToast(options) {
        toastQueue.push(options || {});
        drainToasts();
    }

    function drainToasts() {
        var stack = ensureStack();
        while (toastQueue.length && stack.querySelectorAll('.gmf-toast:not(.is-leaving)').length < TOAST_MAX_VISIBLE) {
            renderToast(stack, toastQueue.shift());
        }
    }

    function renderToast(stack, options) {
        var type = TOAST_TYPES[options.type] ? options.type : 'success';
        var config = TOAST_TYPES[type];
        var dismissible = options.dismissible !== false;
        var duration = options.duration === undefined ? config.duration : options.duration;
        var el = document.createElement('div');
        el.className = 'gmf-toast gmf-toast--' + type + (options.celebrate ? ' gmf-toast--celebrate' : '');
        // Errors interrupt; everything else (celebrations included) is polite.
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.setAttribute('aria-live', type === 'error' ? 'assertive' : 'polite');
        el.setAttribute('aria-atomic', 'true');
        el.innerHTML =
            '<span class="gmf-toast__accent" aria-hidden="true"></span>' +
            '<span class="gmf-toast__icon" aria-hidden="true"><i data-lucide="' + escapeHtml(options.icon || config.icon) + '"></i></span>' +
            '<div class="gmf-toast__content">' +
            '<p class="gmf-toast__title">' + escapeHtml(options.title || '') + '</p>' +
            (options.message ? '<p class="gmf-toast__message">' + escapeHtml(options.message) + '</p>' : '') +
            '</div>' +
            (dismissible ? '<button type="button" class="gmf-toast__close" aria-label="Dismiss notification"><i data-lucide="x" aria-hidden="true"></i></button>' : '');

        // Newest toast sits nearest the anchored edge.
        var bottom = (stack.getAttribute('data-position') || '').indexOf('bottom') === 0;
        if (bottom) stack.appendChild(el); else stack.insertBefore(el, stack.firstChild);
        refreshIcons();

        var timer = null;
        var remaining = duration;
        var startedAt = 0;
        function start() {
            if (!remaining || remaining <= 0 || el.dataset.dismissed) return;
            startedAt = Date.now();
            timer = window.setTimeout(dismiss, remaining);
        }
        function pause() {
            if (!timer) return;
            window.clearTimeout(timer);
            timer = null;
            remaining -= Date.now() - startedAt;
        }
        function dismiss() {
            if (el.dataset.dismissed) return;
            el.dataset.dismissed = '1';
            window.clearTimeout(timer);
            el.classList.add('is-leaving');
            var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.setTimeout(function () {
                el.remove();
                drainToasts();
            }, reduced ? 0 : 200);
        }
        // Hovering or focusing a toast pauses auto-dismiss.
        el.addEventListener('mouseenter', pause);
        el.addEventListener('mouseleave', function () { if (!el.contains(document.activeElement)) start(); });
        el.addEventListener('focusin', pause);
        el.addEventListener('focusout', function (event) { if (!el.contains(event.relatedTarget) && !el.matches(':hover')) start(); });
        if (dismissible) el.querySelector('.gmf-toast__close').addEventListener('click', dismiss);
        start();
        return el;
    }

    // "1 XP" / "250 XP" using the configured point terminology (exposed on
    // the toast container by _page-close.php).
    function formatPoints(amount) {
        var stack = ensureStack();
        var n = Number(amount) || 0;
        var unit = Math.abs(n) === 1
            ? (stack.getAttribute('data-point-singular') || 'XP')
            : (stack.getAttribute('data-point-plural') || 'XP');
        return n.toLocaleString('en-US') + ' ' + unit;
    }

    function escapeHtml(value) {
        var div = document.createElement('div');
        div.textContent = value;
        return div.innerHTML;
    }

    document.addEventListener('DOMContentLoaded', function () {
        initTabs(document);
        initModals(document);
        refreshIcons();
    });

    window.Gamification = window.Gamification || {};
    window.Gamification.refreshIcons = refreshIcons;
    window.Gamification.openModal = openModal;
    window.Gamification.closeModal = closeModal;
    window.Gamification.toast = pushToast;
    window.Gamification.setToastPosition = setToastPosition;
    window.Gamification.formatPoints = formatPoints;
    window.Gamification.escapeHtml = escapeHtml;
})();
