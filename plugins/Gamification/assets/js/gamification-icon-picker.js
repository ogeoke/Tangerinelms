/**
 * LMS Gamification — shared Lucide icon picker.
 *
 * One picker modal (partials/_icon-picker.php) serves every icon field on
 * the page. The icon list is window.Gamification.iconRegistry
 * (gamification-icon-registry.js, generated from the LMS's own Lucide
 * version), and only names the loaded Lucide bundle can render are offered.
 *
 * API (window.Gamification.iconPicker):
 *   open({ value, title, subtitle, onSelect })  picker keeps a draft selection;
 *                                                onSelect(name) runs on Done only
 *   setFieldValue(fieldEl, name)                 update a gmf_icon_field() field
 *   isValid(name) / label(name)
 *
 * gmf_icon_field() fields are wired automatically: their "Choose" button
 * (and the preview button) open the picker with the field's current value
 * and its own title/subtitle, and Done writes the name back to the field's
 * hidden input (firing "change"). Cancel, X, Escape and the backdrop all
 * close without committing.
 */
(function () {
    'use strict';

    var MODAL_ID = 'gmf-icon-picker';
    var BATCH = 180;

    var icons = [];       // [{ name, label, category, search }]
    var byName = {};
    var categories = [];  // [{ name, count }]
    var ready = false;

    var overlay, searchInput, catsWrap, grid, scroller, emptyEl, sentinel, statusEl, previewEl, labelEl, nameEl, doneBtn;
    var state = { draft: '', category: '', query: '', onSelect: null, results: [], rendered: 0 };
    var observer = null;

    function toPascal(name) {
        return name.replace(/(^\w|-\w)/g, function (m) { return m.replace('-', '').toUpperCase(); });
    }

    function humanize(name) {
        return name.split('-').map(function (part) { return part.charAt(0).toUpperCase() + part.slice(1); }).join(' ');
    }

    function lucideNode(name) {
        var lucide = window.lucide;
        return lucide && lucide.icons ? lucide.icons[toPascal(name)] : null;
    }

    function load() {
        if (ready) return true;
        var registry = window.Gamification && window.Gamification.iconRegistry;
        if (!registry || !window.lucide || !window.lucide.icons) return false;
        var counts = {};
        registry.icons.forEach(function (row) {
            var name = row[0];
            if (!lucideNode(name)) return; // never offer an icon this LMS can't render
            var icon = { name: name, label: humanize(name), category: registry.categories[row[1]] };
            icon.search = (name + ' ' + name.replace(/-/g, ' ') + ' ' + (row[2] || '')).toLowerCase();
            icons.push(icon);
            byName[name] = icon;
            counts[icon.category] = (counts[icon.category] || 0) + 1;
        });
        categories = Object.keys(counts).sort().map(function (cat) { return { name: cat, count: counts[cat] }; });
        ready = true;
        return true;
    }

    /** An <svg> for the icon, built straight from the Lucide icon node. */
    function renderIcon(name) {
        var node = lucideNode(name);
        if (node && typeof window.lucide.createElement === 'function') {
            var svg = window.lucide.createElement(node);
            svg.setAttribute('aria-hidden', 'true');
            svg.classList.add('lucide', 'lucide-' + name);
            return svg;
        }
        var i = document.createElement('i');
        i.setAttribute('data-lucide', name);
        i.setAttribute('aria-hidden', 'true');
        return i;
    }

    function setIcon(container, name) {
        container.innerHTML = '';
        if (name) {
            container.appendChild(renderIcon(name));
            if (container.querySelector('i[data-lucide]')) window.Gamification.refreshIcons();
        }
    }

    // ------------------------------------------------------------ Filters
    function renderCategories() {
        var pills = [{ name: '', label: 'All', count: icons.length }].concat(categories.map(function (c) {
            return { name: c.name, label: c.name, count: c.count };
        }));
        catsWrap.innerHTML = '';
        pills.forEach(function (pill) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'gmf-icon-picker__cat';
            btn.setAttribute('data-category', pill.name);
            btn.setAttribute('aria-pressed', String(state.category === pill.name));
            btn.tabIndex = state.category === pill.name ? 0 : -1; // one Tab stop; arrows move within
            btn.innerHTML = window.Gamification.escapeHtml(pill.label) + ' <span>' + pill.count + '</span>';
            catsWrap.appendChild(btn);
        });
    }

    function applyFilter() {
        var terms = state.query.trim().toLowerCase().split(/\s+/).filter(Boolean);
        state.results = icons.filter(function (icon) {
            if (state.category && icon.category !== state.category) return false;
            return terms.every(function (term) { return icon.search.indexOf(term) !== -1; });
        });
        grid.innerHTML = '';
        state.rendered = 0;
        scroller.scrollTop = 0;
        renderMore();
        emptyEl.hidden = state.results.length > 0;
        statusEl.textContent = state.results.length + (state.results.length === 1 ? ' icon' : ' icons');
    }

    // Tiles are added in batches as the grid scrolls, so opening the picker
    // or typing a search never builds ~1,800 SVGs at once.
    function renderMore() {
        var end = Math.min(state.rendered + BATCH, state.results.length);
        var fragment = document.createDocumentFragment();
        for (var i = state.rendered; i < end; i++) fragment.appendChild(buildTile(state.results[i]));
        grid.appendChild(fragment);
        state.rendered = end;
        syncTabStop();
    }

    function buildTile(icon) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'gmf-icon-tile';
        btn.setAttribute('data-icon', icon.name);
        btn.setAttribute('title', icon.label + ' (' + icon.name + ')');
        btn.setAttribute('aria-label', 'Select ' + icon.label + ' icon');
        btn.setAttribute('aria-pressed', String(icon.name === state.draft));
        btn.tabIndex = -1;
        btn.appendChild(renderIcon(icon.name));
        return btn;
    }

    // Roving tab stop: one tile (the selected one, else the first) is in the
    // Tab order; arrow keys move between tiles.
    function syncTabStop() {
        var tiles = grid.children;
        if (!tiles.length) return;
        var current = grid.querySelector('.gmf-icon-tile[tabindex="0"]');
        if (current) return;
        var selected = grid.querySelector('.gmf-icon-tile[aria-pressed="true"]');
        (selected || tiles[0]).tabIndex = 0;
    }

    function focusTile(tile) {
        if (!tile) return;
        [].forEach.call(grid.querySelectorAll('.gmf-icon-tile[tabindex="0"]'), function (t) { t.tabIndex = -1; });
        tile.tabIndex = 0;
        tile.focus();
    }

    function columns() {
        var tiles = grid.children;
        if (tiles.length < 2) return 1;
        var top = tiles[0].offsetTop;
        for (var i = 1; i < tiles.length; i++) if (tiles[i].offsetTop !== top) return i;
        return tiles.length;
    }

    // ------------------------------------------------------------ Selection
    function selectDraft(name) {
        state.draft = name;
        [].forEach.call(grid.querySelectorAll('.gmf-icon-tile[aria-pressed="true"]'), function (t) { t.setAttribute('aria-pressed', 'false'); });
        var tile = grid.querySelector('.gmf-icon-tile[data-icon="' + name + '"]');
        if (tile) tile.setAttribute('aria-pressed', 'true');
        updatePreview();
    }

    function updatePreview() {
        var icon = byName[state.draft];
        setIcon(previewEl, icon ? icon.name : '');
        labelEl.textContent = icon ? icon.label : 'No icon selected';
        nameEl.textContent = icon ? icon.name : '';
        doneBtn.disabled = !icon;
    }

    // ------------------------------------------------------------ Public API
    function open(options) {
        options = options || {};
        if (!overlay || !load()) return;
        state.draft = byName[options.value] ? options.value : '';
        state.onSelect = typeof options.onSelect === 'function' ? options.onSelect : null;
        state.query = '';
        state.category = '';
        searchInput.value = '';
        overlay.querySelector('#' + MODAL_ID + '-title').textContent = options.title || 'Choose an icon';
        var subtitle = overlay.querySelector('#' + MODAL_ID + '-subtitle');
        if (subtitle) subtitle.textContent = options.subtitle || 'Select a Lucide icon.';
        renderCategories();
        applyFilter();
        updatePreview();
        // Make sure the current icon's tile exists, so it shows as selected.
        while (state.draft && !grid.querySelector('.gmf-icon-tile[aria-pressed="true"]') && state.rendered < state.results.length) renderMore();
        [].forEach.call(grid.querySelectorAll('.gmf-icon-tile[tabindex="0"]'), function (t) { t.tabIndex = -1; });
        syncTabStop();
        window.Gamification.openModal(MODAL_ID);
        var selected = grid.querySelector('.gmf-icon-tile[aria-pressed="true"]');
        if (selected) selected.scrollIntoView({ block: 'center' });
    }

    function isValid(name) {
        return load() ? !!byName[name] : !!lucideNode(name);
    }

    function label(name) {
        load();
        return byName[name] ? byName[name].label : humanize(name || '');
    }

    function setFieldValue(field, name) {
        var input = field.querySelector('[data-gmf-icon-field-input]');
        var previous = input.value;
        input.value = name || '';
        setIcon(field.querySelector('[data-gmf-icon-field-preview]'), name);
        field.querySelector('[data-gmf-icon-field-name]').textContent = name || 'No icon selected';
        field.querySelector('.gmf-icon-field__display').classList.toggle('is-empty', !name);
        if (previous !== input.value) input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function init() {
        overlay = document.getElementById(MODAL_ID);
        if (!overlay) return;
        searchInput = overlay.querySelector('[data-gmf-icon-picker-search]');
        catsWrap = overlay.querySelector('[data-gmf-icon-picker-cats]');
        grid = overlay.querySelector('[data-gmf-icon-picker-grid]');
        scroller = overlay.querySelector('[data-gmf-icon-picker-scroller]');
        emptyEl = overlay.querySelector('[data-gmf-icon-picker-empty]');
        sentinel = overlay.querySelector('[data-gmf-icon-picker-sentinel]');
        statusEl = overlay.querySelector('[data-gmf-icon-picker-status]');
        previewEl = overlay.querySelector('[data-gmf-icon-picker-preview]');
        labelEl = overlay.querySelector('[data-gmf-icon-picker-label]');
        nameEl = overlay.querySelector('[data-gmf-icon-picker-name]');
        doneBtn = overlay.querySelector('[data-gmf-icon-picker-done]');

        searchInput.addEventListener('input', function () {
            state.query = searchInput.value;
            applyFilter();
        });
        searchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') event.preventDefault();
        });

        catsWrap.addEventListener('click', function (event) {
            var btn = event.target.closest('.gmf-icon-picker__cat');
            if (!btn) return;
            var cat = btn.getAttribute('data-category');
            state.category = state.category === cat ? '' : cat;
            [].forEach.call(catsWrap.children, function (b) {
                var isActive = b.getAttribute('data-category') === state.category;
                b.setAttribute('aria-pressed', String(isActive));
                b.tabIndex = isActive ? 0 : -1;
            });
            applyFilter();
        });
        catsWrap.addEventListener('keydown', function (event) {
            var step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[event.key];
            if (!step) return;
            event.preventDefault();
            var pills = [].slice.call(catsWrap.children);
            var next = pills[(pills.indexOf(event.target) + step + pills.length) % pills.length];
            next.focus();
        });

        grid.addEventListener('click', function (event) {
            var tile = event.target.closest('.gmf-icon-tile');
            if (!tile) return;
            selectDraft(tile.getAttribute('data-icon'));
            focusTile(tile);
        });
        grid.addEventListener('dblclick', function (event) {
            if (event.target.closest('.gmf-icon-tile')) doneBtn.click();
        });
        grid.addEventListener('keydown', function (event) {
            var tile = event.target.closest('.gmf-icon-tile');
            if (!tile) return;
            var tiles = [].slice.call(grid.children);
            var index = tiles.indexOf(tile);
            var step = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: columns(), ArrowUp: -columns() }[event.key];
            if (event.key === 'Home') step = -index;
            if (event.key === 'End') step = tiles.length - 1 - index;
            if (step === undefined) return;
            event.preventDefault();
            var target = index + step;
            if (target >= tiles.length && state.rendered < state.results.length) {
                renderMore();
                tiles = [].slice.call(grid.children);
            }
            focusTile(tiles[Math.max(0, Math.min(tiles.length - 1, target))]);
        });

        if ('IntersectionObserver' in window) {
            observer = new IntersectionObserver(function (entries) {
                if (entries[0].isIntersecting && !overlay.hidden && state.rendered < state.results.length) renderMore();
            }, { root: scroller, rootMargin: '200px' });
            observer.observe(sentinel);
        } else {
            scroller.addEventListener('scroll', function () {
                if (scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 200 && state.rendered < state.results.length) renderMore();
            });
        }

        doneBtn.addEventListener('click', function () {
            if (!byName[state.draft]) return;
            var callback = state.onSelect;
            var name = state.draft;
            window.Gamification.closeModal(overlay);
            if (callback) callback(name);
        });

        // gmf_icon_field() adapter.
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-gmf-icon-field-open]');
            if (!opener) return;
            var field = opener.closest('[data-gmf-icon-field]');
            if (!field) return;
            event.preventDefault();
            open({
                value: field.querySelector('[data-gmf-icon-field-input]').value,
                title: field.getAttribute('data-gmf-icon-picker-title'),
                subtitle: field.getAttribute('data-gmf-icon-picker-subtitle'),
                onSelect: function (name) { setFieldValue(field, name); },
            });
        });
    }

    window.Gamification = window.Gamification || {};
    window.Gamification.iconPicker = { open: open, setFieldValue: setFieldValue, isValid: isValid, label: label };

    document.addEventListener('DOMContentLoaded', init);
})();
