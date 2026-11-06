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

    window.OneGovTheme = {
        font: FONT,
        palette: PALETTE,
        isDark: function () {
            return document.documentElement.getAttribute('data-theme') === 'dark';
        }
    };
})(window);
