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
            var tabs = function () { return Array.prototype.slice.call(nav.querySelectorAll('[data-gmf-tab]')); };
            var select = function (trigger) {
                var group = nav.getAttribute('data-gmf-tabs');
                var target = trigger.getAttribute('data-gmf-tab');
                tabs().forEach(function (btn) {
                    var on = btn === trigger;
                    btn.classList.toggle('is-active', on);
                    if (btn.getAttribute('role') === 'tab') {
                        btn.setAttribute('aria-selected', on ? 'true' : 'false');
                        btn.tabIndex = on ? 0 : -1;
                    }
                });
                document.querySelectorAll('[data-gmf-tab-panel="' + group + '"]').forEach(function (panel) {
                    panel.classList.toggle('is-active', panel.getAttribute('data-gmf-panel') === target);
                    panel.hidden = panel.getAttribute('data-gmf-panel') !== target;
                });
            };
            nav.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-gmf-tab]');
                if (!trigger || !nav.contains(trigger)) return;
                event.preventDefault();
                select(trigger);
            });
            // a role="tablist": Left / Right move between the tabs, as the ARIA tabs pattern expects
            if (nav.getAttribute('role') === 'tablist') {
                nav.addEventListener('keydown', function (event) {
                    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
                    var list = tabs();
                    var i = list.indexOf(document.activeElement);
                    if (i < 0) return;
                    event.preventDefault();
                    var next = list[(i + (event.key === 'ArrowRight' ? 1 : -1) + list.length) % list.length];
                    select(next);
                    next.focus();
                });
            }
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
    // One reusable renderer for every Gamification notification (admin and
    // learner). Call Gamification.toast({ type, title, message, icon,
    // duration, dismissible, celebrationLevel }). The type picks the semantic
    // tone and default icon; the celebration level (Settings ->
    // Notifications, carried by #gmf-toast-stack from _page-close.php, or
    // overridden per call) picks the presentation:
    //   standard - card with left accent, tinted icon circle, title above
    //              message;
    //   subtle   - compact single row: small icon, title and message inline;
    //   none     - celebration types (level, xp, badge, achievement,
    //              challenge) are not shown at all; other feedback still
    //              appears, in the low-disruption subtle style.
    // Only the toast is affected - the reward/event itself always happens.
    var TOAST_TYPES = {
        level: { tone: 'success', icon: 'crown', celebration: true },
        xp: { tone: 'success', icon: 'trophy', celebration: true },
        badge: { tone: 'success', icon: 'award', celebration: true },
        achievement: { tone: 'success', icon: 'target', celebration: true },
        challenge: { tone: 'info', icon: 'flag', celebration: true },
        success: { tone: 'success', icon: 'circle-check' },
        info: { tone: 'info', icon: 'info' },
        warning: { tone: 'warning', icon: 'triangle-alert' },
        error: { tone: 'error', icon: 'circle-x' },
        demo: { tone: 'neutral', icon: 'zap' }
    };
    // Auto-dismiss (ms) per presentation; warnings and errors stay longer.
    var TOAST_DURATIONS = {
        standard: { base: 6000, warning: 7000, error: 8000 },
        subtle: { base: 4000, warning: 5000, error: 6000 }
    };
    var TOAST_POSITIONS = ['top-right', 'top-left', 'bottom-right', 'bottom-left'];
    var CELEBRATION_LEVELS = ['standard', 'subtle', 'none'];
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
        setCelebrationLevel(toastStack.getAttribute('data-celebration'));
        return toastStack;
    }

    function setToastPosition(position) {
        var stack = toastStack || ensureStack();
        if (TOAST_POSITIONS.indexOf(position) === -1) position = 'top-right';
        stack.setAttribute('data-position', position);
        stack.className = 'gmf-toast-container gmf-toast-container--' + position;
    }

    function setCelebrationLevel(level) {
        var stack = toastStack || ensureStack();
        stack.setAttribute('data-celebration', CELEBRATION_LEVELS.indexOf(level) === -1 ? 'standard' : level);
    }

    function getCelebrationLevel() {
        return ensureStack().getAttribute('data-celebration');
    }

    function pushToast(options) {
        options = options || {};
        var type = TOAST_TYPES[options.type] ? options.type : 'success';
        var level = CELEBRATION_LEVELS.indexOf(options.celebrationLevel) === -1 ? getCelebrationLevel() : options.celebrationLevel;
        if (level === 'none' && TOAST_TYPES[type].celebration) return;
        toastQueue.push({ options: options, type: type, style: level === 'standard' ? 'standard' : 'subtle' });
        drainToasts();
    }

    function drainToasts() {
        var stack = ensureStack();
        while (toastQueue.length && stack.querySelectorAll('.gmf-toast:not(.is-leaving)').length < TOAST_MAX_VISIBLE) {
            var next = toastQueue.shift();
            renderToast(stack, next.options, next.type, next.style);
        }
    }

    function renderToast(stack, options, type, style) {
        var config = TOAST_TYPES[type];
        var tone = config.tone;
        var dismissible = options.dismissible !== false;
        var durations = TOAST_DURATIONS[style];
        var duration = options.duration === undefined ? (durations[tone] || durations.base) : options.duration;
        var icon = '<span class="gmf-toast__icon" aria-hidden="true"><i data-lucide="' + escapeHtml(options.icon || config.icon) + '"></i></span>';
        var title = escapeHtml(options.title || '');
        var message = options.message ? escapeHtml(options.message) : '';
        var el = document.createElement('div');
        el.className = 'gmf-toast gmf-toast--' + style + ' gmf-toast--' + tone;
        el.setAttribute('data-gmf-toast-type', type);
        // Errors interrupt; everything else (celebrations included) is polite.
        el.setAttribute('role', tone === 'error' ? 'alert' : 'status');
        el.setAttribute('aria-live', tone === 'error' ? 'assertive' : 'polite');
        el.setAttribute('aria-atomic', 'true');
        el.innerHTML = (style === 'standard'
            ? '<span class="gmf-toast__accent" aria-hidden="true"></span>' + icon +
              '<div class="gmf-toast__content"><p class="gmf-toast__title">' + title + '</p>' +
              (message ? '<p class="gmf-toast__message">' + message + '</p>' : '') + '</div>'
            : icon +
              '<p class="gmf-toast__content"><strong class="gmf-toast__title">' + title + '</strong>' +
              (message ? ' <span class="gmf-toast__message">' + message + '</span>' : '') + '</p>') +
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
        // An earned badge also gets confetti - only in the full (standard) celebration style
        if (type === 'badge' && style === 'standard') confetti(el);
        return el;
    }

    // ------------------------------------------------------------- Confetti
    // A short burst from an element (the badge toast), drawn on a canvas over
    // the page that ignores the pointer and removes itself after ~2.5 s. Off
    // when the learner prefers reduced motion.
    var CONFETTI_COLORS = ['#f59e0b', '#ef4444', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#facc15'];
    function confetti(from) {
        if (!window.requestAnimationFrame || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
        var canvas = document.createElement('canvas');
        var ctx = canvas.getContext && canvas.getContext('2d');
        if (!ctx) return;
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        var w = window.innerWidth;
        var h = window.innerHeight;
        canvas.width = w * dpr;
        canvas.height = h * dpr;
        canvas.className = 'gmf-confetti';
        canvas.setAttribute('aria-hidden', 'true');
        document.body.appendChild(canvas);
        ctx.scale(dpr, dpr);

        var box = from && from.getBoundingClientRect ? from.getBoundingClientRect() : null;
        var ox = box ? box.left + box.width / 2 : w / 2;
        var oy = box ? box.top + box.height / 2 : h / 3;
        var accent = window.getComputedStyle(from || document.documentElement).getPropertyValue('--gmf-primary').trim(); // the tenant colour, where the toast sees it
        var colors = accent ? CONFETTI_COLORS.concat([accent, accent]) : CONFETTI_COLORS;
        var pieces = [];
        for (var i = 0; i < 140; i++) {
            var angle = Math.random() * Math.PI * 2;
            var speed = 4 + Math.random() * 9;
            pieces.push({
                x: ox, y: oy,
                vx: Math.cos(angle) * speed,
                vy: Math.sin(angle) * speed - 6, // biased upwards, then falls
                size: 5 + Math.random() * 6,
                rot: Math.random() * Math.PI,
                spin: (Math.random() - 0.5) * 0.4,
                color: colors[i % colors.length],
                round: Math.random() < 0.3
            });
        }
        var LIFE = 2500;
        var t0 = null;
        function frame(now) {
            if (t0 === null) t0 = now;
            var age = now - t0;
            ctx.clearRect(0, 0, w, h);
            ctx.globalAlpha = age > LIFE - 700 ? Math.max(0, (LIFE - age) / 700) : 1; // fade out at the end
            pieces.forEach(function (p) {
                p.vx *= 0.985;
                p.vy = p.vy * 0.985 + 0.32; // drag and gravity
                p.x += p.vx;
                p.y += p.vy;
                p.rot += p.spin;
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot);
                ctx.fillStyle = p.color;
                if (p.round) {
                    ctx.beginPath();
                    ctx.arc(0, 0, p.size / 2.4, 0, Math.PI * 2);
                    ctx.fill();
                } else {
                    ctx.fillRect(-p.size / 2, -p.size / 4, p.size, p.size / 2);
                }
                ctx.restore();
            });
            if (age < LIFE) window.requestAnimationFrame(frame); else canvas.remove();
        }
        window.requestAnimationFrame(frame);
    }

    // Point terminology of the tenant (TerminologyService on the server,
    // exposed on the toast container by gmf_toast_container()). "XP" is only
    // the last-resort default when a page has no container.
    function pointLabel(amount) {
        var stack = ensureStack();
        var plural = stack.getAttribute('data-point-plural') || stack.getAttribute('data-point-singular') || 'XP';
        return Math.abs(Number(amount) || 0) === 1 ? (stack.getAttribute('data-point-singular') || plural) : plural;
    }

    // "1 XP" / "250 XP" / "-250 XP" with the configured terminology.
    function formatPoints(amount) {
        var n = Number(amount) || 0;
        return n.toLocaleString('en-US') + ' ' + pointLabel(n);
    }

    // "+500 XP" / "−250 XP" for transaction history (true minus sign).
    function formatSignedPoints(amount) {
        var n = Number(amount) || 0;
        return (n > 0 ? '+' : n < 0 ? '\u2212' : '') + Math.abs(n).toLocaleString('en-US') + ' ' + pointLabel(n);
    }

    // Applies terminology saved on the Settings page to this page without a reload.
    function setTerminology(terminology) {
        var stack = ensureStack();
        if (!terminology) return;
        stack.setAttribute('data-point-singular', terminology.singular || '');
        stack.setAttribute('data-point-plural', terminology.plural || '');
        stack.setAttribute('data-point-symbol', terminology.symbol || '');
    }

    // ------------------------------------------------------ Contextual menus
    // Shared placement for every popup action menu (row "..." menus, toolbar
    // menus, the Overview period menu). The menu is position: fixed and
    // anchored to its own trigger: end-aligned by default (start with
    // align: 'start'), a small gap below the trigger - or above it when
    // there isn't room below - and clamped inside the viewport. After
    // placing, the menu's real position is measured and corrected, so a
    // transformed ancestor or a theme-level transform on .dropdown-menu
    // can never pull it away from its trigger. Call after the menu is shown.
    var MENU_GAP = 6;
    var MENU_MARGIN = 8;

    function positionMenu(trigger, menu, options) {
        options = options || {};
        menu.style.maxHeight = '';
        menu.style.top = '0px';
        menu.style.left = '0px';
        var anchor = trigger.getBoundingClientRect();
        var viewportW = document.documentElement.clientWidth;
        var viewportH = window.innerHeight;
        var width = menu.offsetWidth;
        var height = menu.offsetHeight;
        var below = viewportH - anchor.bottom - MENU_GAP - MENU_MARGIN;
        var above = anchor.top - MENU_GAP - MENU_MARGIN;
        var placeAbove = height > below && above > below;
        var room = placeAbove ? above : below;
        if (height > room) {
            menu.style.maxHeight = Math.max(120, Math.floor(room)) + 'px';
            height = menu.offsetHeight;
        }
        var top = placeAbove ? anchor.top - MENU_GAP - height : anchor.bottom + MENU_GAP;
        var left = options.align === 'start' ? anchor.left : anchor.right - width;
        left = Math.max(MENU_MARGIN, Math.min(left, viewportW - width - MENU_MARGIN));
        menu.style.top = Math.round(top) + 'px';
        menu.style.left = Math.round(left) + 'px';
        var actual = menu.getBoundingClientRect();
        var dx = left - actual.left;
        var dy = top - actual.top;
        if (Math.abs(dx) > 0.5 || Math.abs(dy) > 0.5) {
            menu.style.top = Math.round(top + dy) + 'px';
            menu.style.left = Math.round(left + dx) + 'px';
        }
        menu.setAttribute('data-gmf-placement', placeAbove ? 'top' : 'bottom');
    }

    // ---------------------------------------------------- Section navigation
    // Shared by every admin and learner page (gmf_section_nav() in
    // gamification-view-helpers.php). The pill row scrolls
    // inside its own viewport when it doesn't fit the content column; this
    // keeps the chevron buttons / edge fades in step with the real scroll
    // position and width (ResizeObserver, so an LMS sidebar opening or
    // closing, zoom and orientation changes all count), keeps the active
    // pill in view on load, and makes the mobile section selector behave
    // like a menu (Escape, outside click, arrow keys).
    function initSectionNav() {
        var nav = document.querySelector('[data-gmf-section-nav]');
        if (!nav) return;
        var viewport = nav.querySelector('[data-gmf-nav-viewport]');
        var leftBtn = nav.querySelector('[data-gmf-nav-scroll="-1"]');
        var rightBtn = nav.querySelector('[data-gmf-nav-scroll="1"]');
        var active = viewport.querySelector('a[aria-current="page"]');
        var EDGE = 56; // space kept clear of an arrow + fade when revealing a pill

        function behavior() {
            return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
        }

        // Fades blend into whatever the LMS paints behind the nav.
        (function matchBackground() {
            for (var el = nav.parentElement; el; el = el.parentElement) {
                var bg = window.getComputedStyle(el).backgroundColor;
                if (bg && bg !== 'transparent' && !/rgba\([^)]*,\s*0\)$/.test(bg)) {
                    nav.style.setProperty('--gmf-nav-bg', bg);
                    return;
                }
            }
        })();

        function update() {
            var max = viewport.scrollWidth - viewport.clientWidth;
            var scrollable = viewport.clientWidth > 0 && max > 1;
            var moreLeft = scrollable && viewport.scrollLeft > 1;
            var moreRight = scrollable && viewport.scrollLeft < max - 1;
            nav.classList.toggle('is-scrollable', scrollable);
            nav.classList.toggle('has-more-left', moreLeft);
            nav.classList.toggle('has-more-right', moreRight);
            // Don't strand keyboard focus on an arrow that is about to hide.
            var focused = document.activeElement;
            leftBtn.hidden = !moreLeft;
            rightBtn.hidden = !moreRight;
            if (focused === leftBtn && !moreLeft) (moreRight ? rightBtn : viewport.querySelector('a')).focus();
            if (focused === rightBtn && !moreRight) (moreLeft ? leftBtn : viewport.querySelector('li:last-child a')).focus();
        }

        function reveal(link, animate) {
            var start = link.offsetLeft;
            var end = start + link.offsetWidth;
            var target = null;
            if (start - EDGE < viewport.scrollLeft) target = start - EDGE;
            else if (end + EDGE > viewport.scrollLeft + viewport.clientWidth) target = end + EDGE - viewport.clientWidth;
            if (target !== null) viewport.scrollTo({ left: Math.max(0, target), behavior: animate ? behavior() : 'auto' });
        }

        var frame = 0;
        viewport.addEventListener('scroll', function () {
            if (frame) return;
            frame = window.requestAnimationFrame(function () { frame = 0; update(); });
        }, { passive: true });

        [leftBtn, rightBtn].forEach(function (btn) {
            btn.addEventListener('click', function () {
                var step = Math.max(viewport.clientWidth * 0.7, 160);
                viewport.scrollBy({ left: step * Number(btn.getAttribute('data-gmf-nav-scroll')), behavior: behavior() });
            });
        });

        // Tabbing onto a pill hidden behind an arrow/fade brings it clear.
        viewport.addEventListener('focusin', function (event) {
            if (event.target.matches('a')) reveal(event.target, false);
        });

        // Is the pill fully visible and not under an arrow button?
        function isClear(link) {
            var max = viewport.scrollWidth - viewport.clientWidth;
            var start = link.offsetLeft - viewport.scrollLeft;
            var end = start + link.offsetWidth;
            var leftInset = viewport.scrollLeft > 1 ? 40 : 0;
            var rightInset = viewport.scrollLeft < max - 1 ? 40 : 0;
            return start >= leftInset - 1 && end <= viewport.clientWidth - rightInset + 1;
        }

        // Whenever the rail (re)appears or changes width: bring the active
        // pill into view the first time it has a width, and keep it in view
        // across resizes if it was in view before (so a user who scrolled
        // away is left alone); then refresh the arrows and fades.
        var lastWidth = 0;
        var activeWasClear = true;
        function measure() {
            var width = viewport.clientWidth;
            if (width && active && (!lastWidth || activeWasClear)) reveal(active, false);
            lastWidth = width;
            update();
            if (width && active) activeWasClear = isClear(active);
        }
        viewport.addEventListener('scroll', function () {
            if (active && viewport.clientWidth) activeWasClear = isClear(active);
        }, { passive: true });
        if (window.ResizeObserver) {
            var observer = new ResizeObserver(measure);
            observer.observe(viewport);
            observer.observe(viewport.firstElementChild);
        } else {
            window.addEventListener('resize', measure);
        }
        measure();

        // Mobile section selector (<details>): native Enter/Space toggling,
        // plus Escape / outside click to close and arrow-key movement.
        var select = nav.querySelector('[data-gmf-nav-select]');
        if (!select) return;
        var summary = select.querySelector('summary');
        var options = [].slice.call(select.querySelectorAll('.gmf-section-nav__option'));
        function close(focusSummary) {
            select.open = false;
            if (focusSummary) summary.focus();
        }
        document.addEventListener('click', function (event) {
            if (select.open && !select.contains(event.target)) close(false);
        });
        select.addEventListener('keydown', function (event) {
            var index = options.indexOf(document.activeElement);
            var next = null;
            if (event.key === 'Escape' && select.open) {
                event.preventDefault();
                close(true);
                return;
            }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (!select.open) select.open = true;
                if (index === -1) next = options.filter(function (o) { return o.classList.contains('is-active'); })[0] || options[0];
                else next = options[(index + (event.key === 'ArrowDown' ? 1 : options.length - 1)) % options.length];
            } else if (select.open && event.key === 'Home') next = options[0];
            else if (select.open && event.key === 'End') next = options[options.length - 1];
            if (next) {
                event.preventDefault();
                next.focus();
            }
        });
        select.addEventListener('focusout', function (event) {
            if (select.open && event.relatedTarget && !select.contains(event.relatedTarget)) close(false);
        });
    }

    function escapeHtml(value) {
        var div = document.createElement('div');
        div.textContent = value;
        return div.innerHTML;
    }

    // A select inside a narrow container can clip a long selected value; the full text stays available as the
    // select's tooltip (kept in step with the selection, delegated so selects added later are covered).
    function selectTitles() {
        function sync(select) {
            if (select.multiple || !select.options.length || select.selectedIndex < 0) return;
            select.title = select.options[select.selectedIndex].text;
        }
        function inScope(el) { return el.closest && el.closest('#gmf-app, .gmf-modal-overlay'); }
        document.querySelectorAll('#gmf-app select, .gmf-modal-overlay select').forEach(sync);
        document.addEventListener('change', function (event) {
            if (event.target.tagName === 'SELECT' && inScope(event.target)) sync(event.target);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initTabs(document);
        initSectionNav();
        initModals(document);
        selectTitles();
        refreshIcons();
    });

    window.Gamification = window.Gamification || {};
    window.Gamification.refreshIcons = refreshIcons;
    window.Gamification.openModal = openModal;
    window.Gamification.closeModal = closeModal;
    window.Gamification.toast = pushToast;
    window.Gamification.confetti = confetti;
    window.Gamification.setToastPosition = setToastPosition;
    window.Gamification.setCelebrationLevel = setCelebrationLevel;
    window.Gamification.getCelebrationLevel = getCelebrationLevel;
    window.Gamification.formatPoints = formatPoints;
    window.Gamification.formatSignedPoints = formatSignedPoints;
    window.Gamification.pointLabel = pointLabel;
    window.Gamification.setTerminology = setTerminology;
    window.Gamification.escapeHtml = escapeHtml;
    window.Gamification.positionMenu = positionMenu;
})();
