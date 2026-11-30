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

/** A row of the menu, tab or block list. $id is null for blocks, which have no sort order. $grip adds the drag handle. */
function middleAreaRow($id, $name, $badge, $actions, $grip = false)
{
    return '<li' . ($id !== null ? ' id="' . $id . '"' : '') . ' class="og-middle__row">'
        . ($grip ? '<span class="og-middle__grip" aria-hidden="true"><i data-lucide="grip-vertical"></i></span>' : '')
        . '<span class="og-middle__name">' . $name . '</span>'
        . $badge
        . '<span class="og-middle__acts">' . $actions . '</span>'
        . '</li>';
}

function middleAreaBadge($text, $tone)
{
    return '<span class="og-badge og-badge--' . $tone . '">' . $text . '</span>';
}

/** Icon button of a row. The label is the tooltip and the screen reader text. */
function middleAreaAction($href, $icon, $label, $class = '')
{
    return '<a class="og-middle__act' . ($class ? ' ' . $class : '') . '" href="' . $href . '" title="' . $label . '">'
        . '<i data-lucide="' . $icon . '" aria-hidden="true"></i><span class="sr-only">' . $label . '</span></a>';
}

/** Show or hide button of a menu item, tab or block. */
function middleAreaToggle($href, $is_active)
{
    return $is_active
        ? middleAreaAction($href, 'eye-off', 'Hide')
        : middleAreaAction($href, 'eye', 'Show');
}

function view_area()
{
    checkPerm('view');

    require_once _lms_ . '/lib/lib.middlearea.php';

    $lang = Tangerine365Language::createInstance('middlearea', 'lms');

    $query_menu = "SELECT mo.idModule, mo.default_name, module_name
    FROM %lms_module as mo WHERE mo.module_info IN ('all','user')
    ORDER BY mo.idModule";

    $re_menu_voice = sql_query($query_menu);

    $base_url = 'index.php?r=adm/userselector/show&id=';
    $second_url = 'index.php?modname=middlearea&amp;op=switch_active&amp;obj_index=';
    $third_url = 'index.php?modname=middlearea&amp;op=set_home&amp;obj_index=';

    $ma = new Man_MiddleArea();
    $disabled_list = $ma->getDisabledList();
    $menu_on_slider = ['mo_7' => Lang::t('_MY_CERTIFICATE', 'menu_over'),
        'mo_34' => Lang::t('_MYCOMPETENCES', 'menu_over'), ];

    /* NEW MENU */
    $menu = CoreMenu::getList('lms', false);

    $vp = Lang::t('_VIEW_PERMISSION', 'standard');
    $active_label = Lang::t('_ACTIVE', 'standard');
    $hidden_label = Lang::t('_HIDDEN', 'standard');

    $main_menu = '';
    foreach ($menu as $item) {
        // TODO: submenus handling
        if ($item->of_platform !== 'lms') {
            continue;
        }
        $title = Lang::t($item->name, 'menu_over');
        $is_active = $item->is_active === 'true';
        $main_menu .= middleAreaRow($item->idMenu, $title,
            middleAreaBadge($is_active ? $active_label : $hidden_label, $is_active ? 'success' : 'muted'),
            middleAreaAction('index.php?r=adm/userselector/show&id=' . $item->idMenu . '&instance=lmsmenu&load=1&showSelectAll=true', 'users', $vp)
            . middleAreaToggle('index.php?modname=middlearea&op=switch_menu_active&id=' . $item->idMenu . '&of_platform=lms', $is_active),
            true);
    }
    /* NEW MENU */

    // Tab list
    $tab_list = '';
    $tab = [
        'tb_home' => Lang::t('_HOME', 'middlearea'),
        'tb_elearning' => Lang::t('_ELEARNING', 'middlearea'),
        'tb_dashboard' => Lang::t('_DASHBOARD', 'middlearea'),
        'tb_label' => Lang::t('_LABELS', 'label'),
        'tb_coursepath' => Lang::t('_COURSEPATH', 'coursepath'),
        'tb_communication' => Lang::t('_COMMUNICATIONS', 'middlearea'),
        'tb_videoconference' => Lang::t('_VIDEOCONFERENCE', 'middlearea'),
        'tb_kb' => Lang::t('_CONTENT_LIBRARY', 'middlearea'),
    ];


    $pl = new PluginManager('');
    $list_pl = $pl->get_all_plugins();

    foreach ($list_pl as $key) {
        if(!array_key_exists('name', $key)) {
            continue;
        }
        $plugin_name = strtolower($key['name']);
        $tab['tb_' . $plugin_name] = Lang::t('_' . strtoupper($key['name']), 'middlearea');
    }
    // 1Gov: no switch for a tab whose module is off there (Contests, Communications); the loop below skips unknown ids
    $tab = array_filter($tab, static function ($id) {
        return !is1GovDisabledModule(substr($id, 3));
    }, ARRAY_FILTER_USE_KEY);

    $query_menu = "SELECT obj_index, is_home from %lms_middlearea where obj_index like 'tb_%' ORDER BY sequence";
    $re_tablist = sql_query($query_menu);

    while (list($obj_index, $is_home) = sql_fetch_row($re_tablist)) {
        $id = $obj_index;

        if(!array_key_exists($id, $tab)) {
            continue;
        }
        $name = $tab[$id];
        $is_active = !isset($disabled_list[$id]);

        $badge = $is_home
            ? middleAreaBadge(Lang::t('_HOME', 'standard'), 'info')
            : middleAreaBadge($is_active ? $active_label : $hidden_label, $is_active ? 'success' : 'muted');
        $actions = middleAreaAction($third_url . $id, 'map-pin', 'Set as home tab', $is_home ? 'is-set' : '')
            . middleAreaAction($base_url . $id . '&instance=lmstab', 'users', $vp)
            . ($is_home ? '' : middleAreaToggle($second_url . $id, $is_active));

        $tab_list .= middleAreaRow($id, $name, $badge, $actions, true);
    }
    // Block List
    $block_list = '';
    $block = [
        //'user_details_short' => Lang::t('_SIMPLE_USER_PROFILE', 'middlearea'),
        'user_details_full' => Lang::t('_PROFILE', 'profile'),
        'credits' => Lang::t('_CREDITS', 'middlearea'),
        //aggiunto box carriera
        'career' => Lang::t('_CAREER', 'middlearea'),
        //aggiunto box iscrizione corso
        'course' => Lang::t('_SUBSCRIBE_COURSE', 'middlearea'),
        'news' => Lang::t('_NEWS', 'middlearea'),
        'mo_message' => Lang::t('_MESSAGES', 'menu_over'),
    ];

    $eventBlocks = Events::trigger('core.arealms.read', ['blocks' => $block]);

    $block = $eventBlocks['blocks'];

    $slider_options = array_merge($block, $menu_on_slider);
    foreach ($slider_options as $id => $name) {
        $is_active = !isset($disabled_list[$id]);
        $block_list .= middleAreaRow(null, $name,
            middleAreaBadge($is_active ? $active_label : $hidden_label, $is_active ? 'success' : 'muted'),
            middleAreaAction($base_url . $id . '&instance=lmsblock', 'users', $vp)
            . middleAreaToggle($second_url . $id, $is_active));
    }

    $page_title = Lang::t('_MIDDLE_AREA', 'menu');
    cout(getContentHeader($page_title, [['label' => 'E-learning Configuration'], ['label' => $page_title]],
            'Choose what learners see in the LMS and who can see it.')
        . '<div class="std_block og-middle">');

    cout('<section class="og-panel og-middle__panel">'
        . '<div class="og-panel__head"><div><h2 class="og-panel__title">' . Lang::t('_MAN_MENU', 'menu') . '</h2>'
        . '<p class="og-panel__sub">Drag to change the order. Hidden items do not show in the menu.</p></div></div>'
        . '<ul id="menu_label" class="og-middle__list">' . $main_menu . '</ul></section>');

    cout('<section class="og-panel og-middle__panel">'
        . '<div class="og-panel__head"><div><h2 class="og-panel__title">' . Lang::t('_TABS', 'middlearea') . '</h2>'
        . '<p class="og-panel__sub">Drag to change the order. Pin a tab to make it the home tab.</p></div></div>'
        . '<ul id="h_label" class="og-middle__list">' . $tab_list . '</ul></section>');

    cout('<section class="og-panel og-middle__panel">'
        . '<div class="og-panel__head"><div><h2 class="og-panel__title">' . Lang::t('_BLOCKS', 'middlearea') . '</h2>'
        . '<p class="og-panel__sub">Choose who sees each block.</p></div></div>'
        . '<ul class="og-middle__list">' . $block_list . '</ul></section>');

    cout('</div>');
    $js = "<script>
            var label_current_order = ''
            $('#h_label li').each(function(){
                label_current_order +=  String($(this).attr('id')) + ','
            });


            var menu_current_order = '';
            $('#menu_label li').each(function(){
                menu_current_order +=  String($(this).attr('id')) + ','
            });

            $( function(){
                $('#h_label').sortable({
                    deactivate: function(e, ui){
                        var label_new_order = ''
                        $('#h_label li').each(function(){
                            label_new_order += ',' + String($(this).attr('id'))
                        })
                        if (label_new_order != label_current_order) {
                            label_new_order = label_new_order.substr(1);
                            var posting = $.get(
                                'ajax.adm_server.php',
                                {
                                    r: 'middlearea/order',
                                    list: label_new_order
                                }
                            )
                            posting.done(function(r){
                                label_current_order = label_new_order
                            })
                            posting.fail(function(r){
                                console.log('error=' + r)
                            })
                        }
                    },
                    cursor: 'crosshair',
                    cursorAt: {left:5},
                    revert: true
                });
                $('#h_label').disableSelection();


                $('#menu_label').sortable({
                    deactivate: function(e, ui){
                        var menu_new_order = ''
                        $('#menu_label li').each(function(){
                            menu_new_order += ',' + String($(this).attr('id'))
                        })
                        if (menu_new_order !== menu_current_order) {
                            menu_new_order = menu_new_order.substr(1);
                            var posting = $.get(
                                'ajax.adm_server.php',
                                {
                                    r: 'middlearea/menuOrder',
                                    list: menu_new_order
                                }
                            )
                            posting.done(function(r){
                                menu_current_order = menu_new_order
                            })
                            posting.fail(function(r){
                                console.log('error=' + r)
                            })
                        }
                    },
                    cursor: 'crosshair',
                    cursorAt: {left:5},
                    revert: true
                });
                $('#menu_label').disableSelection();
            })
          </script>";

    cout($js);
}

/**
 * Audit event for a middle area (LMS home page tabs and menu) change.
 */
function middleAreaAudit($action, $summary, $eventType, $name, $ok = true, array $context = [])
{
    \Tangerine365\lib\Audit\AuditLog::record($action, [
        'summary' => $ok ? $summary : $summary . ' (operation failed)',
        'event_type' => $eventType,
        'category' => 'settings',
        'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('middle_area_item', null, $name),
        'context' => array_filter($context),
    ]);
}

function switch_active()
{
    require_once _lms_ . '/lib/lib.middlearea.php';

    $man_ma = new Man_MiddleArea();

    $obj_index = importVar('obj_index', false, '');

    $lang = Tangerine365Language::createInstance('middlearea', 'lms');
    $selected = $man_ma->getObjIdstList($obj_index);
    $man_ma->setObjIdstList($obj_index, $selected);

    $re = $man_ma->changeDisableStatus($obj_index);
    middleAreaAudit('Middle Area Item Status Change', 'Middle area item enabled or disabled', 'middle_area.status_changed', $obj_index, (bool) $re);

    Util::jump_to('index.php?modname=middlearea&amp;op=view_area&of_platform=lms&amp;result=' . ($re ? 'ok' : 'err'));
}

function switch_menu_active()
{
    $id = Tangerine365\lib\Get::req('id', DOTY_INT);

    $menu = CoreMenu::get($id);
    switch (Tangerine365\lib\Get::sett('home_page_option')) {
        case 'my_courses':
            $is_homepage = $menu->mvc_path == 'elearning/show';
            break;
        case 'catalogue':
            $is_homepage = $menu->mvc_path == 'lms/catalog/show';
            break;
        case 'home':
            $is_homepage = $menu->mvc_path == 'home/show';
            break;
        case 'welcome':
            $is_homepage = $menu->mvc_path == 'home/welcome';
            break;
        default:
            $is_homepage = false;
            break;
    }

    if (!$is_homepage) {
        $res = CoreMenu::set($id, ['is_active' => $menu->is_active === 'true' ? 'false' : 'true']);
        middleAreaAudit('Middle Area Menu Status Change', $menu->is_active === 'true' ? 'Menu entry disabled' : 'Menu entry enabled', 'middle_area.menu_status_changed', $menu->name ?? $menu->mvc_path ?? $id, (bool) $res, ['Menu ID' => $id]);
    } else {
        $res = false;
    }

    Util::jump_to('index.php?modname=middlearea&amp;op=view_area&of_platform=lms&amp;result=' . ($res ? 'ok' : 'err'));
}

function set_home_page()
{
    require_once _lms_ . '/lib/lib.middlearea.php';

    $man_ma = new Man_MiddleArea();
    $obj_index = importVar('obj_index', false, '');
    $selected = $man_ma->setHomePageTab($obj_index);
    middleAreaAudit('Middle Area Home Page Change', 'Home page tab changed', 'middle_area.home_changed', $obj_index);
    Util::jump_to('index.php?modname=middlearea&amp;op=view_area&of_platform=lms&amp;result=ok');
}

function select_permission()
{
    checkPerm('view');

    require_once _lms_ . '/lib/lib.middlearea.php';
    require_once _base_ . '/lib/lib.userselector.php';
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('middlearea', 'lms');

    $obj_index = importVar('obj_index', false, '');

    // first step load selector

    $man_ma = new Man_MiddleArea();
    $acl_manager = new Tangerine365ACLManager();
    $user_select = new UserSelector();

    $user_select->show_user_selector = true;
    $user_select->show_group_selector = true;
    $user_select->show_orgchart_selector = true;
    $user_select->show_orgchart_simple_selector = false;
    //$user_select->multi_choice = TRUE;

    // try to load previous saved
    if (isset($_GET['load'])) {
        $selected = $man_ma->getObjIdstList($obj_index);
        if (is_array($selected)) {
            $user_select->resetSelection($selected);
        }
    }
    if (isset($_POST['okselector'])) {
        $selected = $user_select->getSelection($_POST);
        $re = $man_ma->setObjIdstList($obj_index, $selected);
        middleAreaAudit('Middle Area Permission Edit', 'View permission of a middle area item updated', 'middle_area.permissions_updated', $obj_index, (bool) $re, ['Users and groups selected' => count((array) $selected)]);
        Util::jump_to('index.php?modname=middlearea&amp;op=view_area&of_platform=lms&amp;result=' . ($re ? 'ok' : 'err'));
    }

    cout(getContentHeader(Lang::t('_VIEW_PERMISSION', 'standard'), [['label' => Lang::t('_MIDDLE_AREA', 'menu'), 'url' => 'index.php?modname=middlearea&amp;op=view_area&of_platform=lms'], ['label' => Lang::t('_VIEW_PERMISSION', 'standard')]])
        . '<div class="std_block">');
    $user_select->addFormInfo(Form::getHidden('obj_index', 'obj_index', $obj_index));
    $user_select->loadSelector('index.php?modname=middlearea&amp;op=select_permission&of_platform=lms',
        false,
        false,
        true);

    cout('</div>');
}

/**
 * @deprecated
 */
function select_menu_permission() //DEPRECATED FOR MULTIUSERSELECTOR
{
    checkPerm('view');

    require_once _lms_ . '/lib/lib.middlearea.php';
    require_once _base_ . '/lib/lib.userselector.php';
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('middlearea', 'lms');

    $id = Tangerine365\lib\Get::req('id', DOTY_INT);

    // first step load selector

    $man_ma = new Man_MiddleArea();
    $acl_manager = new Tangerine365ACLManager();
    $user_select = new UserSelector();

    $user_select->show_user_selector = true;
    $user_select->show_group_selector = true;
    $user_select->show_orgchart_selector = true;
    $user_select->show_orgchart_simple_selector = false;
    //$user_select->multi_choice = TRUE;

    $menu = CoreMenu::get($id);
    $am = \Tangerine365\lib\Tangerine365::getAclManager();;
    $role_idst = $am->getRole(false, $menu->role)[0];

    $members = $am->getRoleMembers($role_idst);

    // try to load previous saved
    if (isset($_GET['load'])) {
        if (in_array(1, $members)) {
            $members = [];
            $all = true;
        } else {
            $all = false;
        }
        $user_select->resetSelection($members);
    }
    if (isset($_POST['okselector'])) {
        foreach ($members as $member) {
            $am->removeFromRole($role_idst, $member);
        }
        $all = Tangerine365\lib\Get::req('all', DOTY_BOOL);
        if ($all) {
            $selected = [1];
        } else {
            $selected = $user_select->getSelection($_POST);
        }
        foreach ($selected as $member) {
            $am->addToRole($role_idst, $member);
        }
        middleAreaAudit('Middle Area Permission Edit', 'View permission of a menu entry updated', 'middle_area.permissions_updated', $menu->name ?? $menu->mvc_path ?? $id, true, ['Menu ID' => $id, 'Visible to all' => $all ? 'Yes' : '', 'Users and groups selected' => $all ? '' : count((array) $selected)]);
        Util::jump_to('index.php?modname=middlearea&amp;op=view_area&of_platform=lms&amp;result=' . ($re ? 'ok' : 'err'));
    }

    cout(getContentHeader(Lang::t('_VIEW_PERMISSION', 'standard'), [['label' => Lang::t('_MIDDLE_AREA', 'menu'), 'url' => 'index.php?modname=middlearea&amp;op=view_area&of_platform=lms'], ['label' => Lang::t('_VIEW_PERMISSION', 'standard')]])
        . '<div class="std_block">');
    $user_select->addFormInfo(Form::getHidden('id', 'id', $id));
    $user_select->addFormInfo(Form::getRadioHoriz(Lang::t('_SELECT'), 'all', 'all', [Lang::t('_ALL') => 1, Lang::t('_MANUAL') => 0], (int) $all));
    $user_select->addFormInfo('<script type="text/javascript">' .
        <<<JAVASCRIPT
function switch_selection() {
    if($('input[name="all"]:checked').val() == 1) {
        $('#main_selector_tabview').hide();
    } else {
        $('#main_selector_tabview').show();
    }
}
$(function() { switch_selection(); });
$('input[name="all"]').change(switch_selection);
JAVASCRIPT
        . '</script>');
    $user_select->loadSelector('index.php?modname=middlearea&op=select_menu_permission',
        false,
        false,
        false);

    cout('</div>');
}

//------------------------------------------------------------------------------

function view()
{
    //addJs($GLOBALS['where_lms_relative'].'/admin/modules/middlearea/', 'middlearea.js');
    cout(Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/middlearea/middlearea.js', true), 'scripts');

    cout('<div class="std_block">');

    cout('<div class="lms_management">');
    cout('<div id="menu_area" class="area"></div>');
    cout('<div id="left_area" class="area"></div>');
    cout('<div id="tabs_area" class="area"></div>');
    cout('<div id="right_area" class="area"></div>');
    cout('</div>');

    cout('</div>');

    $script = 'YAHOO.util.Event.onDOMReady(function() {
            var blocks = ["block_1", "block_2", "block_3", "block_4"];
            var o = new BlockList("left_area", blocks);
        });';
    cout('<script type="text/javascript">' . $script . '</script>', 'scripts');
}

/**
 * Dispatching.
 **/
function MiddleAreaDispatch($op)
{
    if (isset($_POST['cancelselector'])) {
        $op = 'view_area';
    }

    switch ($op) {
        case 'select_permission':
                select_permission();

            break;
        case 'switch_active':
                switch_active();

            break;
        case 'select_menu_permission':
                select_menu_permission();

            break;
        case 'switch_menu_active':
                switch_menu_active();

            break;
        case 'set_home':
            set_home_page();

            // no break
        case 'view_area':
        default:
                //view_area();
                view_area();

            break;
    }
}
