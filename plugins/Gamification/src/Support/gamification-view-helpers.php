<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Small, framework-free view helpers shared by every Gamification admin
 * and learner view. Deliberately global (not namespaced) so plain PHP
 * view files can call them without a `use` import, matching how this
 * LMS's own view helpers (getContentHeader, Lang::t, ...) are called.
 */

if (!function_exists('gmf_e')) {
    function gmf_e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('gmf_status_class')) {
    function gmf_status_class(string $status): string
    {
        return 'gmf-chip--status-' . strtolower(str_replace(' ', '-', $status));
    }
}

if (!function_exists('gmf_rarity_class')) {
    function gmf_rarity_class(string $rarity): string
    {
        return 'gmf-rarity--' . strtolower($rarity);
    }
}

if (!function_exists('gmf_modal_open')) {
    /**
     * @param string $size     '' (default), 'lg' or 'xl'
     * @param string $modifier Extra class(es) for the .gmf-modal element, for
     *                         modal-specific layout (e.g. the icon picker).
     * @param array{static?: bool} $options `static` => true: clicking the
     *                         backdrop or pressing Escape does not close the
     *                         modal (for multi-step editors); only X, Cancel
     *                         or the modal's own actions do.
     */
    function gmf_modal_open(string $id, string $title, string $subtitle = '', string $size = '', string $modifier = '', array $options = []): void
    {
        $classes = 'gmf-modal' . (in_array($size, ['lg', 'xl'], true) ? ' gmf-modal--' . $size : '') . ($modifier !== '' ? ' ' . $modifier : '');
        $static = !empty($options['static']) ? ' data-gmf-backdrop="static" data-gmf-keyboard="false"' : '';
        echo '<div class="gmf-modal-overlay" id="' . gmf_e($id) . '"' . $static . ' hidden>';
        echo '<div class="' . gmf_e($classes) . '" role="dialog" aria-modal="true" aria-labelledby="' . gmf_e($id) . '-title"' . ($subtitle !== '' ? ' aria-describedby="' . gmf_e($id) . '-subtitle"' : '') . '>';
        echo '<div class="gmf-modal__head"><div><h3 id="' . gmf_e($id) . '-title">' . gmf_e($title) . '</h3>';
        if ($subtitle !== '') {
            echo '<p id="' . gmf_e($id) . '-subtitle">' . gmf_e($subtitle) . '</p>';
        }
        echo '</div><button type="button" class="gmf-modal__close" data-gmf-close-modal aria-label="Close"><i data-lucide="x" aria-hidden="true"></i></button></div>';
        echo '<div class="gmf-modal__body">';
    }
}

if (!function_exists('gmf_modal_close')) {
    function gmf_modal_close(string $footerHtml = ''): void
    {
        echo '</div>'; // close .gmf-modal__body
        if ($footerHtml !== '') {
            echo '<div class="gmf-modal__foot">' . $footerHtml . '</div>';
        }
        echo '</div></div>'; // close .gmf-modal, .gmf-modal-overlay
    }
}

if (!function_exists('gmf_icon_field')) {
    /**
     * A Lucide icon form field: a preview of the current icon, its name and
     * a "Choose" button that opens the shared icon picker
     * (partials/_icon-picker.php + gamification-icon-picker.js). The stored
     * value is the Lucide identifier only, in a hidden input named $name.
     *
     * A page that uses this must set $gmfIconPicker = true before including
     * _page-open.php and load the picker JS (see GamificationAdmController::
     * useIconPicker()).
     *
     * @param array{label?: string, required?: bool, help?: string, subtitle?: string, title?: string, clearable?: bool, choose_button?: bool, friendly_name?: bool} $options
     *        `subtitle`/`title` are shown in the picker for this field, e.g.
     *        "Select a Lucide icon to represent this badge."
     *        `clearable` adds an "x" that empties the field; `choose_button`
     *        (default true) shows the separate "Choose" button (the preview
     *        button always opens the picker too); `friendly_name` shows
     *        "Shield Check" instead of the identifier "shield-check". The
     *        extras are wired in gamification-admin.js (initIconFieldExtras).
     */
    function gmf_icon_field(string $id, string $name, string $value, array $options = []): void
    {
        $label = $options['label'] ?? 'Icon';
        $required = !empty($options['required']);
        $help = $options['help'] ?? '';
        $friendly = !empty($options['friendly_name']);
        $displayName = $value === '' ? 'No icon selected' : ($friendly ? ucwords(str_replace('-', ' ', $value)) : $value);
        echo '<div class="gmf-field gmf-icon-field" data-gmf-icon-field' . ($friendly ? ' data-gmf-icon-field-friendly' : '')
            . ' data-gmf-icon-picker-title="' . gmf_e($options['title'] ?? 'Choose an icon') . '"'
            . ' data-gmf-icon-picker-subtitle="' . gmf_e($options['subtitle'] ?? 'Select a Lucide icon.') . '">';
        echo '<label id="' . gmf_e($id) . '-label" for="' . gmf_e($id) . '-display">' . gmf_e($label)
            . ($required ? ' <span class="gmf-required" aria-hidden="true">*</span>' : '') . '</label>';
        echo '<div class="gmf-icon-field__control">';
        echo '<button type="button" class="gmf-icon-field__display' . ($value === '' ? ' is-empty' : '') . '" id="' . gmf_e($id) . '-display" data-gmf-icon-field-open'
            . ' aria-describedby="' . gmf_e($id) . ($help !== '' ? '-help ' . gmf_e($id) : '') . '-error">';
        echo '<span class="gmf-icon-field__preview" data-gmf-icon-field-preview aria-hidden="true"><i data-lucide="' . gmf_e($value) . '"></i></span>';
        echo '<span class="gmf-icon-field__name" data-gmf-icon-field-name>' . gmf_e($displayName) . '</span>';
        echo '<i class="gmf-icon-field__chevron" data-lucide="chevron-down" aria-hidden="true"></i>';
        echo '</button>';
        if (!empty($options['clearable'])) {
            echo '<button type="button" class="gmf-icon-field__clear" data-gmf-icon-field-clear aria-label="Clear icon"' . ($value === '' ? ' hidden' : '') . '><i data-lucide="x" aria-hidden="true"></i></button>';
        }
        if ($options['choose_button'] ?? true) {
            echo '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-icon-field-open aria-label="Choose an icon"><i data-lucide="image" aria-hidden="true"></i> Choose</button>';
        }
        echo '</div>';
        echo '<input type="hidden" id="' . gmf_e($id) . '" name="' . gmf_e($name) . '" value="' . gmf_e($value) . '" data-gmf-icon-field-input' . ($required ? ' data-gmf-required' : '') . '>';
        if ($help !== '') {
            echo '<small id="' . gmf_e($id) . '-help">' . gmf_e($help) . '</small>';
        }
        echo '<p class="gmf-field-error" id="' . gmf_e($id) . '-error" hidden></p>';
        echo '</div>';
    }
}

if (!function_exists('gmf_callout')) {
    /**
     * A tinted information panel: blue "info" (tips, how-it-works notes),
     * green "success" (good to know, ready states) or amber "warning".
     * $body is one paragraph, or a list of bullet points (or paragraphs with
     * `list` => false). Text is escaped unless `html` => true.
     *
     * @param string|string[] $body
     * @param array{list?: bool, html?: bool, icon?: string} $options
     */
    function gmf_callout(string $tone, string $title, $body, array $options = []): void
    {
        $icons = ['info' => 'info', 'success' => 'circle-check', 'warning' => 'triangle-alert'];
        $tone = isset($icons[$tone]) ? $tone : 'info';
        $text = static fn(string $value): string => !empty($options['html']) ? $value : gmf_e($value);
        echo '<div class="gmf-callout gmf-callout--' . $tone . '">';
        echo '<span class="gmf-callout__icon" aria-hidden="true"><i data-lucide="' . gmf_e($options['icon'] ?? $icons[$tone]) . '"></i></span><div>';
        if ($title !== '') {
            echo '<strong>' . gmf_e($title) . '</strong>';
        }
        if (is_array($body)) {
            if ($options['list'] ?? true) {
                echo '<ul>';
                foreach ($body as $item) {
                    echo '<li>' . $text($item) . '</li>';
                }
                echo '</ul>';
            } else {
                foreach ($body as $item) {
                    echo '<p>' . $text($item) . '</p>';
                }
            }
        } else {
            echo '<p>' . $text($body) . '</p>';
        }
        echo '</div></div>';
    }
}

if (!function_exists('gmf_poll_status_chip')) {
    /**
     * Status pill for a poll, on the shared .gmf-chip--status-* system:
     * a dot for Active / Scheduled / Closed and a check for Completed.
     * gamification-admin.js (initPollsTable) builds the same markup.
     */
    function gmf_poll_status_chip(string $status): string
    {
        if ($status === 'Completed') {
            return '<span class="gmf-chip gmf-chip--icon ' . gmf_status_class($status) . '"><i data-lucide="check" aria-hidden="true"></i> ' . gmf_e($status) . '</span>';
        }
        return '<span class="gmf-chip gmf-chip--dot ' . gmf_status_class($status) . '">' . gmf_e($status) . '</span>';
    }
}

if (!function_exists('gmf_reward_pill')) {
    /**
     * Soft reward pill (Activity / Transactions, Event Log): "+500 XP" blue,
     * "-200 XP" red, "Badge: ..." outlined blue with an award icon and
     * "Achievement: ..." outlined purple with a trophy icon.
     */
    function gmf_reward_pill(string $reward): string
    {
        $icon = '';
        if (str_starts_with($reward, 'Badge')) {
            $tone = 'badge';
            $icon = 'award';
        } elseif (str_starts_with($reward, 'Achievement')) {
            $tone = 'achievement';
            $icon = 'trophy';
        } else {
            $tone = str_starts_with($reward, '-') || str_starts_with($reward, "\u{2212}") ? 'negative' : 'xp'; // ASCII or true minus (TerminologyService::formatSigned)
        }
        return '<span class="gmf-reward-pill gmf-reward-pill--' . $tone . '">'
            . ($icon !== '' ? '<i data-lucide="' . $icon . '" aria-hidden="true"></i>' : '')
            . gmf_e($reward) . '</span>';
    }
}

if (!function_exists('gmf_empty_state')) {
    function gmf_empty_state(string $icon, string $title, string $body, string $ctaHtml = ''): void
    {
        echo '<div class="gmf-empty"><i data-lucide="' . gmf_e($icon) . '" aria-hidden="true"></i><strong>' . gmf_e($title) . '</strong><p>' . gmf_e($body) . '</p>' . $ctaHtml . '</div>';
    }
}

if (!function_exists('gmf_section_nav')) {
    /**
     * The Gamification section navigation shared by the admin and learner
     * areas. One item list ($items: key => [label, lucide icon]) drives both
     * presentations:
     *   - a single-row rail (pills for admin, underline tabs for learners).
     *     All items show when they fit; otherwise the row scrolls inside its
     *     own viewport with contextual arrows (initSectionNav in
     *     gamification-core.js) and the active item is kept in view;
     *   - the "Gamification section" selector on phones: a disclosure
     *     listing every section with the current one checked.
     * CSS shows exactly one of the two; items never wrap onto a second row.
     */
    function gmf_section_nav(array $items, string $activeKey, string $route, string $label, string $variant = 'pills'): void
    {
        if (!isset($items[$activeKey])) {
            $activeKey = (string)array_key_first($items);
        }
        $url = static fn(string $key): string => gmf_e('index.php?r=' . $route . '/' . $key);
        $current = static fn(string $key): string => $key === $activeKey ? ' aria-current="page"' : '';
        echo '<nav class="gmf-section-nav gmf-section-nav--' . gmf_e($variant) . '" aria-label="' . gmf_e($label) . '" data-gmf-section-nav>';
        echo '<div class="gmf-section-nav__bar">';
        echo '<button type="button" class="gmf-section-nav__arrow gmf-section-nav__arrow--left" data-gmf-nav-scroll="-1" aria-label="Scroll navigation left" hidden><i data-lucide="chevron-left" aria-hidden="true"></i></button>';
        echo '<div class="gmf-section-nav__viewport" data-gmf-nav-viewport><ul class="' . ($variant === 'tabs' ? 'gmf-tabnav' : 'gmf-pillnav') . '">';
        foreach ($items as $key => [$text]) {
            echo '<li><a class="' . ($key === $activeKey ? 'is-active' : '') . '" href="' . $url($key) . '"' . $current($key) . '>' . gmf_e($text) . '</a></li>';
        }
        echo '</ul></div>';
        echo '<button type="button" class="gmf-section-nav__arrow gmf-section-nav__arrow--right" data-gmf-nav-scroll="1" aria-label="Scroll navigation right" hidden><i data-lucide="chevron-right" aria-hidden="true"></i></button>';
        echo '</div>';
        echo '<div class="gmf-section-nav__mobile">';
        echo '<span class="gmf-section-nav__mobile-label" id="gmf-section-nav-label">Gamification section</span>';
        echo '<details class="gmf-section-nav__select" data-gmf-nav-select>';
        echo '<summary aria-labelledby="gmf-section-nav-label gmf-section-nav-current"><i data-lucide="' . gmf_e($items[$activeKey][1]) . '" aria-hidden="true"></i><span id="gmf-section-nav-current">' . gmf_e($items[$activeKey][0]) . '</span><i data-lucide="chevron-down" class="gmf-section-nav__caret" aria-hidden="true"></i></summary>';
        echo '<ul class="gmf-section-nav__menu">';
        foreach ($items as $key => [$text, $icon]) {
            echo '<li><a class="gmf-section-nav__option' . ($key === $activeKey ? ' is-active' : '') . '" href="' . $url($key) . '"' . $current($key) . '>'
                . '<i data-lucide="' . gmf_e($icon) . '" aria-hidden="true"></i><span>' . gmf_e($text) . '</span>'
                . ($key === $activeKey ? '<i data-lucide="check" class="gmf-section-nav__check" aria-hidden="true"></i>' : '')
                . '</a></li>';
        }
        echo '</ul></details></div>';
        echo '</nav>';
    }
}

if (!function_exists('gmf_toast_container')) {
    /**
     * The single toast container every Gamification page ends with. It
     * carries the tenant's Settings -> Notifications position and
     * celebration level and the point terminology, so Gamification.toast()
     * and Gamification.formatPoints() / pointLabel() use them.
     */
    function gmf_toast_container(bool $learnerFeed = false): void
    {
        echo gmf_toast_container_html($learnerFeed);
    }
}

if (!function_exists('gmf_toast_container_html')) {
    /** gmf_toast_container()'s markup (also placed on other LMS pages by NotificationFeed). */
    function gmf_toast_container_html(bool $learnerFeed = false): string
    {
        $settings = \Plugin\Gamification\Services\SettingsService::current();
        $terminology = \Plugin\Gamification\Services\TerminologyService::current();
        $position = (string)$settings->get('notification_position');
        // Learner pages poll the learner's own celebrations (Notifications) while they are delivered at all.
        $feed = $learnerFeed && \Plugin\Gamification\Services\NotificationService::active($settings->all())
            ? ' data-gmf-notify-endpoint="index.php?r=lms/gamification/notifications" data-gmf-csrf="' . gmf_e((string)\Util::getSignature()) . '"'
            : '';
        return '<div id="gmf-toast-stack" class="gmf-toast-container gmf-toast-container--' . gmf_e($position) . '"' . $feed
            . ' data-position="' . gmf_e($position) . '"'
            . ' data-celebration="' . gmf_e((string)$settings->get('celebration_level')) . '"'
            . ' data-point-singular="' . gmf_e($terminology->xp()) . '"'
            . ' data-point-plural="' . gmf_e($terminology->xpPlural()) . '"'
            . ' data-point-symbol="' . gmf_e($terminology->symbol()) . '"></div>';
    }
}

if (!function_exists('gmf_dashboard_widget_html')) {
    /**
     * Renders the compact "LMS Gamification" card — the same content the
     * planning document specifies for the main LMS dashboard (current
     * level, XP progress, streak, leaderboard position, recent badges,
     * "View Gamification" link). In Phase 2 this is shown only as a
     * labelled preview on the learner Hub page (see hub.php) rather than
     * injected into the real LMS homepage — see Event.php for why.
     */
    function gmf_dashboard_widget_html(array $learner): string
    {
        $level = $learner['level'];
        $next = \Plugin\Gamification\Support\GamificationMockData::nextLevel($level);
        $progress = $next
            ? max(0, min(100, (int)round((($learner['xp'] - $level['min_xp']) / max(1, ($next['min_xp'] - $level['min_xp']))) * 100)))
            : 100;
        $badges = array_slice(array_values(array_filter(
            \Plugin\Gamification\Support\GamificationMockData::learnerBadges(),
            static fn($b) => $b['earned']
        )), 0, 3);

        $html = '<div class="gmf-dash-widget" role="complementary" aria-label="LMS Gamification summary">';
        $html .= '<div class="gmf-dash-widget__head"><i data-lucide="trophy" aria-hidden="true"></i><strong>LMS Gamification</strong></div>';
        $html .= '<div class="gmf-dash-widget__level"><span>Level ' . (int)$level['number'] . ' &mdash; ' . gmf_e($level['name']) . '</span><b>' . gmf_e(\Plugin\Gamification\Support\GamificationMockData::formatXp($learner['xp'])) . '</b></div>';
        $html .= '<div class="gmf-progress gmf-progress--sm"><div class="gmf-progress__bar" style="width:' . (int)$progress . '%"></div></div>';
        $html .= '<div class="gmf-dash-widget__stats">';
        $html .= '<div><i data-lucide="flame" aria-hidden="true"></i><span>' . (int)$learner['streak'] . ' day streak</span></div>';
        $html .= '<div><i data-lucide="bar-chart-2" aria-hidden="true"></i><span>Rank #' . (int)$learner['rank'] . '</span></div>';
        $html .= '</div>';
        if ($badges) {
            $html .= '<div class="gmf-dash-widget__badges">';
            foreach ($badges as $badge) {
                $html .= '<span class="gmf-dash-widget__badge" title="' . gmf_e($badge['name']) . '"><i data-lucide="' . gmf_e($badge['icon']) . '" aria-hidden="true"></i></span>';
            }
            $html .= '</div>';
        }
        $html .= '<a class="gmf-btn gmf-btn--block" href="index.php?r=lms/gamification/hub">View Gamification</a>';
        $html .= '</div>';
        return $html;
    }
}

if (!function_exists('gmf_preview_marker')) {
    /**
     * The "Preview data" marker (plan: mock-data retirement) on a surface
     * that still shows Phase 2 sample data, so nobody mistakes it for the
     * learner's or the organisation's real data.
     */
    function gmf_preview_marker(): string
    {
        return '<span class="gmf-preview-marker" title="Sample data: this section is not connected to real records yet">Preview data</span>';
    }
}

if (!function_exists('gmf_query_url')) {
    /**
     * A page URL with its query: "index.php?r=<route>&k=v&...". The parameters
     * are joined with a plain "&" whatever arg_separator.output says - Tangerine365
     * sets it to "&amp;", which an escaped href would turn into "&amp;amp;"
     * (the browser then sends "amp;q"). The caller escapes the URL for HTML.
     */
    function gmf_query_url(string $route, array $query = []): string
    {
        return 'index.php?r=' . $route . ($query ? '&' . http_build_query($query, '', '&') : '');
    }
}

if (!function_exists('gmf_defaults_notice')) {
    /**
     * Administrators' notice while the default Gamification configuration is
     * still owed (being prepared by the event worker) or could not be created
     * (DefaultsBootstrap::status()).
     */
    function gmf_defaults_notice(array $status): void
    {
        $failed = $status['state'] === 'failed';
        echo '<div class="gmf-callout ' . ($failed ? 'gmf-callout--warning' : 'gmf-callout--info') . ' gmf-defaults-status" role="status" data-gmf-defaults-state="' . gmf_e((string)$status['state']) . '">'
            . '<span class="gmf-callout__icon" aria-hidden="true"><i data-lucide="' . ($failed ? 'triangle-alert' : 'loader') . '"></i></span>'
            . '<div><strong>' . ($failed ? 'Default configuration not created' : 'Default configuration in progress') . '</strong><p>' . gmf_e((string)$status['message']) . '</p></div></div>';
    }
}
