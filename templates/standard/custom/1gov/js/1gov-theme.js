/*
 * 1Gov theme script. Loaded in <head> only when Util_use1GovBranding() is true
 * (layout/partials/onegov_theme_assets.html.twig).
 *
 * Everything lives on window.OneGovTheme; nothing else is touched globally
 * apart from merging chart defaults into window.Apex.
 */
(function (window) {
    'use strict';

    // 1Gov uses Geist and the ECMS green; other instances Inter and their own brand colour (:root --color-primary,
    // readable here because the stylesheets above this script have loaded).
    var oneGov = !!(document.currentScript && document.currentScript.getAttribute('data-onegov') === '1');
    var FONT = (oneGov ? 'Geist' : 'Inter') + ', ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif';
    var brand = oneGov ? '' : getComputedStyle(document.documentElement).getPropertyValue('--color-primary').trim();

    // ECMS chart palette (--chart-1..5), plus the muted text and border colours.
    var PALETTE = [brand || '#177248', '#26bf79', '#ec9c13', '#e05269', '#8c4dcb'];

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

    // Knowledge Assistant widget: its script never sizes the textarea (the
    // full page one does), so grow it with the text up to the CSS max-height
    // and shrink it back once a question is sent.
    function autoGrowWidgetQuestion() {
        var input = document.getElementById('ka-widget-question');
        if (!input || !document.body.classList.contains('og-ui')) {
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

    /*
     * Client-side paging for short server-rendered lists: <div data-og-paged data-og-per-page="4">
     * with [data-og-page-item] children. Draws the catalogue's og-pager under the list.
     */
    function pageList(list) {
        var items = Array.prototype.slice.call(list.querySelectorAll('[data-og-page-item]'));
        // data-og-per-page="row": one grid row per page, sized from the live column count.
        // A [data-og-page-last] item (dashboard "Find your next course") follows the last course: it shares
        // the final page when there is room, else gets a page of its own; with no courses it is page 1.
        var byRow = list.getAttribute('data-og-per-page') === 'row';
        var last = byRow ? list.querySelector('[data-og-page-last]') : null;
        var entries = last ? items.concat([last]) : items;
        var perPage = parseInt(list.getAttribute('data-og-per-page'), 10) || 6;
        var pages = 1;
        var cols = 0;
        var nav = document.createElement('nav');
        nav.className = 'og-pager';
        nav.setAttribute('aria-label', 'Pages');
        nav.hidden = true;
        list.insertAdjacentElement('afterend', nav);
        var btn = function (target, label, text, current) {
            return '<li><button type="button" class="og-pager__btn' + (current ? ' is-current' : '') + '" data-og-goto="' + target + '"'
                + (target < 1 || target > pages ? ' disabled' : '') + (current ? ' aria-current="page"' : '')
                + ' aria-label="' + label + '">' + text + '</button></li>';
        };
        var show = function (page) {
            entries.forEach(function (item, i) {
                item.hidden = Math.floor(i / perPage) !== page - 1;
            });
            nav.hidden = pages <= 1;
            if (nav.hidden) {
                return;
            }
            var html = btn(1, 'First page', '&laquo;') + btn(page - 1, 'Previous page', '&lsaquo;');
            for (var n = 1; n <= pages; n++) {
                html += btn(n, 'Page ' + n, String(n), n === page);
            }
            nav.innerHTML = '<ul class="og-pager__list">' + html + btn(page + 1, 'Next page', '&rsaquo;') + btn(pages, 'Last page', '&raquo;') + '</ul>';
        };
        var layout = function () {
            var now = byRow ? getComputedStyle(list).gridTemplateColumns.split(' ').length : 0;
            if (byRow && (!list.clientWidth || now === cols)) {
                return; // hidden (List view showing) or same column count
            }
            // keep the first course on screen when the column count changes
            var first = Math.max(0, entries.findIndex(function (item) { return !item.hidden; }));
            if (byRow) {
                cols = now;
                perPage = cols;
            }
            pages = Math.max(1, Math.ceil(entries.length / perPage));
            show(Math.min(pages, Math.floor(first / perPage) + 1));
        };
        nav.addEventListener('click', function (e) {
            var b = e.target.closest('[data-og-goto]');
            if (b && !b.disabled) {
                show(parseInt(b.getAttribute('data-og-goto'), 10));
                // tall items (Curricula cards): bring the new page's top into view
                if (list.getBoundingClientRect().top < 0) {
                    list.scrollIntoView({ block: 'start', behavior: 'smooth' });
                }
            }
        });
        layout();
        if (byRow && window.ResizeObserver) {
            new ResizeObserver(layout).observe(list);
        }
    }

    /* Grid/List switch: [data-og-view-set] buttons set data-og-view on their closest [data-og-view] container. */
    function viewToggle(e) {
        var btn = e.target.closest('[data-og-view-set]');
        var box = btn && btn.closest('[data-og-view]');
        if (!box) {
            return;
        }
        setView(box, btn.getAttribute('data-og-view-set'));
        if (box.id) {
            chosenView[box.id] = box.getAttribute('data-og-view');
        }
    }

    /* Panels re-rendered by AJAX (My Courses filters) keep the layout the learner picked, for this page view. */
    var chosenView = {};
    function setView(box, view) {
        box.setAttribute('data-og-view', view);
        box.querySelectorAll('[data-og-view-set]').forEach(function (b) {
            var on = b.getAttribute('data-og-view-set') === view;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    /* Pages every list under root once; called again for lists that arrive by AJAX (My Courses). */
    function pageLists(root) {
        (root || document).querySelectorAll('[data-og-view][id]').forEach(function (box) {
            if (chosenView[box.id]) {
                setView(box, chosenView[box.id]);
            }
        });
        (root || document).querySelectorAll('[data-og-paged]').forEach(function (list) {
            if (!list.__ogPaged) {
                list.__ogPaged = true;
                pageList(list);
            }
        });
    }

    /*
     * Course documents (learner): the list is drawn by static/main.js. Each row gets the design's
     * "Type · Item n" line, a status pill and a Start / Resume / Retake / Review label on its own play
     * link, and the panel gets a title and status counts. Text and classes only: links, tracking and
     * prerequisites (locked rows) are untouched.
     */
    var LO_TYPES = {
        scormorg: 'SCORM', test: 'Exam', item: 'Document', htmlpage: 'Page', video: 'Video', pdf: 'PDF', link: 'Link',
        faq: 'FAQ', glossary: 'Glossary', poll: 'Survey', aicc: 'AICC', tincan: 'xAPI', deliverable: 'Assignment'
    };
    var LO_STATUS = {
        'not-attempted': ['Not started', 'muted', 'Start'], 'ab-initio': ['Not started', 'muted', 'Start'],
        'attempted': ['In progress', 'warning', 'Resume'], 'incomplete': ['In progress', 'warning', 'Resume'],
        // HTML pages and some other types report these (main.css .fv-is-in-progress / .fv-is-started)
        'in-progress': ['In progress', 'warning', 'Resume'], 'started': ['In progress', 'warning', 'Resume'],
        'completed': ['Completed', 'success', 'Review'], 'passed': ['Passed', 'success', 'Review'],
        'failed': ['Failed', 'danger', 'Retake']
    };
    // One icon (Lucide) and label per learning object type, shared by the learner list and the Teacher Area manager
    // (OneGovTheme.loType). An uploaded file ("item") is shown by its kind, read from the file extension.
    var LO_UI = {
        scormorg: ['presentation', 'SCORM'], aicc: ['presentation', 'AICC'], tincan: ['presentation', 'xAPI'],
        htmlpage: ['code', 'HTML'], folder: ['folder', 'Folder'], test: ['clipboard-check', 'Test'], video: ['video', 'Video'],
        poll: ['list-checks', 'Survey'], faq: ['circle-help', 'FAQ'], glossary: ['book-text', 'Glossary'], wiki: ['network', 'Wiki'],
        link: ['link', 'Link'], deliverable: ['upload', 'Assignment'], item: ['file-text', 'File'], pdf: ['file-text', 'PDF']
    };
    var FILE_KINDS = [
        [/^(jpe?g|png|gif|webp|svg|bmp|tiff?)$/, 'image', 'Image'], [/^(mp4|m4v|mov|avi|webm|mkv|wmv)$/, 'video', 'Video'],
        [/^(mp3|wav|ogg|oga|m4a|aac|flac)$/, 'audio-lines', 'Audio'], [/^pdf$/, 'file-text', 'PDF'],
        [/^(docx?|odt|rtf|txt|pptx?|odp|xlsx?|ods|csv)$/, 'file-text', 'Document']
    ];
    /** { icon, label, kind } for a type (and, for an uploaded file, its extension) */
    function loType(type, ext) {
        if (type === 'item' && ext) {
            for (var i = 0; i < FILE_KINDS.length; i++) {
                if (FILE_KINDS[i][0].test(ext)) {
                    return { icon: FILE_KINDS[i][1], label: FILE_KINDS[i][2], kind: FILE_KINDS[i][2].toLowerCase() };
                }
            }
        }
        var ui = LO_UI[type] || ['file', type ? type.charAt(0).toUpperCase() + type.slice(1) : 'Object'];
        return { icon: ui[0], label: ui[1], kind: LO_UI[type] ? type : 'other' };
    }
    var STATUS_ICONS = { muted: 'circle', warning: 'clock', success: 'circle-check', danger: 'circle-x' };
    var ACTION_ICONS = { Start: 'play', Resume: 'play', Retake: 'rotate-ccw', Review: 'eye' };
    function lucide(name) {
        return '<i data-lucide="' + name + '" aria-hidden="true"></i>';
    }

    function classValue(el, prefix) {
        var hit = el && Array.prototype.find.call(el.classList, function (c) {
            return c.indexOf(prefix) === 0;
        });
        return hit ? hit.slice(prefix.length) : '';
    }

    // Prerequisite map from lo/show.html.twig (1Gov): { idOrg: { t: title, req: [idOrg...], att: attendance-only } }
    function loMap() {
        var map = window.OG_LO || {};
        if (!map.__requiredBy) {
            var by = {};
            Object.keys(map).forEach(function (id) {
                (map[id].req || []).forEach(function (r) {
                    by[r] = (by[r] || 0) + 1;
                });
            });
            Object.defineProperty(map, '__requiredBy', { value: by });
        }
        return map;
    }

    function lockReason(item, map) {
        if (item && item.att) {
            return 'Opens once your attendance is recorded.';
        }
        var titles = item && item.req ? item.req.map(function (r) { return map[r] && map[r].t; }).filter(Boolean) : [];
        if (titles.length) {
            return 'Complete ' + titles.map(function (t) { return '“' + t + '”'; }).join(', ') + ' to unlock.';
        }
        return 'Not available yet: complete the earlier items to unlock it.';
    }

    function decorateCourseDocuments(root) {
        var counts = {};
        var map = loMap();
        var rows = root.querySelectorAll('.folderView__li.js-folderView-file');
        rows.forEach(function (li, i) {
            var locked = li.classList.contains('fv-is-locked');
            var status = classValue(li.querySelector('.folderView__status'), 'fv-is-');
            var info = locked ? ['Locked', 'muted', 'Locked'] : (LO_STATUS[status] || null);
            if (info) {
                counts[info[0]] = (counts[info[0]] || 0) + 1;
            }
            if (li.__ogDecorated) {
                return;
            }
            li.__ogDecorated = true;
            var type = classValue(li.querySelector('.folderView__el'), 'fv-is-');
            var item = map[li.getAttribute('data-id')];
            var tile = document.createElement('span');
            tile.className = 'og-lo__icon og-lo__icon--' + (locked ? 'locked' : (type || 'item'));
            tile.innerHTML = lucide(locked ? 'lock' : loType(type).icon);
            li.insertBefore(tile, li.firstChild);
            var label = li.querySelector('.folderView__label');
            if (label) {
                var meta = document.createElement('span');
                meta.className = 'og-lo__meta';
                meta.textContent = (LO_TYPES[type] || (type.charAt(0).toUpperCase() + type.slice(1))) + ' · Item ' + (i + 1);
                var unlocks = map.__requiredBy[li.getAttribute('data-id')];
                if (unlocks && !locked) {
                    // this item is a prerequisite of others
                    meta.insertAdjacentHTML('beforeend', ' · <span class="og-lo__unlocks">' + lucide('key-round') + ' Unlocks ' + unlocks + ' item' + (unlocks === 1 ? '' : 's') + '</span>');
                }
                label.parentNode.insertBefore(meta, label);
                if (locked) {
                    var why = document.createElement('span');
                    why.className = 'og-lo__reason';
                    why.textContent = lockReason(item, map);
                    label.parentNode.insertBefore(why, label.nextSibling);
                }
            }
            var actions = li.querySelector('.folderView__visibleActions');
            if (info && actions) {
                var pill = document.createElement('span');
                pill.className = 'og-badge og-badge--' + info[1] + ' og-lo__status';
                pill.innerHTML = lucide(locked ? 'lock' : STATUS_ICONS[info[1]]) + ' ' + info[0];
                actions.insertBefore(pill, actions.firstChild);
                var tracking = actions.querySelector('.fv-is-tracking');
                if (tracking && !tracking.children.length) {
                    tracking.classList.add('og-lo__stats');
                    tracking.innerHTML = lucide('chart-column');
                    tracking.setAttribute('aria-label', tracking.getAttribute('title') || 'Statistics');
                }
                var play = actions.querySelector('.fv-is-play');
                if (locked) {
                    // locked: the play link stays in the page (the server blocks it anyway) but is replaced by a disabled button
                    if (play) {
                        play.hidden = true;
                    }
                    actions.insertAdjacentHTML('beforeend', '<span class="og-lo__cta og-lo__cta--locked" aria-disabled="true">' + lucide('lock') + ' Locked</span>');
                } else if (play) {
                    play.classList.add('og-lo__cta', /^(Start|Resume)$/.test(info[2]) ? 'og-lo__cta--solid' : 'og-lo__cta--outline');
                    play.innerHTML = lucide(ACTION_ICONS[info[2]]) + ' ' + info[2];
                    actions.appendChild(play); // the main action sits last, as in the design
                }
            }
        });
        // folder rows: the same row as an object (icon tile, "Folder" line, status pill) with an Open button
        root.querySelectorAll('.folderView__li.js-folderView-folder').forEach(function (li) {
            if (li.__ogDecorated || li.closest('.folderTree')) {
                return;
            }
            li.__ogDecorated = true;
            var tile = document.createElement('span');
            tile.className = 'og-lo__icon og-lo__icon--folder';
            tile.innerHTML = lucide('folder');
            li.insertBefore(tile, li.firstChild);
            var label = li.querySelector('.folderView__label');
            if (label) {
                var meta = document.createElement('span');
                meta.className = 'og-lo__meta';
                meta.textContent = 'Folder';
                label.parentNode.insertBefore(meta, label);
            }
            var actions = li.querySelector('.folderView__visibleActions');
            if (actions) {
                var info = LO_STATUS[classValue(actions.querySelector('.folderView__status'), 'fv-is-')];
                if (info) {
                    actions.insertAdjacentHTML('afterbegin', '<span class="og-badge og-badge--' + info[1] + ' og-lo__status">' + lucide(STATUS_ICONS[info[1]]) + ' ' + info[0] + '</span>');
                }
                // the whole row opens the folder (see initCourseDocuments); the button makes that visible and focusable
                actions.insertAdjacentHTML('beforeend', '<button type="button" class="folderView__action og-lo__cta og-lo__cta--outline og-lo__open"'
                    + ' aria-label="Open folder ' + (label ? label.textContent.trim().replace(/"/g, '&quot;') : '') + '">' + lucide('folder-open') + ' Open</button>');
            }
        });
        // an empty folder: main.js says "No learning objects in this course yet", which reads as the whole course
        var notFound = root.querySelector('#lo-not-found');
        var current = root.querySelector('.folderTree__link.ft-is-selected');
        if (notFound && current && !current.classList.contains('ft-is-root') && !notFound.querySelector('.og-lo-folder-empty')) {
            var parentLi = current.closest('.folderTree__li');
            var parentLink = parentLi && parentLi.parentNode.closest('.folderTree__li');
            parentLink = parentLink && parentLink.querySelector(':scope > .folderTree__link');
            var parentName = parentLink ? parentLink.textContent.trim().replace(/\s*\d+$/, '') : '';
            notFound.innerHTML = '<div class="og-empty og-empty--compact og-lo-folder-empty"><span class="og-empty__icon">' + lucide('folder-open') + '</span>'
                + '<p class="og-empty__title"></p><p class="og-empty__text">Nothing has been added to this folder yet.</p>'
                + (parentLink ? '<button type="button" class="og-lo__cta og-lo__cta--outline og-lo__up" data-og-lo-up>' + lucide('arrow-left') + ' <span></span></button>' : '') + '</div>';
            notFound.querySelector('.og-empty__title').textContent = '“' + current.textContent.trim() + '” is empty';
            var up = notFound.querySelector('[data-og-lo-up]');
            if (up) {
                up.querySelector('span').textContent = 'Back to ' + parentName;
                up.addEventListener('click', function () {
                    parentLink.click();
                });
            }
        }
        // Course menu (left): titled card, root item "Learning Objects" with an icon and the item count
        var aside = root.querySelector('.folderTreeContent');
        if (aside && !aside.querySelector('.og-lo-menu__title')) {
            var menuTitle = document.createElement('h2');
            menuTitle.className = 'og-lo-menu__title';
            menuTitle.textContent = 'Course menu';
            aside.insertBefore(menuTitle, aside.firstChild);
        }
        var rootLink = root.querySelector('.folderTree__link.ft-is-root');
        if (rootLink && !rootLink.querySelector('.og-lo-menu__count')) {
            var rootLabel = rootLink.querySelector('span');
            if (rootLabel && /^Learning Object$/i.test(rootLabel.textContent.trim())) {
                rootLabel.textContent = 'Learning Objects';
            }
            rootLink.insertAdjacentHTML('afterbegin', lucide('layers'));
            rootLink.insertAdjacentHTML('beforeend', '<span class="og-lo-menu__count"></span>');
        }
        // folder names: full name as tooltip; the drawer button says where the learner is
        root.querySelectorAll('.folderTreeContent .folderTree__link').forEach(function (link) {
            var span = link.querySelector('span:not(.og-lo-menu__count)');
            if (span && !link.title) {
                link.title = span.textContent.trim();
            }
        });
        updateMenuButton(root);
        var count = rootLink && rootLink.querySelector('.og-lo-menu__count');
        // only once the root list has loaded (rows or main.js's empty message), never while the next one is loading
        if (count && rootLink.classList.contains('ft-is-selected') && !root.querySelector('.og-listload') && root.querySelector('.folderView__ul > li, #lo-not-found') && count.textContent !== String(rows.length)) {
            count.textContent = rows.length; // only on change: the observer sees this write
        }
        if (window.renderLucideIcons) {
            Array.prototype.forEach.call(root.querySelectorAll('i[data-lucide]'), function (el) {
                window.renderLucideIcons(el.parentNode);
            });
        }
        var main = root.querySelector('.folderViewContent');
        if (!main || !rows.length) {
            return;
        }
        var head = main.querySelector('.og-lo-head');
        if (!head) {
            head = document.createElement('header');
            head.className = 'og-panel__head og-lo-head';
            head.innerHTML = '<div><h2 class="og-panel__title">Learning Objects</h2><p class="og-panel__sub">Complete each item to finish the course.</p></div><div class="og-panel__actions" data-og-lo-counts></div>';
            var host = main.querySelector('.folderView') || main; // main is a row-reverse flex box
            host.insertBefore(head, host.firstChild);
            head.addEventListener('click', function (e) {
                var go = e.target.closest('[data-og-lo-go]');
                var node = go && root.querySelector('.folderTree__link[data-id="' + go.getAttribute('data-og-lo-go') + '"]');
                if (node) {
                    node.click();
                }
            });
        }
        // inside a folder the header names the folder and shows the way back up (each level opens its menu entry)
        var trail = [];
        for (var node = root.querySelector('.folderTree__link.ft-is-selected'); node && !node.classList.contains('ft-is-root');) {
            trail.unshift(node);
            var up = node.closest('.folderTree__li').parentNode.closest('.folderTree__li');
            node = up && up.querySelector(':scope > .folderTree__link');
        }
        var nameOf = function (link) {
            return (link.querySelector('span') || link).textContent.trim();
        };
        var pathKey = trail.map(function (l) { return l.getAttribute('data-id'); }).join('/');
        if (head.getAttribute('data-og-path') !== pathKey) {
            head.setAttribute('data-og-path', pathKey); // only on change: the observer sees these writes
            var title = head.querySelector('.og-panel__title');
            var sub = head.querySelector('.og-panel__sub');
            if (!trail.length) {
                title.textContent = 'Learning Objects';
                sub.textContent = 'Complete each item to finish the course.';
            } else {
                title.textContent = nameOf(trail[trail.length - 1]);
                sub.innerHTML = '';
                var nav = document.createElement('nav');
                nav.className = 'og-lo-trail';
                nav.setAttribute('aria-label', 'Folder path');
                var crumb = function (id, label) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.setAttribute('data-og-lo-go', id);
                    b.textContent = label;
                    nav.appendChild(b);
                    nav.insertAdjacentHTML('beforeend', '<span aria-hidden="true">›</span>');
                };
                crumb('0', 'Learning Objects');
                trail.slice(0, -1).forEach(function (l) { crumb(l.getAttribute('data-id'), nameOf(l)); });
                var here = document.createElement('span');
                here.setAttribute('aria-current', 'page');
                here.textContent = nameOf(trail[trail.length - 1]);
                nav.appendChild(here);
                sub.appendChild(nav);
            }
        }
        var badges = '';
        [['In progress', 'warning', 'in progress'], ['Failed', 'danger', 'failed'], ['Locked', 'muted', 'locked']].forEach(function (b) {
            if (counts[b[0]]) {
                badges += '<span class="og-badge og-badge--' + b[1] + '">' + counts[b[0]] + ' ' + b[2] + '</span>';
            }
        });
        var holder = head.querySelector('[data-og-lo-counts]');
        if (holder.innerHTML !== badges) {
            holder.innerHTML = badges; // only on change: the observer below sees this write
        }
    }

    /*
     * Loading state of a folder list (learner course documents, Teacher Area manager). main.js keeps the old list on
     * screen while it loads the next folder: the list dims at once, placeholder rows replace it after 300 ms (so a fast
     * load does not flicker), the panel is aria-busy with a spoken "Loading …", and a failed load shows Retry.
     * Replaces base.js's full-page "Processing please wait…", which is not used for these lists on 1Gov.
     *   phase: 'start' (opts.label, opts.after = element the placeholders go after), 'end', 'error' (opts.retry)
     */
    function listLoading(panel, phase, opts) {
        opts = opts || {};
        var parts = panel.__ogLoad;
        if (!parts) {
            parts = panel.__ogLoad = {
                live: document.createElement('span'),
                skel: document.createElement('div'),
                err: document.createElement('div')
            };
            parts.live.className = 'og-listload__live';
            parts.live.setAttribute('aria-live', 'polite');
            parts.skel.className = 'og-listload__skel';
            parts.skel.setAttribute('aria-hidden', 'true');
            parts.skel.innerHTML = '<div class="og-listload__head"><span class="og-listload__box og-listload__h1"></span><span class="og-listload__box og-listload__h2"></span></div>'
                + new Array(5).join('<div class="og-listload__row"><span class="og-listload__box og-listload__icon"></span>'
                + '<span class="og-listload__lines"><span class="og-listload__box og-listload__l1"></span><span class="og-listload__box og-listload__l2"></span></span>'
                + '<span class="og-listload__box og-listload__btn"></span></div>');
            parts.err.className = 'og-listload__err';
            parts.err.setAttribute('role', 'alert');
            parts.err.innerHTML = '<span class="og-listload__err-icon">' + lucide('circle-alert') + '</span><span class="og-listload__err-text"></span>'
                + '<button type="button" class="og-listload__retry">' + lucide('rotate-ccw') + ' Retry</button>';
            parts.err.querySelector('button').addEventListener('click', function () {
                if (parts.retry) {
                    parts.retry();
                }
            });
            panel.appendChild(parts.live);
        }
        var anchor = opts.after || null;
        [parts.skel, parts.err].forEach(function (el) {
            if (anchor && el.previousElementSibling !== anchor) {
                anchor.insertAdjacentElement('afterend', el);
            } else if (!el.parentNode) {
                panel.appendChild(el);
            }
        });
        window.clearTimeout(parts.timer);
        panel.classList.remove('og-listload--error');
        if (phase === 'start') {
            panel.classList.add('og-listload');
            panel.setAttribute('aria-busy', 'true');
            parts.live.textContent = 'Loading ' + (opts.label || 'learning objects') + '…';
            parts.timer = window.setTimeout(function () {
                panel.classList.add('og-listload--show');
            }, 300);
            return;
        }
        panel.classList.remove('og-listload', 'og-listload--show');
        panel.removeAttribute('aria-busy');
        if (phase === 'error') {
            parts.retry = opts.retry;
            parts.err.querySelector('.og-listload__err-text').textContent = 'Couldn’t load ' + (opts.label || 'this folder') + '. Check your connection and try again.';
            panel.classList.add('og-listload--error');
            parts.live.textContent = '';
        } else {
            parts.live.textContent = '';
        }
        if (window.renderLucideIcons) {
            window.renderLucideIcons(parts.err);
        }
    }

    // learner course documents: main.js loads each folder from r=lms/lo/get with an XMLHttpRequest
    function watchLearnerLoads(view) {
        var panel = view.querySelector('.folderViewContent');
        if (!panel || !window.XMLHttpRequest || XMLHttpRequest.prototype.__ogLearner) {
            return;
        }
        XMLHttpRequest.prototype.__ogLearner = true;
        var open = XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open = function (method, url) {
            var m = /[?&]r=lms\/lo\/get&(?:.*&)?id=(\d*)/.exec(String(url || ''));
            if (m) {
                var link = view.querySelector('.folderTree__link[data-id="' + (m[1] || '0') + '"]');
                var label = !link || link.classList.contains('ft-is-root') ? 'learning objects' : '“' + (link.querySelector('span') || link).textContent.trim() + '”';
                var xhr = this;
                var failed = function () {
                    listLoading(panel, 'error', {
                        label: label === 'learning objects' ? 'the learning objects' : label,
                        retry: function () {
                            var node = view.querySelector('.folderTree__link.ft-is-selected') || view.querySelector('.folderTree__link.ft-is-root');
                            if (node) {
                                node.click();
                            }
                        }
                    });
                };
                xhr.addEventListener('loadstart', function () {
                    listLoading(panel, 'start', { label: label, after: panel.querySelector('.folderView') });
                });
                xhr.addEventListener('loadend', function () {
                    var ok = xhr.status >= 200 && xhr.status < 300;
                    if (ok) {
                        try {
                            JSON.parse(xhr.responseText);
                        } catch (e) {
                            ok = false;
                        }
                    }
                    if (ok) {
                        listLoading(panel, 'end');
                    } else {
                        failed();
                    }
                });
            }
            return open.apply(this, arguments);
        };
    }

    /*
     * Course menu drawer (narrow course area, 1gov-learner.css): the menu keeps its tree (nesting, expand / collapse,
     * counts) in a drawer opened from a "Course menu" button above the content. Choosing a folder, the backdrop, the
     * close button and Escape close it; focus goes into the drawer and back to the button.
     */
    function menuPath(view) {
        var names = [];
        for (var node = view.querySelector('.folderTreeContent .folderTree__link.ft-is-selected'); node && !node.classList.contains('ft-is-root');) {
            names.unshift((node.querySelector('span:not(.og-lo-menu__count)') || node).textContent.trim());
            var up = node.closest('.folderTree__li').parentNode.closest('.folderTree__li');
            node = up && up.querySelector(':scope > .folderTree__link');
        }
        return names.join(' › ');
    }

    function updateMenuButton(view) {
        var where = view.querySelector('.og-lo-menubtn__where');
        if (where) {
            // the current folder only (the panel heading's trail has the whole path); the full path in the label
            var path = menuPath(view);
            var text = path ? '· ' + path.split(' › ').pop() : '';
            if (where.textContent !== text) {
                where.textContent = text; // only on change: the observer sees this write
                var button = where.closest('.og-lo-menubtn');
                button.setAttribute('aria-label', 'Course menu' + (path ? ', current folder: ' + path : ''));
                button.title = path ? 'Course menu: ' + path : 'Course menu';
            }
        }
    }

    function setupMenuDrawer(view) {
        var aside = view.querySelector('.folderTreeContent');
        if (!aside || view.querySelector('.og-lo-menubar')) {
            return;
        }
        if (!aside.id) {
            aside.id = 'og-course-menu';
        }
        var bar = document.createElement('div');
        bar.className = 'og-lo-menubar';
        bar.innerHTML = '<button type="button" class="og-lo-menubtn" aria-expanded="false" aria-controls="' + aside.id + '">'
            + lucide('folder-tree') + '<span>Course menu</span><span class="og-lo-menubtn__where"></span></button>';
        aside.insertAdjacentElement('afterend', bar);
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'og-lo-menu__close';
        close.setAttribute('aria-label', 'Close course menu');
        close.innerHTML = lucide('x');
        aside.appendChild(close);
        var backdrop = document.createElement('div');
        backdrop.className = 'og-lo-drawer-bg';
        view.appendChild(backdrop);
        var button = bar.querySelector('button');
        var isDrawer = function () {
            return window.getComputedStyle(aside).position === 'fixed';
        };
        var setOpen = function (open, refocus) {
            view.classList.toggle('og-lo--drawer', open);
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                aside.setAttribute('role', 'dialog');
                aside.setAttribute('aria-label', 'Course menu');
                var first = aside.querySelector('.folderTree__link.ft-is-selected') || aside.querySelector('.folderTree__link');
                window.setTimeout(function () {
                    if (first) {
                        first.focus();
                    }
                }, 50);
            } else {
                aside.removeAttribute('role');
                aside.removeAttribute('aria-label');
                if (refocus) {
                    button.focus();
                }
            }
        };
        button.addEventListener('click', function () {
            setOpen(true);
        });
        close.addEventListener('click', function () {
            setOpen(false, true);
        });
        backdrop.addEventListener('click', function () {
            setOpen(false, true);
        });
        // a folder chosen in the drawer: main.js loads it, the drawer goes (the arrows only expand / collapse)
        aside.addEventListener('click', function (e) {
            if (view.classList.contains('og-lo--drawer') && e.target.closest('.folderTree__link')) {
                setOpen(false, true);
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && view.classList.contains('og-lo--drawer')) {
                setOpen(false, true);
            }
        });
        // back to two columns (window made wider): no drawer state left behind
        window.addEventListener('resize', function () {
            if (view.classList.contains('og-lo--drawer') && !isDrawer()) {
                setOpen(false);
            }
        });
        if (window.renderLucideIcons) {
            window.renderLucideIcons(bar);
            window.renderLucideIcons(close);
        }
        updateMenuButton(view);
    }

    function initCourseDocuments() {
        document.querySelectorAll('.js-folder-tree-view').forEach(function (view) {
            if (view.querySelector('.folderTree__actions')) {
                return; // teacher view (editing): left as it is
            }
            if (!window.MutationObserver) {
                return;
            }
            watchLearnerLoads(view);
            setupMenuDrawer(view);
            // main.js redraws the list (and replaces its container) on every folder change
            var queued = false;
            var run = function () {
                queued = false;
                decorateCourseDocuments(view);
            };
            // a folder opened from the list goes through its course-menu entry, so the menu shows where the
            // learner is (main.js opens it without selecting it, which left "Learning Objects" selected and
            // showed the course-wide "No course documents" message inside an empty folder)
            var openFolder = function (e) {
                var li = e.target.closest && e.target.closest('.folderView__li.js-folderView-folder');
                if (!li || li.closest('.folderTree') || (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ')) {
                    return;
                }
                var node = view.querySelector('.folderTree__link[data-id="' + li.getAttribute('data-id') + '"]');
                if (!node) {
                    return; // not in the menu: main.js opens it as before
                }
                e.preventDefault();
                e.stopPropagation();
                node.click();
            };
            view.addEventListener('click', openFolder, true);
            view.addEventListener('keydown', openFolder, true);
            new MutationObserver(function () {
                if (!queued) {
                    queued = true;
                    window.requestAnimationFrame(run);
                }
            }).observe(view, { childList: true, subtree: true });
            run();
        });
    }

    // learning object editing pages (section.og-loedit): the object's type icon in the context bar, and the legacy
    // "<< Back" links as an arrow and "Back" (the link itself is unchanged)
    function initLoEditPages() {
        var page = document.querySelector('.og-loedit');
        if (!page) {
            return;
        }
        page.querySelectorAll('.og-loedit__ctx-icon[data-og-lotype]').forEach(function (el) {
            el.innerHTML = lucide(loType(el.getAttribute('data-og-lotype')).icon);
        });
        // prerequisite tree: each checkbox is named after its object (they had no accessible name)
        page.querySelectorAll('.Treeview_checkbox').forEach(function (box) {
            var item = box.parentNode.querySelector('.TreeItem');
            if (item && !box.hasAttribute('aria-label')) {
                box.setAttribute('aria-label', 'Prerequisite: ' + (item.value || item.textContent).trim());
            }
        });
        // prerequisite tree: the server sends it fully open (orgprop.php), so a folder's arrow shows or hides its rows
        // here instead of submitting the form (ticks stay as they are). Not fully open = older server: leave it.
        var tree = page.querySelector('.panel-treeview');
        if (tree && !tree.querySelector('input[data-label-open][name*="doexpand"]')) {
            tree.addEventListener('click', function (e) {
                var arrow = e.target.closest('input[data-label-open]');
                if (!arrow) {
                    return;
                }
                e.preventDefault();
                var opening = arrow.name.indexOf('doexpand') !== -1;
                arrow.name = opening ? arrow.name.replace('doexpand', 'docompress') : arrow.name.replace('docompress', 'doexpand');
                var label = arrow.getAttribute(opening ? 'data-label-close' : 'data-label-open');
                arrow.title = label;
                arrow.setAttribute('aria-label', label);
                arrow.setAttribute('aria-expanded', String(opening));
                // a row is hidden when any folder above it is closed (rows are id="row_0.<folder>.<child>…")
                var closed = Array.prototype.map.call(tree.querySelectorAll('input[data-label-open][name*="doexpand"]'), function (b) {
                    return 'row_' + b.id.slice(4, -3) + '.';
                });
                tree.querySelectorAll('tr[id^="row_"]').forEach(function (row) {
                    row.hidden = closed.some(function (prefix) {
                        return row.id.indexOf(prefix) === 0;
                    });
                });
            });
            tree.querySelectorAll('input[data-label-open]').forEach(function (arrow) {
                arrow.setAttribute('aria-expanded', 'true');
            });
        }
        // HTML page: the "(+)" link that adds another file field
        page.querySelectorAll('a[href^="javascript:addAttachment"]').forEach(function (a) {
            if (a.textContent.trim() === '(+)') {
                a.innerHTML = lucide('plus') + ' Add another file';
            }
        });
        page.querySelectorAll('.container-back a').forEach(function (a) {
            var text = a.textContent.replace(/^\s*(<<|«|&lt;&lt;)\s*/, '').trim();
            if (text !== a.textContent.trim() || !a.querySelector('svg, i')) {
                a.textContent = text;
                a.insertAdjacentHTML('afterbegin', lucide('arrow-left') + ' ');
            }
        });
        if (window.renderLucideIcons) {
            window.renderLucideIcons(page);
        }
    }

    // Tree clicks in a form (the course catalogue's category tree: expand, collapse, select) post the form
    // in the background and swap the new form in, so the page does not reload and keeps its scroll position.
    // Any other submit, and any failure, goes the normal way.
    function initFormTrees() {
        document.addEventListener('submit', function (event) {
            var form = event.target;
            var button = event.submitter;
            if (!button || !/^treeview_/.test(button.name || '') || !form.id) {
                return;
            }
            event.preventDefault();
            if (form.getAttribute('aria-busy') === 'true') {
                return; // one tree post at a time
            }
            form.setAttribute('aria-busy', 'true');
            fetch(form.action, { method: 'POST', body: new FormData(form, button), credentials: 'same-origin' })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('tree post failed');
                    }
                    return response.text();
                })
                .then(function (html) {
                    var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById(form.id);
                    if (!fresh) {
                        throw new Error('tree form missing from response');
                    }
                    // move the parsed nodes across rather than re-parsing an HTML string
                    form.textContent = '';
                    while (fresh.firstChild) {
                        form.appendChild(document.adoptNode(fresh.firstChild));
                    }
                    // scripts inserted with innerHTML do not run, so run them again (the course checkboxes need them)
                    form.querySelectorAll('script').forEach(function (old) {
                        var script = document.createElement('script');
                        script.textContent = old.textContent;
                        old.replaceWith(script);
                    });
                    form.removeAttribute('aria-busy');
                    if (window.renderLucideIcons) {
                        window.renderLucideIcons(form);
                    }
                })
                .catch(function () {
                    // the normal post: the button's name goes in as a hidden field, since submit() drops it
                    form.removeAttribute('aria-busy');
                    var hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = button.name;
                    hidden.value = button.value;
                    form.appendChild(hidden);
                    form.submit();
                });
        });
    }

    // Card skeletons (1gov-pages.css .og-skeleton): 'cards' (catalogue) and 'courses' (wider, My Courses) have an image,
    // 'panels' do not, 'list' is one panel per row.
    function skeleton(kind, count, label) {
        var media = kind === 'cards' || kind === 'courses';
        var card = '<div class="og-skeleton-card">' + (media ? '<div class="og-skeleton-card__media"></div>' : '')
            + '<div class="og-skeleton-card__line og-skeleton-card__line--title"></div><div class="og-skeleton-card__line"></div>'
            + '<div class="og-skeleton-card__line og-skeleton-card__line--short"></div></div>';
        return '<div class="og-skeleton og-skeleton--' + kind + '" role="status" aria-label="' + label + '">'
            + new Array(count + 1).join(card) + '</div>';
    }

    // Curricula (lms/coursepath/show). The count line and cards use the real .og-cpath* classes from 1gov-learner.css, so
    // the list keeps the same frame and spacing, with grey .og-bone shapes in place of text. Cards are drawn collapsed. The
    // first real card is open, so it is taller by its steps.
    function curriculaSkeleton(count) {
        var card = '<div class="og-cpath"><header class="og-cpath__head">'
            + '<span class="og-cpath__icon og-bone"></span>'
            + '<div class="og-cpath__titles"><span class="og-bone og-skeleton-cpath__name"></span>'
            + '<span class="og-bone og-skeleton-cpath__desc"></span></div>'
            + '<span class="og-badge og-skeleton-cpath__badge"><span class="og-bone"></span></span></header>'
            + '<div class="og-cpath__summary"><div class="og-cpath__progress">'
            + '<div class="og-cpath__progress-top"><span class="og-bone og-skeleton-cpath__pct"></span>'
            + '<span class="og-bone og-skeleton-cpath__pct-label"></span></div>'
            + '<span class="og-cpath__bar og-bone"></span>'
            + '<dl class="og-cpath__stats">'
            + new Array(4).join('<div><span class="og-bone og-skeleton-cpath__stat-label"></span><span class="og-bone og-skeleton-cpath__stat-value"></span></div>')
            + '</dl></div>'
            + '<div class="og-cpath__now"><span class="og-bone og-skeleton-cpath__now-label"></span>'
            + '<span class="og-bone og-skeleton-cpath__now-name"></span><span class="og-bone og-skeleton-cpath__btn"></span></div></div>'
            + '<div class="og-cpath__courses"><div class="og-skeleton-cpath__courses-row">'
            + '<span class="og-bone og-skeleton-cpath__courses-label"></span><span class="og-bone og-skeleton-cpath__chevron"></span>'
            + '</div></div></div>';
        return '<p class="og-cpaths__count og-skeleton"><span class="og-bone og-skeleton-cpath__count"></span></p>'
            + '<div class="og-skeleton og-cpaths" role="status" aria-label="Loading curricula">'
            + new Array(count + 1).join(card) + '</div>';
    }

    // My Courses (courselist.html.twig). The Recently Viewed panel shows `recent` cards, counted by the page, and the All
    // Courses panel follows it. Both use the list's own panel, grid and card classes, with grey .og-bone shapes in place
    // of text and images, so the list does not jump when it arrives. Cards get the tallest real layout (dates row,
    // two-line title and description), because a grid row stretches to its tallest card.
    function courseSkeleton(count, recent) {
        var recentCard = '<article class="og-recent__card"><div class="og-recent__inner">'
            + '<div class="og-recent__thumb og-bone"></div>'
            + '<div class="og-recent__info"><div class="og-skeleton-recent__title"><span class="og-bone"></span><span class="og-bone"></span></div>'
            + '<div class="og-skeleton-recent__desc"><span class="og-bone"></span><span class="og-bone"></span></div></div>'
            + '<div class="og-recent__side"><div class="og-recent__chips">'
            + '<span class="og-bone og-skeleton-recent__chip"></span><span class="og-bone og-skeleton-recent__chip"></span></div>'
            + '<div class="og-recent__progress"><span class="og-bone og-skeleton-recent__line"></span>'
            + '<span class="og-bone og-skeleton-recent__line"></span><span class="og-recent__bar og-bone"></span></div>'
            + '<span class="og-recent__btn og-bone og-skeleton-recent__btn"></span></div></div></article>';
        var recentPanel = recent ? '<section class="og-panel og-recent" aria-hidden="true"><header class="og-panel__head"><div>'
            + '<span class="og-bone og-skeleton-recent__heading"></span><span class="og-bone og-skeleton-recent__sub"></span></div>'
            + '<span class="og-bone og-skeleton-recent__link"></span></header>'
            + '<div class="og-recent__grid">' + new Array(recent + 1).join(recentCard) + '</div></section>' : '';
        var card = '<div class="og-skeleton-course"><span class="og-bone og-skeleton-course__cover"></span>'
            + '<div class="og-skeleton-course__body">'
            + '<div class="og-skeleton-course__title"><span class="og-bone"></span><span class="og-bone"></span></div>'
            + '<div class="og-skeleton-course__desc"><span class="og-bone"></span><span class="og-bone"></span></div>'
            + '<div class="og-skeleton-course__dates"><span class="og-bone"></span></div>'
            + '<span class="og-bone og-skeleton-course__cta"></span></div></div>';
        return '<div class="og-skeleton og-skeleton--courses" role="status" aria-label="Loading courses">' + recentPanel
            + '<section class="og-panel og-mycourses__all" aria-hidden="true"><header class="og-panel__head">'
            + '<span class="og-bone og-skeleton-course__heading"></span>'
            + '<span class="og-skeleton-course__toggle"><span class="og-bone"></span><span class="og-bone"></span></span></header>'
            + '<div class="mycourses-list e-learning_courselist">' + new Array(count + 1).join(card) + '</div>'
            + '</section></div>';
    }

    // Course Catalogue (1gov-catalog.js). The panel with its title, result count, Grid/List switch, cards and pager, in
    // the shapes of the real list. A card has a 16:9 cover and a 239px body (the tallest real card). 16 is the catalogue page size.
    function catalogSkeleton(count) {
        var card = '<div class="og-skeleton-cat"><span class="og-bone og-skeleton-cat__cover"></span>'
            + '<div class="og-skeleton-cat__body"><div class="og-skeleton-cat__main">'
            + '<div class="og-skeleton-cat__title"><span class="og-bone"></span><span class="og-bone"></span></div>'
            + '<div class="og-skeleton-cat__desc"><span class="og-bone"></span><span class="og-bone"></span></div></div>'
            + '<div class="og-skeleton-cat__footer"><span class="og-bone og-skeleton-cat__dates"></span>'
            + '<span class="og-bone og-skeleton-cat__cta"></span></div></div></div>';
        return '<div class="og-skeleton og-skeleton--catalog" role="status" aria-label="Loading courses">'
            + '<section class="og-panel og-catalog-panel"><header class="og-panel__head"><div>'
            + '<span class="og-bone og-skeleton-cat__heading"></span><span class="og-bone og-skeleton-cat__sub"></span></div>'
            + '<span class="og-skeleton-course__toggle og-skeleton-cat__toggle"><span class="og-bone"></span><span class="og-bone"></span></span></header>'
            + '<div class="og-catalog-view og-catalog-view--grid"><div class="mycourses-list catalog_courselist">'
            + new Array(count + 1).join(card) + '</div></div>'
            + '<div class="og-skeleton-cat__pager"></div></section></div>';
    }

    // Certificates (mycertificate/show.php): cards in the shape of the table rows that replace them. Each card is 165px
    // tall (211px at 575.98px and below), with a title, a certificate name, three label and value cells and the download button.
    function certSkeleton(count) {
        var card = '<div class="og-skeleton-cert"><span class="og-bone og-skeleton-cert__title"></span>'
            + '<span class="og-bone og-skeleton-cert__name"></span>'
            + '<div class="og-skeleton-cert__cells">'
            + new Array(4).join('<div class="og-skeleton-cert__cell"><span class="og-bone"></span><span class="og-bone"></span></div>')
            + '</div><span class="og-bone og-skeleton-cert__btn"></span></div>';
        return '<div class="og-skeleton og-skeleton--certs" role="status" aria-label="Loading certificates">'
            + '<div class="og-skeleton-certs__grid">' + new Array(count + 1).join(card) + '</div></div>';
    }

    // My Courses and Curricula put the old loadbar.gif into #div_course while their list loads (first load and every
    // filter change); swap it for skeletons shaped like the list. 12 cards is the page size of My Courses.
    function initCourseListSkeleton() {
        var box = document.getElementById('div_course');
        if (!box || !window.MutationObserver) {
            return;
        }
        var list = /[?&]r=lms\/coursepath\//.test(window.location.search);
        var swap = function () {
            if (box.querySelector('img[src*="loadbar.gif"]')) {
                box.innerHTML = list ? curriculaSkeleton(2)
                    : courseSkeleton(12, parseInt(box.getAttribute('data-og-recent'), 10) || 0);
            }
        };
        swap();
        new MutationObserver(swap).observe(box, { childList: true });
    }

    function initLists() {
        if (!document.body.classList.contains('og-ui')) {
            return;
        }
        initCourseListSkeleton();
        initLoEditPages();
        initCourseDocuments();
        initFormTrees();
        pageLists(document);
        document.addEventListener('click', viewToggle);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initLists);
    } else {
        initLists();
    }

    window.OneGovTheme = {
        initLists: pageLists,
        loType: loType,
        listLoading: listLoading,
        skeleton: skeleton,
        curriculaSkeleton: curriculaSkeleton,
        catalogSkeleton: catalogSkeleton,
        certSkeleton: certSkeleton,
        font: FONT,
        palette: PALETTE,
        isDark: function () {
            return document.documentElement.getAttribute('data-theme') === 'dark';
        }
    };
})(window);
