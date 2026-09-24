/**
 * LMS Gamification — shared runtime.
 * Reusable helpers used by every Gamification screen: icon refresh, tab
 * switching, modal open/close, and the celebration toast queue. Loaded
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
    var toastStack = null;
    var toastQueue = [];
    var toastShowing = false;

    var KIND_ICON = { xp: 'zap', badge: 'medal', achievement: 'trophy', level: 'crown', challenge: 'flag' };

    function ensureStack() {
        if (toastStack) return toastStack;
        toastStack = document.getElementById('gmf-toast-stack');
        if (!toastStack) {
            toastStack = document.createElement('div');
            toastStack.id = 'gmf-toast-stack';
            document.body.appendChild(toastStack);
        }
        var position = toastStack.getAttribute('data-position') || 'top-right';
        toastStack.className = 'gmf-toast-stack--' + position;
        return toastStack;
    }

    function pushToast(payload) {
        toastQueue.push(payload);
        drainToasts();
    }

    function drainToasts() {
        if (toastShowing) return;
        var payload = toastQueue.shift();
        if (!payload) return;
        toastShowing = true;
        renderToast(payload);
    }

    function renderToast(payload) {
        var stack = ensureStack();
        var el = document.createElement('div');
        el.className = 'gmf-toast gmf-toast--' + payload.kind + (payload.major ? ' is-major' : '');
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        var icon = KIND_ICON[payload.kind] || 'bell';
        el.innerHTML =
            '<span class="gmf-toast__icon"><i data-lucide="' + icon + '" aria-hidden="true"></i></span>' +
            '<span class="gmf-toast__body">' +
            '<span class="gmf-toast__eyebrow">' + escapeHtml(payload.eyebrow || '') + '</span>' +
            '<span class="gmf-toast__title">' + escapeHtml(payload.title || '') + '</span>' +
            (payload.body ? '<p class="gmf-toast__msg">' + escapeHtml(payload.body) + '</p>' : '') +
            (payload.xp ? '<span class="gmf-toast__xp">+' + payload.xp + ' XP</span>' : '') +
            '</span>' +
            '<button type="button" class="gmf-toast__close" aria-label="Dismiss">✕</button>';
        el.querySelector('.gmf-toast__close').addEventListener('click', function () { dismiss(el); });
        stack.appendChild(el);
        refreshIcons();
        var timer = window.setTimeout(function () { dismiss(el); }, 6500);
        el.addEventListener('mouseenter', function () { window.clearTimeout(timer); });

        function dismiss(node) {
            if (node.dataset.dismissed) return;
            node.dataset.dismissed = '1';
            node.classList.add('is-leaving');
            window.setTimeout(function () {
                node.remove();
                toastShowing = false;
                drainToasts();
            }, 180);
        }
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
    window.Gamification.escapeHtml = escapeHtml;
})();
