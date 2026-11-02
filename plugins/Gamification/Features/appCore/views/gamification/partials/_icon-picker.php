<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
/**
 * The one shared Lucide icon picker for every Gamification admin screen.
 * Included once by _page-close.php when a page sets $gmfIconPicker = true;
 * gmf_icon_field() fields (or any code calling
 * window.Gamification.iconPicker.open()) reuse this single modal. The icon
 * list comes from gamification-icon-registry.js, and the grid, search,
 * categories and selection live in gamification-icon-picker.js. The title
 * and subtitle are replaced per field when the picker opens.
 */
gmf_modal_open('gmf-icon-picker', 'Choose an icon', 'Select a Lucide icon.', 'lg', 'gmf-modal--icon-picker');
?>
<div class="gmf-icon-picker" data-gmf-icon-picker>
    <div class="gmf-icon-picker__toolbar">
        <label class="gmf-search-field gmf-icon-picker__search">
            <i data-lucide="search" aria-hidden="true"></i>
            <input type="search" placeholder="Search icons&hellip;" aria-label="Search icons" autocomplete="off" data-gmf-autofocus data-gmf-icon-picker-search>
        </label>
        <div class="gmf-icon-picker__cats" role="group" aria-label="Icon categories" data-gmf-icon-picker-cats></div>
    </div>
    <div class="gmf-icon-picker__scroller" data-gmf-icon-picker-scroller>
        <div class="gmf-icon-picker__grid" role="group" aria-label="Icons" data-gmf-icon-picker-grid></div>
        <p class="gmf-icon-picker__empty" data-gmf-icon-picker-empty hidden>No icons match your search.</p>
        <div class="gmf-icon-picker__sentinel" data-gmf-icon-picker-sentinel aria-hidden="true"></div>
    </div>
    <p class="gmf-sr-only" aria-live="polite" data-gmf-icon-picker-status></p>
</div>
<?php
gmf_modal_close(
    '<div class="gmf-icon-picker__selected">'
    . '<span class="gmf-icon-picker__selected-label">Selected icon</span>'
    . '<div class="gmf-icon-picker__selected-body">'
    . '<span class="gmf-icon-picker__preview" data-gmf-icon-picker-preview aria-hidden="true"></span>'
    . '<span class="gmf-icon-picker__selected-text"><strong data-gmf-icon-picker-label>No icon selected</strong><code data-gmf-icon-picker-name></code></span>'
    . '</div></div>'
    . '<div class="gmf-icon-picker__actions">'
    . '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>'
    . '<button type="button" class="gmf-btn" data-gmf-icon-picker-done>Done</button>'
    . '</div>'
);
