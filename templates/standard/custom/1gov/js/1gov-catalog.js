/*
 * 1Gov course catalogue: server-side pagination and one request path for
 * every filter. Loaded only by appLms/views/catalog/catalog.html.twig when
 * Util_use1GovBranding() is true; the shared catalogue script calls
 * OneGovCatalog.selectCategory() from callAjaxCatalog() on 1Gov.
 *
 * State: category, course type (kept in the existing per-catalogue cookie),
 * search text and page. Any change of category, type or search goes back to
 * page 1. The state is mirrored in the URL (og_cat, og_q, og_page) so a
 * refresh, a shared link or Back restores the same listing.
 *
 * The server pages in SQL (CatalogLms::getCatalogCoursePage, 16 per page)
 * whenever a request carries `page`.
 */
(function (window, $) {
    'use strict';

    if (!$) {
        return;
    }

    var config = null;
    var state = { category: 0, search: '', page: 1 };
    var pending = null;
    var sequence = 0;
    var firstCategoryCall = true;

    function typeCourse() {
        return typeof window.getCurrentTypeCourse === 'function' ? window.getCurrentTypeCourse() : '';
    }

    function container() {
        return $('#div_course');
    }

    function readUrl() {
        var params = new URLSearchParams(window.location.search);
        return {
            category: parseInt(params.get('og_cat'), 10) || 0,
            search: params.get('og_q') || '',
            page: Math.max(1, parseInt(params.get('og_page'), 10) || 1)
        };
    }

    function writeUrl(push) {
        var params = new URLSearchParams(window.location.search);
        var set = function (key, value, fallback) {
            if (value === fallback || value === '' || value === null) {
                params.delete(key);
            } else {
                params.set(key, value);
            }
        };
        set('og_cat', state.category, 0);
        set('og_q', state.search, '');
        set('og_page', state.page, 1);
        var url = window.location.pathname + '?' + params.toString().replace(/%2F/gi, '/');
        if (url !== window.location.pathname + window.location.search) {
            window.history[push ? 'pushState' : 'replaceState']({ ogCatalog: true }, '', url);
        }
    }

    function skeleton() {
        var cards = '';
        for (var i = 0; i < 8; i++) {
            cards += '<div class="og-skeleton-card" aria-hidden="true">' +
                '<div class="og-skeleton-card__media"></div>' +
                '<div class="og-skeleton-card__line og-skeleton-card__line--title"></div>' +
                '<div class="og-skeleton-card__line"></div>' +
                '<div class="og-skeleton-card__line og-skeleton-card__line--short"></div>' +
                '</div>';
        }
        return '<div class="og-catalog-skeleton" role="status" aria-label="Loading courses">' + cards + '</div>';
    }

    function showLoading() {
        var $box = container();
        if ($box.find('.catalog_courselist, .og-catalog-empty').length) {
            // keep the current results in place (no layout jump) and dim them
            $box.addClass('og-catalog-is-loading').attr('aria-busy', 'true');
        } else {
            $box.html(skeleton());
        }
    }

    function showError() {
        container().removeClass('og-catalog-is-loading').removeAttr('aria-busy').html(
            '<div class="og-catalog-error" role="alert">' +
            '<p class="og-catalog-error__title">Courses could not be loaded</p>' +
            '<p class="og-catalog-error__text">Check your connection and try again.</p>' +
            '<button type="button" class="btn btn-default" data-og-retry>Retry</button>' +
            '</div>'
        );
    }

    function load(options) {
        options = options || {};
        if (!config) {
            return;
        }
        window.catalog = window.catalog || {};
        window.catalog.selectedCategory = state.category;

        if (pending) {
            pending.abort();
        }
        var mySequence = ++sequence;
        showLoading();
        writeUrl(!!options.push);

        pending = $.get(config.ajaxUrl, {
            r: config.endpoint + '/allCourseForma',
            id_category: state.category,
            type_course: typeCourse(),
            id_catalogue: config.catalogueId,
            filter_text: state.search,
            page: state.page
        });

        pending.done(function (html) {
            if (mySequence !== sequence) {
                return;
            }
            var $box = container();
            $box.removeClass('og-catalog-is-loading').removeAttr('aria-busy').html(html);
            if (window.renderLucideIcons) {
                window.renderLucideIcons($box[0]);
            }
            decorate($box);
            var current = $box.find('.og-pager__btn.is-current').attr('data-og-page');
            if (current && parseInt(current, 10) !== state.page) {
                // the server clamps an out-of-range page (e.g. an old link)
                state.page = parseInt(current, 10);
                writeUrl(false);
            }
            if (options.scroll) {
                var header = document.querySelector('.onegov-main-header');
                var top = $box.offset().top - (header ? header.offsetHeight : 0) - 16;
                window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
            }
        });

        pending.fail(function (xhr, status) {
            if (status === 'abort' || mySequence !== sequence) {
                return;
            }
            showError();
        });

        pending.always(function () {
            if (mySequence === sequence) {
                pending = null;
            }
        });
    }

    // Panel title = the selected category; "All courses" carries the result count
    // (a CSS variable on the tree root, so it survives the tree's redraws); the
    // Grid/List choice is re-applied to the freshly rendered panel.
    function decorate($box) {
        var title = 'All Courses';
        var $tree = $('#treeview1');
        if (state.category && $tree.data('treeview')) {
            var node = ($tree.treeview('getSelected') || [])[0];
            if (node) {
                title = $('<div>').html(node.text).text().trim() || title;
            }
        }
        $box.find('[data-og-catalog-title]').text(title);
        var total = $box.find('[data-og-total]').attr('data-og-total');
        if (!state.category && total !== undefined && $tree.length) {
            $tree[0].style.setProperty('--og-all-count', '"' + parseInt(total, 10) + '"');
        }
        if (window.OneGovTheme && window.OneGovTheme.initLists) {
            window.OneGovTheme.initLists($box[0]);
        }
    }

    function treeNodeForCategory(idCategory) {
        var $tree = $('#treeview1');
        if (!$tree.data('treeview')) {
            return null;
        }
        var nodes = $tree.treeview('getEnabled') || [];
        for (var i = 0; i < nodes.length; i++) {
            if (Number(nodes[i].id_cat) === Number(idCategory)) {
                return nodes[i];
            }
        }
        return null;
    }

    function selectTreeNode(idCategory) {
        var node = treeNodeForCategory(idCategory);
        if (node) {
            $('#treeview1').treeview('revealNode', [node.nodeId, { silent: true }]);
            $('#treeview1').treeview('selectNode', [node.nodeId, { silent: true }]);
        }
    }

    function resetFilters() {
        $('#course_search_filter_text').val('');
        if (typeof window.setCookie === 'function' && typeof window.current_catalogue !== 'undefined') {
            window.setCookie('catalog[' + window.current_catalogue + '].type_course', '', 60);
        }
        $('#typeCourse').val('');
        state = { category: 0, search: '', page: 1 };
        selectTreeNode(0);
        load();
    }

    // Subscribe, add-to-cart and self-unsubscribe re-render the course list
    // through allCourseForma(); carry the current page, search and category so
    // the response is the same page rather than the whole catalogue.
    function keepListingOnCourseActions() {
        $.ajaxPrefilter(function (options) {
            if (!config || typeof options.data !== 'string' || options.url.indexOf('ajax.server.php') === -1) {
                return;
            }
            var params = new URLSearchParams(options.data);
            var route = params.get('r') || '';
            if (!/\/(subscribeToCourse|addToCart|self_unsubscribe)$/.test(route)) {
                return;
            }
            params.set('page', String(state.page));
            params.set('filter_text', state.search);
            if (!params.get('id_category') || params.get('id_category') === 'undefined') {
                params.set('id_category', String(state.category));
            }
            options.data = params.toString();
        });
    }

    function bindControls() {
        var $search = $('#course_search_filter_text');
        var runSearch = function () {
            state.search = $.trim($search.val() || '');
            state.page = 1;
            load();
        };
        $search.on('keypress', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                runSearch();
            }
        });
        // a cleared search field (the native "x" or select-all + delete) shows everything again
        $search.on('search', function () {
            if (!$search.val() && state.search) {
                runSearch();
            }
        });
        $('#course_search_filter_set2').on('click', function (event) {
            event.preventDefault();
            runSearch();
        });
        $('#typeCourse').on('change', function () {
            if (typeof window.setCookie === 'function') {
                window.setCookie('catalog[' + window.current_catalogue + '].type_course', this.value, 60);
            }
            state.page = 1;
            load();
        });

        container().on('click', '[data-og-page]', function (event) {
            event.preventDefault();
            var page = parseInt($(this).attr('data-og-page'), 10);
            if (!page || page === state.page || this.disabled) {
                return;
            }
            state.page = page;
            load({ push: true, scroll: true });
        });
        $('#og_catalog_reset').on('click', function (event) {
            event.preventDefault();
            resetFilters();
        });
        container().on('click', '[data-og-reset]', function (event) {
            event.preventDefault();
            resetFilters();
        });
        container().on('click', '[data-og-retry]', function (event) {
            event.preventDefault();
            load();
        });

        window.addEventListener('popstate', function () {
            var fromUrl = readUrl();
            state = fromUrl;
            $search.val(state.search);
            selectTreeNode(state.category);
            load();
        });
    }

    window.OneGovCatalog = {
        init: function (options) {
            if (config) {
                return;
            }
            config = options;
            state = readUrl();
            $(function () {
                $('#course_search_filter_text').val(state.search);
                bindControls();
                keepListingOnCourseActions();
            });
        },

        // Called by the shared callAjaxCatalog(): the tree's selection, and the
        // initial load with category 0 once the tree is built.
        selectCategory: function (idCategory) {
            idCategory = Number(idCategory) || 0;
            if (firstCategoryCall) {
                firstCategoryCall = false;
                if (state.category && !idCategory) {
                    // first paint: restore the category from the URL
                    selectTreeNode(state.category);
                    load();
                    return;
                }
                state.category = idCategory;
                load();
                return;
            }
            if (idCategory === state.category && state.page === 1 && !pending) {
                return;
            }
            state.category = idCategory;
            state.page = 1;
            load();
        }
    };
})(window, window.jQuery);
