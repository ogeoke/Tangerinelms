(function () {
    'use strict';
    function ready() {
        var toggle = document.querySelector('[data-filter-toggle]'), filters = document.getElementById('audit-filters');
        if (toggle && filters) toggle.addEventListener('click', function () { var opening = filters.hasAttribute('hidden'); filters.toggleAttribute('hidden'); toggle.setAttribute('aria-expanded', opening ? 'true' : 'false'); });
        document.querySelectorAll('[data-date-range]').forEach(function (button) {
            button.addEventListener('click', function () {
                var end = new Date(), start = new Date(), days = button.getAttribute('data-date-range');
                if (days !== 'today') start.setDate(end.getDate() - (parseInt(days, 10) - 1));
                var format = function (date) { return date.toISOString().slice(0, 10); };
                document.querySelector('[name="start_date"]').value = format(start); document.querySelector('[name="end_date"]').value = format(end);
            });
        });
        var pageSize = document.querySelector('[data-page-size]');
        if (pageSize) pageSize.addEventListener('change', function () { var url = new URL(window.location.href); url.searchParams.set('limit', pageSize.value); url.searchParams.set('page', '1'); window.location.assign(url.toString()); });
        var modal = document.querySelector('[data-clear-modal]'), opener = document.querySelector('[data-clear-open]'), closer = document.querySelector('[data-clear-close]');
        if (opener && modal) opener.addEventListener('click', function () { modal.hidden = false; closer.focus(); });
        if (closer && modal) closer.addEventListener('click', function () { modal.hidden = true; opener.focus(); });
        if (modal) modal.addEventListener('click', function (event) { if (event.target === modal) modal.hidden = true; });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && modal && !modal.hidden) { modal.hidden = true; if (opener) opener.focus(); } });
        document.querySelectorAll('[data-copy], [data-copy-target]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault(); event.stopPropagation(); var target = button.getAttribute('data-copy-target'); var node = target ? document.getElementById(target) : null; var copyText = node ? node.textContent : button.getAttribute('data-copy');
                if (!copyText || !navigator.clipboard) return;
                navigator.clipboard.writeText(copyText).then(function () { var old = button.innerHTML; button.textContent = 'Copied'; setTimeout(function () { button.innerHTML = old; if (window.lucide) window.lucide.createIcons(); }, 1200); });
            });
        });
        if (window.lucide) window.lucide.createIcons();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
}());
