/*
 * 1Gov theme script. Loaded in <head> only when Util_use1GovBranding() is true
 * (layout/partials/onegov_theme_assets.html.twig).
 *
 * Everything lives on window.OneGovTheme; nothing else is touched globally
 * apart from merging chart defaults into window.Apex.
 */
(function (window) {
    'use strict';

    var FONT = 'Geist, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif';

    // ECMS chart palette (--chart-1..5), plus the muted text and border colours.
    var PALETTE = ['#177248', '#26bf79', '#ec9c13', '#e05269', '#8c4dcb'];

    // ApexCharts writes font-family inline on every SVG text node, so CSS cannot
    // reach it. Its documented global, window.Apex, supplies defaults that a
    // chart's own options still override.
    function applyChartDefaults() {
        var current = window.Apex || {};
        var chart = current.chart || {};
        window.Apex = Object.assign({}, current, {
            chart: Object.assign({}, chart, { fontFamily: chart.fontFamily || FONT }),
            colors: current.colors || PALETTE,
            grid: Object.assign({ borderColor: '#e5e5e5', strokeDashArray: 0 }, current.grid || {}),
            dataLabels: Object.assign({ style: { fontFamily: FONT } }, current.dataLabels || {})
        });
    }

    applyChartDefaults();

    // Chart.js draws on <canvas>, so its axis and legend text can only follow
    // Geist through its own defaults. Set them once the page's scripts have
    // loaded Chart.js (v2 `defaults.global` or v3+ `defaults.font`), then
    // redraw charts that inline scripts already created.
    function applyChartJsDefaults() {
        var Chart = window.Chart;
        if (!Chart || !Chart.defaults) {
            return;
        }
        var muted = getComputedStyle(document.body).getPropertyValue('--og-muted-foreground').trim() || '#737373';
        if (Chart.defaults.font) {
            Chart.defaults.font.family = FONT;
            Chart.defaults.color = muted;
        } else if (Chart.defaults.global) {
            Chart.defaults.global.defaultFontFamily = FONT;
            Chart.defaults.global.defaultFontColor = muted;
        }
        var instances = Chart.instances ? Object.values(Chart.instances) : [];
        instances.forEach(function (chart) {
            if (chart && typeof chart.update === 'function') {
                chart.update();
            }
        });
    }

    window.addEventListener('load', applyChartJsDefaults);

    // My Courses filter bar (widget/coursefilter): the mobile collapse button
    // only says "Filter tab open/close". Give it a filter icon, a "Filters"
    // label and a chevron; Bootstrap's collapse keeps aria-expanded in sync,
    // which the CSS uses to turn the chevron. The original labels stay in the
    // DOM and are hidden by CSS only once this has run.
    var SVG_NS = 'http://www.w3.org/2000/svg';

    function icon(className, paths) {
        var svg = document.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('class', className);
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        paths.forEach(function (d) {
            var path = document.createElementNS(SVG_NS, 'path');
            path.setAttribute('d', d);
            svg.appendChild(path);
        });
        return svg;
    }

    function enhanceFilterToggle() {
        var toggle = document.querySelector('nav.filterBar .filterBar__mobile .navbar-toggle[data-bs-target]');
        if (!toggle || toggle.classList.contains('og-filter-toggle')) {
            return;
        }
        var panel = document.querySelector(toggle.getAttribute('data-bs-target'));
        var label = document.createElement('span');
        label.className = 'og-filter-toggle__label';
        label.textContent = 'Filters';

        // Lucide "sliders-horizontal" and "chevron-down", inlined because
        // lucide.createIcons() has already run when this executes.
        toggle.prepend(icon('og-filter-toggle__icon', [
            'M21 4h-7', 'M10 4H3', 'M21 12h-9', 'M8 12H3', 'M21 20h-5', 'M12 20H3',
            'M14 2v4', 'M8 10v4', 'M16 18v4'
        ]), label);
        toggle.appendChild(icon('og-filter-toggle__chevron', ['m6 9 6 6 6-6']));
        if (panel && panel.id) {
            toggle.setAttribute('aria-controls', panel.id);
        }
        toggle.setAttribute('aria-expanded', panel && panel.classList.contains('show') ? 'true' : 'false');
        toggle.classList.add('og-filter-toggle');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', enhanceFilterToggle);
    } else {
        enhanceFilterToggle();
    }

    // Course catalogue category tree (appLms/views/catalog/catalog.html.twig,
    // bootstrap-treeview 1.2.0).
    //
    // Why chevrons vanished: base.js's enableLucideTreeview() converts the
    // tree's `span.icon.lucide-*` placeholders into Lucide SVGs and patches
    // `render` on `$(el).data('treeview')` to repeat that after each redraw.
    // In bootstrap-treeview 1.2.0 that data object is only the public API
    // facade; the internal tree calls its own prototype render(), so the patch
    // never runs. The first paint is converted, and every select/expand
    // redraws raw empty placeholders.
    //
    // For 1Gov: keep the original call, then watch the tree and convert after
    // every redraw, whatever triggers it. The same pass adds tree semantics
    // and trims the "&nbsp;&nbsp;" the template prefixes to "All courses".
    var originalEnableLucideTreeview = window.enableLucideTreeview;

    function decorateCategoryTree(root) {
        var api = window.jQuery ? window.jQuery(root).data('treeview') : null;
        var list = root.querySelector('ul.list-group');
        if (list) {
            list.setAttribute('role', 'tree');
            list.setAttribute('aria-label', 'Course categories');
        }
        root.querySelectorAll('li.list-group-item[data-nodeid]').forEach(function (item) {
            var node = api && api.getNode ? api.getNode(Number(item.getAttribute('data-nodeid'))) : null;
            var level = item.querySelectorAll('.indent').length + 1;
            item.setAttribute('role', 'treeitem');
            item.setAttribute('aria-level', String(level));
            item.style.setProperty('--og-tree-level', String(level - 1));
            item.setAttribute('aria-selected', item.classList.contains('node-selected') ? 'true' : 'false');
            if (node && node.nodes && node.nodes.length) {
                item.setAttribute('aria-expanded', node.state && node.state.expanded ? 'true' : 'false');
                item.classList.add('og-tree-parent');
            }
            var text = item.lastChild;
            if (text && text.nodeType === 3 && /^\s/.test(text.nodeValue)) {
                text.nodeValue = text.nodeValue.replace(/^[\s ]+/, '');
            }
            item.querySelectorAll('.expand-icon').forEach(function (chevron) {
                chevron.setAttribute('aria-hidden', 'true');
            });
        });
    }

    if (typeof originalEnableLucideTreeview === 'function') {
        window.enableLucideTreeview = function (treeElement) {
            var root = treeElement && treeElement.jquery ? treeElement[0] : treeElement;
            originalEnableLucideTreeview.apply(this, arguments);
            if (!root || root.__ogTreeObserver || !window.MutationObserver) {
                return;
            }
            var busy = false;
            var refresh = function () {
                if (busy) {
                    return;
                }
                busy = true;
                if (root.querySelector('span.icon[class*="lucide-"]')) {
                    // Re-running the original converts the new placeholders
                    // (its render patch is already flagged, so it is not stacked).
                    originalEnableLucideTreeview(root);
                }
                decorateCategoryTree(root);
                observer.takeRecords();
                busy = false;
            };
            var observer = new MutationObserver(refresh);
            observer.observe(root, { childList: true, subtree: true });
            root.__ogTreeObserver = observer;
            refresh();
            addCategoryDrawer(root);
        };
    }

    // Below 768px the category list would push the courses far down, so it
    // becomes a drawer: a "Categories" trigger showing the current selection,
    // closed by default, closed again after a category is chosen. Wider
    // screens never see the trigger (CSS), and the tree itself is untouched.
    function addCategoryDrawer(root) {
        if (root.id !== 'treeview1' || root.__ogDrawer || !window.jQuery) {
            return;
        }
        var column = root.parentElement;
        var trigger = document.createElement('button');
        var current = document.createElement('span');
        trigger.type = 'button';
        trigger.className = 'og-category-toggle';
        trigger.setAttribute('aria-controls', root.id);
        trigger.setAttribute('aria-expanded', 'false');
        current.className = 'og-category-toggle__current';
        var title = document.createElement('span');
        title.className = 'og-category-toggle__label';
        title.textContent = 'Categories';
        trigger.append(icon('og-category-toggle__icon', ['M3 6h18', 'M7 12h10', 'M10 18h4']), title, current,
            icon('og-filter-toggle__chevron', ['m6 9 6 6 6-6']));
        column.insertBefore(trigger, root);
        column.classList.add('og-category-column', 'og-category-closed');

        var setOpen = function (open) {
            column.classList.toggle('og-category-closed', !open);
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        var showSelection = function () {
            var selected = root.querySelector('li.node-selected');
            current.textContent = selected ? selected.textContent.replace(/[\s ]+/g, ' ').trim() : '';
        };
        trigger.addEventListener('click', function () {
            setOpen(column.classList.contains('og-category-closed'));
        });
        window.jQuery(root).on('nodeSelected', function () {
            window.setTimeout(showSelection, 0);
            if (window.matchMedia('(max-width: 767.98px)').matches) {
                setOpen(false);
            }
        });
        showSelection();
        root.__ogDrawer = trigger;
    }

    // Shared LightBox (lib/js_utils.js, loaded before this file) re-centres
    // its hidden, viewport-sized YUI panel on every scroll. Centring puts it at
    // scrollY + offset, so each scroll to the bottom moved it lower and the
    // page never ended (course catalogue). The catalogue also calls
    // `new LightBox().init()` on every list render, adding another panel and
    // scroll listener each time. Here: centre only while visible (and just
    // before it opens), and reuse the first panel for later instances.
    function guardLightBox() {
        var LightBox = window.LightBox;
        if (!LightBox || !LightBox.prototype || LightBox.prototype.ogGuarded) {
            return;
        }
        var init = LightBox.prototype.init;
        LightBox.prototype.init = function () {
            var result = init.apply(this, arguments);
            var panel = this.overlay_light;
            if (panel && !panel.ogGuarded) {
                var center = panel.center;
                panel.center = function () {
                    if (this.cfg.getProperty('visible')) {
                        return center.apply(this, arguments);
                    }
                };
                panel.beforeShowEvent.subscribe(function () {
                    center.call(panel);
                });
                panel.ogGuarded = true;
                LightBox.prototype.overlay_light = panel;
            }
            return result;
        };
        LightBox.prototype.ogGuarded = true;
    }

    guardLightBox();

    // Knowledge Assistant widget: its script never sizes the textarea (the
    // full page one does), so grow it with the text up to the CSS max-height
    // and shrink it back once a question is sent.
    function autoGrowWidgetQuestion() {
        var input = document.getElementById('ka-widget-question');
        if (!input || !document.body.classList.contains('theme-1gov')) {
            return;
        }
        var resize = function () {
            input.style.height = 'auto';
            input.style.height = input.scrollHeight + 'px';
        };
        input.addEventListener('input', resize);
        if (input.form) {
            input.form.addEventListener('submit', function () {
                window.setTimeout(resize, 0);
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', autoGrowWidgetQuestion);
    } else {
        autoGrowWidgetQuestion();
    }

    window.OneGovTheme = {
        font: FONT,
        palette: PALETTE,
        isDark: function () {
            return document.documentElement.getAttribute('data-theme') === 'dark';
        }
    };
})(window);
