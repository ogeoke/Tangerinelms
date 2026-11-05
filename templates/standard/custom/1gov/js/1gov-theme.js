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

    window.OneGovTheme = {
        font: FONT,
        palette: PALETTE,
        isDark: function () {
            return document.documentElement.getAttribute('data-theme') === 'dark';
        }
    };
})(window);
