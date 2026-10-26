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

    /** 120000 -> "120K", 1250000 -> "1.25M", 3750 -> "3,750" (axis ticks). */
    function formatXpNumber(value) {
        var abs = Math.abs(value);
        if (abs >= 1000000) {
            return trimDecimal(value / 1000000) + 'M';
        }
        if (abs >= 1000) {
            return trimDecimal(value / 1000) + 'K';
        }
        return Math.round(value).toLocaleString();
    }

    /** "120K XP" / "3,750 Points" - the tenant's point terminology (Gamification.pointLabel). */
    function formatXpValue(value) {
        return formatXpNumber(value) + ' ' + window.Gamification.pointLabel(Math.round(value));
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
                                callback: function (v) { return formatXpNumber(v); },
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

    // ------------------------------------------------------ Header period filter
    // The period control is a real getContentHeader() header action button
    // (#gmf-period-trigger, see overview.php) with a plugin-owned dropdown
    // menu (#gmf-period-menu) anchored to it here, since no Bootstrap
    // dropdown JS component is loaded in this template - only its CSS (see
    // the ".gmf-period-menu" comment in gamification.css).
    function initPeriodFilter() {
        var trigger = document.getElementById('gmf-period-trigger');
        var menu = document.getElementById('gmf-period-menu');
        var dataScript = document.getElementById('gmf-page-period-data');
        if (!trigger || !menu || !dataScript) return;
        var periods = JSON.parse(dataScript.textContent);
        var items = Array.prototype.slice.call(menu.querySelectorAll('[data-gmf-period-option]'));
        if (trigger.dataset.gmfBound === '1') return;

        function setTriggerLabel(text) {
            // The button's real markup is `{$icon} {$label}` (see
            // getContentHeader() in lib/lib.template.php) - a plain text
            // node right after the icon, never a <span>, since $actions
            // only supports a plain-text label. The icon itself may
            // already have been swapped from <i data-lucide> to an inline
            // <svg> by the template's own lucide.createIcons() pass
            // (templates/standard/layout/base.html.twig) by the time this
            // runs, so the icon is found by its class, not its tag name.
            var icon = trigger.querySelector('.gmf-period-trigger__icon');
            var node = icon ? icon.nextSibling : trigger.firstChild;
            while (node && node.nodeType !== Node.TEXT_NODE) node = node.nextSibling;
            if (node) {
                node.textContent = ' ' + text;
            } else {
                trigger.appendChild(document.createTextNode(' ' + text));
            }
        }

        function closeMenu() {
            menu.classList.remove('show');
            trigger.setAttribute('aria-expanded', 'false');
        }

        function openMenu() {
            menu.classList.add('show');
            window.Gamification.positionMenu(trigger, menu, { align: 'start' });
            trigger.setAttribute('aria-expanded', 'true');
        }

        function focusItem(index) {
            var target = items[(index + items.length) % items.length];
            if (target) target.focus();
        }

        function apply(periodKey) {
            var period = periods[periodKey];
            if (!period) return;

            setTriggerLabel(period.label);
            items.forEach(function (item) {
                var isSelected = item.getAttribute('data-gmf-period-option') === periodKey;
                item.classList.toggle('is-selected', isSelected);
                item.setAttribute('aria-checked', isSelected ? 'true' : 'false');
            });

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
                el.textContent = window.Gamification.formatPoints(Math.round(base * period.multiplier));
            });

            document.querySelectorAll('[data-gmf-context]').forEach(function (el) {
                el.textContent = 'vs ' + period.label.toLowerCase();
            });
            // Real KPIs (badges, achievements, challenges): the stored
            // count for the period and its change vs the previous period -
            // never scaled. No trend when there is nothing to compare with.
            document.querySelectorAll('[data-gmf-kpi-real]').forEach(function (el) {
                var real = JSON.parse(el.getAttribute('data-gmf-kpi-real'));
                el.textContent = Number(real.values[periodKey] || 0).toLocaleString();
                var card = el.closest('.gmf-kpi-card');
                var strong = card.querySelector('[data-gmf-kpi-real-trend]');
                var trend = real.trends[periodKey];
                var context = card.querySelector('[data-gmf-context]');
                strong.hidden = trend === null || trend === undefined;
                if (strong.hidden) {
                    context.textContent = real.note || 'No earlier activity to compare';
                    return;
                }
                strong.classList.toggle('is-down', trend < 0);
                strong.querySelector('span').textContent = Math.abs(trend);
                var icon = strong.querySelector('[data-lucide], svg');
                if (icon) icon.outerHTML = '<i data-lucide="' + (trend < 0 ? 'arrow-down' : 'arrow-up') + '" aria-hidden="true"></i>';
                window.Gamification.refreshIcons();
            });
        }

        trigger.addEventListener('click', function (event) {
            event.stopPropagation();
            if (menu.classList.contains('show')) {
                closeMenu();
            } else {
                openMenu();
            }
        });
        trigger.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                openMenu();
                focusItem(event.key === 'ArrowDown' ? 0 : items.length - 1);
            }
        });

        menu.addEventListener('click', function (event) {
            var item = event.target.closest('[data-gmf-period-option]');
            if (!item) return;
            apply(item.getAttribute('data-gmf-period-option'));
            closeMenu();
            trigger.focus();
        });
        menu.addEventListener('keydown', function (event) {
            var currentIndex = items.indexOf(document.activeElement);
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                focusItem(currentIndex + 1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                focusItem(currentIndex - 1);
            } else if (event.key === 'Home') {
                event.preventDefault();
                focusItem(0);
            } else if (event.key === 'End') {
                event.preventDefault();
                focusItem(items.length - 1);
            } else if (event.key === 'Escape') {
                closeMenu();
                trigger.focus();
            }
        });

        document.addEventListener('click', function (event) {
            if (!menu.classList.contains('show')) return;
            if (menu.contains(event.target) || trigger.contains(event.target)) return;
            closeMenu();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && menu.classList.contains('show')) {
                closeMenu();
                trigger.focus();
            }
        });
        window.addEventListener('resize', closeMenu);
        window.addEventListener('scroll', closeMenu, true);

        trigger.dataset.gmfBound = '1';

        var initiallySelected = menu.querySelector('.is-selected');
        if (initiallySelected) apply(initiallySelected.getAttribute('data-gmf-period-option'));
    }

    document.addEventListener('DOMContentLoaded', function () {
        initXpChart();
        initPeriodFilter();
    });
})();
