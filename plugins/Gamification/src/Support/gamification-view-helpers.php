<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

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
    function gmf_modal_open(string $id, string $title, string $subtitle = '', string $size = ''): void
    {
        echo '<div class="gmf-modal-overlay" id="' . gmf_e($id) . '" hidden>';
        echo '<div class="gmf-modal' . ($size === 'lg' ? ' gmf-modal--lg' : '') . '" role="dialog" aria-modal="true" aria-labelledby="' . gmf_e($id) . '-title">';
        echo '<div class="gmf-modal__head"><div><h3 id="' . gmf_e($id) . '-title">' . gmf_e($title) . '</h3>';
        if ($subtitle !== '') {
            echo '<p>' . gmf_e($subtitle) . '</p>';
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

if (!function_exists('gmf_empty_state')) {
    function gmf_empty_state(string $icon, string $title, string $body, string $ctaHtml = ''): void
    {
        echo '<div class="gmf-empty"><i data-lucide="' . gmf_e($icon) . '" aria-hidden="true"></i><strong>' . gmf_e($title) . '</strong><p>' . gmf_e($body) . '</p>' . $ctaHtml . '</div>';
    }
}
