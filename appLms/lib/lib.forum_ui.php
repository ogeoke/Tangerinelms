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
 * Shared forum renderers for the Community forum (modules/public_forum) and the course forum
 * (modules/forum). Both modules read the same tables (learning_forum*); only the module name in the
 * links and the permission checks differ, and those stay in the modules. The og* functions are the
 * 1Gov (Gov Knowledge) presentation and are only called when use1GovBranding(); formatForumMessage()
 * is used by both modules for every instance.
 */

/**
 * 1Gov forum form page (new discussion, reply/quote, edit discussion, edit message, add forum).
 * Keeps the legacy form id, action, field names (title, textof/description, attach, important, private,
 * all_threads_private) and button names (post_thread / insforum, undo) so insthread, insmessage, upthread,
 * upmessage and insforum handle the post exactly as before. Layout: the og-pform styles of the profile
 * edit pages (1gov-pages.css). Called only when use1GovBranding().
 *
 * $o: title, subtitle, crumbs, formId, action, hidden (html), notice (html), subject [label, value, hint],
 *     text [label, id, value, hint], upload (bool), options [[name, label, hint, checked]], submit [name, label],
 *     after (html below the form)
 */
function ogForumFormPage(array $o): string
{
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
    [$subjectLabel, $subjectValue, $subjectHint] = $o['subject'];
    [$textLabel, $textId, $textValue, $textHint] = $o['text'];

    $fields = '<div class="og-pform__field"><label for="title">' . $e($subjectLabel) . '</label>'
        . '<input type="text" class="form-control" id="title" name="title" maxlength="255" value="' . $e($subjectValue) . '">'
        . ($subjectHint !== '' ? '<small class="og-pform__hint">' . $e($subjectHint) . '</small>' : '') . '</div>'
        . '<div class="og-pform__field og-forum-form__editor"><label for="' . $textId . '">' . $e($textLabel) . '</label>'
        . loadHtmlEditor('', $textId, $textId, $textValue, 'textarea')
        . '<small class="og-pform__hint og-forum-form__error" id="og-forum-text-error" role="alert" hidden>Write a message before posting.</small>'
        . ($textHint !== '' ? '<small class="og-pform__hint">' . $textHint . '</small>' : '') . '</div>';

    $extras = '';
    if (!empty($o['upload'])) {
        $max = min(iniSizeToMb(ini_get('post_max_size')), iniSizeToMb(ini_get('upload_max_filesize')));
        $extras .= '<div class="og-pform__field"><span class="og-forum-form__label">Attachment</span>'
            . '<label class="og-pform__drop" for="attach"><i data-lucide="paperclip" aria-hidden="true"></i><strong>Attach a file</strong>'
            . '<span id="og-forum-attach-name">Optional · up to ' . (int) $max . ' MB</span></label>'
            . '<input type="file" id="attach" name="attach" class="og-pform__file"></div>';
    }
    foreach ($o['options'] ?? [] as [$name, $label, $hint, $checked]) {
        $extras .= '<label class="og-forum-form__option" for="' . $name . '">'
            . '<input type="checkbox" id="' . $name . '" name="' . $name . '" value="1"' . ($checked ? ' checked' : '') . '>'
            . '<span><strong>' . $e($label) . '</strong>' . ($hint !== '' ? '<small>' . $e($hint) . '</small>' : '') . '</span></label>';
    }

    [$submitName, $submitLabel] = $o['submit'];
    $html = getContentHeader($o['title'], $o['crumbs'], $o['subtitle'] ?? null)
        . '<div class="og-pform og-forum-form">'
        . ($o['notice'] ?? '')
        . Form::openForm($o['formId'], $o['action'], 'og-pform__form', false, 'multipart/form-data')
        . ($o['hidden'] ?? '')
        . '<section class="og-pform__section"><div class="og-pform__fields og-pform__fields--wide">' . $fields . '</div></section>'
        . ($extras !== '' ? '<section class="og-pform__section"><header class="og-pform__section-head"><h2><i data-lucide="sliders-horizontal" aria-hidden="true"></i>Attachment &amp; options</h2></header><div class="og-pform__fields og-pform__fields--wide">' . $extras . '</div></section>' : '')
        . '<div class="og-pform__actions">'
        . '<button type="submit" class="btn btn-primary" id="' . $submitName . '" name="' . $submitName . '" value="1"><i data-lucide="send" aria-hidden="true"></i> ' . $e($submitLabel) . '</button>'
        . '<button type="submit" class="btn btn-default" id="undo" name="undo" value="1" formnovalidate>Cancel</button>'
        . '</div>'
        . Form::closeForm()
        . ($o['after'] ?? '')
        . '</div>'
        // the message is required (an empty post has nothing to show); Cancel always goes through
        . '<script>(function () {
            var form = document.getElementById(' . json_encode($o['formId']) . ');
            if (!form) { return; }
            var err = document.getElementById("og-forum-text-error"), id = ' . json_encode($textId) . ';
            var file = document.getElementById("attach");
            if (file) { file.addEventListener("change", function () { document.getElementById("og-forum-attach-name").textContent = file.files[0] ? file.files[0].name : "Optional"; }); }
            form.addEventListener("submit", function (ev) {
                if (ev.submitter && ev.submitter.name === "undo") { return; }
                var ed = window.tinymce && window.tinymce.get(id);
                var text = ed ? ed.getContent({ format: "text" }) : (document.getElementById(id) || {}).value || "";
                var empty = text.replace(/ /g, " ").trim() === "";
                err.hidden = !empty;
                if (empty) { ev.preventDefault(); if (ed) { ed.focus(); } }
            });
        })();</script>';

    return $html;
}

/** 1Gov "Recent messages" under the reply/edit forms: the last messages of the thread as message cards. */
function ogForumRecentMessages($id_thread, $how_many): string
{
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $rows = [];
    $authors = [];
    $re = sql_query('SELECT idMessage, posted, title, textof, locked, author FROM %lms_forummessage'
        . ' WHERE idThread = ' . (int) $id_thread . ' ORDER BY posted DESC LIMIT 0, ' . (int) $how_many);
    while ($re && ($r = sql_fetch_assoc($re))) {
        $rows[] = $r;
        $authors[(int) $r['author']] = (int) $r['author'];
    }
    if (!$rows) {
        return '';
    }
    $names = $authors ? $acl_man->getUsers(array_values($authors)) : [];
    $cards = '';
    foreach ($rows as $r) {
        $u = $names[(int) $r['author']] ?? null;
        $name = $u ? trim($u[ACL_INFO_FIRSTNAME] . ' ' . $u[ACL_INFO_LASTNAME]) : '';
        $name = $name !== '' ? $name : ($u ? (string) $acl_man->relativeId($u[ACL_INFO_USERID]) : Lang::t('_UNKNOWN_AUTHOR', 'forum'));
        $cards .= '<article class="og-forum__msg og-forum-form__msg">'
            . '<aside class="og-forum__msg-author"><div class="og-forum__msg-avatar"><img src="' . htmlspecialchars(getUserProfilePicture((int) $r['author']), ENT_QUOTES) . '" alt=""></div>'
            . '<div class="og-forum__msg-who"><span class="og-forum__msg-name"><strong>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8', false) . '</strong></span></div></aside>'
            . '<div class="og-forum__msg-main"><header class="og-forum__msg-head"><h3>' . $r['title'] . '</h3>'
            . '<time class="og-forum__msg-date">' . Format::date($r['posted']) . '</time></header>'
            . ($r['locked'] ? '<p class="og-forum__msg-note">' . Lang::t('_LOCKEDMESS', 'forum') . '</p>'
                : '<div class="og-forum__msg-body">' . formatForumMessage(sanitizeData($r['textof'])) . '</div>')
            . '</div></article>';
    }

    return '<section class="og-forum-form__recent" aria-labelledby="og-forum-recent">'
        . '<h2 class="og-forum-form__recent-title" id="og-forum-recent"><i data-lucide="messages-square" aria-hidden="true"></i>Latest messages in this discussion</h2>'
        . '<div class="og-forum__msgs">' . $cards . '</div></section>';
}


function formatForumMessage($text)
{
    // Convert literal \n into actual newlines
    $text = str_replace(['\\n', '\n'], "\n", $text);

    // Fix escaped apostrophes: let\'s, let\\'s, etc.
    $text = preg_replace("/\\\\+'/", "'", $text);

    // Remove TinyMCE clipboard markers
    $text = str_replace(
        [
            '<!--StartFragment -->',
            '<!--StartFragment-->',
            '<!--EndFragment -->',
            '<!--EndFragment-->'
        ],
        '',
        $text
    );

    // Convert forum quote tags
    $text = str_replace(
        ['[quote]', '[/quote]'],
        ['<blockquote class="forum_quote">', '</blockquote>'],
        $text
    );

    return $text;
}

function ogForumE($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
}

/** "First Last" (or the username) of a user row from AclManager::getUsers(), or the unknown-author label. */
function ogForumUserName(array $users, $idst, $acl_man): string
{
    $u = $users[$idst] ?? null;
    if (!$u) {
        return Lang::t('_UNKNOWN_AUTHOR', 'forum');
    }
    $name = trim($u[ACL_INFO_FIRSTNAME] . ' ' . $u[ACL_INFO_LASTNAME]);

    return $name !== '' ? $name : (string) $acl_man->relativeId($u[ACL_INFO_USERID]);
}

/** Square icon button used in forum and discussion rows (labelled for screen readers). */
function ogForumAct(string $href, string $icon, string $label, bool $danger = false): string
{
    return '<a class="og-forum__act' . ($danger ? ' og-forum__act--danger' : '') . '" href="' . $href . '" title="' . ogForumE($label) . '" aria-label="' . ogForumE($label) . '">'
        . '<i data-lucide="' . $icon . '" aria-hidden="true"></i></a>';
}

/** Small labelled button in a message footer (quote, edit, delete, moderate). */
function ogForumMsgBtn(string $href, string $icon, string $label, string $title, bool $danger = false): string
{
    return '<a class="btn btn-default btn-sm og-forum__msg-btn' . ($danger ? ' og-forum__msg-btn--danger' : '') . '" href="' . $href . '" title="' . ogForumE($title) . '">'
        . '<i data-lucide="' . $icon . '" aria-hidden="true"></i> ' . $label . '</a>';
}

/** Search card. Keeps the legacy form id (search_forum) and field name (search_arg) so forumsearch() reads it. */
function ogForumSearchPanel(string $action, string $placeholder, string $value = '', string $extra = ''): string
{
    return Form::openForm('search_forum', $action, 'og-panel og-forum__search')
        . '<label for="og_forum_search" class="og-panel__title">Find Topic</label>
           <div class="og-forum__search-row">
               <div class="og-input-icon flex-grow-1"><i data-lucide="search" aria-hidden="true"></i>
                   <input class="form-control" type="search" id="og_forum_search" name="search_arg" value="' . ogForumE($value) . '" placeholder="' . ogForumE($placeholder) . '" required />
               </div>
               <button type="submit" class="btn btn-primary" id="search_button" name="search_button" value="1">' . Lang::t('_SEARCH', 'forum') . '</button>' . $extra . '
           </div>'
        . Form::closeForm();
}

/** "Last message" cell: title over "date · by author", or a muted placeholder. */
function ogForumLast(string $href, ?string $title, ?string $posted, string $author, string $none): string
{
    if ($posted === null || $posted === '') {
        return '<span class="og-forum__last-meta">' . ogForumE($none) . '</span>';
    }
    $title = strip_tags((string) $title);

    return '<a class="og-forum__last" href="' . $href . '">'
        . '<span class="og-forum__last-title" title="' . ogForumE($title) . '">' . ogForumE(mb_strimwidth($title, 0, 40, '…')) . '</span>'
        . '<span class="og-forum__last-meta">' . Format::date($posted) . ' · by ' . ogForumE($author) . '</span></a>';
}

function ogForumEmpty(string $icon, string $title, string $text, string $action = ''): string
{
    return '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="' . $icon . '" aria-hidden="true"></i></span>'
        . '<p class="og-empty__title">' . $title . '</p><p class="og-empty__text">' . $text . '</p>' . $action . '</div>';
}

/** Panel with a title/summary header around a list body (forums, discussions, results). */
function ogForumListPanel(string $title, string $sub, string $body, string $headExtra = ''): string
{
    return '<section class="og-panel og-forum__list"><header class="og-panel__head"><div><h2 class="og-panel__title">' . $title . '</h2>'
        . '<p class="og-panel__sub">' . $sub . '</p></div>' . $headExtra . '</header>' . $body . '</section>';
}

/**
 * Highlight $arg (plain text, case-insensitive) in a stored title. Works on the decoded plain text and
 * escapes each piece, so a match can never split an HTML entity or a tag.
 */
function ogForumHighlight($text, string $arg): string
{
    $plain = html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8');
    $parts = $arg === '' ? false : preg_split('/(' . preg_quote($arg, '/') . ')/iu', $plain, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) {
        return htmlspecialchars($plain, ENT_QUOTES, 'UTF-8');
    }
    $out = '';
    foreach ($parts as $i => $part) {
        $out .= $i % 2 ? '<mark>' . htmlspecialchars($part, ENT_QUOTES, 'UTF-8') . '</mark>' : htmlspecialchars($part, ENT_QUOTES, 'UTF-8');
    }

    return $out;
}

/**
 * One message card (discussion page). $m: id, title, text (html, already formatted), posted, locked (bool),
 * first (bool), avatar (html), name, actions_html (profile actions), meta [lines], profile_url, attach_url,
 * modified (html), signature (html), buttons (html), anchor (html before the card).
 */
function ogForumMessageCard(array $m): string
{
    $meta = '';
    foreach ($m['meta'] ?? [] as $line) {
        $meta .= '<span>' . $line . '</span>';
    }

    return ($m['anchor'] ?? '')
        . '<article class="og-forum__msg' . (!empty($m['first']) ? ' is-first' : '') . '" id="msg' . (int) $m['id'] . '">'
        . '<aside class="og-forum__msg-author">'
        . '<div class="og-forum__msg-avatar">' . $m['avatar'] . '</div>'
        . '<div class="og-forum__msg-who"><span class="og-forum__msg-name"><strong>' . ogForumE($m['name']) . '</strong>' . ($m['actions_html'] ?? '') . '</span>'
        . $meta
        . (!empty($m['profile_url']) ? '<a class="og-link" href="' . $m['profile_url'] . '"><i data-lucide="user" aria-hidden="true"></i> ' . Lang::t('_VIEW_PROFILE', 'forum') . '</a>' : '')
        . '</div></aside>'
        . '<div class="og-forum__msg-main">'
        . '<header class="og-forum__msg-head"><h3>' . $m['title'] . '</h3>'
        . (!empty($m['first']) ? '<span class="og-badge og-badge--success">Original post</span>' : '')
        . '<time class="og-forum__msg-date" datetime="' . ogForumE($m['posted']) . '">' . Format::date($m['posted']) . '</time></header>'
        . (!empty($m['locked'])
            ? '<div class="og-forum__locked"><i data-lucide="eye-off" aria-hidden="true"></i> ' . Lang::t('_LOCKEDMESS', 'forum') . '</div>'
            : '<div class="og-forum__msg-body">' . $m['text'] . '</div>'
                . (!empty($m['attach_url']) ? '<a class="og-forum__msg-attach" href="' . $m['attach_url'] . '"><i data-lucide="paperclip" aria-hidden="true"></i> ' . Lang::t('_ATTACHMENT', 'forum') . '</a>' : '')
                . ($m['modified'] ?? '')
                . (!empty($m['signature']) ? '<div class="og-forum__msg-sign">' . $m['signature'] . '</div>' : ''))
        . (($m['buttons'] ?? '') !== '' ? '<footer class="og-forum__msg-actions">' . $m['buttons'] . '</footer>' : '')
        . '</div></article>';
}

/**
 * Recompute the "last message" pointers and the forum's thread/message counters after a delete or move (both forum
 * modules, every instance).
 * delthread() stored a thread id in forum.last_post (and often the deleted thread itself), and delmessage()
 * looked up the "newest remaining" message before deleting it and never touched forum.last_post, so the
 * forum lists could show a deleted or unrelated message as the last one. 0 = no message left.
 */
function forumRefreshLastPost(int $id_forum, int $id_thread = 0): void
{
    if ($id_thread > 0) {
        [$last] = sql_fetch_row(sql_query('SELECT idMessage FROM %lms_forummessage WHERE idThread = ' . $id_thread
            . ' ORDER BY posted DESC, idMessage DESC LIMIT 0, 1')) ?: [0];
        sql_query('UPDATE %lms_forumthread SET last_post = ' . (int) $last . ' WHERE idThread = ' . $id_thread);
    }
    [$last] = sql_fetch_row(sql_query('SELECT m.idMessage FROM %lms_forummessage AS m JOIN %lms_forumthread AS t ON t.idThread = m.idThread'
        . ' WHERE t.idForum = ' . $id_forum . ' ORDER BY m.posted DESC, m.idMessage DESC LIMIT 0, 1')) ?: [0];
    // the counters are recounted from the rows instead of adjusted by +/-: moveThread() moved the thread's reply count
    // (thread.num_post) while forum.num_post counts every message, and the drift had left forums with negative counts
    [$threads] = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_forumthread WHERE idForum = ' . $id_forum)) ?: [0];
    [$posts] = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_forummessage AS m JOIN %lms_forumthread AS t ON t.idThread = m.idThread'
        . ' WHERE t.idForum = ' . $id_forum)) ?: [0];
    sql_query('UPDATE %lms_forum SET last_post = ' . (int) $last . ', num_thread = ' . (int) $threads . ', num_post = ' . (int) $posts
        . ' WHERE idForum = ' . $id_forum);
}

/**
 * 1Gov confirmation page used when a forum delete or move is opened without JavaScript (or from a direct link).
 * Same contract as getDeleteUi()/getModifyUi(): with $isLink the two actions are links ($confirmRef / $undoRef),
 * otherwise they are submit buttons named $confirmRef / $undoRef inside the caller's form, so the server-side checks
 * that act on them are unchanged. $detail is trusted markup built by the caller (as for getDeleteUi()).
 */
function ogForumConfirmUi(string $question, string $detail, bool $isLink, string $confirmRef, string $undoRef, string $confirmLabel, string $consequence = '', bool $danger = true): string
{
    $btn = $danger ? 'btn btn-danger' : 'btn btn-primary';
    $icon = '<i data-lucide="' . ($danger ? 'trash-2' : 'folder-input') . '" aria-hidden="true"></i> ';
    $cancel = Lang::t('_UNDO', 'standard');
    if ($isLink) {
        $actions = '<a class="' . $btn . '" href="' . $confirmRef . '">' . $icon . ogForumE($confirmLabel) . '</a>'
            . '<a class="btn btn-default" href="' . $undoRef . '">' . ogForumE($cancel) . '</a>';
    } else {
        $actions = '<button type="submit" class="' . $btn . '" name="' . ogForumE($confirmRef) . '" id="' . ogForumE($confirmRef) . '" value="1">' . $icon . ogForumE($confirmLabel) . '</button>'
            . '<button type="submit" class="btn btn-default" name="' . ogForumE($undoRef) . '" id="' . ogForumE($undoRef) . '" value="1">' . ogForumE($cancel) . '</button>';
    }

    return '<section class="og-confirm' . ($danger ? ' og-confirm--danger' : '') . '" aria-labelledby="og-confirm-title">'
        . '<span class="og-confirm__icon" aria-hidden="true"><i data-lucide="' . ($danger ? 'triangle-alert' : 'circle-help') . '"></i></span>'
        . '<div class="og-confirm__body">'
        . '<h2 class="og-confirm__title" id="og-confirm-title">' . ogForumE($question) . '</h2>'
        . '<div class="og-confirm__detail">' . $detail . '</div>'
        . ($consequence !== '' ? '<p class="og-confirm__note">' . ogForumE($consequence) . '</p>' : '')
        . '<div class="og-confirm__actions">' . $actions . '</div>'
        . '</div></section>';
}
