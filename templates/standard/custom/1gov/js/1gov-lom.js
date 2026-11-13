/*
 * 1Gov Teacher Area: Learning Object Management (r=lms/lomanager/show), loaded by lomanager/show.html.twig on 1Gov only.
 *
 * static/main.js still draws the folder tree and the object list and keeps all of its behaviour: selection, drag and
 * drop, copy, delete, Create new and the folder form. This file:
 *  - sends the toolbar's search, filters, sort and page with main.js's own list request (its XMLHttpRequest);
 *    the server applies them and adds counts, owners, dates and status (LomanagerLmsController::ogList);
 *  - turns each list entry into the design's row: type icon, title, type, owner, updated date, Open object, Edit and a
 *    menu with the entry's other actions. main.js's own Play / Edit links and action buttons are used (moved within
 *    the entry), so their URLs, handlers and permissions are unchanged;
 *  - gives the folder panel its heading, counts and actions, and turns it into a drawer when the page is narrow.
 */
(function () {
    'use strict';

    var root = document.querySelector('.og-lom');
    if (!root || !window.XMLHttpRequest) {
        return;
    }

    var CONTEXT = { homerepo: 'My object', organization: 'Course object', pubrepo: 'Shared object' };
    var STATUS = { visible: 'Visible', hidden: 'Hidden', scheduled: 'Scheduled', expired: 'Expired' };
    var SORTS = [
        ['order', 'Folder order'], ['updated_desc', 'Updated (newest)'], ['updated_asc', 'Updated (oldest)'],
        ['name_asc', 'Name (A–Z)'], ['name_desc', 'Name (Z–A)'], ['type', 'Object type']
    ];
    var ACTION_LABELS = { properties: 'Properties', access: 'Manage access', categorize: 'Categorize', copy: 'Copy to…', delete: 'Delete' };
    var state = {}; // per tab type: { q, type, status, owner, sort, page, og, items }

    function loType(type, ext) {
        return window.OneGovTheme && window.OneGovTheme.loType ? window.OneGovTheme.loType(type, ext) : { icon: 'file', label: type || 'Object', kind: 'other' };
    }

    function icon(name) {
        return '<i data-lucide="' + name + '" aria-hidden="true"></i>';
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function dateLabel(iso) {
        if (!iso) {
            return '';
        }
        var d = new Date(iso.replace(' ', 'T'));
        return isNaN(d) ? '' : d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function paneOf(type) {
        return root.querySelector('.tab-pane[data-container="' + type + '"]');
    }

    function typeOfController(controller) {
        var tab = root.querySelector('.tab-link[data-controller="' + controller + '"]');
        return tab ? tab.getAttribute('data-type') : null;
    }

    function stateOf(type) {
        if (!state[type]) {
            state[type] = { q: '', type: '', status: '', owner: '', sort: 'order', page: 1, og: null, items: {} };
        }
        return state[type];
    }

    /* ---- main.js's list request carries the toolbar; its response brings the extra data -------------------------- */

    // main.js asks for the list with its own (bundled, unreachable) Axios, which sends an XMLHttpRequest: the toolbar's
    // values are added to that request, and the response is read for the extra data. Only the three list URLs.
    var LIST = /[?&]r=lms\/(lomanager[a-z]+)\/get(&|$)/;
    var xhrOpen = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (method, url) {
        var m = LIST.exec(String(url || ''));
        var type = m && typeOfController(m[1]);
        if (type) {
            var s = stateOf(type);
            arguments[1] = String(url) + '&og=1&og_q=' + encodeURIComponent(s.q) + '&og_type=' + encodeURIComponent(s.type)
                + '&og_status=' + encodeURIComponent(s.status) + '&og_owner=' + encodeURIComponent(s.owner)
                + '&og_sort=' + encodeURIComponent(s.sort) + '&og_page=' + s.page;
            s.pending = (s.pending || 0) + 1;
            var xhr = this;
            var folderId = (/[?&]id=(\d*)/.exec(String(url)) || [])[1] || '0';
            xhr.addEventListener('loadstart', function () {
                loading(type, 'start', folderId);
            });
            xhr.addEventListener('loadend', function () {
                s.pending--;
                var ok = xhr.status >= 200 && xhr.status < 300;
                if (ok) {
                    try {
                        JSON.parse(xhr.responseText);
                    } catch (e) {
                        ok = false;
                    }
                }
                loading(type, ok ? 'end' : 'error', folderId);
            });
            this.addEventListener('load', function () {
                var data;
                try {
                    data = JSON.parse(this.responseText);
                } catch (e) {
                    return;
                }
                if (data && data.og) {
                    s.og = data.og;
                    s.page = data.og.page;
                    s.items = {};
                    (data.data || []).forEach(function (item) {
                        s.items[item.id] = item.og || {};
                    });
                    window.setTimeout(function () {
                        render(type); // after main.js has drawn the list from the same response
                    }, 0);
                }
            });
        }
        return xhrOpen.apply(this, arguments);
    };

    /**
     * The list's loading state (OneGovTheme.listLoading): the heading names the folder being opened at once, the list
     * dims and then shows placeholder rows, and a failed load offers Retry.
     */
    function loading(type, phase, folderId) {
        var pane = paneOf(type);
        var panel = pane && pane.querySelector('.folderViewContent');
        if (!panel || !window.OneGovTheme || !window.OneGovTheme.listLoading) {
            return;
        }
        setup(type);
        var link = pane.querySelector('.folderTreeContent .folderTree__link[data-id="' + folderId + '"]');
        var isRoot = !link || link.classList.contains('ft-is-root');
        var name = isRoot ? 'All objects' : nameOf(link);
        if (phase === 'start') {
            pane.querySelector('.og-lom__ptitle').textContent = name;
            pane.querySelector('.og-lom__psub').textContent = 'Loading…';
        } else if (phase === 'error') {
            pane.querySelector('.og-lom__psub').textContent = '';
        }
        window.OneGovTheme.listLoading(panel, phase, {
            label: isRoot ? 'the learning objects' : '“' + name + '”',
            after: panel.querySelector('.folderView'),
            retry: function () {
                reload(type);
            }
        });
    }

    /** reload the selected folder through main.js (its tree entry), so the list request above runs again */
    function reload(type) {
        var pane = paneOf(type);
        var node = pane && (pane.querySelector('.folderTree__link.ft-is-selected') || pane.querySelector('.folderTree__link.ft-is-root'));
        if (node) {
            node.click();
        }
    }

    /* ---- one-time structure per tab ------------------------------------------------------------------------------ */

    function setup(type) {
        var pane = paneOf(type);
        if (!pane || pane.__og) {
            return pane;
        }
        pane.__og = true;
        var s = stateOf(type);
        var aside = pane.querySelector('.folderTreeContent');
        var main = pane.querySelector('.folderViewContent');
        if (!aside || !main) {
            return pane;
        }
        var canCreate = !!pane.querySelector('.create-object-button');

        // folder panel heading: Folders, new folder (main.js's own "Directory" entry), expand / collapse all
        var head = document.createElement('div');
        head.className = 'og-lom__fhead';
        head.innerHTML = '<h2 class="og-lom__ftitle">Folders</h2><div class="og-lom__factions">'
            + (canCreate ? '<button type="button" class="og-lom__ibtn" data-og-act="new-folder" title="New folder" aria-label="New folder">' + icon('plus') + '</button>' : '')
            + '<div class="og-lom__menu-wrap"><button type="button" class="og-lom__ibtn" data-og-act="folder-menu" aria-haspopup="menu" aria-expanded="false" title="Folder options" aria-label="Folder options">' + icon('ellipsis') + '</button>'
            + '<div class="og-lom__menu" role="menu" hidden>'
            + (canCreate ? '<button type="button" role="menuitem" data-og-act="new-folder">' + icon('folder-plus') + ' New folder here</button>' : '')
            + '<button type="button" role="menuitem" data-og-act="expand">' + icon('chevrons-up-down') + ' Expand all</button>'
            + '<button type="button" role="menuitem" data-og-act="collapse">' + icon('chevrons-down-up') + ' Collapse all</button>'
            + '</div></div>'
            + '<button type="button" class="og-lom__ibtn og-lom__drawer-close" data-og-act="drawer-close" aria-label="Close folders">' + icon('x') + '</button></div>';
        aside.insertBefore(head, aside.firstChild);

        // list heading, toolbar and pager (main.js keeps Create new in .folderTree__actions; the grid puts it beside the title)
        var phead = document.createElement('div');
        phead.className = 'og-lom__phead';
        phead.innerHTML = '<button type="button" class="og-lom__ibtn og-lom__drawer-open" data-og-act="drawer-open" aria-label="Show folders">' + icon('folder-tree') + '</button>'
            + '<span class="og-lom__picon">' + icon('layers') + '</span><div><h2 class="og-lom__ptitle"></h2><p class="og-lom__psub"></p></div>';
        var tools = document.createElement('div');
        tools.className = 'og-lom__tools';
        tools.setAttribute('role', 'search');
        tools.innerHTML = '<label class="og-lom__search">' + icon('search') + '<span class="sr-only">Search learning objects</span>'
            + '<input type="search" data-og-f="q" placeholder="Search learning objects..." autocomplete="off"></label>'
            + select('type', 'shapes', 'Object type') + select('status', 'shield-check', 'Status') + select('owner', 'user-round', 'Owner')
            + select('sort', 'arrow-up-down', 'Sort by');
        var foot = document.createElement('div');
        foot.className = 'og-lom__foot';
        var drawerBg = document.createElement('div');
        drawerBg.className = 'og-lom__drawer-bg';
        drawerBg.setAttribute('data-og-act', 'drawer-close');
        main.insertBefore(tools, main.firstChild);
        main.insertBefore(phead, main.firstChild);
        main.appendChild(foot);
        pane.querySelector('.folderTreeView').appendChild(drawerBg);

        var timer = null;
        tools.addEventListener('input', function (e) {
            var f = e.target.getAttribute('data-og-f');
            if (f !== 'q') {
                return;
            }
            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                s.q = e.target.value.trim();
                s.page = 1;
                reload(type);
            }, 300);
        });
        tools.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.matches('input')) {
                e.preventDefault(); // the list sits in main.js's form: Enter must not submit it
                window.clearTimeout(timer);
                s.q = e.target.value.trim();
                s.page = 1;
                reload(type);
            }
        });
        tools.addEventListener('change', function (e) {
            var f = e.target.getAttribute('data-og-f');
            if (f && f !== 'q') {
                s[f] = e.target.value;
                s.page = 1;
                reload(type);
            }
        });
        foot.addEventListener('click', function (e) {
            var b = e.target.closest('[data-og-page]');
            if (b && !b.disabled) {
                s.page = parseInt(b.getAttribute('data-og-page'), 10) || 1;
                reload(type);
                main.scrollIntoView({ block: 'nearest' });
            } else if (e.target.closest('[data-og-act="clear"]')) {
                s.q = s.type = s.status = s.owner = '';
                s.page = 1;
                tools.querySelector('[data-og-f="q"]').value = '';
                reload(type);
            }
        });

        // folder panel and drawer actions
        pane.addEventListener('click', function (e) {
            var b = e.target.closest('[data-og-act]');
            if (!b || !pane.contains(b)) {
                return;
            }
            var act = b.getAttribute('data-og-act');
            if (act === 'folder-menu') {
                toggleMenu(b, b.nextElementSibling);
            } else if (act === 'new-folder') {
                closeMenus();
                setDrawer(pane, false);
                newFolder(pane);
            } else if (act === 'expand' || act === 'collapse') {
                closeMenus();
                pane.querySelectorAll('.folderTreeContent .folderTree__li > .arrow').forEach(function (a) {
                    if (a.classList.contains('opened') !== (act === 'expand')) {
                        a.click();
                    }
                });
            } else if (act === 'drawer-open') {
                setDrawer(pane, true);
            } else if (act === 'drawer-close') {
                setDrawer(pane, false);
            }
        });
        // choosing a folder in the drawer closes it
        aside.addEventListener('click', function (e) {
            if (e.target.closest('.folderTree__link')) {
                setDrawer(pane, false);
            }
        });

        // drag and drop reorder posts the order of the entries on screen; it is only complete in folder order,
        // unfiltered and on one page, so anything else could misnumber the siblings that are not shown
        // (SortableJS, started from the list's pointer / mouse / touch press: native drag on desktop, its own on touch)
        var locked = function (e) {
            return s.og && !s.og.reorderable && e.target.closest && e.target.closest('.folderView__ul');
        };
        pane.addEventListener('dragstart', function (e) {
            if (locked(e)) {
                e.preventDefault();
            }
        }, true);
        ['pointerdown', 'mousedown', 'touchstart'].forEach(function (name) {
            pane.addEventListener(name, function (e) {
                if (locked(e)) {
                    e.stopPropagation(); // not to the list (SortableJS); the click that follows still selects or opens
                }
            }, { capture: true, passive: true });
        });

        return pane;
    }

    function select(name, ico, label) {
        return '<label class="og-lom__select">' + icon(ico) + '<span class="sr-only">' + label + '</span><select data-og-f="' + name + '"></select>' + icon('chevron-down') + '</label>';
    }

    function setDrawer(pane, open) {
        pane.classList.toggle('og-lom--drawer', open);
        if (open) {
            var first = pane.querySelector('.folderTreeContent .folderTree__link.ft-is-selected') || pane.querySelector('.folderTreeContent .folderTree__link');
            if (first) {
                first.focus();
            }
        }
    }

    /** main.js opens its folder form from the "Directory" entry of Create new (clickOnType reads data-id from the click target) */
    function newFolder(pane) {
        var entry = pane.querySelector('.folderTree__actions .itemType[data-id="folder"]'); // main.js reads data-id from the target
        if (entry) {
            entry.click();
            window.setTimeout(function () {
                var input = pane.querySelector('.createFolderForm:not(.hidden) input[type="text"], .createFolderForm:not(.hidden) input:not([type])');
                if (input) {
                    input.focus();
                }
            }, 50);
        }
    }

    /* ---- menus (folder options and the row's "more actions"): click, keyboard and touch; kept inside the viewport -- */

    function closeMenus(except) {
        root.querySelectorAll('.og-lom__menu:not([hidden]), .og-lom .folderView__actions.og-open').forEach(function (m) {
            if (m === except) {
                return;
            }
            if (m.classList.contains('folderView__actions')) {
                m.classList.remove('og-open', 'og-up');
            } else {
                m.hidden = true;
            }
            var t = m.__ogToggle || m.previousElementSibling;
            if (t) {
                t.setAttribute('aria-expanded', 'false');
            }
        });
    }

    function toggleMenu(toggle, menu) {
        var open = toggle.getAttribute('aria-expanded') !== 'true';
        closeMenus(open ? menu : null);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        menu.__ogToggle = toggle;
        if (menu.classList.contains('folderView__actions')) {
            menu.classList.toggle('og-open', open);
        } else {
            menu.hidden = !open;
        }
        if (open) {
            // open upwards when it would leave the viewport
            menu.classList.remove('og-up');
            if (menu.getBoundingClientRect().bottom > window.innerHeight - 8) {
                menu.classList.add('og-up');
            }
            var first = menu.querySelector('a, button');
            if (first) {
                first.focus();
            }
        }
    }

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.og-lom__menu, .og-lom .folderView__actions, [aria-haspopup="menu"]')) {
            closeMenus();
        } else if (e.target.closest('.og-lom .folderView__actions.og-open > *')) {
            window.setTimeout(closeMenus, 0); // an action was chosen (main.js handled it first)
        }
    });
    document.addEventListener('keydown', function (e) {
        var menu = e.target.closest && e.target.closest('.og-lom__menu, .og-lom .folderView__actions.og-open');
        if (e.key === 'Escape') {
            var open = root.querySelector('.og-lom__menu:not([hidden]), .folderView__actions.og-open');
            if (open) {
                var t = open.__ogToggle;
                closeMenus();
                if (t) {
                    t.focus();
                }
            }
            root.querySelectorAll('.og-lom--drawer').forEach(function (p) {
                setDrawer(p, false);
            });
        } else if (menu && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
            e.preventDefault();
            var items = Array.prototype.filter.call(menu.querySelectorAll('a, button'), function (el) {
                return el.offsetParent !== null;
            });
            var i = items.indexOf(document.activeElement);
            items[(i + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus();
        }
    });

    /* ---- render after every list load -------------------------------------------------------------------------- */

    function render(type) {
        var pane = setup(type);
        var s = stateOf(type);
        if (!pane || !s.og) {
            return;
        }
        var og = s.og;
        pane.classList.toggle('og-lom--filtered', !!og.filtered);

        // toolbar options from the data of this tab (types and owners in use)
        var tools = pane.querySelector('.og-lom__tools');
        fill(tools.querySelector('[data-og-f="type"]'), [['', 'All object types']].concat(og.types.map(function (t) {
            return [t, loType(t).label];
        }).sort(function (a, b) {
            return a[1].localeCompare(b[1]);
        })), s.type);
        var status = tools.querySelector('[data-og-f="status"]');
        fill(status, [['', 'All statuses']].concat(og.statuses.map(function (k) {
            return [k, STATUS[k]];
        })), s.status);
        status.closest('.og-lom__select').hidden = !og.statuses.length;
        fill(tools.querySelector('[data-og-f="owner"]'), [['', 'All owners']].concat(og.owners.map(function (o) {
            return [String(o.id), o.name];
        })), s.owner);
        fill(tools.querySelector('[data-og-f="sort"]'), SORTS.map(function (o) {
            return [o[0], 'Sort by: ' + o[1]];
        }), s.sort);

        // heading: the selected folder and how many learning objects it holds (sub-folders included)
        var node = pane.querySelector('.folderTreeContent .folderTree__link.ft-is-selected');
        var isRoot = !node || node.classList.contains('ft-is-root');
        var name = isRoot ? 'All objects' : nameOf(node);
        pane.querySelector('.og-lom__ptitle').textContent = name;
        pane.querySelector('.og-lom__psub').textContent = og.filtered
            ? og.total + ' ' + (og.total === 1 ? 'result' : 'results') + ' in ' + (isRoot ? 'all folders' : '“' + name + '” and its sub-folders')
            : og.folderCount + ' learning ' + (og.folderCount === 1 ? 'object' : 'objects') + ' in this folder';

        renderTree(pane, og);
        renderRows(pane, type, s);
        renderFoot(pane, og);
        if (window.renderLucideIcons) {
            window.renderLucideIcons(pane);
        }
    }

    function fill(sel, options, value) {
        var key = JSON.stringify(options);
        if (sel.__ogKey !== key) {
            sel.__ogKey = key;
            sel.innerHTML = options.map(function (o) {
                return '<option value="' + esc(o[0]) + '">' + esc(o[1]) + '</option>';
            }).join('');
        }
        sel.value = value;
        if (sel.value !== value) {
            sel.value = '';
        }
    }

    function nameOf(link) {
        var span = link.querySelector('.og-lom__fname') || link.querySelector('span:not([class])');
        return (span || link).textContent.trim();
    }

    function renderTree(pane, og) {
        pane.querySelectorAll('.folderTreeContent .folderTree__link').forEach(function (link) {
            var id = link.getAttribute('data-id');
            var isRoot = link.classList.contains('ft-is-root');
            var label = link.querySelector('.og-lom__fname') || link.querySelector('span:not([class])');
            if (label && !label.classList.contains('og-lom__fname')) {
                if (isRoot) {
                    label.textContent = 'All objects';
                }
                label.classList.add('og-lom__fname');
                link.insertAdjacentHTML('afterbegin', '<span class="og-lom__ficon">' + icon('folder') + '</span>');
                link.insertAdjacentHTML('beforeend', '<span class="og-lom__fcount"></span>');
            }
            var count = link.querySelector('.og-lom__fcount');
            var n = String(og.counts[id] || 0);
            if (count && count.textContent !== n) {
                count.textContent = n;
                link.setAttribute('aria-label', (isRoot ? 'All objects' : nameOf(link)) + ', ' + n + ' learning object' + (n === '1' ? '' : 's'));
            }
        });
    }

    function renderRows(pane, type, s) {
        var context = CONTEXT[type] || '';
        pane.querySelectorAll('.folderView__ul > .folderView__li').forEach(function (li) {
            var data = s.items[li.getAttribute('data-id')];
            if (!data || li.__ogRow === data) {
                return;
            }
            li.__ogRow = data;
            var isFolder = data.type === 'folder';
            var t = loType(data.type, data.ext);
            var el = li.querySelector('.folderView__el');
            var title = li.querySelector('.folderView__label');
            var acts = li.querySelector('.folderView__actions');
            var titleText = title ? title.textContent.trim() : '';
            // main.js's own Play / Edit links, wherever an earlier render put them
            var play = li.querySelector('.fv-is-play');
            var edit = li.querySelector('.fv-is-edit');

            li.classList.add('og-lom__row');
            li.querySelectorAll('.og-lom__icon, .og-lom__cells, .og-lom__type, .og-lom__where').forEach(function (n) {
                n.remove();
            });
            li.insertAdjacentHTML('afterbegin', '<span class="og-lom__icon og-lom__icon--' + t.kind + '">' + icon(t.icon) + '</span>');
            if (data.where && el) {
                el.insertAdjacentHTML('beforeend', '<span class="og-lom__where">' + icon('folder') + ' ' + esc(data.where) + '</span>');
            }

            var cells = document.createElement('div');
            cells.className = 'og-lom__cells';
            cells.innerHTML = '<span class="og-lom__badges"><span class="og-lom__badge og-lom__badge--' + t.kind + '">' + esc(t.label) + '</span>'
                + (data.status && data.status !== 'visible' ? '<span class="og-lom__badge og-lom__badge--' + data.status + '">' + STATUS[data.status] + '</span>' : '')
                + '</span>'
                + '<span class="og-lom__meta" title="' + esc(data.ownerName ? 'Added by ' + data.ownerName : context) + '">' + icon('user-round') + ' ' + esc(context) + '</span>'
                + '<span class="og-lom__meta og-lom__date">' + (data.updated ? icon('calendar') + ' Updated ' + esc(dateLabel(data.updated)) : '') + '</span>'
                + '<span class="og-lom__btns"></span>';
            var btns = cells.querySelector('.og-lom__btns');

            // Open object: main.js's Play link; a folder opens through its tree entry
            if (play) {
                play.classList.add('og-lom__btn', 'og-lom__btn--primary');
                play.innerHTML = icon('play') + '<span>Open object</span>';
                play.setAttribute('aria-label', 'Open ' + titleText);
                btns.appendChild(play);
            } else if (isFolder) {
                btns.insertAdjacentHTML('beforeend', '<button type="button" class="og-lom__btn og-lom__btn--primary" data-og-open="' + esc(li.getAttribute('data-id')) + '" aria-label="Open folder ' + esc(titleText) + '">' + icon('play') + '<span>Open object</span></button>');
            }
            // Edit: main.js's Edit link; a folder's settings are its Properties
            if (edit) {
                edit.classList.add('og-lom__btn');
                edit.innerHTML = icon('pencil') + '<span>Edit</span>';
                edit.setAttribute('aria-label', 'Edit ' + titleText);
                btns.appendChild(edit);
            } else if (isFolder && acts && acts.querySelector('.fv-is-properties')) {
                btns.insertAdjacentHTML('beforeend', '<button type="button" class="og-lom__btn" data-og-props aria-label="Edit folder ' + esc(titleText) + '">' + icon('pencil') + '<span>Edit</span></button>');
            }
            // the rest of main.js's actions in a menu
            if (acts) {
                acts.setAttribute('role', 'menu');
                acts.setAttribute('aria-label', 'Actions for ' + titleText);
                acts.querySelectorAll('.folderView__action, .folderView__button').forEach(function (a) {
                    var name = (a.className.match(/fv-is-([a-z]+)/) || [])[1];
                    if (ACTION_LABELS[name] && !a.querySelector('.og-lom__alabel')) {
                        a.setAttribute('role', 'menuitem');
                        a.insertAdjacentHTML('beforeend', '<span class="og-lom__alabel">' + ACTION_LABELS[name] + '</span>');
                        a.setAttribute('aria-label', ACTION_LABELS[name] + ': ' + titleText);
                    }
                });
                if (acts.querySelector('.og-lom__alabel')) {
                    btns.insertAdjacentHTML('beforeend', '<button type="button" class="og-lom__btn og-lom__btn--icon" data-og-more aria-haspopup="menu" aria-expanded="false" aria-label="More actions for ' + esc(titleText) + '" title="More actions">' + icon('ellipsis-vertical') + '</button>');
                }
            }
            li.insertBefore(cells, li.querySelector('.actions-wrapper'));
        });

        // the filtered empty list: main.js's message talks about the course
        var nf = pane.querySelector('#lo-not-found');
        if (nf && s.og.filtered) {
            var text = 'No learning objects match your search or filters.';
            if (nf.textContent !== text) {
                nf.textContent = text;
            }
        }
    }

    function renderFoot(pane, og) {
        var foot = pane.querySelector('.og-lom__foot');
        if (!og.total) {
            foot.innerHTML = og.filtered ? '<span></span><button type="button" class="og-lom__btn" data-og-act="clear">' + icon('x') + '<span>Clear filters</span></button>' : '';
            return;
        }
        var html = '<span class="og-lom__count">' + (og.pages > 1 ? 'Showing ' + og.from + '–' + og.to + ' of ' + og.total + ' items' : 'Showing ' + (og.total === 1 ? '1 item' : 'all ' + og.total + ' items'))
            + (og.reorderable && pane.querySelector('.create-object-button') ? ' · drag rows to reorder' : '') + '</span>';
        if (og.pages > 1) {
            html += '<nav class="og-lom__pager" aria-label="Pages"><button type="button" class="og-lom__btn" data-og-page="' + (og.page - 1) + '"' + (og.page <= 1 ? ' disabled' : '') + '>Previous</button>';
            for (var p = 1; p <= og.pages; p++) {
                if (og.pages > 7 && p > 1 && p < og.pages && Math.abs(p - og.page) > 1) {
                    if (p === 2 || p === og.pages - 1) {
                        html += '<span class="og-lom__gap">…</span>';
                    }
                    continue;
                }
                html += '<button type="button" class="og-lom__page' + (p === og.page ? ' is-current' : '') + '" data-og-page="' + p + '"' + (p === og.page ? ' aria-current="page"' : '') + '>' + p + '</button>';
            }
            html += '<button type="button" class="og-lom__btn" data-og-page="' + (og.page + 1) + '"' + (og.page >= og.pages ? ' disabled' : '') + '>Next</button></nav>';
        } else if (og.filtered) {
            html += '<button type="button" class="og-lom__btn" data-og-act="clear">' + icon('x') + '<span>Clear filters</span></button>';
        }
        foot.innerHTML = html;
    }

    // row buttons: more actions, open folder, folder settings (stopPropagation: a click on the row selects it in main.js)
    root.addEventListener('click', function (e) {
        var more = e.target.closest('[data-og-more]');
        var open = e.target.closest('[data-og-open]');
        var props = e.target.closest('[data-og-props]');
        if (more) {
            e.stopPropagation();
            e.preventDefault();
            toggleMenu(more, more.closest('.folderView__li').querySelector('.folderView__actions'));
        } else if (open) {
            e.stopPropagation();
            e.preventDefault();
            var node = open.closest('.tab-pane').querySelector('.folderTree__link[data-id="' + open.getAttribute('data-og-open') + '"]');
            if (node) {
                node.click();
            }
        } else if (props) {
            e.stopPropagation();
            e.preventDefault();
            var p = props.closest('.folderView__li').querySelector('.folderView__actions .fv-is-properties');
            if (p) {
                p.click();
            }
        }
    }, true);

    /* ---- accessible names, and the empty-folder message (main.js says "in this course") --------------------------- */

    function enhance(view) {
        var pane = view.closest('.tab-pane');
        var current = pane && pane.querySelector('.folderTree__link.ft-is-selected');
        var notFound = view.querySelector('#lo-not-found');
        var s = pane && stateOf(pane.getAttribute('data-container'));
        if (notFound && current && !current.classList.contains('ft-is-root') && !(s && s.og && s.og.filtered)) {
            var text = '“' + nameOf(current) + '” is empty.' + (pane.querySelector('.create-object-button') ? ' Use Create new to add a learning object or a folder here.' : '');
            if (notFound.textContent !== text) {
                notFound.textContent = text; // only on change: the observer sees this write
            }
        }
    }

    root.querySelectorAll('.folderView').forEach(function (view) {
        enhance(view);
        new MutationObserver(function () {
            enhance(view);
            var pane = view.closest('.tab-pane');
            if (pane) {
                renderRows(pane, pane.getAttribute('data-container'), stateOf(pane.getAttribute('data-container')));
            }
        }).observe(view, { childList: true, subtree: true });
    });
    // the tree is redrawn by main.js after a folder is created, moved or renamed: put the counts back
    root.querySelectorAll('.folderTreeContent').forEach(function (aside) {
        new MutationObserver(function () {
            var pane = aside.closest('.tab-pane');
            var s = pane && stateOf(pane.getAttribute('data-container'));
            if (s && s.og) {
                renderTree(pane, s.og);
            }
        }).observe(aside, { childList: true, subtree: true });
    });
    root.querySelectorAll('.tab-pane[data-container]').forEach(function (pane) {
        var type = pane.getAttribute('data-container');
        setup(type);
        // the first list comes with the page, without the toolbar's data: ask for it once the tree is ready
        pane.addEventListener('folderTreeIsReady', function () {
            window.setTimeout(function () {
                var s = stateOf(type);
                if (!s.og && !s.pending) {
                    reload(type); // only when main.js is not already loading the list
                }
            }, 100);
        });
    });
})();
