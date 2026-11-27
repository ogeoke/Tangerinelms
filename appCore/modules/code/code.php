<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _adm_ . '/lib/lib.code.php';
require_once _base_ . '/lib/lib.dialog.php';

/** New UI: one icon link of a row's action column (label kept for screen readers and the tooltip). */
function ogCodeAction($href, $icon, $label, $class = '')
{
    return '<a class="og-code__act' . ($class ? ' ' . $class : '') . '" href="' . $href . '" title="' . $label . '">'
        . '<i data-lucide="' . $icon . '" aria-hidden="true"></i><span class="sr-only">' . $label . '</span></a>';
}

function ogCodeBadge($text, $tone)
{
    return '<span class="og-badge og-badge--' . $tone . '">' . $text . '</span>';
}

/**
 * New UI: add / edit form of a code group or a code, in the og-pform style (1gov-pages.css).
 * Keeps the legacy form id, action and field / button names, so the save code below each caller is unchanged.
 */
function ogCodeFormPage($title, $subtitle, array $crumbs, $formId, $action, $hidden, $fields, $submitLabel, $undoName, $submitName = 'confirm', $enctype = '', $notice = '')
{
    return getContentHeader($title, $crumbs, $subtitle)
        . '<div class="og-pform og-code-form">'
        . $notice
        . Form::openForm($formId, $action, 'og-pform__form', false, $enctype)
        . $hidden
        . '<section class="og-pform__section"><div class="og-pform__fields og-pform__fields--wide">' . $fields . '</div></section>'
        . '<div class="og-pform__actions">'
        . '<button type="submit" class="btn btn-primary" id="' . $submitName . '" name="' . $submitName . '" value="1"><i data-lucide="check" aria-hidden="true"></i> ' . $submitLabel . '</button>'
        . '<button type="submit" class="btn btn-default" id="' . $undoName . '" name="' . $undoName . '" value="1" formnovalidate>Cancel</button>'
        . '</div>'
        . Form::closeForm()
        . '</div>';
}

/** New UI breadcrumbs of the Code pages: Settings > Code [> group] [> ...]. */
function ogCodeCrumbs($id_code_group = 0, array $more = [])
{
    $crumbs = [
        ['label' => 'Settings', 'url' => 'index.php?r=adm/setting/show'],
        ['label' => Lang::t('_CODE', 'code'), 'url' => 'index.php?modname=code&amp;op=list'],
    ];
    if ($id_code_group) {
        $group = (new CodeManager())->getCodeGroupInfo($id_code_group);
        $crumbs[] = ['label' => $group['title'] ?? Lang::t('_CODE_LIST', 'code'), 'url' => 'index.php?modname=code&amp;op=code_list&amp;id_code_group=' . (int) $id_code_group];
    }

    return array_merge($crumbs, $more);
}

function ogCodeActions($submitName, $submitLabel, $undoName)
{
    return '<div class="og-pform__actions og-code__actionsbar">'
        . '<button type="submit" class="btn btn-primary" id="' . $submitName . '" name="' . $submitName . '" value="1"><i data-lucide="check" aria-hidden="true"></i> ' . $submitLabel . '</button>'
        . '<button type="submit" class="btn btn-default" id="' . $undoName . '" name="' . $undoName . '" value="1" formnovalidate>Cancel</button></div>';
}

function ogCodeField($label, $name, $value, $hint, $textarea = false, $extra = '')
{
    $v = htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', false);

    return '<div class="og-pform__field"><label for="' . $name . '">' . $label . '</label>'
        . ($textarea
            ? '<textarea class="form-control" id="' . $name . '" name="' . $name . '" rows="4">' . $v . '</textarea>'
            : '<input type="text" class="form-control" id="' . $name . '" name="' . $name . '" maxlength="255" value="' . $v . '"' . $extra . '>')
        . ($hint !== '' ? '<small class="og-pform__hint">' . $hint . '</small>' : '') . '</div>';
}

function ogCodeUnlimited($label, $checked)
{
    return '<label class="og-code-form__option" for="unlimited_use">'
        . '<input type="checkbox" id="unlimited_use" name="unlimited_use" value="1"' . ($checked ? ' checked' : '') . '>'
        . '<span><strong>' . $label . '</strong><small>The code can be used by any number of people. Otherwise it works once.</small></span></label>';
}

function groupCodeList()
{
    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.table.php';

    $lang = Tangerine365Language::createInstance('code');

    $code_manager = new CodeManager();

    $tot_group_code = $code_manager->getCodeGroupNumber();
    $og = useNewUi();

    cout($og
        ? getContentHeader($lang->def('_CODE'), ogCodeCrumbs(), 'Groups of registration codes. Open a group to see, add, import or export its codes.',
            [['label' => 'New group', 'class' => 'btn btn-primary', 'url' => 'index.php?modname=code&amp;op=add_group_code', 'icon' => '<i data-lucide="plus" aria-hidden="true"></i>']])
            . '<div class="std_block og-code">'
        : getTitleArea($lang->def('_CODE'))
            . '<div class="std_block">');

    $result = Tangerine365\lib\Get::req('result', DOTY_STRING, '');

    if (isset($_GET['activation'])) {
        $query = 'UPDATE ' . $GLOBALS['prefix_fw'] . '_setting'
                . " SET param_value = 'on'"
                . " WHERE param_name = 'use_code_module'";

        if (sql_query($query)) {
            Util::jump_to('index.php?modname=code&amp;op=list&result=ok');
        } else {
            Util::jump_to('index.php?modname=code&amp;op=list&result=err');
        }
    }

    if (Tangerine365\lib\Get::cfg('use_code_module') === 'off') {
        cout(getResultUi('<a href="index.php?modname=code&amp;op=list&amp;activation=true">' . $lang->def('_MODULE_NOT_ACTIVATED') . '</a>'));
    }

    switch ($result) {
        case 'ok':
            UIFeedback::info($lang->def('_OPERATION_SUCCESSFUL'));
            break;
        case 'err':
            UIFeedback::error($lang->def('_OPERATION_FAILURE'));
            break;
    }

    if ($og) {
        if (!$tot_group_code) {
            cout('<section class="og-panel og-code__card og-code__empty"><p>' . $lang->def('_NO_CONTENT') . '</p>'
                . '<a class="btn btn-primary" href="index.php?modname=code&amp;op=add_group_code"><i data-lucide="plus" aria-hidden="true"></i> New group</a></section></div>');

            return;
        }
        $tb = new Table('20');
        $tb->initNavBar('ini', 'link');
        $ini = $tb->getSelectedElement();
        $tb->setColsStyle(['', '', 'og-code__num', 'og-code__actions']);
        $tb->addHead([$lang->def('_TITLE'), $lang->def('_DESCRIPTION'), 'Codes', '<span class="sr-only">Actions</span>']);

        foreach ($code_manager->getCodeGroupsList($ini) as $g) {
            $id = (int) $g['id_code_group'];
            $base = 'index.php?modname=code&amp;op=';
            $tb->addBody([
                '<a class="og-code__title" href="' . $base . 'code_list&amp;id_code_group=' . $id . '">' . $g['title'] . '</a>',
                $g['description'] !== '' ? $g['description'] : '<span class="og-code__none">-</span>',
                (int) $g['code_used'],
                '<div class="og-code__acts">'
                . ogCodeAction($base . 'code_list&amp;id_code_group=' . $id, 'list', Lang::t('_CODE', 'course'))
                . ogCodeAction($base . 'generate_code&amp;id_code_group=' . $id, 'plus', Lang::t('_GENERATE_CODE', 'course'))
                . ogCodeAction($base . 'import_code&amp;id_code_group=' . $id, 'upload', Lang::t('_IMPORT', 'course'))
                . ogCodeAction($base . 'assign_course&amp;id_code_group=' . $id, 'book-open', Lang::t('_COURSES', 'course') . ($g['course_associated'] ? '' : ' (none yet)'), $g['course_associated'] ? 'is-set' : 'is-unset')
                . ogCodeAction($base . 'assign_tree&amp;id_code_group=' . $id, 'users', Lang::t('_ASSIGN_USERS', 'course') . ($g['folder_associated'] ? '' : ' (none yet)'), $g['folder_associated'] ? 'is-set' : 'is-unset')
                . ogCodeAction($base . 'mod_group_code&amp;id_code_group=' . $id, 'pencil', Lang::t('_MOD', 'course'))
                . ogCodeAction($base . 'del_group_code&amp;id_code_group=' . $id, 'trash-2', 'The group “' . htmlspecialchars(strip_tags($g['title']), ENT_QUOTES, 'UTF-8', false) . '” and its ' . (int) $g['code_used'] . ' codes are deleted. This cannot be undone.', 'is-danger')
                . '</div>',
            ]);
        }

        cout('<section class="og-panel og-code__card"><div class="table-responsive">' . $tb->getTable() . '</div>'
            . ($tot_group_code > 20 ? $tb->getNavBar($ini, $tot_group_code) : '') . '</section></div>');
        setupHrefDialogBox('a[href*=del_group_code]', 'Delete this group?', 'Delete');

        return;
    }

    if ($tot_group_code) {
        $tb = new Table('20');
        $tb->initNavBar('ini', 'link');

        $ini = $tb->getSelectedElement();

        $cont_h = [$lang->def('_TITLE'),
            $lang->def('_DESCRIPTION'),
            // $lang->def('_CODE_USED_NUMBER'),
            "Number of codes",
            Tangerine365\lib\Get::sprite('subs_csv', Lang::t('_CODE', 'course')),
            Tangerine365\lib\Get::sprite('subs_add', Lang::t('_GENERATE_CODE', 'course')),
            Tangerine365\lib\Get::sprite('subs_import', Lang::t('_IMPORT', 'course')),
            Tangerine365\lib\Get::sprite('subs_elem', Lang::t('_COURSES', 'course')),
            Tangerine365\lib\Get::sprite('subs_users', Lang::t('_ASSIGN_USERS', 'course')),
            Tangerine365\lib\Get::sprite('subs_mod', Lang::t('_MOD', 'course')),
            Tangerine365\lib\Get::sprite('subs_del', Lang::t('_DEL', 'course')), ];

        $type_h = ['', '', 'min-cell', 'image', 'image', 'image', 'image', 'image', 'image', 'image'];

        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);

        $array_group_code = $code_manager->getCodeGroupsList($ini);

        foreach ($array_group_code as $group_code_info) {
            $cont = [];

            $cont[] = $group_code_info['title'];

            $cont[] = $group_code_info['description'];

            $cont[] = $group_code_info['code_used'];

            $cont[] = '<a href="index.php?modname=code&amp;op=code_list&amp;id_code_group=' . $group_code_info['id_code_group'] . '">' . Tangerine365\lib\Get::sprite('subs_csv', Lang::t('_CODE', 'course')) . '</a>';

            $cont[] = '<a href="index.php?modname=code&amp;op=generate_code&amp;id_code_group=' . $group_code_info['id_code_group'] . '">' . Tangerine365\lib\Get::sprite('subs_add', Lang::t('_GENERATE_CODE', 'course')) . '</a>';

            $cont[] = '<a href="index.php?modname=code&amp;op=import_code&amp;id_code_group=' . $group_code_info['id_code_group'] . '">' . Tangerine365\lib\Get::sprite('subs_import', Lang::t('_IMPORT', 'course')) . '</a>';

            $cont[] = '<a href="index.php?modname=code&amp;op=assign_course&amp;id_code_group=' . $group_code_info['id_code_group'] . '">' . Tangerine365\lib\Get::sprite('subs_elem' . ($group_code_info['course_associated'] ? '' : '_grey'), Lang::t('_COURSES', 'course')) . '</a>';

            $cont[] = '<a href="index.php?modname=code&amp;op=assign_tree&amp;id_code_group=' . $group_code_info['id_code_group'] . '">' . Tangerine365\lib\Get::sprite('subs_users' . ($group_code_info['folder_associated'] ? '' : '_grey'), Lang::t('_ASSIGN_USERS', 'course')) . '</a>';

            $cont[] = '<a href="index.php?modname=code&amp;op=mod_group_code&amp;id_code_group=' . $group_code_info['id_code_group'] . '">' . Tangerine365\lib\Get::sprite('subs_mod', Lang::t('_MOD', 'course')) . '</a>';

            $cont[] = '<a href="index.php?modname=code&amp;op=del_group_code&amp;id_code_group=' . $group_code_info['id_code_group'] . '">' . Tangerine365\lib\Get::sprite('subs_del', Lang::t('_DEL', 'course')) . '</a>';

            $tb->addBody($cont);
        }

        $tb->addActionAdd('<a href="index.php?modname=code&amp;op=add_group_code">'
                . '<img src="' . getPathImage() . 'standard/add.png" alt="' . $lang->def('_ADD') . '" />' . $lang->def('_ADD') . '</a>');

        cout($tb->getTable()
                . $tb->getNavBar($ini, $tot_group_code));

        setupHrefDialogBox('a[href*=del_group_code]');
    } else {
        cout($lang->def('_NO_CONTENT')
                . '<br/>'
                . '<a href="index.php?modname=code&amp;op=add_group_code">'
                . '<img src="' . getPathImage() . 'standard/add.png" alt="' . $lang->def('_ADD') . '" />' . $lang->def('_ADD') . '</a>');
    }

    cout('</div>');
}

function addGroupCode()
{
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('code');

    $code_manager = new CodeManager();

    cout((useNewUi() ? '' : getTitleArea(['index.php?modname=code&amp;op=list' => $lang->def('_CODE'),
                $lang->def('_ADD'), ]))
            . '<div class="std_block">');

    if (Tangerine365\lib\Get::req('confirm', DOTY_MIXED, '')) {
        $title = sanitizeData(Tangerine365\lib\Get::req('title', DOTY_MIXED, ''));
        $description = sanitizeData(Tangerine365\lib\Get::req('description', DOTY_MIXED, ''));

        if ($code_manager->addCodeGroup($title, $description)) {
            Util::jump_to('index.php?modname=code&amp;op=list&result=ok');
        }
        Util::jump_to('index.php?modname=code&amp;op=list&result=err');
    }

    if (useNewUi()) {
        cout(ogCodeFormPage('New code group', 'Give the group a name. You add, generate or import its codes after saving.',
            ogCodeCrumbs(0, [['label' => 'New group']]), 'add_group_code_form', 'index.php?modname=code&amp;op=add_group_code', '',
            ogCodeField($lang->def('_TITLE'), 'title', '', '', false, ' required autofocus')
            . ogCodeField($lang->def('_DESCRIPTION'), 'description', '', 'Optional. Shown in the list of groups.', true),
            'Create group', 'undo_group') . '</div>');

        return;
    }
    cout(Form::openForm('add_group_code_form', 'index.php?modname=code&amp;op=add_group_code')
            . Form::openElementSpace()
            . Form::getTextField($lang->def('_TITLE'), 'title', 'title', '255')
            . Form::getSimpleTextarea($lang->def('_DESCRIPTION'), 'description', 'description')
            . Form::closeElementSPace()
            . Form::openButtonSpace()
            . Form::getButton('confirm', 'confirm', $lang->def('_INSERT'))
            . Form::getButton('undo_group', 'undo_group', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . '</div>');
}

function modGroupCode()
{
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('code');

    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');

    $code_manager = new CodeManager();

    cout((useNewUi() ? '' : getTitleArea(['index.php?modname=code&amp;op=list' => $lang->def('_CODE'),
                $lang->def('_MOD'), ]))
            . '<div class="std_block">');

    if (Tangerine365\lib\Get::req('confirm', DOTY_MIXED, '')) {
        $title = sanitizeData(Tangerine365\lib\Get::req('title', DOTY_MIXED, ''));
        $description = sanitizeData(Tangerine365\lib\Get::req('description', DOTY_MIXED, ''));

        if ($code_manager->updateCodeGroup($id_code_group, $title, $description)) {
            Util::jump_to('index.php?modname=code&amp;op=list&result=ok');
        }
        Util::jump_to('index.php?modname=code&amp;op=list&result=err');
    }

    $group_code_info = $code_manager->getCodeGroupInfo($id_code_group);

    if (useNewUi()) {
        cout(ogCodeFormPage('Edit code group', 'Change the name or the description of this group.',
            ogCodeCrumbs(0, [['label' => $group_code_info['title']]]), 'mod_group_code_form', 'index.php?modname=code&amp;op=mod_group_code',
            Form::getHidden('id_code_group', 'id_code_group', $id_code_group),
            ogCodeField($lang->def('_TITLE'), 'title', $group_code_info['title'], '', false, ' required')
            . ogCodeField($lang->def('_DESCRIPTION'), 'description', $group_code_info['description'], 'Optional. Shown in the list of groups.', true),
            'Save changes', 'undo_group') . '</div>');

        return;
    }
    cout(Form::openForm('mod_group_code_form', 'index.php?modname=code&amp;op=mod_group_code')
            . Form::openElementSpace()
            . Form::getTextField($lang->def('_TITLE'), 'title', 'title', '255', $group_code_info['title'])
            . Form::getSimpleTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $group_code_info['description'])
            . Form::getHidden('id_code_group', 'id_code_group', $id_code_group)
            . Form::closeElementSPace()
            . Form::openButtonSpace()
            . Form::getButton('confirm', 'confirm', $lang->def('_MOD'))
            . Form::getButton('undo_group', 'undo_group', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            .Form::closeForm()
            . '</div>');
}

function delGroupCode()
{
    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');

    $code_manager = new CodeManager();

    if (Tangerine365\lib\Get::req('confirm', DOTY_MIXED, '')) {
        if ($code_manager->delCodeGroup($id_code_group)) {
            Util::jump_to('index.php?modname=code&amp;op=list&result=ok');
        }
        Util::jump_to('index.php?modname=code&amp;op=list&result=err');
    }
}

function codeList()
{
    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.table.php';

    $lang = Tangerine365Language::createInstance('code');

    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');

    $code_manager = new CodeManager();

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $og = useNewUi();
    if ($og) {
        $group = $code_manager->getCodeGroupInfo($id_code_group);
        $listUrl = 'index.php?modname=code&amp;op=code_list&amp;id_code_group=' . $id_code_group;
        cout(getContentHeader($group['title'] ?? $lang->def('_CODE_LIST'), ogCodeCrumbs(0, [['label' => $group['title'] ?? $lang->def('_CODE_LIST')]]),
                'The codes of this group, who used each one and how often.',
                [
                    ['label' => $lang->def('_CODE'), 'class' => 'btn btn-default', 'url' => 'index.php?modname=code&amp;op=list', 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>'],
                    ['label' => 'Export XLS', 'class' => 'btn btn-default', 'url' => 'index.php?modname=code&amp;op=export&amp;id_code_group=' . $id_code_group . '&amp;format=xls', 'icon' => '<i data-lucide="file-spreadsheet" aria-hidden="true"></i>'],
                    ['label' => 'Export CSV', 'class' => 'btn btn-default', 'url' => 'index.php?modname=code&amp;op=export&amp;id_code_group=' . $id_code_group . '&amp;format=csv', 'icon' => '<i data-lucide="file-text" aria-hidden="true"></i>'],
                    ['label' => 'Add code', 'class' => 'btn btn-primary', 'url' => 'index.php?modname=code&amp;op=add_code&amp;id_code_group=' . $id_code_group, 'icon' => '<i data-lucide="plus" aria-hidden="true"></i>'],
                ])
            . '<div class="std_block og-code">');
    } else {
        cout(getTitleArea(['index.php?modname=code&amp;op=list' => $lang->def('_CODE'),
                    $lang->def('_CODE_LIST'), ])
                . '<div class="std_block">');
    }

    if (isset($_POST['undo_filter'])) {
        unset($_POST['code_filter']);
    }

    cout(($og ? '<section class="og-panel og-code__card"><div class="og-code__toolbar">' : '')
            . '<div class="quick_search_form">'
            . Form::openForm('code_list_filter', 'index.php?modname=code&amp;op=code_list&amp;id_code_group=' . $id_code_group)
            . Form::getInputGroup(
                Form::getInputTextfield('search_t', 'code_filter', 'code_filter', (isset($_POST['code_filter']) ? $_POST['code_filter'] : ''), '', 255, $og ? 'placeholder="Search codes"' : '').
                Form::getButton( "filter", "filter", Lang::t("_SEARCH", "standard"), "search_b hidden"),
                Form::getButton('undo_filter', 'undo_filter', Lang::t('_RESET', 'standard'), 'reset_b mb-0')
            )
            . Form::closeForm()
            . '</div>');
    $result = Tangerine365\lib\Get::req('result', DOTY_STRING, '');

    switch ($result) {
        case 'ok':
            UIFeedback::info($lang->def('_OPERATION_SUCCESSFUL'));
            break;

        case 'err':
            UIFeedback::error($lang->def('_OPERATION_FAILURE'));
            break;

        case 'err_dup':
            UIFeedback::error($lang->def('_DUPLICATED_CODE'));
            break;
    }

    $tot_code = $code_manager->getCodeNumber($id_code_group, isset($_POST['undo_filter']) ? $_POST['undo_filter'] : false);

    if ($og) {
        cout('</div>');
        if (!$tot_code) {
            cout('<div class="og-code__empty"><p>' . $lang->def('_NO_CODE_FOUND') . '</p></div></section></div>');

            return;
        }
        $tb = new Table('20');
        $tb->initNavBar('ini', 'link');
        $tb->setLink($listUrl);
        $ini = $tb->getSelectedElement();
        $tb->setColsStyle(['', '', '', '', 'og-code__num', 'og-code__actions']);
        $tb->addHead([$lang->def('_CODE'), 'Status', $lang->def('_USERNAME'), $lang->def('_UNLIMITED_USE'), 'Times used', '<span class="sr-only">Actions</span>']);

        foreach ($code_manager->getCodeList($id_code_group, $ini) as $c) {
            $user = '<span class="og-code__none">-</span>';
            if ($c['used']) {
                $u = $acl_man->getUser($c['id_user'], false);
                $user = $u ? $acl_man->relativeId($u[ACL_INFO_USERID]) : $acl_man->relativeId(($acl_man->getTempUserInfo($c['id_user'], false))['userid'] ?? '');
            }
            $unlimited = $c['unlimited_use'] == '1';
            $times = $unlimited ? (int) ($code_manager->getCodeAssociationCount($c['code']) ?? 0) : ($c['used'] ? 1 : 0);
            $q = 'id_code_group=' . $id_code_group . '&amp;code=' . urlencode($c['code']);
            $tb->addBody([
                '<code class="og-code__value">' . htmlspecialchars($c['code'], ENT_QUOTES, 'UTF-8') . '</code>',
                $c['used'] ? ogCodeBadge($lang->def('_USED'), 'success') : ogCodeBadge('Not used', 'muted'),
                $user,
                $unlimited ? ogCodeBadge('Yes', 'success') : ogCodeBadge('No', 'muted'),
                $times,
                '<div class="og-code__acts">'
                . ($c['used'] ? '<span class="og-code__act is-disabled" title="A used code cannot be changed"><i data-lucide="pencil" aria-hidden="true"></i></span>'
                    : ogCodeAction('index.php?modname=code&amp;op=mod_code&amp;' . $q, 'pencil', $lang->def('_MOD')))
                . ogCodeAction('index.php?modname=code&amp;op=del_code&amp;' . $q, 'trash-2', 'The code ' . htmlspecialchars($c['code'], ENT_QUOTES, 'UTF-8') . ' is deleted' . ($c['used'] ? ', although it has been used' : '') . '. This cannot be undone.', 'is-danger')
                . '</div>',
            ]);
        }

        cout('<div class="table-responsive">' . $tb->getTable() . '</div>' . ($tot_code > 20 ? $tb->getNavBar($ini, $tot_code) : '') . '</section></div>');
        setupHrefDialogBox('a[href*=del_code]', 'Delete this code?', 'Delete');

        return;
    }

    if ($tot_code) {
        $tb = new Table('20');
        $tb->initNavBar('ini', 'link');
        $tb->setLink('index.php?modname=code&amp;op=code_list&amp;id_code_group=' . $id_code_group);

        $ini = $tb->getSelectedElement();

        $cont_h = [$lang->def('_CODE'),
            $lang->def('_USED'),
            $lang->def('_USERNAME'),
            $lang->def('_UNLIMITED_USE'),
            "Number of usage",
            '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" />',
            '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" />', ];

        $type_h = ['', 'image', '', 'image', 'image', 'image'];

        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);

        $array_code = $code_manager->getCodeList($id_code_group, $ini);

        foreach ($array_code as $code_info) {
            $cont = [];

            $cont[] = $code_info['code'];

            if ($code_info['used']) {
                $cont[] = '<img src="' . getPathImage() . 'standard/status_active.png" alt="' . $lang->def('_USED') . '" />';

                $user_info = $acl_man->getUser($code_info['id_user'], false);
                if ($user_info) {
                    $cont[] = $acl_man->relativeId($user_info[ACL_INFO_USERID]);
                } else {
                    $user_info = $acl_man->getTempUserInfo($code_info['id_user'], false);
                    $cont[] = $acl_man->relativeId($user_info['userid']);
                }

                if ($code_info['unlimited_use'] == '1') {
                    $cont[] = '<img src="' . getPathImage() . 'standard/status_active.png" alt="' . $lang->def('_UNLIMITED_USE') . '" />';
                    $cont[] = $code_manager->getCodeAssociationCount($code_info['code']) ?? 0;
                } else {
                    $cont[] = '-';
                    $cont[] = '1';
                }

                $cont[] = '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" />';
            }
            else {
                $cont[] = '-';

                $cont[] = $lang->def('_NONE');

                if ($code_info['unlimited_use'] == '1') {
                    $cont[] = '<img src="' . getPathImage() . 'standard/status_active.png" alt="' . $lang->def('_UNLIMITED_USE') . '" />';
                    $cont[] = $code_manager->getCodeAssociationCount($code_info['code']) ?? 0;
                } else {
                    $cont[] = '-';
                    $cont[] = '0';
                }

                $cont[] = '<a href="index.php?modname=code&amp;op=mod_code&amp;id_code_group=' . $id_code_group . '&amp;code=' . $code_info['code'] . '">'
                        . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" />';
            }

            $cont[] = '<a href="index.php?modname=code&amp;op=del_code&amp;id_code_group=' . $id_code_group . '&amp;code=' . $code_info['code'] . '">'
                    . '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" />';

            $tb->addBody($cont);
        }

        $tb->addActionAdd('<a href="index.php?modname=code&amp;op=add_code&amp;id_code_group=' . $id_code_group . '">'
                . '<img src="' . getPathImage() . 'standard/add.png" alt="' . $lang->def('_ADD') . '" />' . $lang->def('_ADD') . '</a>');

        $tb->addActionAdd('<a class="ico-action subs_xls" title="' . Lang::t('_EXPORT_XLS', 'report') . '" '
                . 'href="index.php?modname=code&amp;op=export&amp;id_code_group=' . $id_code_group . '&amp;format=xls"><i data-lucide="file-spreadsheet" aria-hidden="true"></i>'
                . '<span>' . Lang::t('_EXPORT_XLS', 'report') . '</span></a>');

        $tb->addActionAdd('<a class="ico-action subs_csv" title="' . Lang::t('_EXPORT_CSV', 'report') . '" '
                . 'href="index.php?modname=code&amp;op=export&amp;id_code_group=' . $id_code_group . '&amp;format=csv"><i data-lucide="file-text" aria-hidden="true"></i>'
                . '<span>' . Lang::t('_EXPORT_CSV', 'report') . '</span></a>');

        cout($tb->getTable()
                . $tb->getNavBar($ini, $tot_code));

        setupHrefDialogBox('a[href*=del_code]');
    } else {
        cout($lang->def('_NO_CODE_FOUND')
                . '<br/>'
                . '<a href="index.php?modname=code&amp;op=add_code&amp;id_code_group=' . $id_code_group . '">'
                . '<img src="' . getPathImage() . 'standard/add.png" alt="' . $lang->def('_ADD') . '" />' . $lang->def('_ADD') . '</a>');
    }

    cout('<br/><br/>'
            . getBackUi('index.php?modname=code&amp;op=list', $lang->def('_BACK'))
            . '</div>');
}

function addCode()
{
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('code');

    $code_manager = new CodeManager();

    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');

    cout((useNewUi() ? '' : getTitleArea(['index.php?modname=code&amp;op=list' => $lang->def('_CODE'),
                'index.php?modname=code&amp;op=code_list&amp;id_code_group=' . $id_code_group => $lang->def('_CODE_LIST'),
                $lang->def('_ADD'), ]))
            . '<div class="std_block">');

    if (Tangerine365\lib\Get::req('confirm', DOTY_MIXED, '')) {
        $code = sanitizeData(Tangerine365\lib\Get::req('code', DOTY_MIXED, ''));
        $unlimited_use = Tangerine365\lib\Get::req('unlimited_use', DOTY_BOOL, false);

        $result = $code_manager->addCode($code, $id_code_group, $unlimited_use);

        if ($result && $result !== 'dup') {
            \Tangerine365\lib\Audit\AuditLog::record('Registration Code Creation', [
                'summary' => 'Registration code added to a code group (code value not logged)',
                'event_type' => 'code.created',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('code_group', $id_code_group, null, ['label' => 'Code Group']),
                'context' => ['Unlimited Use' => $unlimited_use ? 'yes' : 'no'],
            ]);
            Util::jump_to('index.php?modname=code&amp;op=code_list&id_code_group=' . $id_code_group . '&result=ok');
        } elseif ($result === 'dup') {
            Util::jump_to('index.php?modname=code&amp;op=code_list&id_code_group=' . $id_code_group . '&result=err_dup');
        }
        Util::jump_to('index.php?modname=code&amp;op=code_list&id_code_group=' . $id_code_group . '&result=err');
    }

    if (useNewUi()) {
        $crumbs = ogCodeCrumbs($id_code_group);
        cout(ogCodeFormPage('Add a code', 'Type the code people will enter when they register. It must not exist already.',
            array_merge($crumbs, [['label' => 'Add code']]), 'add_group_code_form', 'index.php?modname=code&amp;op=add_code',
            Form::getHidden('id_code_group', 'id_code_group', $id_code_group),
            ogCodeField($lang->def('_CODE'), 'code', '', 'Letters and numbers, for example SPRING2026.', false, ' required autofocus autocomplete="off" spellcheck="false"')
            . ogCodeUnlimited($lang->def('_UNLIMITED_USE'), true),
            'Add code', 'undo_code') . '</div>');

        return;
    }
    cout(Form::openForm('add_group_code_form', 'index.php?modname=code&amp;op=add_code')
            . Form::openElementSpace()
            . Form::getTextField($lang->def('_CODE'), 'code', 'code', '255')
            . Form::getCheckbox($lang->def('_UNLIMITED_USE'), 'unlimited_use', 'unlimited_use', true)
            . Form::getHidden('id_code_group', 'id_code_group', $id_code_group)
            . Form::closeElementSPace()
            . Form::openButtonSpace()
            . Form::getButton('confirm', 'confirm', $lang->def('_INSERT'))
            . Form::getButton('undo_code', 'undo_code', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . '</div>');
}

function modCode()
{
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('code');

    $code_manager = new CodeManager();

    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');
    $code = stripslashes(Tangerine365\lib\Get::req('code', DOTY_MIXED, ''));
    $is_unlimited = $code_manager->codeIsUnlimited($code);

    cout((useNewUi() ? '' : getTitleArea(['index.php?modname=code&amp;op=list' => $lang->def('_CODE'),
                'index.php?modname=code&amp;op=code_list&amp;id_code_group=' . $id_code_group => $lang->def('_CODE_LIST'),
                $lang->def('_MOD'), ]))
            . '<div class="std_block">');

    if (Tangerine365\lib\Get::req('confirm', DOTY_MIXED, '')) {
        $code = sanitizeData(Tangerine365\lib\Get::req('code', DOTY_MIXED, ''));
        $old_code = sanitizeData(Tangerine365\lib\Get::req('old_code', DOTY_MIXED, ''));
        $unlimited_use = Tangerine365\lib\Get::req('unlimited_use', DOTY_BOOL, false);

        $result = $code_manager->modCode($code, $old_code, $unlimited_use);

        if ($result && $result !== 'dup') {
            \Tangerine365\lib\Audit\AuditLog::record('Registration Code Edit', [
                'summary' => 'Registration code updated (code value not logged)',
                'event_type' => 'code.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('code_group', $id_code_group, null, ['label' => 'Code Group']),
                'context' => ['Unlimited Use' => $unlimited_use ? 'yes' : 'no', 'Code Value Changed' => $code !== $old_code ? 'yes' : 'no'],
            ]);
            Util::jump_to('index.php?modname=code&amp;op=code_list&id_code_group=' . $id_code_group . '&result=ok');
        } elseif ($result === 'dup') {
            Util::jump_to('index.php?modname=code&amp;op=code_list&id_code_group=' . $id_code_group . '&result=err_dup');
        }
        Util::jump_to('index.php?modname=code&amp;op=code_list&id_code_group=' . $id_code_group . '&result=err');
    }

    if (useNewUi()) {
        $crumbs = ogCodeCrumbs($id_code_group);
        cout(ogCodeFormPage('Edit code', 'Change the code or whether it can be used more than once.',
            array_merge($crumbs, [['label' => $code]]), 'add_group_code_form', 'index.php?modname=code&amp;op=mod_code',
            Form::getHidden('old_code', 'old_code', $code) . Form::getHidden('id_code_group', 'id_code_group', $id_code_group),
            ogCodeField($lang->def('_CODE'), 'code', $code, '', false, ' required autocomplete="off" spellcheck="false"')
            . ogCodeUnlimited($lang->def('_UNLIMITED_USE'), $is_unlimited),
            'Save changes', 'undo_code') . '</div>');

        return;
    }
    cout(Form::openForm('add_group_code_form', 'index.php?modname=code&amp;op=mod_code')
            . Form::openElementSpace()
            . Form::getTextField($lang->def('_CODE'), 'code', 'code', '255', $code)
            . Form::getCheckbox($lang->def('_UNLIMITED_USE'), 'unlimited_use', 'unlimited_use', true, $is_unlimited)
            . Form::getHidden('old_code', 'old_code', $code)
            . Form::getHidden('id_code_group', 'id_code_group', $id_code_group)
            . Form::closeElementSPace()
            . Form::openButtonSpace()
            . Form::getButton('confirm', 'confirm', $lang->def('_MOD'))
            . Form::getButton('undo_code', 'undo_code', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . '</div>');
}

function delCode()
{
    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');
    $code = stripslashes(Tangerine365\lib\Get::req('code', DOTY_MIXED, '0'));

    $code_manager = new CodeManager();

    if (Tangerine365\lib\Get::req('confirm', DOTY_MIXED, '')) {
        if ($code_manager->delCode($code)) {
            \Tangerine365\lib\Audit\AuditLog::record('Registration Code Deletion', [
                'summary' => 'Registration code deleted (code value not logged)',
                'event_type' => 'code.deleted',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('code_group', $id_code_group, null, ['label' => 'Code Group']),
            ]);
            Util::jump_to('index.php?modname=code&amp;op=code_list&id_code_group=' . $id_code_group . '&result=ok');
        }
        Util::jump_to('index.php?modname=code&amp;op=code_list&id_code_group=' . $id_code_group . '&result=err');
    }
}

function assignCourse()
{
    require_once _base_ . '/lib/lib.form.php';
    require_once _lms_ . '/lib/lib.course.php';

    $lang = Tangerine365Language::createInstance('code');

    $code_manager = new CodeManager();

    $selector = new Selector_Course();

    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');

    if (Tangerine365\lib\Get::req('confirm', DOTY_MIXED, '')) {
        $selector->parseForState($_POST);
        $course_selected = $selector->getSelection();

        if ($code_manager->insertCourseAssociation($course_selected, $id_code_group)) {
            Util::jump_to('index.php?modname=code&amp;op=list&result=ok');
        }
        Util::jump_to('index.php?modname=code&amp;op=list&result=err');
    }

    $array_course_associated = $code_manager->getCourseAssociated($id_code_group);

    $selector->resetSelection($array_course_associated);

    $og = useNewUi();
    cout(($og
            ? getContentHeader($lang->def('_COURSES'), ogCodeCrumbs($id_code_group, [['label' => $lang->def('_COURSES')]]),
                'Learners who register with a code of this group are enrolled in the courses you tick.')
                . '<div class="std_block og-code">'
            : getTitleArea(['index.php?modname=code&amp;op=list' => $lang->def('_CODE'),
                $lang->def('_COURSES'), ])
                . '<div class="std_block">'));

    $selector->parseForState($_POST);

    cout(Form::openForm('add_group_code_form', 'index.php?modname=code&amp;op=assign_course&amp;id_code_group=' . $id_code_group)
            . ($og ? '<section class="og-panel og-code__card og-code__selector">' : '')
            . $selector->loadCourseSelector(true)
            . ($og ? '</section>' : ''));

    if ($og) {
        cout(ogCodeActions('confirm', Lang::t('_SAVE', 'standard'), 'undo_group') . Form::closeForm() . '</div>');

        return;
    }

    cout(Form::openButtonSpace()
            . Form::getButton('confirm', 'confirm', $lang->def('_INSERT'))
            . Form::getButton('undo_group', 'undo_group', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace());

  cout(Form::closeForm());
    cout('</div>');
}

function assignTree()
{
    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.userselector.php';

    $lang = Tangerine365Language::createInstance('code');

    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');

    $code_manager = new CodeManager();

    $selector = new UserSelector();

    $selector->show_user_selector = false;
    $selector->show_group_selector = false;
    $selector->show_orgchart_selector = true;
    $selector->show_orgchart_simple_selector = true;

    $array_user_associated = $code_manager->getOrgAssociated($id_code_group);

    $selector->resetSelection($array_user_associated);

    if (Tangerine365\lib\Get::req('okselector', DOTY_MIXED, '')) {
        $folder_selected = $selector->getSelection();

        if ($code_manager->insertOrgAssociation($folder_selected, $id_code_group)) {
            Util::jump_to('index.php?modname=code&amp;op=list&result=ok');
        }
        Util::jump_to('index.php?modname=code&amp;op=list&result=err');
    }

    if (useNewUi()) {
        cout(getContentHeader($lang->def('_ASSIGN_USERS'), ogCodeCrumbs($id_code_group, [['label' => $lang->def('_ASSIGN_USERS')]]),
                'Learners who register with a code of this group are placed in the org chart branches you tick.')
            . '<div class="std_block og-code"><section class="og-panel og-code__card og-code__selector">');
        $selector->loadSelector('index.php?modname=code&amp;op=assign_tree&amp;id_code_group=' . $id_code_group, false, '', false);
        cout('</section>');
    } else {
        cout($selector->loadSelector('index.php?modname=code&amp;op=assign_tree&amp;id_code_group=' . $id_code_group, ['index.php?modname=code&amp;op=list' => $lang->def('_CODE'), $lang->def('_ASSIGN_USERS')], ''));
    }

    cout('</div>');
}

function importCode_step1()
{
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('code');

    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');

    if (useNewUi()) {
        $dirLang = Tangerine365Language::createInstance('admin_directory', 'framework');
        cout('<div class="std_block og-code">' . ogCodeFormPage('Import codes', 'Upload a CSV file with one code per row, in the first column. Codes that already exist are skipped.',
            ogCodeCrumbs($id_code_group, [['label' => $lang->def('_IMPORT')]]), 'directory_importgroupuser', 'index.php?modname=code&amp;op=import_code_2',
            Form::getHidden('id_code_group', 'id_code_group', $id_code_group),
            '<div class="og-pform__field"><label for="file_import">' . $dirLang->def('_GROUP_USER_IMPORT_FILE') . '</label>'
                . '<input type="file" class="form-control" id="file_import" name="file_import" accept=".csv,.txt,text/csv" required></div>'
            . '<label class="og-code-form__option" for="import_first_row_header"><input type="checkbox" id="import_first_row_header" name="import_first_row_header" value="true">'
                . '<span><strong>' . $dirLang->def('_GROUP_USER_IMPORT_HEADER') . '</strong><small>Tick it when the first row holds column names, not a code.</small></span></label>'
            . ogCodeField($dirLang->def('_GROUP_USER_IMPORT_CHARSET'), 'import_charset', 'UTF-8', 'Leave UTF-8 unless the file was saved in another encoding.'),
            $lang->def('_IMPORT'), 'undo_group', 'import_code_2', 'multipart/form-data') . '</div>');

        return;
    }

    cout(getTitleArea(['index.php?modname=code&amp;op=list' => $lang->def('_CODE'),
                $lang->def('_IMPORT'), ])
            . '<div class="std_block">');

    $lang = Tangerine365Language::createInstance('admin_directory', 'framework');

    cout(Form::openForm('directory_importgroupuser',
                    'index.php?modname=code&amp;op=import_code_2',
                    false,
                    false,
                    'multipart/form-data'));

    cout(Form::getFilefield($lang->def('_GROUP_USER_IMPORT_FILE'), 'file_import', 'file_import')
            //.Form::getTextfield($lang->def('_GROUP_USER_IMPORT_SEPARATOR'), 'import_separator', 'import_separator', 1, ',')
            . Form::getCheckbox($lang->def('_GROUP_USER_IMPORT_HEADER'), 'import_first_row_header', 'import_first_row_header', 'true')
            . Form::getTextfield($lang->def('_GROUP_USER_IMPORT_CHARSET'), 'import_charset', 'import_charset', 20, 'UTF-8')
            . Form::getHidden('id_code_group', 'id_code_group', $id_code_group)
            . Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('import_code_2', 'import_code_2', $lang->def('_IMPORT'))
            . Form::getButton('undo_group', 'undo_group', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . Form::closeForm());

    cout('</div>');
}

function importCode_step2()
{
    require_once _base_ . '/lib/lib.upload.php';
    require_once _adm_ . '/lib/lib.import.php';
    require_once _base_ . '/lib/lib.table.php';

    if ($_FILES['file_import']['name'] == '') {
        Util::jump_to('index.php?modname=code&amp;op=list&result=err');
    } else {
        $path = '/appCore/';

        $savefile = mt_rand(0, 100) . '_' . time() . '_' . sanitize_filename($_FILES['file_import']['name']);

        if (!file_exists(_files_ . $path . $savefile)) {
            sl_open_fileoperations();

            if (!sl_upload($_FILES['file_import']['tmp_name'], $path . $savefile)) {
                sl_close_fileoperations();

                Util::jump_to('index.php?modname=code&amp;op=list&result=err');
            }

            sl_close_fileoperations();
        } else {
            Util::jump_to('index.php?modname=directory&amp;op=listgroup&import_result=-1');
        }
    }

    $lang = Tangerine365Language::createInstance('code');

    $code_manager = new CodeManager();

    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, '0');

    $og = useNewUi();
    if (!$og) {
        cout(getTitleArea($lang->def('_CODE'))
                . '<div class="std_block">');
    }

    $separator = Tangerine365\lib\Get::req('import_separator', DOTY_MIXED, ',');
    $first_row_header = isset($_POST['import_first_row_header']) ? ($_POST['import_first_row_header'] == 'true') : false;
    $import_charset = Tangerine365\lib\Get::req('import_charset', DOTY_MIXED, 'UTF-8');
    if (trim($import_charset) === '') {
        $import_charset = 'UTF-8';
    }

    $src = new DeceboImport_SourceCSV(['filename' => _files_ . $path . $savefile,
                'separator' => $separator,
                'first_row_header' => $first_row_header,
                'import_charset' => $import_charset, ]);

    $src->connect();

    $code_added = [];
    $code_error = [];
    $code_present = [];

    if (is_array($row = $src->get_first_row()) && !empty($row)) {
        $code = sanitizeData($row[0]);

        $result = $code_manager->addCode($code, $id_code_group);

        if ($result === 'dup') {
            $code_present[] = $code;
        } elseif ($result) {
            $code_added[] = $code;
        } else {
            $code_error[] = $code;
        }
    }

    while (is_array($row = $src->get_next_row()) && !empty($row)) {
        $code = sanitizeData($row[0]);

        $result = $code_manager->addCode($code, $id_code_group);

        if ($result === 'dup') {
            $code_present[] = $code;
        } elseif ($result) {
            $code_added[] = $code;
        } else {
            $code_error[] = $code;
        }
    }

    $src->close();
    unset($row);

    \Tangerine365\lib\Audit\AuditLog::record('Registration Codes Import', [
        'summary' => 'Registration codes imported from file (code values not logged)',
        'event_type' => 'code.imported',
        'category' => 'settings',
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('code_group', $id_code_group, null, ['label' => 'Code Group']),
        'context' => ['Codes Added' => count($code_added), 'Already Present' => count($code_present), 'Errors' => count($code_error), 'File' => (string) $_FILES['file_import']['name']],
        'result' => count($code_added) > 0 || count($code_error) === 0 ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
    ]);

    sl_open_fileoperations();

    sl_unlink($path . $savefile);

    sl_close_fileoperations();

    if ($og) {
        $codesUrl = 'index.php?modname=code&amp;op=code_list&amp;id_code_group=' . $id_code_group;
        $listOf = function ($title, array $codes, $tone) {
            if (!$codes) {
                return '';
            }
            $items = '';
            foreach ($codes as $c) {
                $items .= '<li><code class="og-code__value">' . htmlspecialchars(stripslashes($c), ENT_QUOTES, 'UTF-8', false) . '</code></li>';
            }

            return '<section class="og-panel og-code__card og-code__result"><header class="og-panel__head"><h2 class="og-panel__title">' . $title
                . ' <span class="og-badge og-badge--' . $tone . '">' . count($codes) . '</span></h2></header><ul class="og-code__chips">' . $items . '</ul></section>';
        };
        cout(getContentHeader('Import finished', ogCodeCrumbs($id_code_group, [['label' => $lang->def('_IMPORT')]]),
                count($code_added) . ' added, ' . count($code_present) . ' already there, ' . count($code_error) . ' not imported.',
                [
                    ['label' => 'Import another file', 'class' => 'btn btn-default', 'url' => 'index.php?modname=code&amp;op=import_code&amp;id_code_group=' . $id_code_group, 'icon' => '<i data-lucide="upload" aria-hidden="true"></i>'],
                    ['label' => 'Open the codes', 'class' => 'btn btn-primary', 'url' => $codesUrl, 'icon' => '<i data-lucide="list" aria-hidden="true"></i>'],
                ])
            . '<div class="std_block og-code"><div class="og-code__stats">'
            . '<div class="og-code__stat"><span>' . $lang->def('_CODE_ADDED') . '</span><strong>' . count($code_added) . '</strong></div>'
            . '<div class="og-code__stat"><span>' . $lang->def('_CODE_PRESENT') . '</span><strong>' . count($code_present) . '</strong></div>'
            . '<div class="og-code__stat' . ($code_error ? ' is-error' : '') . '"><span>' . $lang->def('_CODE_ERROR') . '</span><strong>' . count($code_error) . '</strong></div>'
            . '</div>'
            . $listOf($lang->def('_CODE_PRESENT'), $code_present, 'muted')
            . $listOf($lang->def('_CODE_ERROR'), $code_error, 'warning')
            . '</div>');

        return;
    }

    cout(getBackUi('index.php?modname=code&amp;op=list', $lang->def('_BACK'))
            . '<br/>'
            . $lang->def('_CODE_ADDED') . ' : ' . count($code_added)
            . '<br/>'
            . $lang->def('_CODE_PRESENT') . ' : ' . count($code_present)
            . '<br/>'
            . $lang->def('_CODE_ERROR') . ' : ' . count($code_error)
            . '<br/>');

    if (count($code_present)) {
        $tb = new Table(false, $lang->def('_CODE_PRESENT'), $lang->def('_CODE_PRESENT'));

        $type_h = ['align_center'];
        $cont_h = [$lang->def('_CODE')];

        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);

        foreach ($code_present as $code) {
            $cont = [];

            $cont[] = stripslashes($code);

            $tb->addBody($cont);
        }

        cout($tb->getTable());
    }

    if (count($code_error)) {
        $tb = new Table(false, $lang->def('_CODE_ERROR'), $lang->def('_CODE_ERROR'));

        $type_h = ['align_center'];
        $cont_h = [$lang->def('_CODE')];

        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);

        foreach ($code_error as $code) {
            $cont = [];

            $cont[] = stripslashes($code);

            $tb->addBody($cont);
        }

        cout($tb->getTable());
    }

    cout(getBackUi('index.php?modname=code&amp;op=list', $lang->def('_BACK'))
            . '</div>');
}

function generateCode()
{
    require_once _base_ . '/lib/lib.form.php';

    $step = Tangerine365\lib\Get::req('step', DOTY_INT, 1);
    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, 0);

    if ($step == 1 && useNewUi()) {
        $notice = Tangerine365\lib\Get::req('err', DOTY_STRING, '') === 'no_char'
            ? '<div class="alert alert-danger" role="alert">Pick at least one kind of character.</div>' : '';
        $charset = '';
        foreach ([['use_number', '0-9', 'Numbers'], ['use_low_letter', 'a-z', 'Lowercase letters'], ['use_high_letter', 'A-Z', 'Uppercase letters']] as [$name, $set, $label]) {
            $charset .= '<label class="og-code-form__check" for="' . $name . '"><input type="checkbox" id="' . $name . '" name="' . $name . '" value="1" checked>'
                . '<span>' . $label . ' <code>' . $set . '</code></span></label>';
        }
        cout('<div class="std_block og-code">' . ogCodeFormPage('Generate codes', 'Create random 10-character codes in this group.',
            ogCodeCrumbs($id_code_group, [['label' => ucfirst(Lang::t('_GENERATE', 'code'))]]), 'code_generation_step_1', 'index.php?modname=code&amp;op=generate_code&amp;step=2',
            Form::getHidden('id_code_group', 'id_code_group', $id_code_group),
            '<div class="og-pform__field"><label for="code_number">' . Lang::t('_HOW_MANY', 'code') . '</label>'
                . '<input type="number" class="form-control" id="code_number" name="code_number" min="1" max="10000" value="10" required></div>'
            . '<fieldset class="og-pform__field og-code-form__set"><legend>Characters to use</legend><div class="og-code-form__checks">' . $charset . '</div></fieldset>'
            . ogCodeUnlimited(Lang::t('_UNLIMITED_USE', 'code'), false),
            ucfirst(Lang::t('_GENERATE', 'code')), 'undo_group', 'generate', '', $notice) . '</div>');

        return;
    }

    cout(getTitleArea(Lang::t('_CODE', 'code'))
            . '<div class="std_block">');

    switch ($step) {
        case 1:
            cout(Form::openForm('code_generation_step_1', 'index.php?modname=code&amp;op=generate_code&amp;step=2')
                    . Form::getHidden('id_code_group', 'id_code_group', $id_code_group)
                    . Form::openElementSpace()
                    . Form::getTextfield(Lang::t('_HOW_MANY', 'code'), 'code_number', 'code_number', 255, '')
                    . Form::getCheckbox(Lang::t('_UNLIMITED_USE', 'code'), 'unlimited_use', 'unlimited_use', '1')
                    . '<br />'
                    . Form::getCheckbox('0-9', 'use_number', 'use_number', '1', true)
                    . Form::getCheckbox('a-z', 'use_low_letter', 'use_low_letter', '1', true)
                    . Form::getCheckbox('A-Z', 'use_high_letter', 'use_high_letter', '1', true)
                    . Form::closeElementSpace()
                    . Form::openButtonSpace()
                    . Form::getButton('generate', 'generate', Lang::t('_GENERATE', 'code'))
                    . Form::getButton('undo_group', 'undo_group', Lang::t('_UNDO', 'code'), 'forma-button forma-button-v1')
                    . Form::closeButtonSpace()
                    . Form::closeForm());
            break;

        case 2:
            require_once _adm_ . '/lib/lib.code.php';

            $code_man = new CodeManager();

            $code_number = Tangerine365\lib\Get::req('code_number', DOTY_INT, 0);
            $unlimited_use = Tangerine365\lib\Get::req('unlimited_use', DOTY_INT, 0);
            $use_number = Tangerine365\lib\Get::req('use_number', DOTY_INT, 0);
            $use_low_letter = Tangerine365\lib\Get::req('use_low_letter', DOTY_INT, 0);
            $use_high_letter = Tangerine365\lib\Get::req('use_high_letter', DOTY_INT, 0);

            if ($unlimited_use == 0) {
                $unlimited_use = false;
            } else {
                $unlimited_use = true;
            }

            if ($use_number == 0) {
                $use_number = false;
            } else {
                $use_number = true;
            }

            if ($use_low_letter == 0) {
                $use_low_letter = false;
            } else {
                $use_low_letter = true;
            }

            if ($use_high_letter == 0) {
                $use_high_letter = false;
            } else {
                $use_high_letter = true;
            }

            if (!$use_number && !$use_low_letter && !$use_high_letter) {
                jumpTo('index.php?modname=code&op=generate_code&id_code_group=' . $id_code_group . '&err=no_char');
            }

            $all_code = $code_man->getAllCode();

            for ($i = 1; $i <= $code_number; ++$i) {
                $control = true;

                while ($control) {
                    $new_code = '';

                    if ($use_number && $use_low_letter && $use_high_letter) {
                        for ($a = 0; $a < 10; ++$a) {
                            $seed = mt_rand(0, 15);

                            if ($seed > 10) {
                                $new_code .= mt_rand(0, 9);
                            } elseif ($seed > 5) {
                                $new_code .= chr(mt_rand(65, 90));
                            } else {
                                $new_code .= chr(mt_rand(97, 122));
                            }
                        }
                    }

                    // BUG LRZ
                    //elseif ($use_number && $use_low_letter) {
                    elseif ($use_number && $use_high_letter) {
                        for ($a = 0; $a < 10; ++$a) {
                            $seed = mt_rand(0, 10);

                            if ($seed > 5) {
                                $new_code .= mt_rand(0, 9);
                            } else {
                                $new_code .= chr(mt_rand(65, 90));
                            }
                        }
                    }

                    //LRZ
                    //elseif ($use_number && $use_high_letter) {
                    elseif ($use_number && $use_low_letter) {
                        for ($a = 0; $a < 10; ++$a) {
                            $seed = mt_rand(0, 10);

                            if ($seed > 5) {
                                $new_code .= mt_rand(0, 9);
                            } else {
                                $new_code .= chr(mt_rand(97, 122));
                            }
                        }
                    } elseif ($use_low_letter && $use_high_letter) {
                        for ($a = 0; $a < 10; ++$a) {
                            $seed = mt_rand(0, 10);

                            if ($seed > 5) {
                                $new_code .= chr(mt_rand(65, 90));
                            } else {
                                $new_code .= chr(mt_rand(97, 122));
                            }
                        }
                    } else {
                        if ($use_number) {
                            for ($a = 0; $a < 10; ++$a) {
                                $new_code .= mt_rand(0, 9);
                            }
                        }

                        // LRZ
                        //if ($use_low_letter)
                        if ($use_high_letter) {
                            for ($a = 0; $a < 10; ++$a) {
                                $new_code .= chr(mt_rand(65, 90));
                            }
                        }

                        // LRZ
                        //if ($use_high_letter)
                        if ($use_low_letter) {
                            for ($a = 0; $a < 10; ++$a) {
                                $new_code .= chr(mt_rand(97, 122));
                            }
                        }
                    }

                    if (array_search($new_code, $all_code) === false) {
                        $all_code[] = $new_code;
                        $code_man->addCode($new_code, $id_code_group, $unlimited_use);
                        $control = false;
                    }
                }
            }

            \Tangerine365\lib\Audit\AuditLog::record('Registration Codes Generation', [
                'summary' => 'Registration codes generated (code values not logged)',
                'event_type' => 'code.generated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('code_group', $id_code_group, null, ['label' => 'Code Group']),
                'context' => ['Codes Requested' => (int) $code_number, 'Unlimited Use' => $unlimited_use ? 'yes' : 'no'],
            ]);

            Util::jump_to('index.php?modname=code&amp;op=code_list&amp;id_code_group=' . $id_code_group . '&result=ok');
            break;
    }

    cout('</div>');
}

function export()
{
    $id_code_group = Tangerine365\lib\Get::req('id_code_group', DOTY_INT, 0);

    if ($id_code_group <= 0) {
        return Lang::t('_INVALID_ID_CODE_GROUP', 'code');
    }

    //retrieve data to export
    $code_manager = new CodeManager();
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $codeGroupInfo = $code_manager->getCodeGroupInfo($id_code_group);
    $array_code = $code_manager->getCodeList($id_code_group, 0, false);

    //prepare csv file
    require_once _base_ . '/lib/lib.download.php';
    $format = Tangerine365\lib\Get::req('format', DOTY_STRING, 'csv');

    $buffer = '';
    $filename = preg_replace('/[\W]/i', '_', $codeGroupInfo['title']) . '_' . date('Y_m_d') . '.' . $format;

    $_CSV_SEPARATOR = ',';
    $_CSV_ENDLINE = "\r\n";
    $_XLS_STARTLINE = '<tr><td>';
    $_XLS_SEPARATOR = '</td><td>';
    $_XLS_ENDLINE = '</td></tr>';

    //prepare the data for exporting
    if (is_array($array_code) && count($array_code) > 0) {
        if ($format == 'xls') {
            $buffer .= '<head><meta http-equiv="content-type" content="text/html; charset=utf-8"></head><style>td, th { border:solid 1px black; } </style><body><table>';
            $buffer .= '<thead>' . $_XLS_STARTLINE . Lang::t('_CODE', 'code') . $_XLS_SEPARATOR . Lang::t('_USED', 'code') . $_XLS_SEPARATOR . Lang::t('_USERNAME', 'code') . $_XLS_SEPARATOR . Lang::t('_UNLIMITED_USE', 'code') . $_XLS_ENDLINE . '</thead>';
        } else {
            $buffer .= Lang::t('_CODE', 'code') . $_CSV_SEPARATOR . Lang::t('_USED', 'code') . $_CSV_SEPARATOR . Lang::t('_USERNAME', 'code') . $_CSV_SEPARATOR . Lang::t('_UNLIMITED_USE', 'code') . $_CSV_ENDLINE;
        }

        foreach ($array_code as $code_info) {
            $line = [];

            $line[] = $code_info['code'];

            if ($code_info['used']) {
                $line[] = '1';

                $user_info = $acl_man->getUser($code_info['id_user'], false);
                if ($user_info) {
                    $line[] = $acl_man->relativeId($user_info[ACL_INFO_USERID]);
                } else {
                    $user_info = $acl_man->getTempUserInfo($code_info['id_user'], false);
                    $line[] = $acl_man->relativeId($user_info['userid']);
                }

                if ($code_info['unlimited_use'] == '1') {
                    $line[] = '1';
                } else {
                    $line[] = '0';
                }
            } else {
                $line[] = '0';

                $line[] = Lang::t('_NONE', 'code');

                if ($code_info['unlimited_use'] == '1') {
                    $line[] = '1';
                } else {
                    $line[] = '0';
                }
            }

            if ($format == 'xls') {
                $buffer .= $_XLS_STARTLINE;
                $buffer .= str_replace('"', '', implode($_XLS_SEPARATOR, $line)) . $_CSV_ENDLINE;
            } else {
                $buffer .= implode($_CSV_SEPARATOR, $line) . $_CSV_ENDLINE;
            }
        }
        if ($format == 'xls') {
            $buffer .= '</table></body>';
        }
    }

    sendStrAsFile($buffer, $filename);
}

function codeDispatch($op)
{
    checkPerm('view');

    if (Tangerine365\lib\Get::req('undo_group', DOTY_MIXED, '') || Tangerine365\lib\Get::req('cancelselector', DOTY_MIXED, '')) {
        $op = 'list';
    }

    if (Tangerine365\lib\Get::req('undo_code', DOTY_MIXED, '')) {
        $op = 'code_list';
    }

    switch ($op) {
        case 'add_group_code':
            addGroupCode();
            break;
        case 'mod_group_code':
            modGroupCode();
            break;
        case 'del_group_code':
            delGroupCode();
            break;
        case 'code_list':
            codeList();
            break;
        case 'add_code':
            addCode();
            break;
        case 'mod_code':
            modCode();
            break;
        case 'del_code':
            delCode();
            break;
        case 'assign_course':
            assignCourse();
            break;
        case 'assign_tree':
            assignTree();
            break;
        case 'generate_code':
            generateCode();
            break;
        case 'import_code':
            importCode_step1();
            break;
        case 'import_code_2':
            importCode_step2();
            break;
        case 'export':
            export();
            break;
        default:
        case 'list':
            groupCodeList();
            break;
    }
}
