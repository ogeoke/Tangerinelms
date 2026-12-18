(function (window, document) {
    'use strict';

    var THEMES = {
        light: true,
        dark: true,
        system: true
    };
    var currentMode = null;
    var currentTheme = null;
    var systemMediaQuery = null;
    var editorThemeObserver = null;
    var editorThemeSyncTimer = null;

    function isValidTheme(theme) {
        return THEMES[theme] === true;
    }

    function getStorageKey() {
        var scope = document.documentElement.getAttribute('data-theme-scope') || 'default';

        return 'forma-theme:' + encodeURIComponent(scope);
    }

    function readStoredTheme() {
        try {
            var storedTheme = window.localStorage.getItem(getStorageKey());

            return isValidTheme(storedTheme) ? storedTheme : null;
        } catch (error) {
            return null;
        }
    }

    function getSystemTheme() {
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            return 'dark';
        }

        return 'light';
    }

    function getSelectedTheme() {
        var storedTheme = readStoredTheme();
        var documentMode = document.documentElement.getAttribute('data-theme-mode');

        if (storedTheme) {
            return storedTheme;
        }

        return isValidTheme(documentMode) ? documentMode : 'light';
    }

    function getPreferredTheme() {
        return getSystemTheme();
    }

    function resolveTheme(theme) {
        return theme === 'system' ? getSystemTheme() : theme;
    }

    function getCurrentTheme() {
        var documentTheme = document.documentElement.getAttribute('data-theme');

        return currentTheme || (isValidTheme(documentTheme) && documentTheme !== 'system'
            ? documentTheme
            : resolveTheme(getSelectedTheme()));
    }

    function getCurrentMode() {
        return currentMode || getSelectedTheme();
    }

    function hasThemeShell() {
        return document.body && (
            document.body.classList.contains('light-skin') ||
            document.body.classList.contains('dark-skin')
        );
    }

    function getThemeToken(name, fallback) {
        var element = document.body || document.documentElement;
        var value = '';

        if (window.getComputedStyle && element) {
            value = window.getComputedStyle(element).getPropertyValue(name);
        }

        value = value && value.trim ? value.trim() : value;

        return value || fallback;
    }

    function getTinyMceContentStyles(theme) {
        var background;
        var surface;
        var text;
        var primary;
        var border;
        var primarySoft;

        if (theme !== 'dark') {
            return '';
        }

        background = getThemeToken('--theme-control', '#1f1f1f');
        surface = getThemeToken('--theme-surface-raised', '#252525');
        text = getThemeToken('--theme-control-text', '#e7e7e7');
        primary = getThemeToken('--color-primary', '#6fbf73');
        border = getThemeToken('--theme-border', 'rgba(255, 255, 255, 0.14)');
        primarySoft = getThemeToken('--theme-primary-soft', 'rgba(255, 255, 255, 0.08)');

        return [
            // --theme-control can be transparent (new UI); without a matching color-scheme the browser paints the iframe white.
            'html { color-scheme: dark; background-color: ' + background + ' !important; }',
            'body { background-color: ' + background + ' !important; color: ' + text + ' !important; }',
            'a { color: ' + primary + ' !important; }',
            'hr { border-color: ' + border + ' !important; }',
            'table { border-color: ' + border + ' !important; }',
            'table td, table th { border-color: ' + border + ' !important; }',
            'blockquote { border-color: ' + border + ' !important; color: ' + text + ' !important; }',
            'code { background-color: ' + surface + ' !important; color: ' + text + ' !important; }',
            '::selection { background-color: ' + primarySoft + ' !important; color: ' + text + ' !important; }'
        ].join('\n');
    }

    function applyTinyMceFrameTheme(iframe, theme) {
        var frameDocument;
        var frameHead;
        var frameStyle;
        var frameBody;

        try {
            frameDocument = iframe.contentDocument || (iframe.contentWindow && iframe.contentWindow.document);
        } catch (error) {
            return;
        }

        if (!frameDocument || !frameDocument.documentElement) {
            return;
        }

        frameHead = frameDocument.head;
        frameBody = frameDocument.body;

        if (!frameHead) {
            return;
        }

        frameStyle = frameDocument.getElementById('forma-theme-editor-content');

        if (theme !== 'dark') {
            if (frameStyle && frameStyle.parentNode) {
                frameStyle.parentNode.removeChild(frameStyle);
            }

            frameDocument.documentElement.removeAttribute('data-forma-theme');

            if (frameBody) {
                frameBody.classList.remove('forma-editor-dark');
            }

            return;
        }

        if (!frameStyle) {
            frameStyle = frameDocument.createElement('style');
            frameStyle.id = 'forma-theme-editor-content';
            frameHead.appendChild(frameStyle);
        }

        frameStyle.textContent = getTinyMceContentStyles(theme);
        frameDocument.documentElement.setAttribute('data-forma-theme', theme);

        if (frameBody) {
            frameBody.classList.add('forma-editor-dark');
        }
    }

    function isTinyMceNode(node) {
        if (!node || node.nodeType !== 1) {
            return false;
        }

        if (node.matches && node.matches('.tox, .tox *')) {
            return true;
        }

        return !!(node.querySelector && node.querySelector('.tox'));
    }

    function syncTinyMceEditors(theme) {
        var iframes = document.querySelectorAll('.tox .tox-edit-area__iframe');
        var resolvedTheme = theme || getCurrentTheme();

        for (var index = 0; index < iframes.length; index += 1) {
            var iframe = iframes[index];

            if (!iframe.getAttribute('data-forma-theme-bound')) {
                iframe.setAttribute('data-forma-theme-bound', 'true');

                if (iframe.addEventListener) {
                    iframe.addEventListener('load', function () {
                        applyTinyMceFrameTheme(this, getCurrentTheme());
                    });
                }
            }

            applyTinyMceFrameTheme(iframe, resolvedTheme);
        }
    }

    function scheduleTinyMceEditorSync() {
        if (editorThemeSyncTimer !== null) {
            return;
        }

        editorThemeSyncTimer = window.setTimeout(function () {
            editorThemeSyncTimer = null;
            syncTinyMceEditors();
        }, 0);
    }

    function observeTinyMceEditors() {
        if (!document.body) {
            return;
        }

        syncTinyMceEditors();

        if (!window.MutationObserver || editorThemeObserver) {
            return;
        }

        editorThemeObserver = new window.MutationObserver(function (mutations) {
            for (var index = 0; index < mutations.length; index += 1) {
                var addedNodes = mutations[index].addedNodes;

                for (var nodeIndex = 0; nodeIndex < addedNodes.length; nodeIndex += 1) {
                    if (isTinyMceNode(addedNodes[nodeIndex])) {
                        scheduleTinyMceEditorSync();
                        return;
                    }
                }
            }
        });

        editorThemeObserver.observe(document.body, {childList: true, subtree: true});
    }

    function getThemeLabel(theme) {
        if (theme === 'light') {
            return 'Light';
        }

        if (theme === 'dark') {
            return 'Dark';
        }

        return 'System';
    }

    function updateThemeOptions(mode) {
        var options = document.querySelectorAll('[data-theme-option]');

        for (var index = 0; index < options.length; index += 1) {
            var option = options[index];
            var isSelected = option.getAttribute('data-theme-option') === mode;

            option.setAttribute('aria-checked', isSelected ? 'true' : 'false');

            if (isSelected) {
                option.classList.add('active');
            } else {
                option.classList.remove('active');
            }
        }
    }

    function updateToggleControls(mode) {
        var label = getThemeLabel(mode);
        var accessibleLabel = 'Theme: ' + label + '. Open theme options';
        var toggles = document.querySelectorAll('[data-theme-toggle]');
        var iconClass = mode === 'light' ? 'fa-sun-o' : mode === 'dark' ? 'fa-moon-o' : 'fa-desktop';

        for (var index = 0; index < toggles.length; index += 1) {
            var toggle = toggles[index];
            var icon = toggle.querySelector('[data-theme-icon]');
            var hiddenLabel = toggle.querySelector('[data-theme-label]');
            var iconVariants = icon ? icon.querySelectorAll('[data-theme-icon-variant]') : [];

            toggle.setAttribute('data-theme-mode', mode);
            toggle.setAttribute('aria-label', accessibleLabel);
            toggle.setAttribute('title', 'Theme: ' + label);

            if (iconVariants.length) {
                for (var variantIndex = 0; variantIndex < iconVariants.length; variantIndex += 1) {
                    var variant = iconVariants[variantIndex];

                    if (variant.getAttribute('data-theme-icon-variant') === mode) {
                        variant.classList.add('is-active');
                    } else {
                        variant.classList.remove('is-active');
                    }
                }
            } else if (icon) {
                icon.classList.remove('fa-moon-o', 'fa-sun-o', 'fa-desktop');
                icon.classList.add(iconClass);
            }

            if (hiddenLabel) {
                hiddenLabel.textContent = accessibleLabel;
            }
        }

        updateThemeOptions(mode);
    }

    function dispatchThemeChange(mode, theme) {
        var event;

        if (typeof window.CustomEvent === 'function') {
            event = new window.CustomEvent('forma:themechange', {
                detail: {mode: mode, theme: theme}
            });
        } else {
            event = document.createEvent('CustomEvent');
            event.initCustomEvent('forma:themechange', false, false, {mode: mode, theme: theme});
        }

        document.dispatchEvent(event);
    }

    function applyTheme(mode, notify) {
        var theme;

        if (!isValidTheme(mode)) {
            mode = 'light';
        }

        theme = resolveTheme(mode);
        currentMode = mode;
        currentTheme = theme;
        document.documentElement.setAttribute('data-theme-mode', mode);
        document.documentElement.setAttribute('data-theme', theme);

        if (hasThemeShell()) {
            document.body.classList.remove('light-skin', 'dark-skin');
            document.body.classList.add(theme + '-skin');
            document.body.setAttribute('data-theme', theme);
            document.body.setAttribute('data-theme-mode', mode);
        }

        syncTinyMceEditors(theme);
        updateToggleControls(mode);

        if (notify) {
            dispatchThemeChange(mode, theme);
        }

        return theme;
    }

    function saveTheme(mode) {
        try {
            window.localStorage.setItem(getStorageKey(), mode);
        } catch (error) {
            // Private browsing and restricted storage should not disable the menu.
        }
    }

    function selectTheme(mode) {
        if (!isValidTheme(mode)) {
            return;
        }

        saveTheme(mode);
        applyTheme(mode, true);
    }

    function toggleTheme() {
        var nextTheme = getCurrentTheme() === 'dark' ? 'light' : 'dark';

        selectTheme(nextTheme);
    }

    function closeThemeMenu(option) {
        var item = option.closest ? option.closest('.theme-toggle-item') : null;
        var toggle;
        var menu;

        if (!item) {
            return;
        }

        toggle = item.querySelector('[data-theme-toggle]');
        menu = item.querySelector('.theme-toggle-menu');

        if (window.bootstrap && window.bootstrap.Dropdown && toggle) {
            try {
                var dropdown = window.bootstrap.Dropdown.getInstance(toggle);

                if (dropdown) {
                    dropdown.hide();
                }
            } catch (error) {
                // Fall back to removing the open state below.
            }
        }

        item.classList.remove('show');

        if (menu) {
            menu.classList.remove('show');
        }

        if (toggle) {
            toggle.setAttribute('aria-expanded', 'false');
            toggle.focus();
        }
    }

    function toggleThemeMenu(toggle) {
        var item = toggle.closest ? toggle.closest('.theme-toggle-item') : null;
        var menu;
        var isOpen;

        if (!item) {
            return;
        }

        menu = item.querySelector('.theme-toggle-menu');
        isOpen = item.classList.contains('show') || (menu && menu.classList.contains('show'));

        if (isOpen) {
            item.classList.remove('show');
            if (menu) {
                menu.classList.remove('show');
            }
        } else {
            item.classList.add('show');
            if (menu) {
                menu.classList.add('show');
            }
        }

        toggle.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
    }

    window.FormaTheme = {
        apply: applyTheme,
        getCurrentMode: getCurrentMode,
        getCurrentTheme: getCurrentTheme,
        getPreferredTheme: getPreferredTheme,
        select: selectTheme,
        toggle: toggleTheme
    };

    // Set the root state while the head is still being parsed. The body class is
    // applied by the layout immediately after the body element is created.
    applyTheme(getSelectedTheme(), false);

    document.addEventListener('DOMContentLoaded', function () {
        applyTheme(getCurrentMode(), false);
        observeTinyMceEditors();
    });

    if (window.matchMedia) {
        systemMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

        if (systemMediaQuery.addEventListener) {
            systemMediaQuery.addEventListener('change', function () {
                if (getCurrentMode() === 'system') {
                    applyTheme('system', true);
                }
            });
        } else if (systemMediaQuery.addListener) {
            systemMediaQuery.addListener(function () {
                if (getCurrentMode() === 'system') {
                    applyTheme('system', true);
                }
            });
        }
    }

    document.addEventListener('forma:themechange', function (event) {
        syncTinyMceEditors(event.detail && event.detail.theme);
    });

    document.addEventListener('click', function (event) {
        var option = event.target.closest ? event.target.closest('[data-theme-option]') : null;
        var toggle = event.target.closest ? event.target.closest('[data-theme-toggle]') : null;

        if (option) {
            event.preventDefault();
            selectTheme(option.getAttribute('data-theme-option'));
            closeThemeMenu(option);
            return;
        }

        // Bootstrap owns the dropdown trigger. The fallback keeps the menu
        // usable if the page is loaded without the Bootstrap dropdown plugin.
        if (toggle && (!window.bootstrap || !window.bootstrap.Dropdown)) {
            event.preventDefault();
            toggleThemeMenu(toggle);
        }
    });
}(window, document));
