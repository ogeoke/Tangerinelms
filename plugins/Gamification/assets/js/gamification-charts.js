/**
 * LMS Gamification — Overview chart + filters (Phase 2, mock data only).
 * Requires Chart.js (vendored at assets/vendor/chart.umd.min.js, loaded
 * before this file) and window.Gamification from gamification-core.js.
 */
(function () {
    'use strict';

    if (typeof window.Chart === 'undefined') {
        return; // Chart.js failed to load - the view's own accessible summary still works.
    }

    /** 120000 -> "120K XP", 1250000 -> "1.25M XP", 3750 -> "3,750 XP". */
    function formatXpValue(value) {
        var abs = Math.abs(value);
        if (abs >= 1000000) {
            return trimDecimal(value / 1000000) + 'M XP';
        }
        if (abs >= 1000) {
            return trimDecimal(value / 1000) + 'K XP';
        }
        return Math.round(value).toLocaleString() + ' XP';
    }

    function trimDecimal(n) {
        return (Math.round(n * 100) / 100).toString();
    }

    function formatDateLabel(iso) {
        if (!iso) return '';
        var d = new Date(iso + 'T00:00:00');
        if (isNaN(d.getTime())) return iso;
        return d.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' });
    }

    function primaryColor() {
        var style = getComputedStyle(document.getElementById('gmf-app') || document.body);
        return {
            base: style.getPropertyValue('--gmf-primary').trim() || '#6d28d9',
            dark: style.getPropertyValue('--gmf-primary-dark').trim() || '#4c1d95',
            border: style.getPropertyValue('--gmf-border').trim() || '#e4e7ec',
            inkSoft: style.getPropertyValue('--gmf-ink-soft').trim() || '#5b6472',
        };
    }

    // ------------------------------------------------------------- XP chart
    function initXpChart() {
        var canvas = document.getElementById('gmf-xp-chart-canvas');
        var dataScript = document.getElementById('gmf-xp-chart-data');
        var filter = document.getElementById('gmf-chart-period');
        if (!canvas || !dataScript) return;

        // DOM-level guard (survives even if this script tag were somehow
        // included twice on the same page, unlike a plain module-scope
        // flag) so the period <select> never accumulates duplicate change
        // listeners; the chart instance itself is separately guarded via
        // Chart.getChart()/.destroy() below on every (re)build.
        var filterAlreadyBound = filter && filter.dataset.gmfBound === '1';

        var periods = JSON.parse(dataScript.textContent);
        var titleEl = document.querySelector('[data-gmf-chart-title]');
        var subtitleEl = document.querySelector('[data-gmf-chart-subtitle]');
        var summaryEl = document.querySelector('[data-gmf-chart-summary]');
        var colors = primaryColor();

        function buildChart(periodKey) {
            var period = periods[periodKey];
            if (!period) return;

            if (titleEl) titleEl.textContent = period.title;
            if (subtitleEl) subtitleEl.textContent = period.unit_label;
            canvas.setAttribute('aria-label', period.title + ': bar chart, ' + period.unit_label.toLowerCase());

            var labels = period.points.map(function (p) { return p.label; });
            var values = period.points.map(function (p) { return p.value; });
            var dates = period.points.map(function (p) { return p.date; });

            // Reuse an existing instance on this canvas instead of stacking
            // duplicates (matters if this script runs more than once, or a
            // fragment re-render calls initXpChart() again).
            var existing = window.Chart.getChart(canvas);
            if (existing) existing.destroy();

            // eslint-disable-next-line no-new
            new window.Chart(canvas, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: colors.base,
                        hoverBackgroundColor: colors.dark,
                        borderRadius: 8,
                        maxBarThickness: 46,
                        borderSkipped: false,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: 220 },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: colors.inkSoft, font: { size: 12 } } },
                        y: {
                            beginAtZero: true,
                            grid: { color: colors.border, drawTicks: false },
                            border: { display: false },
                            ticks: {
                                color: colors.inkSoft,
                                font: { size: 11 },
                                callback: function (v) { return formatXpValue(v).replace(' XP', ''); },
                            },
                        },
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            displayColors: false,
                            callbacks: {
                                title: function (items) { return formatXpValue(items[0].parsed.y); },
                                label: function (item) { return formatDateLabel(dates[item.dataIndex]); },
                            },
                        },
                    },
                },
            });

            if (summaryEl) {
                var parts = period.points.map(function (p) {
                    return p.label + ': ' + formatXpValue(p.value);
                });
                summaryEl.textContent = period.title + ' (' + period.unit_label + '). ' + parts.join(', ') + '.';
            }
        }

        buildChart((filter && filter.value) || 'week');
        if (filter && !filterAlreadyBound) {
            filter.addEventListener('change', function () { buildChart(filter.value); });
            filter.dataset.gmfBound = '1';
        }
    }

    // ------------------------------------------------------ Page-level filter
    function initPeriodFilter() {
        var select = document.getElementById('gmf-page-period');
        var dataScript = document.getElementById('gmf-page-period-data');
        if (!select || !dataScript) return;
        var periods = JSON.parse(dataScript.textContent);

        function apply(periodKey) {
            var period = periods[periodKey];
            if (!period) return;

            document.querySelectorAll('[data-gmf-kpi-value]').forEach(function (el) {
                var base = parseFloat(el.getAttribute('data-gmf-kpi-value'));
                var type = el.getAttribute('data-gmf-kpi-type');
                var scaled = base * period.multiplier;
                el.textContent = type === 'percent'
                    ? Math.round(scaled) + '%'
                    : Math.round(scaled).toLocaleString();
            });
            document.querySelectorAll('[data-gmf-kpi-trend]').forEach(function (el) {
                // The static "%" sign lives in the surrounding markup, not
                // in this span, so only the number is replaced here.
                var base = parseFloat(el.getAttribute('data-gmf-kpi-trend'));
                el.textContent = Math.max(0, Math.round(base * Math.min(period.multiplier, 1.6)));
            });
            document.querySelectorAll('[data-gmf-rule-count]').forEach(function (el) {
                var base = parseFloat(el.getAttribute('data-gmf-rule-count'));
                el.textContent = Math.round(base * period.multiplier).toLocaleString();
            });
            document.querySelectorAll('[data-gmf-learner-xp]').forEach(function (el) {
                var base = parseFloat(el.getAttribute('data-gmf-learner-xp'));
                el.textContent = Math.round(base * period.multiplier).toLocaleString() + ' XP';
            });

            document.querySelectorAll('[data-gmf-context]').forEach(function (el) {
                el.textContent = 'vs ' + period.label.toLowerCase();
            });
        }

        apply(select.value);
        if (select.dataset.gmfBound !== '1') {
            select.addEventListener('change', function () { apply(select.value); });
            select.dataset.gmfBound = '1';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        initXpChart();
        initPeriodFilter();
    });
})();
