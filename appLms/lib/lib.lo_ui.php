<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/*
 * 1Gov renderers shared by the learning object players (FAQ, glossary, HTML page, poll introduction).
 * Only markup: the players keep their queries, tracking, form field names and URLs.
 */

function ogLoE($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
}

/**
 * Opens the player panel: kind label, title, optional subtitle and the way back to the course materials.
 * Close it with ogLoClose().
 */
function ogLoOpen(string $kind, string $icon, string $title, string $back_url, string $sub = ''): string
{
    return '<section class="og-panel og-lo" aria-labelledby="og-lo-title">'
        . '<header class="og-lo__head"><div class="og-lo__heading">'
        . '<p class="og-lo__kind"><i data-lucide="' . ogLoE($icon) . '" aria-hidden="true"></i> ' . ogLoE($kind) . '</p>'
        . '<h2 class="og-lo__title" id="og-lo-title">' . ogLoE(strip_tags(html_entity_decode((string) $title, ENT_QUOTES, 'UTF-8'))) . '</h2>'
        . ($sub !== '' ? '<p class="og-panel__sub">' . $sub . '</p>' : '')
        . '</div>'
        . ($back_url !== '' ? '<a class="btn btn-default btn-sm og-lo__back" href="' . $back_url . '"><i data-lucide="arrow-left" aria-hidden="true"></i> Course materials</a>' : '')
        . '</header>';
}

function ogLoClose(): string
{
    return '</section>';
}

/**
 * Search bar posting to the player's own URL. $hidden are the player's hidden fields ([name => value]); the button
 * names (do_search / empty) and the field name (search) are the ones the players already read.
 */
function ogLoSearch(string $form_id, string $action, array $hidden, string $value, string $placeholder): string
{
    require_once _base_ . '/lib/lib.form.php';
    $out = Form::openForm($form_id, $action, 'og-lo__search', false, '', '', 'og-lo__search-row'); // openForm wraps the fields in a div
    foreach ($hidden as $name => $v) {
        $out .= Form::getHidden($name, $name, $v);
    }

    return $out
        . '<div class="og-input-icon og-lo__search-field"><i data-lucide="search" aria-hidden="true"></i>'
        . '<label class="visually-hidden" for="' . ogLoE($form_id) . '_search">' . ogLoE($placeholder) . '</label>'
        . '<input class="form-control" type="search" id="' . ogLoE($form_id) . '_search" name="search" maxlength="255" value="' . ogLoE($value) . '" placeholder="' . ogLoE($placeholder) . '"></div>'
        . '<button type="submit" class="btn btn-primary btn-sm" name="do_search" value="1">Search</button>'
        . '<button type="submit" class="btn btn-default btn-sm" name="empty" value="1">Reset</button>'
        . Form::closeForm();
}

/**
 * A–Z and 0–9 filter as links; $href_for(int $code) returns the link for a character code, $current is the active one.
 */
function ogLoLetters(callable $href_for, $current, string $all_href): string
{
    $out = '<nav class="og-lo__letters" aria-label="Filter by first character">'
        . '<a class="og-lo__letter' . ((int) $current === 0 ? ' is-active' : '') . '" href="' . $all_href . '"' . ((int) $current === 0 ? ' aria-current="true"' : '') . '>All</a>';
    foreach (array_merge(range(97, 122), range(48, 57)) as $code) {
        $active = (int) $current === $code;
        $out .= '<a class="og-lo__letter' . ($active ? ' is-active' : '') . '" href="' . $href_for($code) . '"' . ($active ? ' aria-current="true"' : '') . '>' . strtoupper(chr($code)) . '</a>';
    }

    return $out . '</nav>';
}

/** Highlights $search (plain text, not a pattern) in HTML text nodes only, so tags and attributes are never touched. */
function ogLoHighlight(string $html, string $search): string
{
    if ($search === '') {
        return $html;
    }
    $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $i => $part) {
        if ($part !== '' && $part[0] !== '<') {
            $parts[$i] = preg_replace('/' . preg_quote(ogLoE($search), '/') . '/iu', '<mark>$0</mark>', $part);
        }
    }

    return implode('', $parts);
}
