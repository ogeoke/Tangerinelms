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

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    exit("You can't access");
}

require_once _lms_ . '/lib/lib.levels.php';
require_once _lms_ . '/lib/lib.forum_ui.php'; // shared 1Gov forum renderers (also used by the Community forum)

/**
 * Audit helper for forum events not covered by the legacy activity log calls (status changes, access, moves...).
 */
function forumAuditEvent($action, $summary, $eventType, $resourceType, $id, $name = null, array $context = [])
{
    $event = [
        'summary' => $summary,
        'event_type' => $eventType,
        'category' => 'forum',
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource($resourceType, $id, $name !== null ? stripslashes(strip_tags((string) $name)) : null),
        'context' => $context,
    ];
    if ($course = \Tangerine365\lib\Audit\AuditLog::currentCourse()) {
        $event['related'] = [$course];
        $event['related_label'] = 'Course';
    }
    \Tangerine365\lib\Audit\AuditLog::record($action, $event);
}

function loadUnreaded()
{
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $id_course = $session->get('idCourse');

    $unreadedForum = $session->get('unreaded_forum');

    if ($unreadedForum && !isset($unreadedForum[$id_course])) {
        $session->remove('unreaded_forum');
        $session->save();
        $unreadedForum = [];
        //-find last access---------------------------------------------------------------
        $no_entry = false;
        $reLast = sql_query("SELECT UNIX_TIMESTAMP(last_access) FROM %lms_forum_timing
		WHERE idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND idCourse = '" . $id_course . "'");
        if (sql_num_rows($reLast)) {
            [$last_forum_access_time] = sql_fetch_row($reLast);
        } else {
            $last_forum_access_time = 0;
            $no_entry = true;
        }
        $unreaded = [];
        $reUnreaded = sql_query("
		SELECT t.idThread, t.idForum, m.generator, COUNT(m.idMessage)
		FROM %lms_forumthread AS t JOIN %lms_forummessage AS m ON t.idThread = m.idThread
		WHERE m.author <> '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND UNIX_TIMESTAMP(m.posted) >= '" . $last_forum_access_time . "'
		GROUP BY t.idThread, t.idForum, m.generator");

        while (list($id_thread, $id_forum, $is_generator, $how_much_mess) = sql_fetch_row($reUnreaded)) {
            $how_much_mess = (int) $how_much_mess;
            if ($is_generator) {
                if (isset($unreaded[$id_forum]['new_thread'])) {
                    $unreaded[$id_forum][$id_thread] = 'new_thread';
                } else {
                    $unreaded[$id_forum][$id_thread] = 'new_thread';
                }
            } else {
                if (isset($unreaded[$id_forum][$id_thread])) {
                    $unreaded[$id_forum][$id_thread] += $how_much_mess;
                } else {
                    $unreaded[$id_forum][$id_thread] = $how_much_mess;
                }
            }
        }

        $unreadedForum[$id_course] = $unreaded;
        $session->set('unreaded_forum', $unreadedForum);
        $session->save();
        //-set as now the last forum access------------------------------------------------
        if ($no_entry) {
            sql_query("INSERT INTO " . $GLOBALS['prefix_lms'] . "_forum_timing (last_access, idUser, idCourse)
           VALUES (GETDATE(), '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "', '" . $id_course . "')");
        } else {
            sql_query("
			UPDATE %lms_forum_timing
			SET  last_access = NOW()
			WHERE idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND idCourse = '" . $id_course . "'");
        }
        //reset the number of unread messages of the user
        sql_query("UPDATE %lms_courseuser SET  new_forum_post = 0
	    WHERE idUser = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND idCourse = '" . $id_course . "'");
    }
}

function forum()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::CreateInstance('forum');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $mod_perm = checkPerm('mod', true);
    $moderate = checkPerm('moderate', true);
    $base_link = 'index.php?modname=forum&amp;op=forum';
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $idCourse = $session->get('idCourse');
    $unreadedForum = $session->get('unreaded_forum');
    // Find and set unreaded message
    loadUnreaded();

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), '', $lang->def('_ELEFORUM'), use1GovBranding() ? 'table-hover align-middle' : '');
    $tb->initNavBar('ini', 'link');
    $tb->setLink($base_link);

    $ini = $tb->getSelectedElement();

    // Construct query for forum display
    if ($mod_perm) {
        $query_view_forum = '
		SELECT f.idForum, f.title, f.description, f.num_thread, f.num_post, f.locked, f.emoticons
		FROM ' . $GLOBALS['prefix_lms'] . "_forum AS f
		WHERE f.idCourse = '" . (int) $idCourse . "'
		ORDER BY f.sequence
		OFFSET $ini ROWS FETCH NEXT " . Tangerine365\lib\Get::sett('visuItem'). " ROWS ONLY ";

        $query_num_view = '
		SELECT COUNT(*) FROM ' . $GLOBALS['prefix_lms'] . "_forum AS f
		WHERE f.idCourse = '" . (int) $idCourse . "'";
    } else {
        $acl = \Tangerine365\lib\Tangerine365::getAcl();;
        $all_user_idst = $acl->getSTGroupsST(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_user_idst[] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $query_view_forum = '
		SELECT DISTINCT f.idForum, f.title, f.description, f.num_thread, f.num_post, f.locked, f.emoticons, f.sequence
		FROM %lms_forum AS f
			LEFT JOIN ' . $GLOBALS['prefix_lms'] . "_forum_access AS fa ON f.idForum = fa.idForum
		WHERE f.idCourse = '" . (int) $idCourse . "' AND
			( fa.idMember IS NULL OR fa.idMember IN (" . implode(',', $all_user_idst) . ' )  )
		ORDER BY f.sequence ';

        $query_num_view = '
		SELECT COUNT( DISTINCT f.idForum )
		FROM %lms_forum AS f
			LEFT JOIN ' . $GLOBALS['prefix_lms'] . "_forum_access AS fa ON f.idForum = fa.idForum
		WHERE f.idCourse = '" . (int) $idCourse . "' AND
			( fa.idMember IS NULL OR fa.idMember IN (" . implode(',', $all_user_idst) . ' )  ) ';
    }

    $re_forum = sql_query($query_view_forum);
    [$tot_forum] = sql_fetch_row(sql_query($query_num_view));

    $re_last_post = sql_query('
	SELECT f.idForum, m.idThread, m.posted, m.title, m.author
	FROM %lms_forum AS f LEFT JOIN
		' . $GLOBALS['prefix_lms'] . "_forummessage AS m ON f.last_post = m.idMessage
	WHERE f.idCourse = '" . (int) $idCourse . "'");
    while (list($idF_p, $idT_p, $posted, $title_p, $id_a) = sql_fetch_row($re_last_post)) {
        if ($posted !== null) {
            $last_post[$idF_p]['info'] = Format::date($posted) . '<br />' . substr(strip_tags($title_p), 0, 15) . ' ...';
            $last_post[$idF_p]['author'] = $id_a;
            $last_authors[] = $id_a;
        }
    }

    // find authors names
    if (isset($last_authors)) {
        $authors_names = &$acl_man->getUsers($last_authors);
    }
    // switch to one of the 2 visualization method
    if (use1GovBranding()) {
        ogCourseForumList($re_forum, (int) $tot_forum, (int) $ini, $last_post ?? [], $authors_names ?? [], (int) $idCourse, $mod_perm, $tb, $lang, $acl_man);

        return;
    }
    if (Tangerine365\lib\Get::sett('forum_as_table') == 'on') {
        // show forum list in a table -----------------------------------------
        // table header
        $type_h = ['image', '', '', 'image', 'image', ''];
        if ($mod_perm) {
            $type_h[] = 'image';
            $type_h[] = 'image';
            $type_h[] = 'image';
            $type_h[] = 'image';
            $type_h[] = 'image';
            $type_h[] = 'image';
        }
        $tb->setColsStyle($type_h);

        $cont_h = [
            //'<img src="'.getPathImage().'standard/forum.gif" title="'.$lang->def('_FREET').'" alt="'.$lang->def('_FREE').'" />',
            '<img src="' . getPathImage() . 'blank.png" title="' . $lang->def('_EMOTICONS') . '" alt="' . $lang->def('_EMOTICONS') . '" />',
            $lang->def('_TITLE'),
            $lang->def('_DESCRIPTION'),
            $lang->def('_NUMTHREAD'),
            $lang->def('_NUMPOST'),
            $lang->def('_LASTPOST'),
        ];
        if ($mod_perm) {
            $cont_h[] = '<img src="' . getPathImage() . 'standard/down.png" title="' . $lang->def('_MOVE_DOWN') . '" alt="' . $lang->def('_DOWN') . '" />';
            $cont_h[] = '<img src="' . getPathImage() . 'standard/up.png" title="' . $lang->def('_UP') . '" alt="' . $lang->def('_UP') . '" />';
            $cont_h[] = '<img src="' . getPathImage() . 'standard/moduser.png" title="' . $lang->def('_VIEW_PERMISSION') . '" alt="' . $lang->def('_VIEW_PERMISSION') . '" />';
            $cont_h[] = '<img src="' . getPathImage() . 'standard/download.png" title="' . $lang->def('_EXPORT_CSV') . '" alt="' . $lang->def('_EXPORT_CSV') . '" />';

            $cont_h[] = '<img src="' . getPathImage() . 'standard/edit.png" title="' . $lang->def('_MOD') . '" alt="' . $lang->def('_MOD') . '" />';
            $cont_h[] = '<img src="' . getPathImage() . 'standard/delete.png" title="' . $lang->def('_DEL') . '" alt="' . $lang->def('_DEL') . '" />';
        }
        $tb->addHead($cont_h);

        // table body
        $i = 1;
        while (list($idF, $title, $descr, $num_thread, $num_post, $locked, $emoticons) = sql_fetch_row($re_forum)) {
            $c_css = '';
            $mess_notread = 0;
            $thread_notread = 0;
            // NOTES: status
            if ($locked) {
                $status = '<span class="ico-sprite subs_locked"><span>' . Lang::t('_LOCKED', 'forum') . '</span></span>';
            } elseif ($unreadedForum && isset($unreadedForum[$idCourse][$idF])) {
                if (isset($unreadedForum[$idCourse][$idF]) && is_array($unreadedForum[$idCourse][$idF])) {
                    foreach ($unreadedForum[$idCourse][$idF] as $k => $n_mess) {
                        if ($n_mess != 'new_thread') {
                            $mess_notread += $n_mess;
                        } else {
                            ++$thread_notread;
                        }
                    }
                }
                if ($mess_notread > 0 || $thread_notread > 0) {
                    $status = '<img src="' . getPathImage() . 'standard/msg_unread.png" alt="' . $lang->def('_UNREAD') . '" />';
                    $c_css = ' class="text_bold"';
                } else {
                    $status = '';
                }
            } else {
                $status = '';
            }

            if (strpos($emoticons, '.gif') !== false) {
                $emoticon_img = '<img src="' . getPathImage() . 'emoticons/' . $emoticons . '" title="' . $lang->def('_EMOTICONS') . '" alt="' . $lang->def('_EMOTICONS') . '" />';
            } else {
                $emoticon_img = '<span class="emoticon emo-' . $emoticons . '"><span></span></span>';
            }
            $descr = stripslashes($descr);
            // NOTES: other content
            $content = [
                $emoticon_img,
                '<a' . $c_css . ' href="index.php?modname=forum&amp;op=thread&amp;idForum=' . $idF . '">' . $status . ' ' . $title . '</a>',
                $descr,
                $num_thread . ($thread_notread ? '<div class="forum_notread">' . $thread_notread . ' ' . $lang->def('_ADD') . '</div>' : ''),
                $num_post . ($mess_notread ? '<div class="forum_notread">' . $mess_notread . ' ' . $lang->def('_ADD') . '</div>' : ''), ];
            if (isset($last_post[$idF])) {
                $author = $last_post[$idF]['author'];
                $content[] = $last_post[$idF]['info'] . ' ( ' . $lang->def('_BY') . ': <span class="mess_author">'
                    . (isset($authors_names[$author])
                        ? ($authors_names[$author][ACL_INFO_LASTNAME] . $authors_names[$author][ACL_INFO_FIRSTNAME] == ''
                            ? $acl_man->relativeId($authors_names[$author][ACL_INFO_USERID])
                            : $authors_names[$author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$author][ACL_INFO_FIRSTNAME])
                        : $lang->def('_UNKNOWN_AUTHOR')
                    ) . '</span> )';
            } else {
                $content[] = $lang->def('_NONE');
            }
            // NOTES: mod and perm
            if ($mod_perm) {
                if ($i != $tot_forum) {
                    $content[] = '<a href="index.php?modname=forum&amp;op=downforum&amp;idForum=' . $idF . '">
					<img src="' . getPathImage() . 'standard/down.png" title="' . $lang->def('_MOVE_DOWN') . '" alt="' . $lang->def('_DOWN') . '" /></a>';
                } else {
                    $content[] = '';
                }

                if ($i != 1) {
                    $content[] = '<a href="index.php?modname=forum&amp;op=moveupforum&amp;idForum=' . $idF . '">
					<img src="' . getPathImage() . 'standard/up.png" title="' . $lang->def('_UP') . '" alt="' . $lang->def('_UP') . '" /></a>';
                } else {
                    $content[] = '';
                }

                $content[] = '<a href="index.php?modname=forum&amp;op=modforumaccess&amp;idForum=' . $idF . '&amp;load=1">
					<img src="' . getPathImage() . 'standard/moduser.png" title="' . $lang->def('_VIEW_PERMISSION') . '" alt="' . $lang->def('_VIEW_PERMISSION') . '" /></a>';
                $content[] = '<a href="index.php?modname=forum&amp;op=export&amp;idForum=' . $idF . '" ' .
                    'title="' . $lang->def('_EXPORT_CSV') . ' : ' . strip_tags($title) . '">
					<img src="' . getPathImage() . 'standard/download.png" alt="' . $lang->def('_DEL') . '" /></a>';

                $content[] = '<a href="index.php?modname=forum&amp;op=modforum&amp;idForum=' . $idF . '">
					<img src="' . getPathImage() . 'standard/edit.png" title="' . $lang->def('_MOD') . '" alt="' . $lang->def('_MOD') . '" /></a>';
                $content[] = '<a href="index.php?modname=forum&amp;op=delforum&amp;idForum=' . $idF . '" ' .
                    'title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '">
					<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" /></a>';
            }
            $tb->addBody($content);
            ++$i;
        }
        if ($mod_perm) {
            $tb->addActionAdd('<div><a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=addforum"><span><i data-lucide="pencil"></i>'
                . $lang->def('_ADDFORUM') . '</span></a></div>');

            require_once _base_ . '/lib/lib.dialog.php';
            setupHrefDialogBox('a[href*=delforum]');
        }

        $GLOBALS['page']->add(
            getTitleArea($lang->def('_FORUM'), 'forum')
            . '<div class="std_block">'
            . Form::openForm('search_forum', 'index.php?modname=forum&amp;op=search')
            . '<div class="quick_search_form">'
            . '<label for="search_arg">' . $lang->def('_SEARCH_LABEL') . '</label> '
            . Form::getInputTextfield('search_t',
                'search_arg',
                'search_arg',
                '',
                $lang->def('_SEARCH'), 255, '')
            . '<input class="search_b" type="submit" id="search_button" name="search_button" value="' . $lang->def('_SEARCH') . '" />'
            . '</div>'
            . Form::closeForm()
            . $tb->getTable()
            . $tb->getNavBar($ini, $tot_forum)
            . '</div>', 'content');
    } else {
        // second view styles
        $i = 1;
        $addForumButton = '';
        if ($mod_perm) {
            require_once _base_ . '/lib/lib.dialog.php';
            setupHrefDialogBox('a[href*=delforum]');
            $addForumButton = '<a class="fm-btn fm-btn-outline" href="index.php?modname=forum&amp;op=addforum">'
                . '<i data-lucide="circle-plus"></i><span>' . $lang->def('_ADDFORUM') . '</span></a>';
        }
        $GLOBALS['page']->add(
            '<div class="fm-page">'
            . '<div class="fm-head"><div class="fm-head-text"><h1 class="fm-heading">' . $lang->def('_FORUM') . '</h1>'
            . '<p class="fm-subtitle">Discuss course topics and share what you learn.</p></div>'
            . $addForumButton . '</div>'
            . Form::openForm('search_forum', 'index.php?modname=forum&amp;op=search')
            . '<div class="quick_search_form fm-find">'
            . '<label for="search_arg">Find topic</label>'
            . '<div class="fm-find-field"><i data-lucide="search"></i>'
            . Form::getInputTextfield('search_t',
                'search_arg',
                'search_arg',
                '',
                'Search forums', 255, '')
            . '</div>'
            . '<input class="search_b" type="submit" id="search_button" name="search_button" value="' . $lang->def('_SEARCH') . '" />'
            . '</div>'
            . Form::closeForm()
            . '<div class="fm-list">', 'content');

        while (list($idF, $title, $descr, $num_thread, $num_post, $locked, $emoticons) = sql_fetch_row($re_forum)) {
            $c_css = '';
            $thread_notread = 0;
            $mess_notread = 0;
            // NOTES: status
            if ($locked) {
                $status = '<span><i data-lucide="lock"></i><span>' . Lang::t('_LOCKED', 'forum') . '</span></span>';
            } elseif (isset($unreadedForum[$idCourse][$idF])) {
                if (isset($unreadedForum[$idCourse][$idF]) && is_array($unreadedForum[$idCourse][$idF])) {
                    foreach ($unreadedForum[$idCourse][$idF] as $k => $n_mess) {
                        if ($n_mess != 'new_thread') {
                            $mess_notread += $n_mess;
                        } else {
                            ++$thread_notread;
                        }
                    }
                }
                if ($mess_notread > 0 || $thread_notread > 0) {
                    $status = '<span><i data-lucide="mail"></i></span>';
                    $c_css = ' class="text_bold"';
                } else {
                    $status = '';
                }
            } else {
                $status = '';
            }

            $emoticonImg= !empty($emoticons) ? '<img src="' . getPathImage() . 'emoticons/' . $emoticons . '.gif" title="' . $lang->def('_EMOTICONS') . '" alt="' . $lang->def('_EMOTICONS') . '" />' : '';
            $descr = stripslashes($descr);
            $lastPostHtml = '';
            if (isset($last_post[$idF])) {
                $author = $last_post[$idF]['author'];
                $lastPostHtml = '<p class="fm-lastpost forum_lastpost">' . $lang->def('_LASTPOST') . ' : ' . $last_post[$idF]['info'] . ' ( ' . $lang->def('_BY') . ': <span class="mess_author">'
                    . (isset($authors_names[$author])
                        ? ($authors_names[$author][ACL_INFO_LASTNAME] . $authors_names[$author][ACL_INFO_FIRSTNAME] == ''
                            ? $acl_man->relativeId($authors_names[$author][ACL_INFO_USERID])
                            : $authors_names[$author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$author][ACL_INFO_FIRSTNAME])
                        : $lang->def('_UNKNOWN_AUTHOR')
                    ) . '</span> )</p>';
            }

            $actions = '';
            if ($mod_perm) {
                $actions .= '<div class="fm-actions">';
                if ($i != $tot_forum) {
                    $actions .= '<a class="fm-icon-link" href="index.php?modname=forum&amp;op=downforum&amp;idForum=' . $idF . '" title="' . $lang->def('_MOVE_DOWN') . '" aria-label="' . $lang->def('_MOVE_DOWN') . '"><i data-lucide="arrow-down"></i></a>';
                }
                if ($i != 1) {
                    $actions .= '<a class="fm-icon-link" href="index.php?modname=forum&amp;op=moveupforum&amp;idForum=' . $idF . '" title="' . $lang->def('_UP') . '" aria-label="' . $lang->def('_UP') . '"><i data-lucide="arrow-up"></i></a>';
                }
                $actions .= '<a class="fm-icon-link" href="index.php?modname=forum&amp;op=modforumaccess&amp;idForum=' . $idF . '&amp;load=1" title="' . $lang->def('_VIEW_PERMISSION') . '" aria-label="' . $lang->def('_VIEW_PERMISSION') . '"><i data-lucide="user"></i></a>'
                    . '<a class="fm-icon-link" href="index.php?modname=forum&amp;op=export&amp;idForum=' . $idF . '" title="' . $lang->def('_EXPORT_CSV') . ': ' . strip_tags($title) . '" aria-label="' . $lang->def('_EXPORT_CSV') . '"><i data-lucide="file-spreadsheet"></i></a>'
                    . '<span class="fm-sep"></span>'
                    . '<a class="fm-text-link" href="index.php?modname=forum&amp;op=modforum&amp;idForum=' . $idF . '"><i data-lucide="pencil"></i><span>' . $lang->def('_MOD') . '</span></a>'
                    . '<span class="fm-sep"></span>'
                    . '<a class="fm-text-link fm-danger" href="index.php?modname=forum&amp;op=delforum&amp;idForum=' . $idF . '" title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '"><i data-lucide="trash-2"></i><span>' . $lang->def('_DEL') . '</span></a>'
                    . '</div>';
            }

            $GLOBALS['page']->add(
                '<article class="fm-card forum_table">'
                . '<header class="fm-card-head forum_header">'
                . '<h2 class="fm-card-title forum_title">' . $status . $emoticonImg
                . '<a' . $c_css . ' href="index.php?modname=forum&amp;op=thread&amp;idForum=' . $idF . '">' . $title . '</a></h2>'
                . '<div class="fm-counts">'
                . '<span>' . $num_thread . ' <span class="fm-count-label">' . $lang->def('_NUMTHREAD') . '</span>'
                . ($thread_notread ? '<span class="forum_notread">' . $thread_notread . ' ' . $lang->def('_UNREAD') . '</span>' : '') . '</span>'
                . '<span>' . $num_post . ' <span class="fm-count-label">' . $lang->def('_NUMPOST') . '</span>'
                . ($mess_notread ? '<span class="forum_notread">' . $mess_notread . ' ' . $lang->def('_UNREAD') . '</span>' : '') . '</span>'
                . '</div></header>'
                . '<div class="fm-card-body">' . $descr . '</div>'
                . $lastPostHtml
                . $actions
                . '</article>', 'content');
            ++$i;
        }
        // if ($mod_perm) {
        //     require_once _base_ . '/lib/lib.dialog.php';
        //     setupHrefDialogBox('a[href*=delforum]');
        //     $GLOBALS['page']->add(
        //         '<div >'
        //         . '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=addforum"><span> <i data-lucide="pencil" class="me-2"></i>'
        //         . $lang->def('_ADDFORUM')
        //         . '</span></a>'
        //         . '</div>', 'content'
        //     );
        // }
        $GLOBALS['page']->add(
            '</div>'
            . $tb->getNavBar($ini, $tot_forum)
            . '</div>', 'content');
    }
}

//---------------------------------------------------------------------------//

function addforum()
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum');

    if (use1GovBranding()) {
        // 1Gov: same form (addforumform -> insforum) and field names as below
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => 'Add a forum',
            'subtitle' => 'A discussion space for the people taking this course.',
            'crumbs' => [],
            'formId' => 'addforumform',
            'action' => 'index.php?modname=forum&amp;op=insforum',
            'subject' => ['Forum name', '', ''],
            'text' => ['Description', 'description', '', ''],
            'options' => [['all_threads_private', 'Make all discussions private', 'Only the author and the course staff can read each discussion.', false]],
            'submit' => ['insforum', 'Create forum'],
        ]), 'content');

        return;
    }
    $default = 'blank';
    $onchange = "onchange=\"if(document.images) document.images['forum_icon'].src='" . getPathImage() . 'emoticons/' . "'+this.options[this.selectedIndex].value;\"";

    $GLOBALS['page']->add(
        getTitleArea($lang->def('_FORUM'), 'forum')
        . '<div class="std_block frm-page">'
        . getBackUi('index.php?modname=forum&amp;op=forum', $lang->def('_BACK'))
        . Form::openForm('addforumform', 'index.php?modname=forum&amp;op=insforum')
        . Form::openElementSpace()
        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255)
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description')
        . Form::openFormLine()
        //.Form::getLabel('emoticons', $lang->def('_EMOTICONS'))
        //.'<select class="dropdown" id="emoticons" name="emoticons" '.$onchange.'>'
        . Form::getCheckbox(Lang::t('_ALL_THREADS_PRIVATE'), 'all_threads_private', 'all_threads_private', 1), 'content');
        // . '<div id="emoticon_menu_box">
		// <input type="button" id="emoticon_btn" name="emoticon_btn" value="' . $lang->def('_EMOTICONS') . '">
		// </div>'
        //. Form::getCheckbox (Lang::t ('_ALL_THREADS_PRIVATE') , 'all_threads_private' , 'all_threads_private' , 1)
        // commented because of #14540 - REMOVE MAX THREAD OPTION
//        . Form::getTextfield (Lang::t ('_MAX_THREADS_PER_USER') , 'max_threads_per_user' , 'max_threads_per_user' , Lang::t ('_MAX_THREADS_PER_USER') , '' , '' , '' , '' , 'number')
        // . '<select class="dropdown" style="display: none;" id="emoticons" name="emoticons">', 'content');

    /*$templ = dir(getPathImage().'emoticons/');
    while($elem = $templ->read()) {

        if(strpos($elem, '.gif') !== false) {
            $GLOBALS['page']->add(
                '<option value="'.$elem.'" class="option_with_image" style="background-image: url(\''.getPathImage().'emoticons/'.$elem.'\');"'
                .( $elem == $default ? ' selected="selected"' : '' )
                .'>'
                .$elem.'</option>'
            , 'content');
        }
    }
    closedir($templ->handle);	*/

    // Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/forum/forum.js', true, true);
    // $emoticon_items = '';
    // $emoticons_arr = getEmoticonsArr();

    // foreach ($emoticons_arr as $elem) {
    //     $emoticon_items .= '<option value="' . $elem . '" '
    //         . ($elem == $default ? ' selected="selected"' : '')
    //         . '>' . $elem . '</option>';
    // }

    // $GLOBALS['page']->add($emoticon_items, 'content');

    $GLOBALS['page']->add(
        // '</select>'
        // . '<select class="dropdown" id="emoticons_menu" name="emoticons">' . $emoticon_items . '</select>'
        Form::closeFormLine()
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('insforum', 'insforum', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
}

function insforum()
{
    checkPerm('mod');

    $lang = Tangerine365Language::createInstance('forum');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    $undo = Tangerine365\lib\Get::pReq('undo', DOTY_MIXED, false);
    $title = Tangerine365\lib\Get::pReq('title', DOTY_STRING, Lang::t('_NOTITLE'));
    $description = Tangerine365\lib\Get::pReq('description', DOTY_MIXED, '');
    $emoticons = Tangerine365\lib\Get::pReq('emoticons', DOTY_MIXED, '');
    $maxThreads = Tangerine365\lib\Get::pReq('max_threads_per_user', DOTY_INT, 0);
    $allThreadsPrivate = Tangerine365\lib\Get::pReq('all_threads_private', DOTY_INT, 0);
    $description = sql_encodeStringForDB($description);
    if ($undo !== false) {
        Util::jump_to('index.php?modname=public_forum&op=forum');
    }

    // finding sequence
    [$seq] = sql_fetch_row(sql_query('
	SELECT MAX(sequence) + 1
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . (int)$idCourse . "'"));

    $seq = MAX((int)$seq, 1);

    $ins_query = '
	INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forum
	( idCourse, title, description, num_thread, num_post, sequence, emoticons, max_threads, threads_are_private ) VALUES
	( '" . (int) $idCourse . "',
		'" . $title . "',
		" . $description . ",
        0,
        0,
		'$seq',
		'" . $emoticons . "',
		$maxThreads,
		$allThreadsPrivate)";
    if (!sql_query($ins_query)) {
        Util::jump_to('index.php?modname=forum&op=forum&result=err');
    }

    $recipients = $GLOBALS['course_descriptor']->getSubscribed();
    if (!empty($recipients)) {
        require_once _base_ . '/lib/lib.eventmanager.php';

        $msg_composer = new EventMessageComposer();

        $msg_composer->setSubjectLangText('email', '_NEW_FORUM', false);
        $msg_composer->setBodyLangText('email', '_NEW_FORUM_BODY', ['[url]' => Tangerine365\lib\Get::site_url(),
            '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
            '[title]' => $_POST['title'],
            '[text]' => $_POST['description'], ]);

        $msg_composer->setBodyLangText('sms', '_NEW_FORUM_BODY_SMS', ['[url]' => Tangerine365\lib\Get::site_url(),
            '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
            '[title]' => $_POST['title'],
            '[text]' => $_POST['description'], ]);

        createNewAlert('ForumNewCategory',
            'forum',
            'addforum',
            1,
            $lang->def('_NEW_FORUM'),
            $recipients,
            $msg_composer);
    }

    Events::trigger('core.logger.activitylog', [
        'action' => "Forum Creation",
        'details' => "Forum Created:<br>" .
        "Course ID:  $idCourse <br>".
        "Forum Name: ".$title . "<br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);

    Util::jump_to('index.php?modname=forum&op=forum&result=ok');
}

//---------------------------------------------------------------------------//

function modforum()
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum');

    $idForum = sanitizeInt($_GET['idForum'] ?? 0);
    [$title, $text, $emoticons, $maxThreads, $threadsArePrivate] = sql_fetch_row(
        sql_query("
        SELECT title, description, emoticons, max_threads, threads_are_private
        FROM {$GLOBALS['prefix_lms']}_forum
        WHERE idForum = $idForum
    ")
    );

    if (use1GovBranding()) {
        // 1Gov: same form (addforumform -> upforum), hidden idForum and field names as below
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => 'Edit forum',
            'subtitle' => html_entity_decode(strip_tags((string) $title), ENT_QUOTES),
            'crumbs' => [],
            'formId' => 'addforumform',
            'action' => 'index.php?modname=forum&amp;op=upforum',
            'hidden' => Form::getHidden('idForum', 'idForum', $idForum),
            'subject' => ['Forum name', $title, ''],
            'text' => ['Description', 'description', stripslashes((string) $text), ''],
            'options' => [['all_threads_private', 'Make all discussions private', 'Only the author and the course staff can read each discussion.', $threadsArePrivate === '1']],
            'submit' => ['insforum', 'Save changes'],
        ]), 'content');

        return;
    }
    $text = stripslashes($text);
    $onchange = "onchange=\"if(document.images) document.images['forum_icon'].src='" . getPathImage() . 'emoticons/' . "'+this.options[this.selectedIndex].value;\"";

    $GLOBALS['page']->add(
        getTitleArea($lang->def('_FORUM'), 'forum', $lang->def('_FORUM'))
        . '<div class="std_block frm-page">'
        . Form::openForm('addforumform', 'index.php?modname=forum&amp;op=upforum')
        . Form::openElementSpace()
        . Form::getHidden('idForum', 'idForum', (int) $_GET['idForum'])
        . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, $title)
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $text)
        . Form::openFormLine()
        //.Form::getLabel('emoticons', $lang->def('_EMOTICONS'))
        //.'<select class="dropdown" id="emoticons" name="emoticons" hello '.$onchange.'>'
        . Form::getCheckbox(Lang::t('_ALL_THREADS_PRIVATE'), 'all_threads_private', 'all_threads_private', 1, ($threadsArePrivate === '1' ? true : false)), 'content');
        // . '<div id="emoticon_menu_box">
		//         <input type="button" id="emoticon_btn" name="emoticon_btn" value="' . $lang->def('_EMOTICONS') . '">
		//    </div>'
        //. Form::getCheckbox (Lang::t ('_ALL_THREADS_PRIVATE') , 'all_threads_private' , 'all_threads_private' , 1 , ($threadsArePrivate === '1' ? true : false))
        //. Form::getTextfield (Lang::t ('_MAX_THREADS_PER_USER') , 'max_threads_per_user' , 'max_threads_per_user' , Lang::t ('_MAX_THREADS_PER_USER') , $maxThreads , '' , '' , '' , 'number')
        // . '<select class="dropdown" style="display: none;" id="emoticons" name="emoticons">', 'content');
    /*$templ = dir(getPathImage().'emoticons/');
    while($elem = $templ->read()) {

        if(strpos($elem, '.gif') !== false) {
            $GLOBALS['page']->add(
                '<option value="'.$elem.'" class="option_with_image" style="background-image: url(\''.getPathImage().'emoticons/'.$elem.'\');"'
                .( $elem == $emoticons ? ' selected="selected"' : '' )
                .'>'
                .$elem.'</option>'
            , 'content');
        }
    }
    closedir($templ->handle); */

    // Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/forum/forum.js', true, true);
    // $emoticon_items = '';
    // $emoticons_arr = getEmoticonsArr();

    // foreach ($emoticons_arr as $elem) {
    //     $emoticon_items .= '<option value="' . $elem . '" '
    //         . ($elem == $emoticons ? ' selected="selected"' : '')
    //         . '>' . $elem . '</option>';
    // }

    // $GLOBALS['page']->add($emoticon_items, 'content');

    $GLOBALS['page']->add(
        // '</select>'
        // . '<select class="dropdown" id="emoticons_menu" name="emoticons">' . $emoticon_items . '</select>'
        Form::closeFormLine()
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('insforum', 'insforum', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
}

function upforum()
{
    checkPerm('mod');

    $idForum = Tangerine365\lib\Get::pReq('idForum', DOTY_INT, 0);
    $undo = Tangerine365\lib\Get::pReq('undo', DOTY_MIXED, false);
    $title = Tangerine365\lib\Get::pReq('title', DOTY_STRING, Lang::t('_NOTITLE'));
    $description = Tangerine365\lib\Get::pReq('description', DOTY_MIXED, '');
    $emoticons = Tangerine365\lib\Get::pReq('emoticons', DOTY_MIXED, '');
    $maxThreads = Tangerine365\lib\Get::pReq('max_threads_per_user', DOTY_INT, 0);
    $allThreadsPrivate = Tangerine365\lib\Get::pReq('all_threads_private', DOTY_INT, 0);
    $description = sql_encodeStringForDB($description);
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    if ($undo !== false) {
        Util::jump_to('index.php?modname=public_forum&op=forum');
    }

    $idForum = sanitizeInt($_POST['idForum']);
    $idCourse = sanitizeInt($idCourse);
    $ins_query = '
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
	SET title = '" . sanitizeData($title) . "',
		description = " . $description . ",
		emoticons = '" . sanitizeData($emoticons) . "',
		max_threads = " . $maxThreads . ',
		threads_are_private = ' . $allThreadsPrivate . "
	WHERE idForum = $idForum AND idCourse = $idCourse";
    if (!sql_query($ins_query)) {
        Util::jump_to('index.php?modname=forum&op=forum&result=err');
    }
    Events::trigger('core.logger.activitylog', [
        'action' => "Forum Update",
        'details' => "Forum Updated:<br>" .
        "Course ID:  $idCourse <br>".
        "Forum Name: ".$title . "<br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);
    Util::jump_to('index.php?modname=forum&op=forum&result=ok');
}

function moveforum($idForum, $direction)
{
    checkPerm('mod');
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');

    $idForum = sanitizeInt($idForum);
    $idCourse = sanitizeInt($idCourse);

    [$seq] = sql_fetch_row(sql_query('
	SELECT sequence
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = $idForum "));

    if ($direction == 'up') {
        //move up
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = '$seq'
		WHERE idCourse = $idCourse AND sequence = '" . ($seq - 1) . "'");
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = sequence - 1
		WHERE idCourse = $idCourse AND idForum = $idForum ");
    }
    if ($direction == 'down') {
        //move down
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = '$seq'
		WHERE idCourse = $idCourse AND sequence = '" . ($seq + 1) . "'");
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = sequence + 1
		WHERE idCourse = $idCourse AND idForum = $idForum");
    }
    Util::jump_to('index.php?modname=forum&op=forum');
}

function changestatus()
{
    checkPerm('mod');
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $idCourse = sanitizeInt($idCourse);
    $idForum = sanitizeInt($_POST['idForum'] ?? null);
    [$lock] = sql_fetch_row(sql_query("
	SELECT locked FROM %lms_forum
	WHERE idForum = $idForum"));

    if ($lock == 1) {
        $new_status = 0;
    } else {
        $new_status = 1;
    }

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
	SET locked = '$new_status'
	WHERE idCourse = $idCourse AND idForum = $idForum");
    forumAuditEvent('Forum Lock Change', $new_status ? 'Forum locked' : 'Forum unlocked', 'forum.status_changed', 'forum', $idForum, null, ['Locked' => $new_status ? 'Yes' : 'No']);
    Util::jump_to("index.php?modname=forum&op=thread&idForum=$idForum");
}

//---------------------------------------------------------------------------//

function delforum()
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum');
    $id_forum = importVar('idForum', true, 0);

    [$title, $text, $seq] = sql_fetch_row(sql_query('
	SELECT title, description, sequence
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = $id_forum "));

    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=forum&op=forum');
    }
    if ((isset($_POST['confirm']) || Tangerine365\lib\Get::req('confirm', DOTY_INT, 0)) /* the no-JS confirm page posts it; same as the Community forum */) {
        $re_thread = sql_query('
		SELECT idThread
		FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
		WHERE idForum = $id_forum");
        while (list($idT) = sql_fetch_row($re_thread)) {
            if (!sql_query('
			DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
			WHERE idThread = '$idT'")
            ) {
                Util::jump_to('index.php?modname=forum&op=forum&result=err_del');
            }
            unsetNotify('thread', $idT);
        }
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
		WHERE idForum= '" . $id_forum . "'")
        ) {
            Util::jump_to('index.php?modname=forum&op=forum&result=err_del');
        }
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forum_access
		WHERE idForum='" . $id_forum . "'")
        ) {
            Util::jump_to('index.php?modname=forum&op=forum&result=err_del');
        }
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forum
		WHERE idForum='" . $id_forum . "'")
        ) {
            Util::jump_to('index.php?modname=forum&op=forum&result=err_del');
        }

        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = sequence - 1
		WHERE idForum = '" . $id_forum . "' AND sequence > '" . $seq . "'");

        unsetNotify('forum', $id_forum);
        Events::trigger('core.logger.activitylog', [
            'action' => "Forum Deletion",
            'details' => "Forum Deletion:<br>" .
            "Forum ID:  $id_forum <br>".
            "Forum Name: ".$title . "<br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
        ]);
        Util::jump_to('index.php?modname=forum&op=forum&result=ok');
    } else {
        $GLOBALS['page']->add(
            getTitleArea($lang->def('_FORUM'), 'forum', $lang->def('_FORUM'))
            . '<div class="std_block">'
            . (use1GovBranding()
                ? ogForumConfirmUi('Delete this forum?', '<p class="og-confirm__subject">' . $title . '</p>' . ($text !== '' ? '<div class="og-confirm__excerpt">' . $text . '</div>' : ''), true,
                    'index.php?modname=forum&amp;op=delforum&amp;idForum=' . (int) $_GET['idForum'] . '&amp;confirm=1', 'index.php?modname=forum&amp;op=forum',
                    'Delete forum', 'All its discussions and messages are deleted too. This cannot be undone.')
                : getDeleteUi($lang->def('_AREYOUSURE'),
                '<span class="text_bold">' . $lang->def('_TITLE') . ' :</span> ' . $title . '<br />'
                . '<span class="text_bold">' . $lang->def('_DESCRIPTION') . ' :</span> ' . $text,
                true,
                'index.php?modname=forum&amp;op=delforum&amp;idForum=' . $_GET['idForum'] . '&amp;confirm=1',
                'index.php?modname=forum&amp;op=forum'))
            . '</div>', 'content');
    }
}

//---------------------------------------------------------------------------//

function modforumaccess()
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.userselector.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $out = &$GLOBALS['page'];
    $id_forum = importVar('idForum', true, 0);
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $aclManager = new Tangerine365ACLManager();
    $user_select = new UserSelector();
    $user_select->show_user_selector = true;
    $user_select->show_group_selector = true;
    $user_select->show_orgchart_selector = false;
    $user_select->show_fncrole_selector = false;
    $user_select->learning_filter = 'course';

    $user_select->nFields = 0;

    if (isset($_POST['cancelselector'])) {
        Util::jump_to('index.php?modname=forum&amp;op=forum');
    }
    if (isset($_POST['okselector'])) {
        $user_selected = $user_select->getSelection($_POST);

        $query_reader = '
		SELECT idMember
		FROM ' . $GLOBALS['prefix_lms'] . "_forum_access
		WHERE idForum = '" . $id_forum . "'";
        $re_reader = sql_query($query_reader);
        $old_users = [];
        while (list($id_user) = sql_fetch_row($re_reader)) {
            $old_users[] = $id_user;
        }
        $add_reader = array_diff($user_selected, $old_users);
        $del_reader = array_diff($old_users, $user_selected);

        if (is_array($add_reader)) {
            foreach ($add_reader as $idst) {
                $query_insert = '
				INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forum_access
				( idForum, idMember ) VALUES
				( 	'" . $id_forum . "',
					'" . $idst . "' )";
                sql_query($query_insert);
            }
        }
        if (is_array($del_reader)) {
            foreach ($del_reader as $idst) {
                $query_delete = '
				DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forum_access
				WHERE idForum = '" . $id_forum . "' AND idMember = '" . $idst . "'";
                sql_query($query_delete);
            }
        }
        forumAuditEvent('Forum Access Change', 'Forum access list updated', 'forum.access_changed', 'forum', $id_forum, null, [
            'Users granted access' => is_array($add_reader) ? count($add_reader) : 0,
            'Users removed' => is_array($del_reader) ? count($del_reader) : 0,
        ]);
        Util::jump_to('index.php?modname=forum&amp;op=forum&amp;result=ok');
    }

    if (isset($_GET['load'])) {
        $query_reader = '
		SELECT idMember
		FROM ' . $GLOBALS['prefix_lms'] . "_forum_access
		WHERE idForum = '" . $id_forum . "'";
        $re_reader = sql_query($query_reader);
        $users = [];
        while (list($id_user) = sql_fetch_row($re_reader)) {
            $users[$id_user] = $id_user;
        }
        $user_select->resetSelection($users);
    }
    $query_forum_name = 'SELECT f.title
	FROM %lms_forum AS f
	WHERE f.idCourse = ' . (int) $idCourse . '
		AND f.idForum = ' . (int) $id_forum . ' ';
    $row = sql_fetch_row(sql_query($query_forum_name));
    $forum_name = $row[0];
    $arr_idstGroup = $aclManager->getGroupsIdstFromBasePath('/lms/course/' . (int) $idCourse . '/subscribed/');
    $user_select->setUserFilter('group', $arr_idstGroup);
    $user_select->setGroupFilter('path', '/lms/course/' . $idCourse . '/group');

    cout(getTitleArea([
            'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
            $lang->def('_FORUM_ACCESS') . ' "' . $forum_name . '" ' . $lang->def('_TO') . '',
        ], 'forum')
        . '<div class="std_block">', 'content');
    $user_select->loadSelector('index.php?modname=forum&amp;op=modforumaccess&amp;idForum=' . $id_forum,
        '',
        $lang->def('_CHOOSE_FORUM_ACCESS'),
        true);
    cout('</div>', 'content');
}

//---------------------------------------------------------------------------//

function thread()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.navbar.php';
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('forum');

    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);
    $id_forum = importVar('idForum', true, 0);
    $ord = importVar('ord');
    $jump_url = 'index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum;
    $og = use1GovBranding();
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $all_read = importVar('allread', true, 0);
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    $idEdition = $session->get('idEdition');

    if ($all_read) {
        $unreadedForum = $session->get('unreaded_forum');
        if ($unreadedForum) {
            unset($unreadedForum[$idCourse]);
        }
        $session->set('unreaded_forum', $unreadedForum);
        $session->save();
    }
    $canInsert = true;
    if ($moderate === false) {
        [$title, $threadsArePrivate, $maxThreads] = sql_fetch_row(sql_query('
	SELECT title, threads_are_private, max_threads
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . $idCourse . "' AND idForum = '" . $id_forum . "'"));

        $authorId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId();
        $query = 'SELECT COUNT(*) AS numThread FROM %lms_forumthread WHERE author=' . $authorId . ' AND idForum= ' . $id_forum;

        [$numThread] = sql_fetch_row(sql_query($query));

        $remainingThreads = ((int) $maxThreads - (int) $numThread);

        if ((int) $maxThreads > 0 && $remainingThreads - 1 > 0) {
            //'Ricorda che hai a disposizione ancora [threads] bonus-domande.'

            $remainingThreadsString = str_replace('[threads]', $remainingThreads, Lang::t('_PUBLIC_FORUM_REMAINING_THREADS_MAYOR_ZERO', 'forum'));
        } elseif ($remainingThreads - 1 === 0) {
            //Dopo l'apertura di questa discussione, hai terminato i bonus-domanda.
            $remainingThreadsString = Lang::t('_PUBLIC_FORUM_REMAINING_THREADS_LAST', 'forum');
        } elseif ((int) $maxThreads === 0) {
            $canInsert = true;
        } else {
            //Hai esasurito i tuoi bonus-domande. Per ulteriori informazioni consulta il documento "7 Passi"
            $remainingThreadsString = Lang::t('_PUBLIC_FORUM_REMAINING_THREADS_EQUALS_ZERO', 'forum');
            $canInsert = false;
        }
    }

    [$title, $tot_thread, $locked_f] = sql_fetch_row(sql_query('
	SELECT title, num_thread, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . (int)$idCourse . "' AND idForum = '$id_forum'"));
    if ($og) {
        // forum.num_thread is NULL for forums created here: count the discussions so the pager is right
        [$tot_thread] = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_forumthread WHERE idForum = ' . (int) $id_forum
            . ($idEdition ? ' AND id_edition = ' . (int) $idEdition : '')));
    }

    $nav_bar = new NavBar('ini', Tangerine365\lib\Get::sett('visuItem'), $tot_thread, 'link');
    $ini = $nav_bar->getSelectedElement();
    $ini_page = $nav_bar->getSelectedPage();
    $nav_bar->setLink($jump_url . '&amp;ord=' . $ord);

    $query_thread = '
	SELECT t.idThread, t.author AS thread_author, t.posted, t.title, t.num_post, t.num_view, t.locked, t.erased, t.rilevantForum, t.privateThread
	FROM %lms_forumthread AS t LEFT JOIN
			' . $GLOBALS['prefix_lms'] . "_forummessage AS m ON ( t.last_post = m.idMessage )
	WHERE t.idForum = '$id_forum'";

    if ($idEdition) {
        $query_thread .= " AND id_edition = '" . $idEdition . "'";
    }

    $query_thread .= ' ORDER BY t.rilevantForum DESC ';
    switch ($ord) {
        case 'obji':
            $query_thread .= ' , t.title DESC ';
            break;
        case 'obj':
            $query_thread .= ' , t.title ';
            break;
        case 'authi':
            $query_thread .= ' , t.author DESC ';
            break;
        case 'auth':
            $query_thread .= ' , t.author ';
            break;
        case 'posti':
            $query_thread .= ' , m.posted ';
            break;
        case 'post':
        default:
            $ord = 'post';
            $query_thread .= ' , m.posted DESC ';
            break;
    }
    $query_thread .= " LIMIT $ini, " . Tangerine365\lib\Get::sett('visuItem');
    $re_thread = sql_query($query_thread);

    $re_last_post = sql_query('
	SELECT m.idThread, t.author AS thread_author, m.posted, m.title, m.author  AS mess_author, m.generator
	FROM %lms_forumthread AS t LEFT JOIN
		' . $GLOBALS['prefix_lms'] . "_forummessage AS m ON ( t.last_post = m.idMessage )
	WHERE t.idForum = '" . $id_forum . "'");
    while (list($idT_p, $id_ta, $posted, $title_p, $id_a, $is_gener) = sql_fetch_row($re_last_post)) {
        $last_authors[$id_ta] = $id_ta;
        if ($posted !== null) {
            $last_post[$idT_p]['info'] = Format::date($posted) . '<br />' . substr(strip_tags($title_p), 0, 15) . ' ...';
            $last_post[$idT_p]['author'] = $id_a;
            $last_post[$idT_p]['posted'] = $posted;
            $last_post[$idT_p]['title'] = $title_p;
            $last_authors[$id_a] = $id_a;
        }
    }
    if (isset($last_authors)) {
        $authors_names = &$acl_man->getUsers($last_authors);
    }
    $page_title = [
        'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
        $title,
    ];
    if (!$og) $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . Form::openForm('search_forum', 'index.php?modname=forum&amp;op=search&amp;idForum=' . $id_forum)
        . '<div class="quick_search_form">'
        . '<label for="search_arg">' . $lang->def('_SEARCH_LABEL') . '</label> '
        . Form::getInputTextfield('search_t',
            'search_arg',
            'search_arg',
            '',
            $lang->def('_SEARCH'), 255, '')
        . '<input class="search_b" type="submit" id="search_button" name="search_button" value="' . $lang->def('_SEARCH') . '" />'
        . '</div>'
        . Form::closeForm(), 'content');

    $tb = $og
        ? new Table(Tangerine365\lib\Get::sett('visuItem'), '', $lang->def('_THRAD_SUMMARY'), 'table-hover align-middle')
        : new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_THREAD_CAPTION'), $lang->def('_THRAD_SUMMARY'));

    $img_up = '<img src="' . getPathImage() . 'standard/ord_asc.png" alt="' . $lang->def('_ORD_ASC') . '" />';
    $img_down = '<img src="' . getPathImage() . 'standard/ord_desc.png" alt="' . $lang->def('_ORD_DESC') . '" />';

    $cont_h = [
        '<img src="' . getPathImage() . 'standard/msg_read.png" title="' . $lang->def('_FREET') . '" alt="' . $lang->def('_FREE') . '" />',
        '<a href="' . $jump_url . '&amp;ord=' . ($ord == 'obj' ? 'obji' : 'obj') . '" title="' . $lang->def('_ORDER_BY') . '">'
        . ($ord == 'obj' ? $img_up : ($ord == 'obji' ? $img_down : '')) . $lang->def('_THREAD') . '</a>',
        $lang->def('_NUMREPLY'),
        '<a href="' . $jump_url . '&amp;ord=' . ($ord == 'auth' ? 'authi' : 'auth') . '" title="' . $lang->def('_ORDER_BY') . '">'
        . ($ord == 'auth' ? $img_up : ($ord == 'authi' ? $img_down : '')) . $lang->def('_AUTHOR') . '</a>',
        $lang->def('_NUMVIEW'),
        //$lang->def('_DATE'),
        '<a href="' . $jump_url . '&amp;ord=' . ($ord == 'post' ? 'posti' : 'post') . '" title="' . $lang->def('_ORDER_BY') . '">'
        . ($ord == 'post' ? $img_up : ($ord == 'posti' ? $img_down : '')) . $lang->def('_LASTPOST') . '</a>',
    ];
    $type_h = ['image', '', 'align_center', 'align_center', 'image',
        //'align_center',
        'align_center', ];
    if ($mod_perm) {
        $cont_h[] = '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" title="' . $lang->def('_MOD') . '" />';
        $type_h[] = 'image';
        $cont_h[] = '<img src="' . getPathImage() . 'standard/move.png" alt="' . $lang->def('_MOVE') . '" title="' . $lang->def('_MOVE') . '" />';
        $type_h[] = 'image';
        $cont_h[] = '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" title="' . $lang->def('_DEL') . '" />';
        $type_h[] = 'image';
    }
    if ($og) {
        $og_sort = static function ($key, $label) use ($jump_url, $ord) {
            $on = $ord === $key || $ord === $key . 'i';

            return '<a href="' . $jump_url . '&amp;ord=' . ($ord === $key ? $key . 'i' : $key) . '" title="Sort by ' . $label . '">' . $label
                . ($on ? ' <i data-lucide="' . (in_array($ord, ['obj', 'auth', 'posti'], true) ? 'arrow-up' : 'arrow-down') . '" aria-hidden="true"></i>' : '') . '</a>';
        };
        $cont_h = ['<span class="screenreader">Status</span>', $og_sort('obj', 'Discussion'), 'Replies', 'Views', $og_sort('post', 'Last message')];
        $type_h = ['image', '', 'align_center', 'align_center', ''];
        if ($mod_perm) {
            $cont_h[] = 'Actions';
            $type_h[] = 'image';
        }
        $og_shown = 0;
    }
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);

    $currentUserId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId();

    while (list($idT, $t_author, $posted, $title, $num_post, $num_view, $locked, $erased, $important, $isPrivate) = sql_fetch_row($re_thread)) {
        $arr_levels_id = array_flip($acl_man->getAdminLevels());
        $arr_levels_idst = array_keys($arr_levels_id);

        $level_st = array_intersect($arr_levels_idst, []);
        if (count($level_st) == 0) {
            $user_level = false;
        }

        $lvl = current($level_st);

        $query = 'SELECT idst FROM %adm_group_members WHERE idstMember=' . (int) $t_author . ' AND idst IN (' . implode(',', $arr_levels_idst) . ')';

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            [$lvl] = sql_fetch_row($res);
        }

        if (isset($arr_levels_id[$lvl])) {
            $user_level = $arr_levels_id[$lvl];
        } else {
            $user_level = array_search(ADMIN_GROUP_USER, $arr_levels_id);
        }

        $authorIsAdmin = ($user_level === ADMIN_GROUP_GODADMIN || $user_level === ADMIN_GROUP_ADMIN);

        if ((int) $isPrivate === 0 || ((int) $isPrivate === 1 && ($t_author === $currentUserId || $authorIsAdmin) || $moderate)) {
            $msg_for_page = Tangerine365\lib\Get::sett('visuItem');
            $unreadedForum = $session->get('unreaded_forum');

            if (isset($unreadedForum[$idCourse][$id_forum][$idT]) && $unreadedForum[$idCourse][$id_forum][$idT] != 'new_thread') {
                $unread_message = $unreadedForum[$idCourse][$id_forum][$idT];
                $first_unread_message = $num_post - $unread_message + 2;
                if ($first_unread_message % $msg_for_page) {
                    $ini_unread = ($first_unread_message - ($first_unread_message % $msg_for_page)) / $msg_for_page + 1;
                } else {
                    $ini_unread = $first_unread_message / $msg_for_page;
                }
                $first_unread_message_in_page = $first_unread_message % $msg_for_page;
            } else {
                $first_unread_message_in_page = 1;
                $ini_unread = 1;
            }

            if ((($num_post + 1) % $msg_for_page)) {
                $number_of_pages = (($num_post + 1) - (($num_post + 1) % $msg_for_page)) / $msg_for_page + 1;
            } else {
                $number_of_pages = ($num_post + 1) / $msg_for_page;
            }

            $c_css = '';
            // thread author
            $t_author = (isset($authors_names[$t_author])
                ? ($authors_names[$t_author][ACL_INFO_LASTNAME] . $authors_names[$t_author][ACL_INFO_FIRSTNAME] == '' ?
                    $acl_man->relativeId($authors_names[$t_author][ACL_INFO_USERID]) :
                    $authors_names[$t_author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$t_author][ACL_INFO_FIRSTNAME])
                : $lang->def('_UNKNOWN_AUTHOR'));

            // last post author
            if (isset($last_post[$idT])) {
                $author = $last_post[$idT]['author'];
                $last_mess_write = $last_post[$idT]['info'] . ' ( ' . $lang->def('_BY') . ': <span class="mess_author">'
                    . (isset($authors_names[$author])
                        ? ($authors_names[$author][ACL_INFO_LASTNAME] . $authors_names[$author][ACL_INFO_FIRSTNAME] == '' ?
                            $acl_man->relativeId($authors_names[$author][ACL_INFO_USERID]) :
                            $authors_names[$author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$author][ACL_INFO_FIRSTNAME])
                        : $lang->def('_UNKNOWN_AUTHOR'))
                    . '</span> )';
            } else {
                $last_mess_write = $lang->def('_NONE');
            }

            $unreadedForum = $session->get('unreaded_forum');
            // status of the thread
            if ($erased) {
                $status = '<img src="' . getPathImage() . 'standard/cancel.png" alt="' . $lang->def('_FREE') . '" />';
            } elseif ($locked) {
                $status = '<span class="ico-sprite subs_locked"><span>' . Lang::t('_LOCKED', 'forum') . '</span></span>';
            } elseif (isset($unreadedForum[$idCourse][$id_forum][$idT])) {
                $status = '<img src="' . getPathImage() . 'standard/msg_unread.png" alt="' . $lang->def('_UNREAD') . '" />';
                $c_css = ' class="text_bold"';
            } else {
                $status = '<img src="' . getPathImage() . 'standard/msg_read.png" alt="' . $lang->def('_FREE') . '" />';
            }
            $content = [$status];
            $content_temp = ($erased && !$mod_perm ?
                '<div class="forumErased">' . $lang->def('_OPERATION_SUCCESSFUL') . '</div>' :
                ($important ? '<img src="' . getPathImage() . 'standard/important.png" alt="' . $lang->def('_IMPORTANT') . '" />' : '') . ' <a' . $c_css . ' href="index.php?modname=forum&amp;op=message&amp;idThread=' . $idT . '">' . $title . '</a>');

            $content_temp .= '<p class="forum_pages">';
            if ($first_unread_message_in_page != 1) {
                $content_temp .= '<a' . $c_css . ' href="index.php?modname=forum&amp;op=message&amp;idThread=' . $idT . '&amp;firstunread=' . $first_unread_message_in_page . '&amp;ini=' . $ini_unread . ($first_unread_message_in_page != 1 ? '&#firstunread' : '') . '">' . $lang->def('_FIRST_UNREAD') . '</a> ';
            }
            if ($number_of_pages > 1) {
                if ($number_of_pages > 4) {
                    $content_temp .= '( <a href="index.php?modname=forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=1">1</a> ... ';
                    $content_temp .= ' <a href="index.php?modname=forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=' . ($number_of_pages - 2) . '">' . ($number_of_pages - 2) . '</a> ';
                    $content_temp .= ' <a href="index.php?modname=forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=' . ($number_of_pages - 1) . '">' . ($number_of_pages - 1) . '</a> ';
                    $content_temp .= ' <a href="index.php?modname=forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=' . $number_of_pages . '">' . $number_of_pages . '</a> )';
                } else {
                    $content_temp .= '(';
                    for ($i = 1; $i <= $number_of_pages; ++$i) {
                        $content_temp .= ' <a href="index.php?modname=forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=' . $i . '">' . $i . '</a> ';
                    }
                    $content_temp .= ')';
                }
            }
            $content_temp .= '</p>';
            $content[] = $content_temp;

            $unreadedForum = $session->get('unreaded_forum');
            $content[] = $num_post
                . (isset($unreadedForum[$idCourse][$id_forum][$idT]) && $unreadedForum[$idCourse][$id_forum][$idT] != 'new_thread'
                    ? '<br /><span class="forum_notread">(' . $unreadedForum[$idCourse][$id_forum][$idT] . ' ' . $lang->def('_ADD') . ')</span>'
                    : (isset($unreadedForum[$idCourse][$id_forum][$idT]) && $unreadedForum[$idCourse][$id_forum][$idT] == 'new_thread'
                        ? '<br /><span class="forum_notread">(' . $lang->def('_NEW_THREAD') . ')</span>'
                        : ''));
            $content[] = $t_author;
            $content[] = $num_view;
            //$content[] = Format::date($posted);
            $content[] = $last_mess_write;
            if ($mod_perm) {
                $content[] = '<a href="index.php?modname=forum&amp;op=modthread&amp;idThread=' . $idT . '" '
                    . 'title="' . $lang->def('_MOD') . ' : ' . strip_tags($title) . '">'
                    . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . ' : ' . strip_tags($title) . '" /></a>';
                $content[] = '<a href="index.php?modname=forum&amp;op=movethread&amp;id_forum=' . $id_forum . '&amp;id_thread=' . $idT . '"><img src="' . getPathImage() . 'standard/move.png" alt="' . $lang->def('_MOVE') . '" title="' . $lang->def('_MOVE') . '" /></a>';
                $content[] = '<a href="index.php?modname=forum&amp;op=delthread&amp;idThread=' . $idT . '" '
                    . 'title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '">'
                    . '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '" /></a>';
            }
            if ($og) {
                ++$og_shown;
                $unread = $unreadedForum[$idCourse][$id_forum][$idT] ?? null;
                $og_pages = strpos($content_temp, '<p class="forum_pages">') !== false ? substr($content_temp, strpos($content_temp, '<p class="forum_pages">')) : '';
                $content = [
                    '<span class="og-forum__status' . ($unread !== null ? ' is-unread' : '') . '"><i data-lucide="'
                        . ($erased ? 'circle-x' : ($locked ? 'lock' : ($unread !== null ? 'mail' : 'message-square'))) . '" aria-hidden="true"></i></span>',
                    ($erased && !$mod_perm
                        ? '<div class="forumErased">' . $lang->def('_OPERATION_SUCCESSFUL') . '</div>'
                        : '<a class="og-forum__topic"' . $c_css . ' href="index.php?modname=forum&amp;op=message&amp;idThread=' . $idT . '">'
                            . ($important ? '<i data-lucide="pin" aria-label="' . $lang->def('_IMPORTANT') . '"></i> ' : '') . $title . '</a>')
                        . '<span class="og-forum__last-meta">' . ogForumE($t_author) . ' · ' . Format::date($posted)
                        . ((int) $isPrivate === 1 ? ' · ' . Lang::t('_PRIVATE_THREAD', 'forum') : '') . '</span>'
                        . ($unread === 'new_thread' ? '<span class="og-count__new">New discussion</span>' : '')
                        . ($og_pages !== '<p class="forum_pages"></p>' ? $og_pages : ''),
                    '<span class="og-count og-count--threads">' . (int) $num_post . '</span>'
                        . ($unread !== null && $unread !== 'new_thread' ? '<span class="og-count__new">' . (int) $unread . ' new</span>' : ''),
                    '<span class="og-count og-count--posts">' . (int) $num_view . '</span>',
                    ogForumLast('index.php?modname=forum&amp;op=message&amp;idThread=' . $idT, $last_post[$idT]['title'] ?? null, $last_post[$idT]['posted'] ?? null,
                        isset($last_post[$idT]) ? ogForumUserName($authors_names ?? [], $last_post[$idT]['author'], $acl_man) : '', 'No replies yet'),
                ];
                if ($mod_perm) {
                    $t = strip_tags($title);
                    $content[] = '<div class="og-forum__actions">'
                        . ogForumAct('index.php?modname=forum&amp;op=modthread&amp;idThread=' . $idT, 'pencil', $lang->def('_MOD') . ' : ' . $t)
                        . ogForumAct('index.php?modname=forum&amp;op=movethread&amp;id_forum=' . $id_forum . '&amp;id_thread=' . $idT, 'folder-input', $lang->def('_MOVE') . ' : ' . $t)
                        . ogForumAct('index.php?modname=forum&amp;op=delthread&amp;idThread=' . $idT, 'trash-2', $lang->def('_DEL') . ' : ' . $t, true)
                        . '</div>';
                }
            }
            $tb->addBody($content);
        }
    }

    // NOTE: If notify request register it
    require_once _adm_ . '/lib/lib.usernotifier.php';

    $can_notify = usernotifier_getUserEventStatus(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), 'ForumNewThread');

    if (isset($_GET['notify']) && $can_notify) {
        if (issetNotify('forum', $id_forum, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
            $re = unsetNotify('forum', $id_forum, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            $is_notify = !$re;
        } else {
            $re = setNotify('forum', $id_forum, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            $is_notify = $re;
        }
        if ($re) {
            $GLOBALS['page']->add(getResultUi($lang->def('_NOTIFY_CHANGE_STATUS_CORRECT')), 'content');
        } else {
            $GLOBALS['page']->add(getErrorUi($lang->def('_NOTIFY_CHANGE_STATUS_FAILED')), 'content');
        }
    } elseif ($can_notify) {
        $is_notify = issetNotify('forum', $id_forum, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    }

    $text_inner = '';
    $show_buttons = false;

    if (!$locked_f && checkPerm('write', true)) {
        $show_buttons = true;
    }

    if ($can_notify || $moderate) {
        $show_buttons = true;
    }

    if ($show_buttons) {
        $text_inner = '<div class="d-flex align-items-center gap-2" style="flex-wrap: wrap;">';

         if(!$locked_f && checkPerm('write', true)) {
            if ($canInsert) {
                $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=addthread&amp;idForum=' . $id_forum . '"><i data-lucide="pencil" class="me-5"></i><span>'
                    . $lang->def('_ADDTHREAD') . '</span></a>';
            } else {
                $text_inner .= '<div class="forum__remaining-thread"><span>' . strtoupper($remainingThreadsString) . '</span></div>';
            }
         }

         if($can_notify) {
            $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=thread&amp;notify=1&amp;idForum=' . $id_forum . '&amp;ini=' . $ini_page . '">'
                . (!$is_notify ? '<i data-lucide="send" class="me-5"></i><span>'
                    . $lang->def('_NOTIFY_ME_FORUM') . '</span>'
                    : '<i class=""></i><span>'
                    . $lang->def('_UNNOTIFY_ME_FORUM') . '</span>'
                ) . '</a>';
         }

         if ($moderate) {
            $isUnlocked = $locked_f;
            $iconName = $isUnlocked ? 'unlock' : 'lock';
            $labelText = $isUnlocked ? Lang::t('_UNLOCKFORUM', 'forum') : Lang::t('_LOCKFORUM');

            $buttonClass = $isUnlocked
                ? 'forma-button forma-button-v1'
                : 'forma-button__action forma-delete';

            $text_inner .= '<a class="' . $buttonClass . '" href="index.php?modname=forum&amp;op=modstatus&amp;idForum=' . $id_forum . '">'
                . '<span><i data-lucide="' . $iconName . '" class="me-1"></i>' . $labelText . '</span>'
                . '</a>';
        }


        $text_inner .= '</div>';
    }

    if ($og) {
        // 1Gov: the same actions in the page header, then search, then the discussions panel
        $og_actions = [];
        if ($can_notify) {
            $og_actions[] = ['label' => $lang->def($is_notify ? '_UNNOTIFY_ME_FORUM' : '_NOTIFY_ME_FORUM'), 'class' => 'btn btn-default',
                'url' => 'index.php?modname=forum&amp;op=thread&amp;notify=1&amp;idForum=' . $id_forum . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="' . ($is_notify ? 'bell-off' : 'bell') . '" aria-hidden="true"></i>'];
        }
        if ($moderate) {
            $og_actions[] = ['label' => $locked_f ? Lang::t('_UNLOCKFORUM', 'forum') : Lang::t('_LOCKFORUM', 'forum'), 'class' => 'btn btn-default og-btn-danger-outline',
                'url' => 'index.php?modname=forum&amp;op=modstatus&amp;idForum=' . $id_forum,
                'icon' => '<i data-lucide="' . ($locked_f ? 'lock-open' : 'lock') . '" aria-hidden="true"></i>'];
        }
        if (!$locked_f && checkPerm('write', true) && $canInsert) {
            $og_actions[] = ['label' => $lang->def('_ADDTHREAD'), 'url' => 'index.php?modname=forum&amp;op=addthread&amp;idForum=' . $id_forum,
                'icon' => '<i data-lucide="plus" aria-hidden="true"></i>'];
        }
        $og_unread = isset($unreadedForum[$idCourse]) && count($unreadedForum[$idCourse]);
        $GLOBALS['page']->add(
            getContentHeader(html_entity_decode(strip_tags((string) $page_title[0]), ENT_QUOTES), [], 'Course forum', $og_actions) // [0]: forum title ($title is reused by the row loop)
            . '<div class="std_block og-forum">'
            . (!empty($remainingThreadsString) ? '<p class="og-forum-form__notice' . ($canInsert ? '' : ' is-blocked') . '"><i data-lucide="info" aria-hidden="true"></i>' . ogForumE($remainingThreadsString) . '</p>' : '')
            . ($locked_f ? '<div class="og-forum__locked"><i data-lucide="lock" aria-hidden="true"></i> This forum is locked: new discussions are closed.</div>' : '')
            . ogForumSearchPanel('index.php?modname=forum&amp;op=search&amp;idForum=' . $id_forum, 'Search topics in this forum')
            . ogForumListPanel('Discussions', (int) $tot_thread . ' ' . ((int) $tot_thread === 1 ? 'discussion' : 'discussions'),
                $og_shown > 0
                    ? $tb->getTable() . $nav_bar->getNavBar($ini)
                    : ogForumEmpty('messages-square', 'No discussions yet', !$locked_f && $canInsert && checkPerm('write', true) ? 'Start the first discussion in this forum.' : 'Discussions will appear here.'),
                $og_unread ? '<a class="og-link" href="index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum . '&amp;allread=1">' . $lang->def('_ALL_THREAD_READ') . '</a>' : '')
            . '</div>', 'content');
        if ($mod_perm || $moderate) {
            require_once _base_ . '/lib/lib.dialog.php';
            setupHrefDialogBox('a[href*=delthread]');
        }

        return;
    }
    if (!empty($text_inner)) {
        $tb->addActionAdd($text_inner);
    }

    // if (!$locked_f && checkPerm('write', true)) {
    //     $text_inner .= '<div class="d-flex align-items-center gap-2" style="flex-wrap: wrap;">';

    //     if ($canInsert) {
    //         $text_inner = '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=addthread&amp;idForum=' . $id_forum . '"><i data-lucide="pencil" class="me-5"></i><span>'
    //             . $lang->def('_ADDTHREAD') . '</span></a>';
    //     } else {
    //         $text_inner .= '<div class="forum__remaining-thread"><span>' . strtoupper($remainingThreadsString) . '</span></div>';
    //     }
    //     $text_inner .= '</div>';

    // }
    // if ($mod_perm) {
    //     require_once _base_ . '/lib/lib.dialog.php';
    //     setupHrefDialogBox('a[href*=delthread]');
    // }

    // if ($can_notify) {
    //     $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=thread&amp;notify=1&amp;idForum=' . $id_forum . '&amp;ini=' . $ini_page . '" '
    //         . (!$is_notify ? '><i data-lucide="send" class="me-5"></i><span>'
    //             . $lang->def('_NOTIFY_ME_FORUM') . '</span></a> '
    //             : '><i class=""></i><span>'
    //             . $lang->def('_UNNOTIFY_ME_FORUM') . '</span></a> '
    //         ) . '';
    // }
    // if ($moderate) {
    //     $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=modstatus&amp;idForum=' . $id_forum . '" class="ico-wt-sprite ' . ($locked_f ? 'subs_unlocked' : 'subs_locked') . '">'
    //         . '<span>'
    //         . ($locked_f ? Lang::t('_UNLOCKFORUM', 'forum') : Lang::t('_LOCKFORUM'))
    //         . '</span>'
    //         . '</a>';
    // }
    // if ($moderate) {
    //     $iconName = $locked_f ? 'unlock' : 'lock';
    //     $labelText = $locked_f ? Lang::t('_UNLOCKFORUM', 'forum') : Lang::t('_LOCKFORUM');

    //     $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=modstatus&amp;idForum=' . $id_forum . '">'
    //     . '<span><i data-lucide="' . $iconName . '" class="me-1"></i>' . $labelText . '</span>'
    //     . '</a>';
    // }
    // if ($text_inner != '') {
    //     $tb->addActionAdd($text_inner);
    // }

    $GLOBALS['page']->add($nav_bar->getNavBar($ini), 'content');

    $unreadedForum = $session->get('unreaded_forum');
    //if($text_inner != '') $GLOBALS['page']->add('<div class="forum_action_top"><ul class="link_list_inline">'.$text_inner.'</ul></div>', 'content');
    if (isset($unreadedForum[$idCourse]) && count($unreadedForum[$idCourse])) {
        $GLOBALS['page']->add('<p align="right"><a href="index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;allread=1">' . $lang->def('_ALL_THREAD_READ') . '</a></p>', 'content');
    }
    $GLOBALS['page']->add($tb->getTable(), 'content');
    //if($text_inner != '') $GLOBALS['page']->add('<div class="forum_action_bottom"><ul class="link_list_inline">'.$text_inner.'</ul></div>', 'content');
    $GLOBALS['page']->add(
        $nav_bar->getNavBar($ini)
        . '</div>', 'content');
}

//---------------------------------------------------------------------------//

function addthread()
{
    checkPerm('write');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum');
    $id_forum = importVar('idForum', true, 0);
    $moderate = $moderate = checkPerm('moderate', true);
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');

    [$title, $threadsArePrivate, $maxThreads] = sql_fetch_row(sql_query('
	SELECT title, threads_are_private, max_threads
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . (int)$idCourse . "' AND idForum = '" . $id_forum . "'"));

    $canInsert = true;
    if ($moderate === false) {
        $authorId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId();
        $query = 'SELECT COUNT(*) AS numThread FROM %lms_forumthread WHERE author=' . $authorId . ' AND idForum= ' . $id_forum;

        [$numThread] = sql_fetch_row(sql_query($query));

        $remainingThreads = ((int) $maxThreads - (int) $numThread);

        if ($remainingThreads - 1 > 0) {
            //'Ricorda che hai a disposizione ancora [threads] bonus-domande.'

            $remainingThreadsString = str_replace('[threads]', $remainingThreads, Lang::t('_PUBLIC_FORUM_REMAINING_THREADS_MAYOR_ZERO', 'forum'));
        } elseif ($remainingThreads - 1 === 0) {
            //Dopo l'apertura di questa discussione, hai terminato i bonus-domanda.
            $remainingThreadsString = Lang::t('_PUBLIC_FORUM_REMAINING_THREADS_LAST', 'forum');
        } elseif ((int) $maxThreads === 0) {
            $canInsert = true;
        } else {
            //Hai esasurito i tuoi bonus-domande. Per ulteriori informazioni consulta il documento "7 Passi
            $remainingThreadsString = Lang::t('_PUBLIC_FORUM_REMAINING_THREADS_EQUALS_ZERO', 'forum');
            $canInsert = false;
        }
    }

    if (use1GovBranding()) {
        // 1Gov: same form (form_forum -> insthread), field and button names as below
        $og_notice = (false === $moderate && (int) $maxThreads > 0 && isset($remainingThreadsString))
            ? '<p class="og-forum-form__notice' . ($canInsert ? '' : ' is-blocked') . '"><i data-lucide="info" aria-hidden="true"></i>' . ogForumE($remainingThreadsString) . '</p>' : '';
        $og_back = 'index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum;
        if (!$canInsert) {
            $GLOBALS['page']->add(getContentHeader('Start a discussion', [], strip_tags((string) $title)) . '<div class="og-pform og-forum-form">' . $og_notice
                . '<a class="btn btn-default" href="' . $og_back . '">Back to the forum</a></div>', 'content');

            return;
        }
        $og_options = [];
        if (checkPerm('moderate', true) || checkPerm('mod', true)) {
            $og_options[] = ['important', 'Mark as important', 'Pinned to the top of the forum.', false];
        }
        $og_hidden = Form::getHidden('idForum', 'idForum', $id_forum);
        if ((int) $threadsArePrivate == 1) {
            $og_hidden .= Form::getHidden('private', 'private', 1);
        } else {
            $og_options[] = ['private', 'Private discussion', 'Only you and the course staff can read it.', false];
        }
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => 'Start a discussion',
            'subtitle' => 'In ' . html_entity_decode(strip_tags((string) $title), ENT_QUOTES),
            'crumbs' => [],
            'notice' => $og_notice,
            'formId' => 'form_forum',
            'action' => 'index.php?modname=forum&amp;op=insthread',
            'hidden' => $og_hidden,
            'subject' => ['Subject', '', 'Optional: the start of your message is used if you leave it empty.'],
            'text' => ['Message', 'textof', '', ''],
            'upload' => checkPerm('upload', true),
            'options' => $og_options,
            'submit' => ['post_thread', 'Post discussion'],
        ]), 'content');

        return;
    }
    $page_title = [
        'index.php?modname=forum&amp;forum' => $lang->def('_FORUM'),
        'index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum => $title,
        $lang->def('_NEW_THREAD'),
    ];
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum', $lang->def('_FORUM'))
        . '<div class="std_block fm-page fm-form-page">'
        . getBackUi('index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum, $lang->def('_BACK'))
        . ((false === $moderate && (int) $maxThreads > 0) ? '<div class="forum__remaining-thread"><span>' . strtoupper($remainingThreadsString) . '</span></div>' : ''), 'content');

    if ($canInsert) {
        $GLOBALS['page']->add(Form::openForm('form_forum', 'index.php?modname=forum&amp;op=insthread', false, false, 'multipart/form-data')
            . '<div class="fm-thread-grid"><div class="fm-panel fm-form-card">'
            . Form::openElementSpace()

            . Form::getHidden('idForum', 'idForum', $id_forum)
            . Form::getTextfield($lang->def('_SUBJECT'), 'title', 'title', 255)
            . Form::getTextarea($lang->def('_TEXTOF'), 'textof', 'textof'), 'content');
        if (checkPerm('upload', true)) {
            $GLOBALS['page']->add(Form::getFilefield($lang->def('_UPLOAD'), 'attach', 'attach'), 'content');
        }
        $is_important = 1; //array($lang->def('_NO'), $lang->def('_YES'));
        if (checkPerm('moderate', true) || checkPerm('mod', true)) {
            $GLOBALS['page']->add(Form::getCheckbox($lang->def('_IMPORTANT_THREAD'), 'important', 'important', $is_important), 'content');
        }

        if ((int) $threadsArePrivate == 1) {
            $GLOBALS['page']->add(Form::getHidden('private', 'private', 1), 'content');
        } else {
            $GLOBALS['page']->add(Form::getCheckbox(Lang::t('_PRIVATE_THREAD'), 'private', 'private', 1), 'content');
        }

        $GLOBALS['page']->add(
            Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('post_thread', 'post_thread', $lang->def('_SEND'))
            . Form::getButton('undp', 'undo', $lang->def('_UNDO'))
            . Form::closeButtonSpace()
            . '</div>'
            . '<aside class="fm-panel fm-side-card"><h3 class="fm-panel-title">' . $lang->def('_FORUM') . '</h3><p>' . $title . '</p></aside></div>'
            . Form::closeForm()
            . '</div>', 'content');
    }
}

//---------------------------------------------------------------------------//

function save_file($file)
{
    require_once _base_ . '/lib/lib.upload.php';
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $path = '/appLms/' . Tangerine365\lib\Get::sett('pathforum');

    if ($file['name'] != '') {
        $savefile = $idCourse . '_' . rand(0, 100) . '_' . time() . '_' . sanitize_filename($file['name']);
        if (!file_exists(_files_ . $path . $savefile)) {
            sl_open_fileoperations();
            if (!sl_upload($file['tmp_name'], $path . $savefile)) {
                $savefile = '';
            }
            sl_close_fileoperations();

            return $savefile;
        }
    }

    return '';
}

function delete_file($name)
{
    require_once _base_ . '/lib/lib.upload.php';

    $path = '/appLms/' . Tangerine365\lib\Get::sett('pathforum');
    if ($name != '') {
        return sl_unlink($path . $name);
    }
}

function insthread()
{
    checkPerm('write');

    $lang = Tangerine365Language::createInstance('forum');
    $id_forum = importVar('idForum', true, 0);
    $isPrivate = Tangerine365\lib\Get::pReq('private', DOTY_INT, 0);
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $idEdition = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idEdition');
    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum);
    }

    [$forum_title] = sql_fetch_row(sql_query('
	SELECT title
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . (int)$idCourse . "' AND idForum = '" . $id_forum . "'"));

    $locked = false;
    if (!checkPerm('moderate', true)) {
        $query_view_forum = '
		SELECT idMember, locked
		FROM %lms_forum AS f LEFT JOIN
				' . $GLOBALS['prefix_lms'] . "_forum_access AS fa
					ON ( f.idForum = fa.idForum )
		WHERE f.idCourse = '" . (int) $idCourse . "' AND f.idForum = '" . $id_forum . "'";
        $re_forum = sql_query($query_view_forum);
        while (list($id_m, $lock_s) = sql_fetch_row($re_forum)) {
            $locked = $lock_s;
            if ($id_m != null) {
                $members[] = $id_m;
            }
        }
    }
    $continue = false;
    if (!isset($members)) {
        $continue = true;
    } else {
        $acl = \Tangerine365\lib\Tangerine365::getAcl();;
        $all_user_idst = $acl->getSTGroupsST(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_user_idst[] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $can_access = [];
        $can_access = array_intersect($members, $all_user_idst);
        if (!empty($can_access)) {
            $continue = true;
        }
    }
    if (!$continue) {
        Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=err_cannotsee');
    }
    if ($locked) {
        Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=err_lock');
    }

    if ($_POST['title'] == '') {
        if ($_POST['textof'] != '') {
            $_POST['title'] = substr(strip_tags($_POST['textof']), 0, 50) . (strlen(strip_tags($_POST['textof'])) > 50 ? '...' : '') /* was count() on a string: TypeError on PHP 8 */;
        } else {
            $_POST['title'] = $lang->def('_NOTITLE');
        }
    }

    // Fix Vulnerability CVE-2023-46693
    $_POST['title'] = Tangerine365\lib\Get::filter($_POST['title'], DOTY_STRING);

    $now = date('Y-m-d H:i:s');
    $important = importVar('important', true, '0');
    $idEdition = !empty($idEdition) ? (int)$idEdition : "null";
    $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    $title = sanitizeData($_POST['title']);

    $ins_query = '
	INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forumthread
	( idForum, id_edition, title, author, num_post, last_post, posted, rilevantForum, privateThread )
	VALUES (
		'" . $id_forum . "',
		" . $idEdition . ",
		'" . $title . "',
		'" . $idUser . "',
		 0,
		 0,
		 '" . $now . "',
		 '" . $important . "',
		 $isPrivate)";
    if (!sql_query($ins_query)) {
        Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=err_ins');
    }
    [$id_thread] = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

    $name_file = '';
    if (($_FILES['attach']['name'] != '') && checkPerm('upload', true)) {
        $name_file = save_file($_FILES['attach']);
    }

    $textof = sql_encodeStringForDB($_POST['textof']);

    $ins_mess_query = '
	INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forummessage
	( idThread, idCourse, title, textof, author, posted, answer_tree, attach, generator )
	VALUES (
		'" . $id_thread . "',
		'" . (int) $idCourse . "',
		'" . $title . "',
		" . $textof . ",
		'" . $idUser . "',
		'" . $now . "',
		'/" . $now . "',
		'" . sanitizeData($name_file) . "',
		'1' ) ";
    if (!sql_query($ins_mess_query)) {
        sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
		WHERE idThread = '$id_thread'");
        delete_file($name_file);

        Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=err_ins2');
    }
    [$id_message] = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
	SET last_post = '$id_message'
	WHERE idThread = '$id_thread'");

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
	SET num_thread = num_thread + 1,
		num_post = num_post + 1,
		last_post = '$id_message'
	WHERE idForum = '$id_forum'");

    $course_name = $GLOBALS['course_descriptor']->getValue('name');

    addUnreadNotice($id_forum);

    // launch notify
    require_once _base_ . '/lib/lib.eventmanager.php';

    $msg_composer = new EventMessageComposer();

    $msg_composer->setSubjectLangText('email', '_SUBJECT_NOTIFY_THREAD', false);
    $msg_composer->setBodyLangText('email', '_NEW_THREAD_INSERT_IN_FORUM', ['[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
        '[forum_title]' => $forum_title,
        '[thread_title]' => $_POST['title'], ]);

    $msg_composer->setBodyLangText('sms', '_NEW_THREAD_INSERT_IN_FORUM_SMS', ['[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
        '[forum_title]' => $forum_title,
        '[thread_title]' => $_POST['title'], ]);

    launchNotify('forum', $id_forum, $lang->def('_NEW_THREAD'), $msg_composer);
    Events::trigger('core.logger.activitylog', [
        'action' => "Forum Thread Creation",
        'details' => "Forum Thread Created:<br>" .
        "Course ID:  $idCourse <br>".
        "Forum Title: $forum_title  <br>".
        "Thread Name: ".$_POST['title'] . "<br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);
    Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread);
}

//---------------------------------------------------------------------------//

function modthread()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_thread = importVar('idThread', true, 0);
    $ini = importVar('ini');

    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // retrive info about message
    $mess_query = '
	SELECT idMessage, title, textof, author
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idThread = '" . $id_thread . "' AND generator = '1'";
    [$id_message, $title, $textof, $author] = sql_fetch_row(sql_query($mess_query));

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    // Some info about forum and thread
    $thread_query = '
	SELECT idForum, rilevantForum
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    [$id_forum, $is_important] = sql_fetch_row(sql_query($thread_query));
    $forum_query = '
	SELECT title, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    [$forum_title, $locked_f] = sql_fetch_row(sql_query($forum_query));

    if (use1GovBranding()) {
        // 1Gov: same form (form_forum -> upthread) and hidden search/ini/idThread fields as below
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => 'Edit discussion',
            'subtitle' => 'In ' . html_entity_decode(strip_tags((string) $forum_title), ENT_QUOTES),
            'crumbs' => [],
            'formId' => 'form_forum',
            'action' => 'index.php?modname=forum&amp;op=upthread',
            'hidden' => Form::getHidden('search', 'search', (isset($_GET['search']) ? '1' : '0'))
                . Form::getHidden('ini', 'ini', (int) importVar('ini'))
                . Form::getHidden('idThread', 'idThread', $id_thread),
            'subject' => ['Subject', $title, ''],
            'text' => ['Message', 'textof', $textof, ''],
            'upload' => checkPerm('upload', true),
            'options' => (checkPerm('moderate', true) || checkPerm('mod', true)) ? [['important', 'Mark as important', 'Pinned to the top of the forum.', (bool) $is_important]] : [],
            'submit' => ['post_thread', 'Save changes'],
        ]), 'content');

        return;
    }
    $page_title = [
        'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
        $lang->def('_MOD'),
    ];

    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . (isset($_GET['search'])
            ? getBackUi('index.php?modname=forum&op=search&amp;ini=' . $ini, $lang->def('_BACK'))
            : getBackUi('index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum, $lang->def('_BACK'))
        )
        . Form::openForm('form_forum', 'index.php?modname=forum&amp;op=upthread', false, false, 'multipart/form-data')
        . Form::openElementSpace()

        . Form::getHidden('search', 'search', (isset($_GET['search']) ? '1' : '0'))
        . Form::getHidden('ini', 'ini', importVar('ini'))
        . Form::getHidden('idThread', 'idThread', $id_thread)
        . Form::getTextfield($lang->def('_SUBJECT'), 'title', 'title', 255, $title)
        . Form::getTextarea($lang->def('_TEXTOF'), 'textof', 'textof', $textof), 'content');
    if (checkPerm('upload', true)) {
        $GLOBALS['page']->add(Form::getFilefield($lang->def('_UPLOAD'), 'attach', 'attach'), 'content');
    }
    $important = ['No', 'Si'];
    if (checkPerm('moderate', true) || checkPerm('mod', true)) {
        $GLOBALS['page']->add(Form::getDropdown($lang->def('_IMPORTANT_THREAD'), 'important', 'important', $important, $is_important), 'content');
    }
    $GLOBALS['page']->add(
        Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('post_thread', 'post_thread', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
}

function upthread()
{
    checkPerm('view');

    $id_thread = importVar('idThread', true, 0);
    $ini = importVar('ini');
    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);

    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $lang = Tangerine365Language::createInstance('forum');

    // retrive info about message
    $mess_query = '
	SELECT idMessage, author, attach
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE  idThread = '" . $id_thread . "' AND generator = '1'";
    [$id_message, $author, $attach] = sql_fetch_row(sql_query($mess_query));
    if (isset($_POST['undo'])) {
        if ($_POST['search'] == 1) {
            Util::jump_to('index.php?modname=forum&op=search&amp;ini=' . $ini);
        } else {
            Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini);
        }
    }

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    [$id_forum, $locked_t, $erased_t] = sql_fetch_row(sql_query('
	SELECT idForum, locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'"));

    $user_level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
    $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

    if ($user_level !== ADMIN_GROUP_GODADMIN) {
        if ($locked_t || $erased_t && (!$mod_perm && !$moderate)) {
            if ($_POST['search'] == 1) {
                Util::jump_to('index.php?modname=forum&op=search&amp;ini=' . $ini);
            } else {
                Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_lock');
            }
        }
    }

    if ($_POST['title'] == '') {
        $_POST['title'] = substr(strip_tags($_POST['textof']), 0, 50) . '...';
    }

    $now = date('Y-m-d H:i:s');
    $textOf = sql_encodeStringForDB($_POST['textof']);
    $title = sanitizeData($_POST['title']);

    //save attachment
    $name_file = $attach;
    if ($_FILES['attach']['name'] != '' && checkPerm('upload', true)) {
        delete_file($attach);
        $name_file = save_file($_FILES['attach']);
    }
    $upd_mess_query = '
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forummessage
	SET title = '" . $title . "',
		textof = " . $textOf . ",
		attach = '" . $name_file . "',
		modified_by = '" . $idUser . "',
		modified_by_on = '" . $now . "'
	WHERE idMessage = '" . $id_message . "' AND idCourse = '" . $idCourse . "'";
    if (!sql_query($upd_mess_query)) {
        delete_file($name_file);
        if ($_POST['search'] == 1) {
            Util::jump_to('index.php?modname=forum&op=search&amp;ini=' . $ini);
        } else {
            Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=err_ins');
        }
    }
    $is_rilevant = importVar('important', true, 0);
    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
	SET title = '" . $title . "'," .
        " rilevantForum = '" . $is_rilevant . "'
	WHERE idThread = '" . $id_thread . "'");
    if ($_POST['search'] == 1) {
        Util::jump_to('index.php?modname=forum&op=search&amp;ini=' . $ini);
    } else {
    Events::trigger('core.logger.activitylog', [
        'action' => "Forum Thread Update",
        'details' => "Forum Thread Updated:<br>" .
        "Course ID:  $idCourse <br>".
        "Thread Name: ".$title . "<br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);
        Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=ok');
    }
}

//---------------------------------------------------------------------------//

function delthread()
{
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_thread = importVar('idThread', true, 0);
    $ini = importVar('ini');

    $thread_query = '
	SELECT idForum, title, last_post
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    [$id_forum, $thread_title, $last_post] = sql_fetch_row(sql_query($thread_query));
    // only staff may delete a discussion (the delete link is only shown to them); the URL had no check at all
    if (!checkPerm('mod', true) && !checkPerm('moderate', true)) {
        exit("You can't access");
    }

    if (isset($_POST['undo'])) {
        if ($_GET['search'] == 1) {
            Util::jump_to('index.php?modname=forum&op=search&amp;ini=' . $ini);
        } else {
            Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum);
        }
    }
    if ((isset($_POST['confirm']) || Tangerine365\lib\Get::req('confirm', DOTY_INT, 0)) /* the no-JS confirm page posts it; same as the Community forum */) {
        $forum_query = '
		SELECT last_post
		FROM ' . $GLOBALS['prefix_lms'] . "_forum
		WHERE idForum = '" . $id_forum . "'";
        [$last_post_forum] = sql_fetch_row(sql_query($forum_query));

        $mess_query = '
		SELECT attach
		FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
		WHERE idThread = '" . $id_thread . "'";
        $re_mess = sql_query($mess_query);
        while (list($file) = sql_fetch_row($re_mess)) {
            if ($file != '') {
                delete_file($file);
            }
        }
        $post_deleted = sql_num_rows($re_mess);
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
		WHERE idThread = '" . $id_thread . "'")
        ) {
            if ($_GET['search'] == 1) {
                Util::jump_to('index.php?modname=forum&op=search&amp;ini=' . $ini);
            } else {
                Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=err_del');
            }
        }

        if ($last_post_forum == $last_post) {
            $query_text = '
			SELECT idThread, posted
			FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
			WHERE idForum = '" . $id_forum . "'
			ORDER BY posted DESC";
            $re = sql_query($query_text);
            [$id_new, $post] = sql_fetch_row($re);
        }

        if (!sql_query('
		UPDATE %lms_forum
		SET num_thread = num_thread - 1,
			num_post = num_post - ' . $post_deleted
            . ($last_post_forum == $last_post ? " , last_post = '" . $id_new . "' " : ' ')
            . " WHERE idForum = '" . $id_forum . "'")
        ) {
            if ($_POST['search'] == 1) {
                Util::jump_to('index.php?modname=forum&op=search&amp;ini=' . $ini);
            } else {
                Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=err_del');
            }
        }

        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
		WHERE idThread = '" . $id_thread . "'")
        ) {
            if ($_POST['search'] == 1) {
                Util::jump_to('index.php?modname=forum&op=search&amp;ini=' . $ini);
            } else {
                Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=err_del');
            }
        }

        forumRefreshLastPost((int) $id_forum); // lib.forum_ui.php: the pointer update above stored a thread id
        unsetNotify('thread', $id_thread);
        forumAuditEvent('Forum Thread Deletion', 'Forum thread deleted', 'forum.thread_deleted', 'forum_thread', $id_thread, $thread_title, ['Forum ID' => $id_forum, 'Messages deleted' => $post_deleted]);
        if ($_POST['search'] == 1) {
            Util::jump_to('index.php?modname=forum&op=search');
        } else {
            Util::jump_to('index.php?modname=forum&op=thread&idForum=' . $id_forum . '&amp;result=ok');
        }
    } else {
        $forum_query = '
		SELECT title
		FROM ' . $GLOBALS['prefix_lms'] . "_forum
		WHERE idForum = '" . $id_forum . "'";
        [$forum_title] = sql_fetch_row(sql_query($forum_query));

        $page_title = [
            'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
            'index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
            $lang->def('_DEL'),
        ];
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'forum')
            . '<div class="std_block">'
            . Form::openForm('del_thread', 'index.php?modname=forum&amp;op=delthread')
            . Form::getHidden('idThread', 'idThread', $id_thread)
            . Form::getHidden('search', 'search', (isset($_GET['search']) ? '1' : '0'))
            . Form::getHidden('ini', 'ini', importVar('ini'))
            . (use1GovBranding()
                ? ogForumConfirmUi('Delete this discussion?', '<p class="og-confirm__subject">' . $thread_title . '</p>', false, 'confirm', 'undo',
                    'Delete discussion', 'All its messages and attachments are deleted too. This cannot be undone.')
                : getDeleteUi(
                $lang->def('_AREYOUSURE'),
                '<span>' . $lang->def('_TITLE') . ' :</span> ' . $thread_title,
                false,
                'confirm',
                'undo'
            ))
            . Form::closeForm()
            . '</div>', 'content');
    }
}

//---------------------------------------------------------------------------//

// XXX: distance
function loadDistance($date)
{
    // yyyy-mm-dd hh:mm:ss
    // 0123456789012345678
    $year = substr($date, 0, 4);
    $month = substr($date, 5, 2);
    $day = substr($date, 8, 2);

    $hour = substr($date, 11, 2);
    $minute = substr($date, 14, 2);
    $second = substr($date, 17, 2);

    $distance = time() - mktime($hour, $minute, $second, $month, $day, $year);
    //second -> minutes
    $distance = (int) ($distance / 60);
    //< 1 hour print minutes
    if (($distance >= 0) && ($distance < 60)) {
        return $distance . ' ' . Lang::t('_MINUTES');
    }

    //minutes -> hour
    $distance = (int) ($distance / 60);
    if (($distance >= 0) && ($distance < 60)) {
        return $distance . ' ' . Lang::t('_HOURS');
    }

    //hour -> day
    $distance = (int) ($distance / 24);
    if (($distance >= 0) && ($distance < 30)) {
        return $distance . ' ' . Lang::t('_DAYS');
    }

    //echo > 1 month
    return Lang::t('_ONEMONTH');
}

function message()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.user_profile.php';
    require_once _adm_ . '/lib/lib.tags.php';
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $tags = new Tags('lms_forum');
    $tags->setupJs('a[id^=handler-tags-]', 'a[id^=private-handler-tags-]');

    require_once _base_ . '/lib/lib.dialog.php';
    setupHrefDialogBox('a[href*=delmessage]');

    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_thread = importVar('idThread', true, 0);
    $og = use1GovBranding();

    $sema_perm = checkPerm('sema', true);
    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);
    $write_perm = checkPerm('write', true);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $profile_man = new UserProfile(0);
    $profile_man->init('profile', 'framework', 'index.php?modname=forum&op=forum');

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_CAPTION_FORUM_MESSAGE'), $lang->def('_CAPTION_FORUM_MESSAGE'));
    $tb->initNavBar('ini', 'link');
    $tb->setLink('index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread);
    $ini = $tb->getSelectedElement();
    $ini_page = $tb->getSelectedPage();
    $first_unread_message = importVar('firstunread', true, 0);
    $ini_first_unread_message = importVar('ini', true, 0);

    // the "Mark as important" action is staff-only (moderate or mod); any viewer could set it through the URL
    $set_important = ($moderate || $mod_perm) ? importVar('important', true, 0) : 0;
    if ($set_important == 1) {
        $query_set_important = 'UPDATE %lms_forumthread' .
            ' SET rilevantForum = 1' .
            " WHERE idThread = '" . $id_thread . "'";

        $result_set_important = sql_query($query_set_important);
        forumAuditEvent('Forum Thread Important Flag', 'Forum thread marked as important', 'forum.thread_status_changed', 'forum_thread', $id_thread, null, ['Important' => 'Yes']);
    }
    if ($set_important == 2) {
        $query_set_important = 'UPDATE %lms_forumthread' .
            ' SET rilevantForum = 0' .
            " WHERE idThread = '" . $id_thread . "'";

        $result_set_important = sql_query($query_set_important);
        forumAuditEvent('Forum Thread Important Flag', 'Forum thread no longer marked as important', 'forum.thread_status_changed', 'forum_thread', $id_thread, null, ['Important' => 'No']);
    }

    // Some info about forum and thread
    $thread_query = '
	SELECT idForum, title, num_post, locked, erased, rilevantForum
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    [$id_forum, $thread_title, $tot_message, $locked_t, $erased_t, $is_important] = sql_fetch_row(sql_query($thread_query));

    $forum_query = '
	SELECT title, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    [$forum_title, $locked_f] = sql_fetch_row(sql_query($forum_query));
    ++$tot_message;
    if ($og) {
        // forumthread.num_post can be stale: count the messages (summary and pager)
        [$tot_message] = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_forummessage WHERE idThread = ' . (int) $id_thread));
    }

    $unreadedForum = $session->get('unreaded_forum');
    $idCourse = $session->get('idCourse');
    //set as readed if needed
    if ($unreadedForum && isset($unreadedForum[$idCourse][$id_forum][$id_thread])) {
        unset($unreadedForum[$idCourse][$id_forum][$id_thread]);
        $session->set('unreaded_forum', $unreadedForum);
        $session->save();
    }

    if (($ini == 0) && (!isset($_GET['result']))) {
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
		SET num_view = num_view + 1
		WHERE idThread = '" . $id_thread . "'");
    }
    $page_title = [
        'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
        $thread_title,
    ];
    if ($erased_t && !$mod_perm && !$moderate && $og) {
        $GLOBALS['page']->add(getContentHeader(html_entity_decode(strip_tags((string) $thread_title), ENT_QUOTES), [], strip_tags((string) $forum_title))
            . '<div class="std_block og-forum">' . ogForumEmpty('eye-off', 'This discussion is not available', $lang->def('_CANNOTENTER'),
                '<a class="btn btn-default" href="index.php?modname=forum&amp;op=thread&amp;idForum=' . (int) $id_forum . '">Back to the forum</a>') . '</div>', 'content');

        return;
    }
    if ($erased_t && !$mod_perm && !$moderate) {
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'forum')
            . '<div class="std_block">'
            . $lang->def('_CANNOTENTER')
            . '</div>', 'content');

        return;
    }
    // Who have semantic evaluation
    $forum_sema = [];
    // $re_sema = sql_query('
	// SELECT DISTINCT idmsg
	// FROM %lms_forum_sema');
    // while (list($msg_sema) = sql_fetch_row($re_sema)) {
    //     $forum_sema[$msg_sema] = 1;
    // }

    // Find post
    $messages = [];
    $authors = [];
    $authors_names = [];
    $authors_info = [];
    $re_message = sql_query('
	SELECT idMessage, posted, title, textof, attach, locked, author, modified_by, modified_by_on
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idThread = '" . $id_thread . "'
	ORDER BY posted
	LIMIT $ini, " . Tangerine365\lib\Get::sett('visuItem'));
    while ($record = sql_fetch_assoc($re_message)) {
        $messages[$record['idMessage']] = $record;
        $authors[$record['author']] = $record['author'];
        if ($record['modified_by'] != 0) {
            $authors[$record['modified_by']] = $record['modified_by'];
        }
        $tag_resource_list[] = $record['idMessage'];
    }
    $authors_names = &$acl_man->getUsers($authors);
    $level_name = CourseLevel::getLevels();

    //tags
    $tags->loadResourcesTags($tag_resource_list);

    // Retriving level and number of post of the authors
    if (!empty($authors)) {
        $re_num_post = sql_query('
		SELECT u.idUser, u.level, COUNT(*)
		FROM %lms_forummessage AS m, ' . $GLOBALS['prefix_lms'] . "_courseuser AS u
		WHERE u.idCourse = '" . (int) $idCourse . "' AND m.author = u.idUser AND m.author IN ( " . implode(',', $authors) . ' )
		GROUP BY u.idUser, u.level');
        while (list($id_u, $level_u, $num_post_a) = sql_fetch_row($re_num_post)) {
            $authors_info[$id_u] = ['num_post' => $num_post_a, 'level' => $level_name[$level_u]];
        }
        $profile_man->setCahceForUsers($authors);
    }
    $type_h = ['forum_sender', 'forum_text'];
    $cont_h = [$lang->def('_AUTHOR'), $lang->def('_TEXTOF')];
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);

    // Compose messagges display
    $path = $GLOBALS['where_files_relative'] . '/appCore/' . Tangerine365\lib\Get::sett('pathphoto');
    $counter = 0;
    foreach ($messages as $id_message => $message_info) {
        ++$counter;
        // sender info
        $m_author = $message_info['author'];

        //if(isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_AVATAR] != '') $img_size = @getimagesize($path.$authors_names[$m_author][ACL_INFO_AVATAR]);

        $profile_man->setIdUser($m_author);

        $author = $profile_man->getUserPanelData(false, 'normal');
        $sender = '';

        $sender = '<div class="forum_author text-center">';

        $sender .= $author['avatar'] . '<br />' . $author['actions']
            . $author['display_name'] . '</div>'

            . (isset($authors_info[$m_author])
                ? '<div class="forum_level">' . $authors_info[$m_author]['level'] . '</div>' : '')
            . '<div class="forum_numpost">' . $lang->def('_NUMPOST') . ' : '
            . (isset($authors_info[$m_author]['num_post'])
                ? $authors_info[$m_author]['num_post']
                : 0)
            . '</div>'

            . '<a class="primary-color" href="index.php?modname=forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread . '">'
            . '<i data-lucide="user" class="me-5 primary-color"></i><span>' . $lang->def('_VIEW_PROFILE') . '</span></a>';
        $sender .= '</div>';

        /*.( isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_AVATAR] != ''
                ? '<img class="forum_avatar'.( $img_size[0] > 150 || $img_size[1] > 150 ? ' image_limit' : '' ).'" src="'.$path.$authors_names[$m_author][ACL_INFO_AVATAR].'" alt="'.$lang->def('_AVATAR').'" />'
                : '' )*/

        /*
            .( isset($authors_names[$m_author])
                ?( $authors_names[$m_author][ACL_INFO_LASTNAME].$authors_names[$m_author][ACL_INFO_FIRSTNAME] == '' ?
                    $acl_man->relativeId($authors_names[$m_author][ACL_INFO_USERID]) :
                    $authors_names[$m_author][ACL_INFO_LASTNAME].' '.$authors_names[$m_author][ACL_INFO_FIRSTNAME] )
                : $lang->def('_UNKNOWN_AUTHOR') )
            */
        /*.'<img src="'.getPathImage().'standard/identity.png" alt="&gt;" />&nbsp;'
            .'<a href="index.php?modname=forum&amp;op=viewprofile&amp;idMessage='.$id_message.'&amp;ini='.$ini_page.'">'.$lang->def('_VIEW_PROFILE').'</a>';
        */
        // msg info
        $msgtext = '';
        if ($counter == $first_unread_message) {
            $msgtext .= '<a name="firstunread"></a><div class="forum_post_posted">';
        } else {
            $msgtext .= '<div class="forum_post_posted">';
        }

        $msgtext .= '<a id="' . $id_message . '" name="' . $id_message . '"></a>';

        $msgtext .= $lang->def('_DATE') . ' : ' . Format::date($message_info['posted'])
            . ' ( ' . loadDistance($message_info['posted']) . ' )'
            . '</div>';
        if ($message_info['locked']) {
            $msgtext .= '<div class="forum_post_locked">' . $lang->def('_LOCKEDMESS') . '</div>';
        } else {
            if ($message_info['attach'] != '') {
                $msgtext .= '<div class="forum_post_attach">'
                    . '<a href="index.php?modname=forum&amp;op=download&amp;id=' . $id_message . '">'
                    . $lang->def('_ATTACHMENT') . ' : '
                    . '<img src="' . getPathImage() . mimeDetect($message_info['attach']) . '" alt="' . $lang->def('_ATTACHMENT') . '" /></a>'
                    . '</div>';
            }
            $msgtext .= '<div class="forum_post_title">' . $lang->def('_SUBJECT') . ' : ' . $message_info['title'] . '</div>';
            $msgtext .= '<div class="forum_post_text">'
                . str_replace('[quote]', '<blockquote class="forum_quote">', str_replace('[/quote]', '</blockquote>', $message_info['textof']))
                . '</div>';

            if ($message_info['modified_by'] != 0) {
                $modify_by = $message_info['modified_by'];
                $msgtext .= '<div class="forum_post_modified_by">'
                    . $lang->def('_MODIFY_BY') . ' : '
                    . (isset($authors_names[$m_author])
                        ? ($authors_names[$modify_by][ACL_INFO_LASTNAME] . $authors_names[$modify_by][ACL_INFO_FIRSTNAME] == '' ?
                            $acl_man->relativeId($authors_names[$modify_by][ACL_INFO_USERID]) :
                            $authors_names[$modify_by][ACL_INFO_LASTNAME] . ' ' . $authors_names[$modify_by][ACL_INFO_FIRSTNAME])
                        : $lang->def('_UNKNOWN_AUTHOR')
                    )
                    . ' ' . $lang->def('_ON') . ' : '
                    . Format::date($message_info['modified_by_on'])
                    . '</div>';
            }

            if (isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_SIGNATURE] != '') {
                $msgtext .= '<div class="forum_post_sign_separator"></div>'
                    . '<div class="forum_post_sign">'
                    . $authors_names[$m_author][ACL_INFO_SIGNATURE]
                    . '</div>';
            }
            $strip_text = strip_tags($message_info['textof']);
            $msgtext .= '<div class="tags align-right">'
                . $tags->showTags($id_message,
                    'tags-',
                    $message_info['title'],
                    substr($strip_text, 0, 200) . (strlen($strip_text) > 200 ? '...' : ''),
                    'index.php?modname=forum&op=message&idThread=' . $id_thread . '&ini=' . $ini_page . '#' . $id_message)
                . '</div>';
        }
        $content = [$sender, $msgtext];
        $tb->addBody($content);

        // some action that you can do with this message
        $action = '';
        /*if($sema_perm) {
            if(isset($forum_sema[$id_message])) $img_sema = 'sema_check';
            else $img_sema = 'sema';
            $action .= '<a href="index.php?modname=forum&amp;op=editsema&amp;idMessage='.$id_message.'&amp;ini='.$ini_page.'" '
                    .'title="'.$lang->def('_MOD').' : '.strip_tags($message_info['title']).'">'
                .'<img src="'.getPathImage().'forum/'.$img_sema.'.gif" alt="'.$lang->def('_MOD').' : '.strip_tags($message_info['title']).'" /> '
                .$lang->def('_SEMATAG').'</a> ';
        }*/
        if ($moderate || $mod_perm) {
            if ($message_info['locked']) {
                $action .= '<a class="primary-color me-10" href="index.php?modname=forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                    . 'title="' . $lang->def('_DEMODERATE') . ' : ' . strip_tags($message_info['title']) . '">'
                    . '<i data-lucide="unlock" class="me-5" ></i> '
                    . $lang->def('_DEMODERATE') . '</a> ';
            } else {
                $action .= '<a class="primary-color me-10" href="index.php?modname=forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                    . 'title="' . $lang->def('_MODERATE') . ' : ' . strip_tags($message_info['title']) . '">'
                    . '<i data-lucide="lock" class="me-5" ></i> '
                    . $lang->def('_MODERATE') . '</a> ';
            }
        }
        if (!$locked_t && !$locked_f && !$message_info['locked'] && $write_perm) {
            $action .= '<a class="primary-color me-10" href="index.php?modname=forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_REPLY') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<i data-lucide="quote" class="me-5" ></i>'
                . $lang->def('_QUOTE') . '</a>';
        }
        if ($moderate || $mod_perm || ($m_author == \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
            $action .= '<a class="primary-color me-10" href="index.php?modname=forum&amp;op=modmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_MOD_MESSAGE') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<i data-lucide="pencil" class="me-5" ></i> '
                . $lang->def('_MOD') . '</a>'
                . '<a class="text-danger me-10" href="index.php?modname=forum&amp;op=delmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_DEL') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<i data-lucide="trash-2" class="me-5" ></i>'
                . $lang->def('_DEL') . '</a> ';
        }
        $tb->addBodyExpanded('<ul class="link_list_inline align-right">' . $action . '</ul>', 'forum_action');
        if ($og) {
            // same links and conditions as $action above, as small buttons
            $m_title = strip_tags($message_info['title']);
            $og_btns = '';
            if ($moderate || $mod_perm) {
                $og_btns .= ogForumMsgBtn('index.php?modname=forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                    $message_info['locked'] ? 'lock-open' : 'eye-off', $lang->def($message_info['locked'] ? '_DEMODERATE' : '_MODERATE'),
                    $lang->def($message_info['locked'] ? '_DEMODERATE' : '_MODERATE') . ' : ' . $m_title);
            }
            if (!$locked_t && !$locked_f && !$message_info['locked'] && $write_perm) {
                $og_btns .= ogForumMsgBtn('index.php?modname=forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                    'quote', $lang->def('_QUOTE'), $lang->def('_REPLY') . ' : ' . $m_title);
            }
            if ($moderate || $mod_perm || ($m_author == \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
                $og_btns .= ogForumMsgBtn('index.php?modname=forum&amp;op=modmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                        'pencil', $lang->def('_MOD'), $lang->def('_MOD_MESSAGE') . ' : ' . $m_title)
                    . ogForumMsgBtn('index.php?modname=forum&amp;op=delmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                        'trash-2', $lang->def('_DEL'), $lang->def('_DEL') . ' : ' . $m_title, true);
            }
            $og_name = trim(strip_tags((string) $author['display_name']));
            $og_n = (int) ($authors_info[$m_author]['num_post'] ?? 0);
            $og_output = ($og_output ?? '') . ogForumMessageCard([
                'anchor' => ($counter == $first_unread_message ? '<a name="firstunread"></a>' : '') . '<a id="' . $id_message . '" name="' . $id_message . '"></a>',
                'id' => $id_message,
                'first' => $ini == 0 && $counter == 1,
                'title' => $message_info['title'],
                'text' => formatForumMessage($message_info['textof']),
                'posted' => $message_info['posted'],
                'locked' => (bool) $message_info['locked'],
                // the profile panel avatar is a 20px default icon when there is no photo; use the 1Gov picture helper
                'avatar' => '<img src="' . ogForumE(getUserProfilePicture((int) $m_author)) . '" alt="">',
                'name' => $og_name !== '' ? $og_name : ogForumUserName($authors_names, $m_author, $acl_man),
                'actions_html' => $author['actions'],
                'meta' => array_filter([
                    isset($authors_info[$m_author]['level']) ? ogForumE($authors_info[$m_author]['level']) : '',
                    $og_n . ' ' . ($og_n === 1 ? 'post' : 'posts'),
                ]),
                'profile_url' => 'index.php?modname=forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread,
                'attach_url' => $message_info['attach'] != '' ? 'index.php?modname=forum&amp;op=download&amp;id=' . $id_message : '',
                'modified' => $message_info['modified_by'] != 0
                    ? '<p class="og-forum__msg-note">' . $lang->def('_MODIFY_BY') . ' ' . ogForumE(ogForumUserName($authors_names, $message_info['modified_by'], $acl_man))
                        . ' · ' . Format::date($message_info['modified_by_on']) . '</p>'
                    : '',
                'signature' => $authors_names[$m_author][ACL_INFO_SIGNATURE] ?? '',
                'buttons' => $og_btns,
            ]);
        }

        $output .='
        <div class="card mb-4 p-3 fm-post">
            <div class="d-flex align-items-center justify-content-center gap-4 flex-column flex-sm-row">
                <div class="fm-post-author text-center">
                    <div class="forum_avatar mb-3 rounded-circle overflow-hidden w-100 h-100 mx-auto">
                        ' . $author['avatar'] . (!empty($message_info['attach'])
                            ? '<img class="" src="' . getPathImage('fw') . mimeDetect($message_info['attach']) . '" alt="' . $lang->def('_ATTACHMENT') . '" />'
                            : '') . '
                    </div>
                    <h6 class="forum_author d-flex mb-0 px-3">'   . $author['display_name'] . $author['actions'] . '</h6>

                    ' . (isset($authors_info[$m_author]['level']) ? '<div class="forum_level">' . $authors_info[$m_author]['level'] . '<br>' . '<strong>' . $lang->def('_NUMPOST') . ' :</strong> ' . (isset($authors_info[$m_author]['num_post']) ? $authors_info[$m_author]['num_post'] : 0)  . '</div>' : '') . '
                    <a class="primary-color" href="index.php?modname=public_forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread . '" class=" small">
                        <i data-lucide="user"></i> ' . $lang->def('_VIEW_PROFILE') . '
                    </a>
                </div>

                <div class="d-block d-sm-none w-p100 my-3" style="height:2px; background-color:#e0e0e0;"></div>
                <div class="d-none d-sm-block vr mx-4" style="width:2px; background-color:#e0e0e0; min-height:120px;"></div>


                <div class="flex-grow-1 fm-post-main">
                    <div class="fm-post-date">' . $lang->def('_DATE') . ' : ' . Format::date($message_info['posted']) . ' ( ' . loadDistance($message_info['posted']) . ' )'. '</div>
                    <div class="forum_post_title">' . $message_info['title'] . '</div>
                    <p class="text-muted"><em></em></p>

                    <div class="">'. str_replace('[quote]', '<blockquote class="forum_quote">', str_replace('[/quote]', '</blockquote>', $message_info['textof'])). '</div>

                    <div class="tags text-end mt-2">
                        ' . $tags->showTags(
                            $id_message,
                            'tags-',
                            $message_info['title'],
                            substr(strip_tags($message_info['textof']), 0, 200) . (strlen(strip_tags($message_info['textof'])) > 200 ? '...' : ''),
                            'index.php?modname=forum&op=message&idThread=' . $id_thread . '&ini=' . $ini_page . '#' . $id_message
                        ) . '
                    </div>


                    <div class="mt-3 text-end fm-post-actions">
                        ' . $action . '
                    </div>
                </div>
            </div>
        </div>
        ';

    }

    if ($moderate || $mod_perm) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=delmessage]');
    }

    if (!$og) $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block fm-page fm-thread-page">'
        . Form::openForm('search_forum', 'index.php?modname=forum&amp;op=search&amp;idThread=' . $id_thread)
        . '<div class="quick_search_form">'

        . '<label for="search_arg">' . $lang->def('_SEARCH_LABEL') . '</label> '
        . Form::getInputTextfield('search_t',
            'search_arg',
            'search_arg',
            '',
            $lang->def('_SEARCH'), 255, '')
        . '<input class="search_b" type="submit" id="search_button" name="search_button" value="' . $lang->def('_SEARCH') . '" />'
        . '</div>'
        . Form::closeForm(), 'content');

    // NOTE: If notify request register it
    require_once _adm_ . '/lib/lib.usernotifier.php';

    $can_notify = usernotifier_getUserEventStatus(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), 'ForumNewResponse');

    if (isset($_GET['notify']) && $can_notify) {
        if (issetNotify('thread', $id_thread, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
            $re = unsetNotify('thread', $id_thread, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            $is_notify = !$re;
        } else {
            $re = setNotify('thread', $id_thread, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            $is_notify = $re;
        }
        if ($re) {
            $GLOBALS['page']->add(getResultUi($lang->def('_NOTIFY_CHANGE_STATUS_CORRECT')), 'content');
        } else {
            $GLOBALS['page']->add(getErrorUi($lang->def('_NOTIFY_CHANGE_STATUS_FAILED')), 'content');
        }
    } elseif ($can_notify) {
        $is_notify = issetNotify('thread', $id_thread, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    }

    $text_inner = '';
    $show_buttons = false;

    if ((!$locked_t && !$locked_f && $write_perm) || $can_notify || $moderate || $mod_perm || checkPerm('moderate', true) || checkPerm('mod', true)) {
        $show_buttons = true;
    }

    if ($show_buttons) {
        $text_inner .= '<div class="d-flex align-items-center gap-2 flex-wrap mb-15 fm-toolbar">';

        if (!$locked_t && !$locked_f && $write_perm) {
            $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '" title="' . $lang->def('_REPLY') . '">'
                . '<i data-lucide="reply" class="me-1"></i>' . $lang->def('_REPLY') . '</a>';
        }

        if ($can_notify) {
            $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=message&amp;notify=1&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
                . (!$is_notify
                    ? '<i data-lucide="send" class="me-1"></i><span>' . $lang->def('_NOTIFY_ME_THREAD') . '</span>'
                    : '<i data-lucide="send" class="me-1"></i><span>' . $lang->def('_UNNOTIFY_ME_THREAD') . '</span>')
                . '</a>';
        }

        if ($moderate) {
            $isUnlocked = $locked_t;
            $iconName = $isUnlocked ? 'unlock' : 'lock';
            $labelText = $isUnlocked ? $lang->def('_FREETHREAD') : $lang->def('_LOCKTHREAD');
            $buttonClass = $isUnlocked ? 'forma-button forma-button-v1' : 'forma-button__action forma-delete';

            $text_inner .= '<a class="' . $buttonClass . '" href="index.php?modname=forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
                . '<i data-lucide="' . $iconName . '" class="me-1"></i>' . $labelText
                . '</a>';
        }


        if ($mod_perm) {
            $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
                . ($erased_t
                    ? '<i data-lucide="mail" class="me-1"></i>' . $lang->def('_UNERASE')
                    : '<i data-lucide="lock" class="me-1"></i>' . $lang->def('_MODERATE'))
                . '</a>';
        }

        if (checkPerm('moderate', true) || checkPerm('mod', true)) {
            if ($is_important) {
                $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '&amp;important=2">'
                    . '<i data-lucide="circle-alert" class="me-1"></i> ' . $lang->def('_SET_NOT_IMPORTANT_THREAD') . '</a>';
            } else {
                $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '&amp;important=1">'
                    . '<i data-lucide="circle-alert" class="me-1"></i> ' . $lang->def('_MARK_AS_IMPORTANT') . '</a>';
            }
        }

        $text_inner .= '</div>';
    }

    if ($og) {
        // 1Gov: the same thread actions in the page header, then search, the messages and the pager
        $thread_url = 'index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page;
        $og_head = [];
        if ($can_notify) {
            // _UNNOTIFY_ME_THREAD reads as the opposite of what the button does: say it plainly
            $og_head[] = ['label' => $is_notify ? 'Stop notifications for this thread' : $lang->def('_NOTIFY_ME_THREAD'), 'class' => 'btn btn-default',
                'url' => 'index.php?modname=forum&amp;op=message&amp;notify=1&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="' . ($is_notify ? 'bell-off' : 'bell') . '" aria-hidden="true"></i>'];
        }
        if (checkPerm('moderate', true) || checkPerm('mod', true)) {
            $og_head[] = ['label' => $lang->def($is_important ? '_SET_NOT_IMPORTANT_THREAD' : '_MARK_AS_IMPORTANT'), 'class' => 'btn btn-default',
                'url' => $thread_url . '&amp;important=' . ($is_important ? 2 : 1), 'icon' => '<i data-lucide="' . ($is_important ? 'pin-off' : 'pin') . '" aria-hidden="true"></i>'];
        }
        if ($mod_perm) {
            $og_head[] = ['label' => $lang->def($erased_t ? '_UNERASE' : '_MODERATE'), 'class' => 'btn btn-default',
                'url' => 'index.php?modname=forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="' . ($erased_t ? 'eye' : 'eye-off') . '" aria-hidden="true"></i>'];
        }
        if ($moderate) {
            $og_head[] = ['label' => $lang->def($locked_t ? '_FREETHREAD' : '_LOCKTHREAD'), 'class' => 'btn btn-default og-btn-danger-outline',
                'url' => 'index.php?modname=forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="' . ($locked_t ? 'lock-open' : 'lock') . '" aria-hidden="true"></i>'];
        }
        if (!$locked_t && !$locked_f && $write_perm) {
            $og_head[] = ['label' => $lang->def('_REPLY'), 'url' => 'index.php?modname=forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="reply" aria-hidden="true"></i>'];
        }
        $GLOBALS['page']->add(
            getContentHeader(html_entity_decode(strip_tags((string) $thread_title), ENT_QUOTES), [],
                (int) $tot_message . ' ' . ((int) $tot_message === 1 ? 'message' : 'messages') . ' in ' . html_entity_decode(strip_tags((string) $forum_title), ENT_QUOTES), $og_head)
            . '<div class="std_block og-forum og-forum--thread">'
            . '<p class="og-forum__back"><a class="og-link" href="index.php?modname=forum&amp;op=thread&amp;idForum=' . (int) $id_forum . '"><i data-lucide="arrow-left" aria-hidden="true"></i> ' . ogForumE(strip_tags((string) $forum_title)) . '</a></p>'
            . ($locked_t || $locked_f ? '<div class="og-forum__locked"><i data-lucide="lock" aria-hidden="true"></i> ' . ($locked_f ? 'This forum is locked.' : 'Replies to this discussion are locked.') . '</div>' : '')
            . ($erased_t ? '<div class="og-forum__locked"><i data-lucide="eye-off" aria-hidden="true"></i> This discussion is hidden from learners (moderated).</div>' : '')
            . ogForumSearchPanel('index.php?modname=forum&amp;op=search&amp;idThread=' . $id_thread, 'Search topics in this course')
            . '<section class="og-forum__msgs" aria-label="Messages">' . ($og_output ?? '') . '</section>'
            . $tb->getNavBar($ini, $tot_message)
            . '</div>', 'content');

        return;
    }
    $tb->addActionAdd($text_inner);
    $GLOBALS['page']->add($text_inner."</div>".$output, 'content');

    // $GLOBALS['page']->add($tb->getNavBar($ini, $tot_message), 'content');
    // $GLOBALS['page']->add($tb->getTable(), 'content');
    // $GLOBALS['page']->add($tb->getNavBar($ini, $tot_message), 'content');

    // if (!$locked_t && !$locked_f && $write_perm) {
    //     $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '" title="' . $lang->def('_REPLY') . '">'
    //     . '<i data-lucide="reply" class="me-5"></i>'
    //     . $lang->def('_REPLY') . '</a></div>';
    // }
    // if ($can_notify) {
    //     $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=message&amp;notify=1&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '" '
    //         . (!$is_notify ?
    //             '><i data-lucide="send" class="me-5"></i><span>'
    //             . $lang->def('_NOTIFY_ME_THREAD') . '</span></a> '
    //             :
    //             '><i class=""></i><span>'
    //             . $lang->def('_UNNOTIFY_ME_THREAD') . '</span></a> '
    //         ) . '';
    // }
    // if ($moderate) {
    //     $text_inner .= ' <a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
    //         . ($locked_t
    //             ? '<i data-lucide="unlock" class="me-5"></i>' . $lang->def('_FREETHREAD')
    //             : '<i data-lucide="lock" class="me-5"></i>' . $lang->def('_LOCKTHREAD'))
    //         . '</a>';
    // }
    // if ($mod_perm) {
    //     $text_inner .= ' <a class="forma-button forma-button-v1" href="index.php?modname=forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
    //         . ($erased_t
    //             ? '<i data-lucide="unlock" class="me-5"></i>' . $lang->def('_UNERASE')
    //             : '<i data-lucide="lock" class="me-5"></i>' . $lang->def('_MODERATE')
    //         )
    //         . '</a>';
    // }
    // if (checkPerm('moderate', true) || checkPerm('mod', true)) {
    //     if ($is_important) {
    //         $text_inner .= ' <a class="forma-button forma-button-v1" href="index.php?modname=forum&op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '&amp;important=2"><i data-lucide="circle-alert" class="me-5"></i> ' . $lang->def('_SET_NOT_IMPORTANT_THREAD') . '</a>';
    //     } else {
    //         $text_inner .= ' <a class="forma-button forma-button-v1" href="index.php?modname=forum&op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '&amp;important=1"><i data-lucide="circle-alert" class="me-5"></i> ' . $lang->def('_MARK_AS_IMPORTANT') . '</a>';
    //     }
    // }

    // $text_inner .= '</div>';
    //     // $tb->addActionAdd($text_inner);


    // $GLOBALS['page']->add($text_inner."</div>".$output, 'content');

    // // $GLOBALS['page']->add($tb->getNavBar($ini, $tot_message), 'content');
    // $GLOBALS['page']->add($tb->getTable(), 'content');

    // $GLOBALS['page']->add(
    //     $tb->getNavBar($ini, $tot_message)
    //     . '</div>', 'content');
}

//---------------------------------------------------------------------------//

function moderatemessage()
{
    if (!checkPerm('moderate', true) && !checkPerm('mod', true)) {
        exit("You can't access");
    }

    $idMessage = sanitizeInt($_GET['idMessage']);
    [$id_thread, $lock] = sql_fetch_row(sql_query('
	SELECT idThread, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage WHERE idMessage = {$idMessage}"));

    if ($lock == 1) {
        $new_status = 0;
    } else {
        $new_status = 1;
    }

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forummessage
	SET locked = '$new_status'
	WHERE idMessage = $idMessage");
    forumAuditEvent('Forum Message Moderation', $new_status ? 'Forum message locked' : 'Forum message unlocked', 'forum.message_moderated', 'forum_message', $idMessage, null, ['Thread ID' => $id_thread, 'Locked' => $new_status ? 'Yes' : 'No']);

    Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&ini=' . $_GET['ini']);
}

function modstatusthread()
{
    if (!checkPerm('moderate', true) && !checkPerm('mod', true)) {
        exit("You can't access");
    }

    $id_thread = importVar('idThread', true, 0);

    [$idF, $lock] = sql_fetch_row(sql_query('
	SELECT idForum, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'"));

    if ($lock == 1) {
        $new_status = 0;
    } else {
        $new_status = 1;
    }

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
	SET locked = '$new_status'
	WHERE idThread = '" . $id_thread . "'");
    forumAuditEvent('Forum Thread Lock Change', $new_status ? 'Forum thread locked' : 'Forum thread unlocked', 'forum.thread_status_changed', 'forum_thread', $id_thread, null, ['Forum ID' => $idF, 'Locked' => $new_status ? 'Yes' : 'No']);

    Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&ini=' . $_GET['ini']);
}

function changeerase()
{
    if (!checkPerm('moderate', true) && !checkPerm('mod', true)) {
        exit("You can't access");
    }

    $id_thread = importVar('idThread', true, 0);

    [$idF, $erased] = sql_fetch_row(sql_query('
	SELECT idForum, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'"));

    if ($erased == 1) {
        $new_status = 0;
    } else {
        $new_status = 1;
    }

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
	SET erased = '$new_status'
	WHERE idThread = '" . $id_thread . "'");
    forumAuditEvent('Forum Thread Moderation', $new_status ? 'Forum thread hidden (erased flag set)' : 'Forum thread restored (erased flag cleared)', 'forum.thread_moderated', 'forum_thread', $id_thread, null, ['Forum ID' => $idF, 'Erased' => $new_status ? 'Yes' : 'No']);

    Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&ini=' . $_GET['ini']);
}

//---------------------------------------------------------------------------//

function showMessageForAdd($id_thread, $how_much)
{
    require_once _base_ . '/lib/lib.table.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_CAPTION_FORUM_MESSAGE_ADD'), $lang->def('_CAPTION_FORUM_MESSAGE_ADD'));

    // Find post
    $messages = [];
    $authors = [];
    $authors_names = [];
    $authors_info = [];
    $re_message = sql_query('
	SELECT idMessage, posted, title, textof, attach, locked, author, modified_by
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idThread = '" . $id_thread . "'
	ORDER BY posted DESC
	LIMIT 0, " . $how_much);
    while ($record = sql_fetch_assoc($re_message)) {
        $messages[$record['idMessage']] = $record;
        $authors[$record['author']] = $record['author'];
        if ($record['modified_by'] != 0) {
            $authors[$record['modified_by']] = $record['modified_by'];
        }
    }
    $authors_names = &$acl_man->getUsers($authors);
    $level_name = CourseLevel::getLevels();
    if (!empty($authors)) {
        $authors_arr = " AND m.author IN (" . implode(',', $authors) . ")";
    } else{
        $authors_arr = "";
    }

    // Retriving level and number of post of th authors
    $re_num_post = sql_query('
	SELECT u.idUser, u.level, COUNT(*)
	FROM %lms_forummessage AS m, ' . $GLOBALS['prefix_lms'] . "_courseuser AS u
	WHERE u.idCourse = '" . (int) $idCourse . "' AND m.author = u.idUser '" . $authors_arr . '
	GROUP BY u.idUser, u.level');
    while (list($id_u, $level_u, $num_post_a) = sql_fetch_row($re_num_post)) {
        $authors_info[$id_u] = ['num_post' => $num_post_a, 'level' => $level_name[$level_u]];
    }
    $type_h = ['forum_sender', 'forum_text'];
    $cont_h = [$lang->def('_AUTHOR'), $lang->def('_TEXTOF')];
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);

    // Compose messagges display
    $path = $GLOBALS['where_files_relative'] . '/appCore/' . Tangerine365\lib\Get::sett('pathphoto');

    foreach ($messages as $id_message => $message_info) {
        // sender info
        $m_author = $message_info['author'];

        if (isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_AVATAR] != '') {
            $img_size = @getimagesize($path . $authors_names[$m_author][ACL_INFO_AVATAR]);
        }

        $sender = '<div class="forum_author">'
            . (isset($authors_names[$m_author])
                ? ($authors_names[$m_author][ACL_INFO_LASTNAME] . $authors_names[$m_author][ACL_INFO_FIRSTNAME] == '' ?
                    $acl_man->relativeId($authors_names[$m_author][ACL_INFO_USERID]) :
                    $authors_names[$m_author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$m_author][ACL_INFO_FIRSTNAME])
                : $lang->def('_UNKNOWN_AUTHOR')
            )
            . '</div>'
            . (isset($authors_info[$m_author])
                ? '<div class="forum_level">' . $lang->def('_LEVEL') . ' : ' . $authors_info[$m_author]['level'] . '</div>' : '')
            . (isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_AVATAR] != ''
                ? '<img class="forum_avatar' . ($img_size[0] > 150 || $img_size[1] > 150 ? ' image_limit' : '') . '" src="' . $path . $authors_names[$m_author][ACL_INFO_AVATAR] . '" alt="' . $lang->def('_AVATAR') . '" />'
                : '')
            . '<div class="forum_numpost">' . $lang->def('_NUMPOST') . ' : '
            . (isset($authors_info[$m_author]['num_post'])
                ? $authors_info[$m_author]['num_post']
                : 0)
            . '</div>'
            . '<img src="' . getPathImage() . 'standard/identity.png" alt="&gt;" />&nbsp;'
            . '<a href="index.php?modname=forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '">' . $lang->def('_VIEW_PROFILE') . '</a>';

        // msg info
        $msgtext = '';

        $msgtext .= '<div class="forum_post_posted">'
            . $lang->def('_DATE') . ' : ' . Format::date($message_info['posted'])
            . ' ( ' . loadDistance($message_info['posted']) . ' )'
            . '</div>';
        if ($message_info['locked']) {
            $msgtext .= '<div class="forum_post_locked">' . $lang->def('_LOCKEDMESS') . '</div>';
        } else {
            $msgtext .= '<div class="forum_post_title">' . $lang->def('_SUBJECT') . ' : ' . $message_info['title'] . '</div>';

            $msgtext .= '<div class="forum_post_text">'
                . str_replace('[quote]', '<blockquote class="forum_quote">', str_replace('[/quote]', '</blockquote>', $message_info['textof']))
                . '</div>';

            if ($message_info['modified_by'] != 0) {
                $modify_by = $message_info['modified_by'];
                $msgtext .= '<div class="forum_post_modified_by">'
                    . $lang->def('_MODIFY_BY') . ' : '
                    . (isset($authors_names[$modify_by])
                        ? ($authors_names[$modify_by][ACL_INFO_LASTNAME] . $authors_names[$modify_by][ACL_INFO_FIRSTNAME] == '' ?
                            $acl_man->relativeId($authors_names[$modify_by][ACL_INFO_USERID]) :
                            $authors_names[$modify_by][ACL_INFO_LASTNAME] . ' ' . $authors_names[$modify_by][ACL_INFO_FIRSTNAME])
                        : $lang->def('_UNKNOWN_AUTHOR')
                    ) . '</div>';
            }
            if (isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_SIGNATURE] != '') {
                $msgtext .= '<div class="forum_post_sign_separator"></div>'
                    . '<div class="forum_post_sign">'
                    . $authors_names[$m_author][ACL_INFO_SIGNATURE]
                    . '</div>';
            }
        }
        $content = [$sender, $msgtext];
        $tb->addBody($content);
    }
    $GLOBALS['page']->add($tb->getTable(), 'content');
}

function addmessage()
{
    checkPerm('write');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_thread = importVar('idThread', true, 0);
    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini');

    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // Some info about forum and thread
    $thread_query = '
	SELECT idForum, title , locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    [$id_forum, $thread_title, $locked_t, $erased_t] = sql_fetch_row(sql_query($thread_query));
    $forum_query = '
	SELECT title, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    [$forum_title, $locked_f] = sql_fetch_row(sql_query($forum_query));

    $page_title = [
        'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
        'index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini => $thread_title,
        $lang->def('_REPLY'),
    ];
    if (($erased_t || $locked_t) && !$mod_perm && !$moderate && use1GovBranding()) {
        $GLOBALS['page']->add(getContentHeader('Reply', [], strip_tags((string) $thread_title))
            . '<div class="std_block og-forum">' . ogForumEmpty('lock', 'This discussion is closed', $lang->def('_CANNOTENTER'),
                '<a class="btn btn-default" href="index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . (int) $ini . '">Back to the discussion</a>') . '</div>', 'content');

        return;
    }
    if (($erased_t || $locked_t) && !$mod_perm && !$moderate) {
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'forum')
            . '<div class="std_block">'
            . $lang->def('_CANNOTENTER')
            . '</div>', 'content');

        return;
    }
    // retrive info about quoting
    $userName = '';
    if ($id_message != 0) {
        $message_query = '
		SELECT title, textof, locked, author
		FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
		WHERE idMessage = '" . $id_message . "'";
        [$m_title, $m_textof, $m_locked, $author] = sql_fetch_row(sql_query($message_query));
        if ($m_locked) {
            unset($m_title, $m_textof);
            $id_message = 0;
        }
        $userInfo = $acl_man->getUser($author, '');
        $userName = $userInfo[3] . ' ' . $userInfo[2];
    }
    if(!empty($userName)){
        $writtenby = '<em>' . $lang->def('_WRITTED_BY') . ': ' . $userName . '</em><br /><br />';
    }else{
        $writtenby = '';
    }

    if (use1GovBranding()) {
        // 1Gov: same form (form_forum -> insmessage), hidden idThread/idMessage/ini and quote prefill as below
        $og_quote = !empty($id_message);
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => $og_quote ? 'Quote and reply' : 'Reply',
            'subtitle' => html_entity_decode(strip_tags((string) $thread_title), ENT_QUOTES),
            'crumbs' => [],
            'formId' => 'form_forum',
            'action' => 'index.php?modname=forum&amp;op=insmessage',
            'hidden' => Form::getHidden('idThread', 'idThread', $id_thread)
                . Form::getHidden('idMessage', 'idMessage', $id_message)
                . Form::getHidden('ini', 'ini', (int) $ini),
            'subject' => ['Subject', ($og_quote ? $m_title : $thread_title), ''],
            'text' => ['Message', 'textof', ($og_quote ? $writtenby . '[quote]' . $m_textof . '[/quote]' : ''),
                $og_quote ? 'The quoted message is kept between [quote] and [/quote].' : ''],
            'upload' => checkPerm('upload', true),
            'submit' => ['post_thread', 'Post reply'],
            'after' => ogForumRecentMessages($id_thread, 3),
        ]), 'content');

        return;
    }
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block fm-page fm-form-page">'
        . getBackUi('index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini, $lang->def('_BACK'))
        . Form::openForm('form_forum', 'index.php?modname=forum&amp;op=insmessage', false, false, 'multipart/form-data')
        . '<div class="fm-reply-grid"><div class="fm-panel fm-form-card">'
        . Form::openElementSpace()

        . Form::getHidden('idThread', 'idThread', $id_thread)
        . Form::getHidden('idMessage', 'idMessage', $id_message)
        . Form::getHidden('ini', 'ini', $ini)
         . Form::getTextfield($lang->def('_SUBJECT'), 'title', 'title', 255, (!empty($id_message) ? $m_title : $thread_title))
        . Form::getTextarea($lang->def('_TEXTOF'), 'textof', 'textof', (!empty($id_message)? $writtenby . '[quote]' . $m_textof . '[/quote]' : '')), 'content');
    if (checkPerm('upload', true)) {
        $GLOBALS['page']->add(Form::getFilefield($lang->def('_UPLOAD'), 'attach', 'attach'), 'content');
    }
    $GLOBALS['page']->add(
        Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('post_thread', 'post_thread', $lang->def('_SEND'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace()
        . '</div>'
        . '<aside class="fm-panel fm-last-card"><h3 class="fm-panel-title">Last message in this thread</h3>', 'content');
    showMessageForAdd($id_thread, 1);
    $GLOBALS['page']->add(
        '</aside></div>'
        . Form::closeForm()
        . '</div>', 'content');
}

function insmessage()
{
    checkPerm('write');

    $id_thread = importVar('idThread', true, 0);
    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini');
    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini);
    }

    $lang = Tangerine365Language::createInstance('forum');

    // Some info about forum and thread
    [$id_forum, $thread_title, $locked_t, $erased_t] = sql_fetch_row(sql_query('
	SELECT idForum, title, locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'"));
    $forum_query = '
	SELECT title
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    [$forum_title] = sql_fetch_row(sql_query($forum_query));

    $locked_f = false;
    if (!checkPerm('moderate', true)) {
        $query_view_forum = '
		SELECT idMember, locked
		FROM %lms_forum AS f LEFT JOIN
				' . $GLOBALS['prefix_lms'] . "_forum_access AS fa
					ON ( f.idForum = fa.idForum )
		WHERE f.idCourse = '" . (int) $idCourse . "' AND f.idForum = '" . $id_forum . "'";
        $re_forum = sql_query($query_view_forum);
        while (list($id_m, $lock_s, $erase_s) = sql_fetch_row($re_forum)) {
            $locked_f = $lock_s;
            if ($id_m != null) {
                $members[] = $id_m;
            }
        }
    }
    $continue = false;
    if (!isset($members)) {
        $continue = true;
    } else {
        $acl = \Tangerine365\lib\Tangerine365::getAcl();;
        $all_user_idst = $acl->getSTGroupsST(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_user_idst[] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $can_access = [];
        $can_access = array_intersect($members, $all_user_idst);
        if (!empty($can_access)) {
            $continue = true;
        }
    }
    if (!$continue) {
        Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_cannotsee');
    }
    if ($locked_f || $locked_t || $erased_t && (!$mod_perm && !$moderate)) {
        Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_lock');
    }

    if ($_POST['title'] == '') {
        if ($_POST['textof'] != '') {
            $_POST['title'] = substr(strip_tags($_POST['textof']), 0, 50) . (strlen(strip_tags($_POST['textof'])) > 50 ? '...' : '') /* was count() on a string: TypeError on PHP 8 */;
        } else {
            $_POST['title'] = $lang->def('_NOTITLE');
        }
    }

    $now = date('Y-m-d H:i:s');

    //save attachment
    $name_file = '';
    if ($_FILES['attach']['name'] != '' && checkPerm('upload', true)) {
        $name_file = save_file($_FILES['attach']);
    }
    $answer_tree = '';
    if ($id_message != 0) {
        [$answer_tree] = sql_fetch_row(sql_query('
		SELECT answer_tree
		FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
		WHERE idMessage = '" . $id_message . "'"));
    }
    $answer_tree .= '/' . $now;

    $textOf = sql_encodeStringForDB($_POST['textof']);
    $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    $title = sanitizeData($_POST['title']);
    $ins_mess_query = '
	INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forummessage
	( idThread, idCourse, title, textof, author, posted, answer_tree, attach ) VALUES
	( 	'" . $id_thread . "',
		'" . (int) $idCourse . "',
		'" . $title . "',
		" . $textOf . ",
		'" . $idUser . "',
		'" . $now . "',
		'" . $answer_tree . "',
		'" . sanitizeData($name_file) . "' )";
    if (!sql_query($ins_mess_query)) {
        delete_file($name_file);
        Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_ins');
    }
    [$new_id_message] = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

    addUnreadNotice($id_forum);

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
	SET num_post = num_post + 1,
		last_post = '" . $new_id_message . "'
	WHERE idForum = '" . $id_forum . "'");

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
	SET num_post = num_post + 1,
		last_post = '" . $new_id_message . "'
	WHERE idThread = '" . $id_thread . "'");

    // launch notify
    require_once _base_ . '/lib/lib.eventmanager.php';

    $msg_composer = new EventMessageComposer();

    $msg_composer->setSubjectLangText('email', '_SUBJECT_NOTIFY_MESSAGE', false);
    $msg_composer->setBodyLangText('email', '_NEW_MESSAGE_INSERT_IN_THREAD', ['[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
        '[forum_title]' => $forum_title,
        '[thread_title]' => $_POST['title'], ]);

    $msg_composer->setBodyLangText('sms', '_NEW_MESSAGE_INSERT_IN_THREAD_SMS', ['[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => $GLOBALS['course_descriptor']->getValue('name'),
        '[forum_title]' => $forum_title,
        '[thread_title]' => $_POST['title'], ]);

    // launchNotify('thread', $id_thread, $lang->def('_NEW_MESSAGE'), $msg_composer);
    Events::trigger('core.logger.activitylog', [
        'action' => "Forum Thread Message Creation",
        'details' => "Forum Thread Message Created:<br>" .
        "Course ID:  $idCourse <br>".
        "Forum Title: $forum_title  <br>".
        "Thread Name: ".$_POST['title'] . "<br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);
    Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=ok');
}

//---------------------------------------------------------------------------//

function modmessage()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini');

    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // retrive info about message
    $mess_query = '
	SELECT idThread, title, textof, author
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE  idMessage = '" . $id_message . "'";
    [$id_thread, $title, $textof, $author] = sql_fetch_row(sql_query($mess_query));

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    // Some info about forum and thread
    $thread_query = '
	SELECT idForum, title , locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    [$id_forum, $thread_title, $locked_t, $erased_t] = sql_fetch_row(sql_query($thread_query));
    $forum_query = '
	SELECT title, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    [$forum_title, $locked_f] = sql_fetch_row(sql_query($forum_query));

    $page_title = [
        'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
        'index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini => $thread_title,
        $lang->def('_MOD_MESSAGE'),
    ];
    if ($erased_t && !$mod_perm && !$moderate) {
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'forum')
            . '<div class="std_block">'
            . $lang->def('_CANNOTENTER')
            . '</div>', 'content');

        return;
    }

    if (use1GovBranding()) {
        // 1Gov: same form (form_forum -> upmessage) and hidden idMessage/ini as below
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => 'Edit message',
            'subtitle' => html_entity_decode(strip_tags((string) $thread_title), ENT_QUOTES),
            'crumbs' => [],
            'formId' => 'form_forum',
            'action' => 'index.php?modname=forum&amp;op=upmessage',
            'hidden' => Form::getHidden('idMessage', 'idMessage', $id_message) . Form::getHidden('ini', 'ini', (int) $ini),
            'subject' => ['Subject', $title, ''],
            'text' => ['Message', 'textof', $textof, ''],
            'upload' => checkPerm('upload', true),
            'submit' => ['post_thread', 'Save changes'],
            'after' => ogForumRecentMessages($id_thread, 3),
        ]), 'content');

        return;
    }
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini, $lang->def('_BACK'))
        . Form::openForm('form_forum', 'index.php?modname=forum&amp;op=upmessage', false, false, 'multipart/form-data')
        . Form::openElementSpace()

        . Form::getHidden('idMessage', 'idMessage', $id_message)
        . Form::getHidden('ini', 'ini', $ini)
        . Form::getTextfield($lang->def('_SUBJECT'), 'title', 'title', 255, $title)
        . Form::getTextarea($lang->def('_TEXTOF'), 'textof', 'textof', $textof), 'content');
    if (checkPerm('upload', true)) {
        $GLOBALS['page']->add(Form::getFilefield($lang->def('_UPLOAD'), 'attach', 'attach'), 'content');
    }
    $GLOBALS['page']->add(
        Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('post_thread', 'post_thread', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace(), 'content');
    showMessageForAdd($id_thread, 3);
    $GLOBALS['page']->add(
        Form::openButtonSpace()
        . Form::getButton('post_thread_2', 'post_thread', $lang->def('_SAVE'))
        . Form::getButton('undo_2', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
}

function upmessage()
{
    checkPerm('view');

    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini');
    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);

    $lang = Tangerine365Language::createInstance('forum');

    // retrive info about message
    $mess_query = '
	SELECT idThread, author, attach, generator
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE  idMessage = '" . $id_message . "'";
    [$id_thread, $author, $attach, $is_generator] = sql_fetch_row(sql_query($mess_query));
    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini);
    }

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    [$id_forum, $locked_t, $erased_t] = sql_fetch_row(sql_query('
	SELECT idForum, locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'"));

    if ($locked_t || $erased_t && (!$mod_perm && !$moderate)) {
        Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_lock');
    }
    if ($_POST['title'] == '') {
        $_POST['title'] = substr(strip_tags($_POST['textof']), 0, 50) . '...';
    }

    $now = date('Y-m-d H:i:s');

    //save attachment
    $name_file = $attach;
    if ($_FILES['attach']['name'] != '' && checkPerm('upload', true)) {
        delete_file($attach);
        $name_file = save_file($_FILES['attach']);
    }
    $idCourse = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    $textof = sql_encodeStringForDB($_POST['textof']);
    $title = sanitizeData($_POST['title']);
    $upd_mess_query = '
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forummessage
	SET title = '" . $title . "',
		textof = " . $textof . ",
		attach = '" . $name_file . "',
		modified_by = '" . $idUser . "',
		modified_by_on = '" . $now . "'
	WHERE idMessage = '" . $id_message . "' AND idCourse = '" . $idCourse . "'";
    if (!sql_query($upd_mess_query)) {
        delete_file($name_file);
        Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_ins');
    }

    if ($is_generator) {
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
		SET title = '" . $title . "'
		WHERE idThread = '" . $id_thread . "'");
    }
    Events::trigger('core.logger.activitylog', [
        'action' => "Forum Thread Update",
        'details' => "Forum Thread Updated:<br>" .
        "Course ID:  $idCourse <br>".
        "Thread ID: $id_thread  <br>".
        "Thread Name: ".$title . "<br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);
    Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=ok');
}

//---------------------------------------------------------------------------//

function delmessage()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');

    $id_message = importVar('idMessage', true, 0);
    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);
    $ini = importVar('ini');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    $mess_query = '
	SELECT idThread, title, textof, author, attach, answer_tree
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idMessage = '" . $id_message . "'";
    [$id_thread, $title, $textof, $author, $file, $answer_tree] = sql_fetch_row(sql_query($mess_query));

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    $thread_query = '
	SELECT idForum, title, num_post, last_post
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    [$id_forum, $thread_title, $num_post, $last_post] = sql_fetch_row(sql_query($thread_query));

    $forum_query = '
	SELECT title
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    [$forum_title] = sql_fetch_row(sql_query($forum_query));

    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini);
    }
    if ((isset($_POST['confirm']) || Tangerine365\lib\Get::req('confirm', DOTY_INT, 0)) /* the no-JS confirm page posts it; same as the Community forum */) {
        $new_answer_tree = substr($answer_tree, 0, -21);
        if (!sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forummessage
		SET answer_tree = CONCAT( '$new_answer_tree', SUBSTRING( answer_tree FROM " . strlen($answer_tree) . " ) )
		WHERE answer_tree LIKE '" . $answer_tree . "/%' AND idCourse = '" . $idCourse . "'")
        ) {
            Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
        }

        if (!sql_query('
		UPDATE %lms_forum
		SET num_post = num_post - 1
			' . ($num_post == 0 ? ' ,num_thread = num_thread - 1 ' : ' ') . "
		WHERE idForum = '" . $id_forum . "'")
        ) {
            Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
        }

        if (($num_post != 0) && ($last_post == $id_message)) {
            $query_text = '
			SELECT idMessage
			FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
			WHERE idThread = '" . $id_thread . "'
			ORDER BY posted DESC";
            $re = sql_query($query_text);
            [$id_new, $post] = sql_fetch_row($re);
        }
        if ($num_post == 0) {
            if (!sql_query('
			DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
			WHERE idThread = '" . $id_thread . "'")
            ) {
                Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
            }
            unsetNotify('thread', $id_thread);
        } else {
            if (!sql_query('
			UPDATE %lms_forumthread
			SET num_post = num_post - 1 '
                . (($last_post == $id_message) ? " , last_post = '" . $id_new . "'" : '') . "
			WHERE idThread = '" . $id_thread . "'")
            ) {
                Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
            }
        }
        delete_file($file);

        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
		WHERE idMessage = '" . $id_message . "' AND idCourse = '" . $idCourse . "'")
        ) {
            Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
        }

        forumRefreshLastPost((int) $id_forum, (int) $id_thread); // lib.forum_ui.php: last_post pointers from the remaining messages
        require_once _adm_ . '/lib/lib.tags.php';
        $tags = new Tags('lms_forum');
        $tags->deleteResource($id_message, 'lms_forum');
        Events::trigger('core.logger.activitylog', [
        'action' => "Forum Thread Message Deletion",
        'details' => "Forum Thread Message Deleted:<br>" .
        "Course ID:  $idCourse <br>".
        "Forum Title: $forum_title  <br>".
        "Thread Name: ".$thread_title . "<br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);
        Util::jump_to('index.php?modname=forum&op=message&idThread=' . $id_thread . '&amp;result=ok');
    } else {
        $page_title = [
            'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
            'index.php?modname=forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
            'index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini => $thread_title,
            $lang->def('_DEL'),
        ];
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'forum')
            . '<div class="std_block">'
            . Form::openForm('del_thread', 'index.php?modname=forum&amp;op=delmessage')
            . Form::getHidden('idMessage', 'idMessage', $id_message)
            . Form::getHidden('ini', 'ini', $ini)
            . (use1GovBranding()
                ? ogForumConfirmUi('Delete this message?', '<p class="og-confirm__subject">' . $title . '</p>' . (trim(strip_tags((string) $textof)) !== '' ? '<div class="og-confirm__excerpt">' . $textof . '</div>' : ''), false, 'confirm', 'undo',
                    'Delete message', 'Its attachment is deleted too; replies to it are kept. If it is the only message, the discussion is deleted. This cannot be undone.')
                : getDeleteUi(
                $lang->def('_AREYOUSURE'),
                '<span>' . $lang->def('_SUBJECT') . ' :</span> ' . $title . '<br />'
                . $textof,
                false,
                'confirm',
                'undo'))
            . Form::closeForm()
            . '</div>', 'content');
    }
}

//---------------------------------------------------------------------------//

function viewprofile()
{
    checkPerm('view');

    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.usermanager.php');
    $lang = Tangerine365Language::createInstance('forum');

    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini', true, 1);
    $idThread = importVar('idThread', true, 1);

    [$id_thread, $idst_user] = sql_fetch_row(sql_query('
	SELECT idThread, author
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idMessage = '" . $id_message . "'"));

    require_once _lms_ . '/lib/lib.lms_user_profile.php';

    $lang = Tangerine365Language::createInstance('profile', 'framework');

    $profile = new LmsUserProfile($idst_user);
    $profile->init('profile', 'framework', 'modname=forum&op=viewprofile&idMessage=' . $id_message . '&ini=' . $ini, 'ap');
    if (use1GovBranding()) {
        // 1Gov: the breadcrumb leads back to the discussion (the profile page used Settings / User Management crumbs,
        // the latter an admin link) and replaces the "<< Back" link
        $og_thread = (int) $id_thread;
        $profile->og_crumbs = [
            ['label' => 'Forum', 'url' => 'index.php?modname=forum&amp;op=forum'],
            ['label' => 'Discussion', 'url' => 'index.php?modname=forum&amp;op=message&amp;idThread=' . $og_thread . '&amp;ini=' . (int) $ini . '&amp;idMessage=' . (int) $id_message],
            ['label' => 'Author profile'],
        ];
    }

    $GLOBALS['page']->add(
        $profile->getTitleArea()

        . $profile->getHead()

        . (use1GovBranding() ? '' : forumBackUrl())

        . $profile->performAction()
        . $profile->getFooter(), 'content');
}

//---------------------------------------------------------------------------//

function forumBackUrl()
{
    $lang = Tangerine365Language::createInstance('profile', 'framework');
    $id_user = importVar('id_user', true, 0);
    $ap = importVar('ap', true, 0);
    $ini = importVar('ini', true, 0);
    $id_thread = importVar('idThread', true, 0);
    $id_message = importVar('idMessage', true, 0);
    if ($id_user === 0) {
        return getBackUi('index.php?modname=forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;idMessage=' . $id_message . '', '<< ' . $lang->def('_BACK') . '');
    }

    return getBackUi('index.php?modname=forum&amp;op=viewprofile&amp;idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;idMessage=' . $id_message . '', '<< ' . $lang->def('_BACK') . '');
}

//---------------------------------------------------------------------------//

function forumsearch()
{
    checkPerm('view');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    $forum = $session->get('forum', []);
    if (isset($_POST['search_arg'])) {
        $forum['search_arg'] = $_POST['search_arg'];
        $session->set('forum', $forum);
        $session->save();
        $search_arg = importVar('search_arg');
    } else {
        $search_arg = $forum['search_arg'];
    }
    $ord = importVar('ord');
    $mod_perm = checkPerm('mod', true);

    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.navbar.php';
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('forum');

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    if ($mod_perm) {
        $query_view_forum = '
		SELECT DISTINCT idForum
		FROM ' . $GLOBALS['prefix_lms'] . "_forum
		WHERE idCourse = '" . (int) $idCourse . "'";
    } else {
        $acl = \Tangerine365\lib\Tangerine365::getAcl();;
        $all_user_idst = $acl->getSTGroupsST(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_user_idst[] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $query_view_forum = '
		SELECT DISTINCT f.idForum
		FROM %lms_forum AS f
			LEFT JOIN ' . $GLOBALS['prefix_lms'] . "_forum_access AS fa ON ( f.idForum = fa.idForum )
		WHERE f.idCourse = '" . (int) $idCourse . "' AND
			( fa.idMember IS NULL OR fa.idMember IN (" . implode(',', $all_user_idst) . ' )  ) ';
    }
    $forums = [];
    $re_forum = sql_query($query_view_forum);
    while (list($id_f) = sql_fetch_row($re_forum)) {
        $forums[] = $id_f;
    }
    if (empty($forums) && use1GovBranding()) {
        // no forum the user can open: say so instead of running the search with an empty IN ()
        $GLOBALS['page']->add(getContentHeader('Search results', [], 'Course forum')
            . '<div class="std_block og-forum">' . ogForumEmpty('search-x', 'There are no forums to search', $lang->def('_NO_PLACEFORSEARCH'),
                '<a class="btn btn-default" href="index.php?modname=forum&amp;op=forum">Back to the forum</a>') . '</div>', 'content');

        return;
    }
    if (empty($forums)) {
        $page_title = [
            'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
            $lang->def('_SEARCH_RESULT_FOR') . ' : ' . $search_arg,
        ];
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'forum')
            . '<div class="std_block">'
            . $lang->def('_NO_PLACEFORSEARCH')
            . '</div>', 'content');
    }
    $query_num_thread = '
	SELECT COUNT(DISTINCT t.idThread)
	FROM %lms_forumthread AS t JOIN
			%lms_forummessage AS m
	WHERE t.idThread = m.idThread AND t.idForum IN ( ' . implode(',', $forums) . " )
		AND ( m.title LIKE '%" . $search_arg . "%' OR m.textof LIKE '%" . $search_arg . "%' ) ";
    [$tot_thread] = sql_fetch_row(sql_query($query_num_thread));

    $jump_url = 'index.php?modname=forum&amp;op=search';
    $nav_bar = new NavBar('ini', Tangerine365\lib\Get::sett('visuItem'), $tot_thread, 'link');
    $nav_bar->setLink($jump_url . '&amp;ord=' . $ord);
    $ini = $nav_bar->getSelectedElement();
    $ini_page = $nav_bar->getSelectedPage();

    $query_thread = '
	SELECT t.idThread, t.idForum, t.author AS thread_author, t.posted, t.title, t.num_post, t.num_view, t.locked, t.erased, MAX(m.posted) AS match_posted
	FROM %lms_forumthread AS t JOIN
			%lms_forummessage AS m
	WHERE t.idThread = m.idThread AND t.idForum IN ( ' . implode(',', $forums) . " )
		AND ( m.title LIKE '%" . $search_arg . "%' OR m.textof LIKE '%" . $search_arg . "%' )
	GROUP BY t.idThread, t.idForum, t.author, t.posted, t.title, t.num_post, t.num_view, t.locked, t.erased ";
    // one row per thread (DISTINCT … m.posted returned a thread once per matching message; same fix as the Community forum)
    switch ($ord) {
        case 'obji':
            $query_thread .= ' ORDER BY t.title DESC ';
            break;
        case 'obj':
            $query_thread .= ' ORDER BY t.title ';
            break;
        case 'authi':
            $query_thread .= ' ORDER BY t.author DESC ';
            break;
        case 'auth':
            $query_thread .= ' ORDER BY t.author ';
            break;
        case 'posti':
            $query_thread .= ' ORDER BY MAX(m.posted) ';
            break;
        case 'post':
        default:
            $ord = 'post';
            $query_thread .= ' ORDER BY MAX(m.posted) DESC ';
            break;
    }
    $query_thread .= " LIMIT $ini, " . Tangerine365\lib\Get::sett('visuItem');
    $re_thread = sql_query($query_thread);

    $re_last_post = sql_query('
	SELECT m.idThread, t.author AS thread_author, m.posted, m.title, m.author  AS mess_author, m.generator
	FROM %lms_forumthread AS t LEFT JOIN
		%lms_forummessage AS m ON ( t.last_post = m.idMessage )
	WHERE t.idForum IN ( ' . implode(',', $forums) . ' )');
    while (list($idT_p, $id_ta, $posted, $title_p, $id_a, $is_gener) = sql_fetch_row($re_last_post)) {
        $last_authors[$id_ta] = $id_ta;
        if ($posted !== null) {
            $last_post[$idT_p]['info'] = Format::date($posted) . '<br />' . substr(strip_tags($title_p), 0, 15) . ' ...';
            $last_post[$idT_p]['author'] = $id_a;
            $last_post[$idT_p]['posted'] = $posted;
            $last_post[$idT_p]['title'] = $title_p;
            $last_authors[$id_a] = $id_a;
        }
    }
    if (isset($last_authors)) {
        $authors_names = &$acl_man->getUsers($last_authors);
    }

    if (use1GovBranding()) {
        // 1Gov: same query, ordering, paging and permissions; discussion-list rows; safe highlight
        $og_arg = stripslashes((string) $search_arg); // request input arrives slash-escaped (kept for the SQL above)
        $og_forum_names = [];
        $re_fn = sql_query('SELECT idForum, title FROM %lms_forum WHERE idForum IN (' . implode(',', array_map('intval', $forums)) . ')');
        while ($re_fn && (list($fid, $ftitle) = sql_fetch_row($re_fn))) {
            $og_forum_names[(int) $fid] = strip_tags((string) $ftitle);
        }
        $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), '', $lang->def('_THRAD_SUMMARY'), 'table-hover align-middle');
        $og_sort = static function ($key, $label) use ($jump_url, $ord) {
            $on = $ord === $key || $ord === $key . 'i';

            return '<a href="' . $jump_url . '&amp;ord=' . ($ord === $key ? $key . 'i' : $key) . '" title="Sort by ' . $label . '">' . $label
                . ($on ? ' <i data-lucide="' . (in_array($ord, ['obj', 'posti'], true) ? 'arrow-up' : 'arrow-down') . '" aria-hidden="true"></i>' : '') . '</a>';
        };
        $head = ['<span class="screenreader">Status</span>', $og_sort('obj', 'Discussion'), 'Replies', 'Views', $og_sort('post', 'Last message')];
        $styles = ['image', '', 'align_center', 'align_center', ''];
        if ($mod_perm) {
            $head[] = 'Actions';
            $styles[] = 'image';
        }
        $tb->setColsStyle($styles);
        $tb->addHead($head);
        $unreadedForum = $session->get('unreaded_forum');
        $og_rows = 0;
        while (list($idT, $id_forum, $t_author, $posted, $title, $num_post, $num_view, $locked, $erased) = sql_fetch_row($re_thread)) {
            ++$og_rows;
            $unread = isset($unreadedForum[$idCourse][$id_forum][$idT]);
            $row = ['<span class="og-forum__status' . ($unread ? ' is-unread' : '') . '"><i data-lucide="' . ($erased ? 'circle-x' : ($locked ? 'lock' : ($unread ? 'mail' : 'message-square'))) . '" aria-hidden="true"></i></span>'];
            $row[] = ($erased && !$mod_perm
                    ? '<div class="forumErased">' . $lang->def('_OPERATION_SUCCESSFUL') . '</div>'
                    : '<a class="og-forum__topic" href="index.php?modname=forum&amp;op=searchmessage&amp;idThread=' . $idT . '&amp;ini_thread=' . $ini_page . '"><span>' . ogForumHighlight($title, $og_arg) . '</span></a>')
                . '<span class="og-forum__last-meta">in ' . ogForumE($og_forum_names[(int) $id_forum] ?? '') . ' · ' . ogForumE(ogForumUserName($authors_names ?? [], $t_author, $acl_man)) . '</span>';
            $row[] = '<span class="og-count og-count--threads">' . (int) $num_post . '</span>';
            $row[] = '<span class="og-count og-count--posts">' . (int) $num_view . '</span>';
            $row[] = ogForumLast('index.php?modname=forum&amp;op=searchmessage&amp;idThread=' . $idT . '&amp;ini_thread=' . $ini_page, $last_post[$idT]['title'] ?? null,
                $last_post[$idT]['posted'] ?? null, isset($last_post[$idT]) ? ogForumUserName($authors_names ?? [], $last_post[$idT]['author'], $acl_man) : '', 'No replies yet');
            if ($mod_perm) {
                $t = strip_tags((string) $title);
                $row[] = '<div class="og-forum__actions">'
                    . ogForumAct('index.php?modname=forum&amp;op=modthread&amp;idThread=' . $idT . '&amp;search=1&amp;ini=' . $ini_page, 'pencil', $lang->def('_MOD') . ' : ' . $t)
                    . ogForumAct('index.php?modname=forum&amp;op=delthread&amp;idThread=' . $idT . '&amp;search=1&amp;ini=' . $ini_page, 'trash-2', $lang->def('_DEL') . ' : ' . $t, true)
                    . '</div>';
            }
            $tb->addBody($row);
        }
        $og_q = ogForumE($og_arg);
        $GLOBALS['page']->add(
            getContentHeader('Search results', [], 'Discussions in this course\'s forums whose subject or messages mention your search.')
            . '<div class="std_block og-forum og-forum--search">'
            . ogForumSearchPanel('index.php?modname=forum&amp;op=search', 'Search discussions in this course', $og_arg,
                '<a class="btn btn-default" href="index.php?modname=forum&amp;op=forum">Clear</a>')
            . ogForumListPanel('Results', (int) $tot_thread . ' ' . ((int) $tot_thread === 1 ? 'discussion matches' : 'discussions match') . ' &ldquo;' . $og_q . '&rdquo;',
                $og_rows > 0
                    ? $tb->getTable() . $nav_bar->getNavBar($ini)
                    : ogForumEmpty('search-x', 'No discussions match &ldquo;' . $og_q . '&rdquo;', 'Try another word, or browse the forums.',
                        '<a class="btn btn-default" href="index.php?modname=forum&amp;op=forum">Back to the forum</a>'))
            . '</div>', 'content');
        if ($mod_perm) {
            require_once _base_ . '/lib/lib.dialog.php';
            setupHrefDialogBox('a[href*=delthread]');
        }

        return;
    }
    $page_title = [
        'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
        $lang->def('_SEARCH_RESULT_FOR') . ' : ' . $search_arg,
    ];
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . Form::openForm('search_forum', 'index.php?modname=forum&amp;op=search')
        . '<div class="quick_search_form">'
        . '<label for="search_arg">' . $lang->def('_SEARCH_LABEL') . '</label> '
        . Form::getInputTextfield('search_t',
            'search_arg',
            'search_arg',
            $search_arg,
            $lang->def('_SEARCH'), 255, '')
        . '<input class="search_b" type="submit" id="search_button" name="search_button" value="' . $lang->def('_SEARCH') . '" />'
        . '</div>'
        . Form::closeForm(), 'content');

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_THREAD_CAPTION'), $lang->def('_THRAD_SUMMARY'));

    $img_up = '<img src="' . getPathImage() . 'standard/ord_asc.png" alt="' . $lang->def('_ORD_ASC') . '" />';
    $img_down = '<img src="' . getPathImage() . 'standard/ord_desc.png" alt="' . $lang->def('_ORD_DESC') . '" />';

    $cont_h = [
        '<img src="' . getPathImage() . 'standard/msg_read.png" title="' . $lang->def('_FREET') . '" alt="' . $lang->def('_FREE') . '" />',
        '<a href="' . $jump_url . '&amp;ord=' . ($ord == 'obj' ? 'obji' : 'obj') . '" title="' . $lang->def('_ORDER_BY') . '">'
        . ($ord == 'obj' ? $img_up : ($ord == 'obji' ? $img_down : '')) . $lang->def('_THREAD') . '</a>',
        $lang->def('_NUMREPLY'),
        '<a href="' . $jump_url . '&amp;ord=' . ($ord == 'auth' ? 'authi' : 'auth') . '" title="' . $lang->def('_ORDER_BY') . '">'
        . ($ord == 'auth' ? $img_up : ($ord == 'authi' ? $img_down : '')) . $lang->def('_AUTHOR') . '</a>',
        $lang->def('_NUMVIEW'),
        //$lang->def('_DATE'),
        '<a href="' . $jump_url . '&amp;ord=' . ($ord == 'post' ? 'posti' : 'post') . '" title="' . $lang->def('_ORDER_BY') . '">'
        . ($ord == 'post' ? $img_up : ($ord == 'posti' ? $img_down : '')) . $lang->def('_LASTPOST') . '</a>',
    ];
    $type_h = ['image', '', 'align_center', 'align_center', 'image',
        //'align_center',
        'align_center', ];
    if ($mod_perm) {
        $cont_h[] = '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" title="' . $lang->def('_MOD') . '" />';
        $type_h[] = 'image';
        $cont_h[] = '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" title="' . $lang->def('_DEL') . '" />';
        $type_h[] = 'image';
    }
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);
    while (list($idT, $id_forum, $t_author, $posted, $title, $num_post, $num_view, $locked, $erased) = sql_fetch_row($re_thread)) {
        $c_css = '';
        // thread author
        $t_author = (isset($authors_names[$t_author])
            ? ($authors_names[$t_author][ACL_INFO_LASTNAME] . $authors_names[$t_author][ACL_INFO_FIRSTNAME] == '' ?
                $acl_man->relativeId($authors_names[$t_author][ACL_INFO_USERID]) :
                $authors_names[$t_author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$t_author][ACL_INFO_FIRSTNAME])
            : $lang->def('_UNKNOWN_AUTHOR')
        );
        // last post author
        if (isset($last_post[$idT])) {
            $author = $last_post[$idT]['author'];
            $last_mess_write = $last_post[$idT]['info'] . ' ( ' . $lang->def('_BY') . ': <span class="mess_author">'
                . (isset($authors_names[$author])
                    ? ($authors_names[$author][ACL_INFO_LASTNAME] . $authors_names[$author][ACL_INFO_FIRSTNAME] == '' ?
                        $acl_man->relativeId($authors_names[$author][ACL_INFO_USERID]) :
                        $authors_names[$author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$author][ACL_INFO_FIRSTNAME])
                    : $lang->def('_UNKNOWN_AUTHOR')
                ) . '</span> )';
        } else {
            $last_mess_write = $lang->def('_NONE');
        }

        $unreadedForum = $session->get('unreaded_forum');
        // status of the thread
        if ($erased) {
            $status = '<img src="' . getPathImage() . 'standard/cancel.png" alt="' . $lang->def('_FREE') . '" />';
        } elseif ($locked) {
            $status = '<img src="' . getPathImage() . 'standard/locked.png" alt="' . $lang->def('_LOCKED') . '" />';
        } elseif (isset($unreadedForum[$idCourse][$id_forum][$idT])) {
            $status = '<img src="' . getPathImage() . 'standard/msg_unread.png" alt="' . $lang->def('_UNREAD') . '" />';
            $c_css = ' class="text_bold"';
        } else {
            $status = '<img src="' . getPathImage() . 'standard/msg_read.png" alt="' . $lang->def('_FREE') . '" />';
        }
        $content = [$status];

        $content[] = ($erased && !$mod_perm ?
            '<div class="forumErased">' . $lang->def('_OPERATION_SUCCESSFUL') . '</div>' :
            '<a' . $c_css . ' href="index.php?modname=forum&amp;op=searchmessage&amp;idThread=' . $idT . '&amp;ini_thread=' . $ini_page . '">'
            . ($search_arg !== ''
                ? preg_replace($search_arg, '<span class="filter_evidence">' . $search_arg . '</span>', $title)
                : $title) . '</a>');
        $content[] = $num_post
            . (isset($unreadedForum[$idCourse][$id_forum][$idT]) && $unreadedForum[$idCourse][$id_forum][$idT] != 'new_thread'
                ? '<br /><span class="forum_notread">(' . $unreadedForum[$idCourse][$id_forum][$idT] . ' ' . $lang->def('_ADD') . ')</span>'
                : '');
        $content[] = $t_author;
        $content[] = $num_view;
        //$content[] = Format::date($posted);
        $content[] = $last_mess_write;
        if ($mod_perm) {
            $content[] = '<a href="index.php?modname=forum&amp;op=modthread&amp;idThread=' . $idT . '&amp;search=1&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_MOD') . ' : ' . strip_tags($title) . '">'
                . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . ' : ' . strip_tags($title) . '" /></a>';
            $content[] = '<a href="index.php?modname=forum&amp;op=delthread&amp;idThread=' . $idT . '&amp;search=1&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '">'
                . '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '" /></a>';
        }
        $tb->addBody($content);
    }
    $GLOBALS['page']->add($tb->getTable(), 'content');

    $GLOBALS['page']->add(
        $nav_bar->getNavBar($ini)
        . '</div>', 'content');
}

function forumsearchmessage()
{
    checkPerm('view');

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $forum = $session->get('forum');
    $search_arg = $forum['search_arg'];

    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_thread = importVar('idThread', true, 0);
    $ini_thread = importVar('ini_thread');

    $sema_perm = checkPerm('sema', true);
    $moderate = checkPerm('moderate', true);
    $mod_perm = checkPerm('mod', true);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_CAPTION_FORUM_MESSAGE'), $lang->def('_CAPTION_FORUM_MESSAGE'));
    $tb->initNavBar('ini', 'link');
    $tb->setLink('index.php?modname=forum&amp;op=searchmessage&amp;idThread=' . $id_thread . '&amp;ini_thread=' . $ini_thread);
    $ini = $tb->getSelectedElement();
    $ini_page = $tb->getSelectedPage();

    // Some info about forum and thread
    $thread_query = '
	SELECT idForum, title, num_post, locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    [$id_forum, $thread_title, $tot_message, $locked_t, $erased_t] = sql_fetch_row(sql_query($thread_query));
    $forum_query = '
	SELECT title, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    [$forum_title, $locked_f] = sql_fetch_row(sql_query($forum_query));
    ++$tot_message;

    $unreadedForum = $session->get('unreaded_forum');
    $idCourse = $session->get('idCourse');
    //set as readed if needed
    if (isset($unreadedForum[$idCourse][$id_forum][$id_thread])) {
        unset($unreadedForum[$idCourse][$id_forum][$id_thread]);
        $session->set('unreaded_forum', $unreadedForum);
        $session->save();
    }

    if (($ini == 0) && (!isset($_GET['result']))) {
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
		SET num_view = num_view + 1
		WHERE idThread = '" . $id_thread . "'");
    }
    $page_title = [
        'index.php?modname=forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=forum&amp;op=search&amp;ini=' . $ini_thread => $thread_title,
        $lang->def('_SEARCH_RESULT_FOR') . ' : ' . $search_arg,
    ];
    if ($erased_t && !$mod_perm && !$moderate) {
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'forum')
            . '<div class="std_block">'
            . $lang->def('_CANNOTENTER')
            . '</div>', 'content');

        return;
    }
    // Who have semantic evaluation
    $forum_sema = [];
    // $re_sema = sql_query('
	// SELECT DISTINCT idmsg
	// FROM %lms_forum_sema');
    // while (list($msg_sema) = sql_fetch_row($re_sema)) {
    //     $forum_sema[$msg_sema] = 1;
    // }

    // Find post
    $messages = [];
    $authors = [];
    $authors_names = [];
    $authors_info = [];
    $re_message = sql_query('
	SELECT idMessage, posted, title, textof, attach, locked, author, modified_by, modified_by_on
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idThread = '" . $id_thread . "'
	ORDER BY posted
	LIMIT $ini, " . Tangerine365\lib\Get::sett('visuItem'));
    while ($record = sql_fetch_assoc($re_message)) {
        $messages[$record['idMessage']] = $record;
        $authors[$record['author']] = $record['author'];
        if ($record['modified_by'] != 0) {
            $authors[$record['modified_by']] = $record['modified_by'];
        }
    }
    $authors_names = &$acl_man->getUsers($authors);
    $level_name = CourseLevel::getLevels();

    // Retriving level and number of post of th authors
    $re_num_post = sql_query('
	SELECT u.idUser, u.level, COUNT(*)
	FROM %lms_forummessage AS m, ' . $GLOBALS['prefix_lms'] . "_courseuser AS u
	WHERE u.idCourse = '" . (int) $idCourse . "' AND m.author = u.idUser AND m.author IN ( " . implode(',', $authors) . ' )
	GROUP BY u.idUser, u.level');
    while (list($id_u, $level_u, $num_post_a) = sql_fetch_row($re_num_post)) {
        $authors_info[$id_u] = ['num_post' => $num_post_a, 'level' => $level_name[$level_u]];
    }
    if (use1GovBranding()) {
        // 1Gov: the matching discussion as message cards. Same links and conditions as the legacy actions
        // below; the title highlight is escaped (the legacy preg_replace($search_arg, …) blanked titles and text).
        $og_arg = stripslashes((string) $search_arg);
        $og_cards = '';
        $me = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $counter = 0;
        foreach ($messages as $id_message => $message_info) {
            ++$counter;
            $m_author = $message_info['author'];
            $m_title = strip_tags($message_info['title']);
            $btns = '';
            if ($moderate || $mod_perm) {
                $btns .= ogForumMsgBtn('index.php?modname=forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                    $message_info['locked'] ? 'lock-open' : 'eye-off', $lang->def($message_info['locked'] ? '_DEMODERATE' : '_MODERATE'),
                    $lang->def($message_info['locked'] ? '_DEMODERATE' : '_MODERATE') . ' : ' . $m_title);
            }
            if ((!$locked_t && !$locked_f) || $mod_perm || $moderate) {
                $btns .= ogForumMsgBtn('index.php?modname=forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                    'quote', $lang->def('_QUOTE'), $lang->def('_REPLY') . ' : ' . $m_title);
            }
            if ($moderate || $mod_perm || $m_author == $me) {
                $btns .= ogForumMsgBtn('index.php?modname=forum&amp;op=modmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page, 'pencil', $lang->def('_MOD'), $lang->def('_MOD_MESSAGE') . ' : ' . $m_title)
                    . ogForumMsgBtn('index.php?modname=forum&amp;op=delmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page, 'trash-2', $lang->def('_DEL'), $lang->def('_DEL') . ' : ' . $m_title, true);
            }
            $og_n = (int) ($authors_info[$m_author]['num_post'] ?? 0);
            $og_cards .= ogForumMessageCard([
                'id' => $id_message,
                'first' => $ini == 0 && $counter == 1,
                'title' => ogForumHighlight($message_info['title'], $og_arg),
                'text' => formatForumMessage($message_info['textof']),
                'posted' => $message_info['posted'],
                'locked' => (bool) $message_info['locked'],
                'avatar' => '<img src="' . ogForumE(getUserProfilePicture((int) $m_author)) . '" alt="">',
                'name' => ogForumUserName($authors_names, $m_author, $acl_man),
                'meta' => array_filter([isset($authors_info[$m_author]['level']) ? ogForumE($authors_info[$m_author]['level']) : '', $og_n . ' ' . ($og_n === 1 ? 'post' : 'posts')]),
                'profile_url' => 'index.php?modname=forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread,
                'attach_url' => $message_info['attach'] != '' ? 'index.php?modname=forum&amp;op=download&amp;id=' . $id_message : '',
                'signature' => $authors_names[$m_author][ACL_INFO_SIGNATURE] ?? '',
                'buttons' => $btns,
            ]);
        }
        $og_head = [];
        if ($moderate || $mod_perm) {
            $og_head[] = ['label' => $lang->def($erased_t ? '_UNERASE' : '_MODERATE'), 'class' => 'btn btn-default',
                'url' => 'index.php?modname=forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="' . ($erased_t ? 'eye' : 'eye-off') . '" aria-hidden="true"></i>'];
            $og_head[] = ['label' => $lang->def($locked_t ? '_FREETHREAD' : '_LOCKTHREAD'), 'class' => 'btn btn-default og-btn-danger-outline',
                'url' => 'index.php?modname=forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="' . ($locked_t ? 'lock-open' : 'lock') . '" aria-hidden="true"></i>'];
        }
        if ((!$locked_t && !$locked_f) || $mod_perm || $moderate) {
            $og_head[] = ['label' => $lang->def('_REPLY'), 'url' => 'index.php?modname=forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="reply" aria-hidden="true"></i>'];
        }
        if ($moderate || $mod_perm) {
            require_once _base_ . '/lib/lib.dialog.php';
            setupHrefDialogBox('a[href*=delmessage]');
        }
        $GLOBALS['page']->add(
            getContentHeader(html_entity_decode(strip_tags((string) $thread_title), ENT_QUOTES), [], 'Search result in ' . html_entity_decode(strip_tags((string) $forum_title), ENT_QUOTES), $og_head)
            . '<div class="std_block og-forum og-forum--thread og-forum--search">'
            . '<p class="og-forum__back"><a class="og-link" href="index.php?modname=forum&amp;op=search&amp;ini=' . (int) $ini_thread . '"><i data-lucide="arrow-left" aria-hidden="true"></i> Back to the results for &ldquo;' . ogForumE($og_arg) . '&rdquo;</a></p>'
            . ($locked_t || $locked_f ? '<div class="og-forum__locked"><i data-lucide="lock" aria-hidden="true"></i> ' . ($locked_f ? 'This forum is locked.' : 'Replies to this discussion are locked.') . '</div>' : '')
            . '<section class="og-forum__msgs" aria-label="Messages">' . $og_cards . '</section>'
            . $tb->getNavBar($ini, $tot_message)
            . '</div>', 'content');

        return;
    }
    $type_h = ['forum_sender', 'forum_text'];
    $cont_h = [$lang->def('_AUTHOR'), $lang->def('_TEXTOF')];
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);

    // Compose messagges display
    $path = $GLOBALS['where_files_relative'] . '/appCore/' . Tangerine365\lib\Get::sett('pathphoto');

    foreach ($messages as $id_message => $message_info) {
        // sender info
        $m_author = $message_info['author'];

        if (isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_AVATAR] != '') {
            $img_size = @getimagesize($path . $authors_names[$m_author][ACL_INFO_AVATAR]);
        }

        $sender = '<div class="forum_author">'
            . (isset($authors_names[$m_author])
                ? ($authors_names[$m_author][ACL_INFO_LASTNAME] . $authors_names[$m_author][ACL_INFO_FIRSTNAME] == '' ?
                    $acl_man->relativeId($authors_names[$m_author][ACL_INFO_USERID]) :
                    $authors_names[$m_author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$m_author][ACL_INFO_FIRSTNAME])
                : $lang->def('_UNKNOWN_AUTHOR')
            )
            . '</div>'
            . '<div class="forum_level">' . $lang->def('_LEVEL') . ' : ' . $authors_info[$m_author]['level'] . '</div>'
            . (isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_AVATAR] != ''
                ? '<img class="forum_avatar' . ($img_size[0] > 150 || $img_size[1] > 150 ? ' image_limit' : '') . '" src="' . $path . $authors_names[$m_author][ACL_INFO_AVATAR] . '" alt="' . $lang->def('_AVATAR') . '" />'
                : '')
            . '<div class="forum_numpost">' . $lang->def('_NUMPOST') . ' : '
            . (isset($authors_info[$m_author]['num_post'])
                ? $authors_info[$m_author]['num_post']
                : 0)
            . '</div>'
            . '<img src="' . getPathImage() . 'standard/identity.png" alt="&gt;" />&nbsp;'
            . '<a href="index.php?modname=forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread . '">' . $lang->def('_VIEW_PROFILE') . '</a>';

        // msg info
        $msgtext = '';

        $msgtext .= '<div class="forum_post_posted">'
            . $lang->def('_DATE') . ' : ' . Format::date($message_info['posted'])
            . ' ( ' . loadDistance($message_info['posted']) . ' )'
            . '</div>';
        if ($message_info['locked']) {
            $msgtext .= '<div class="forum_post_locked">' . $lang->def('_LOCKEDMESS') . '</div>';
        } else {
            if ($message_info['attach'] != '') {
                $msgtext .= '<div class="forum_post_attach">'
                    . '<a href="index.php?modname=forum&amp;op=download&amp;id=' . $id_message . '">'
                    . $lang->def('_ATTACHMENT') . ' : '
                    . '<img src="' . getPathImage() . mimeDetect($message_info['attach']) . '" alt="' . $lang->def('_ATTACHMENT') . '" /></a>'
                    . '</div>';
            }

            $textof = str_replace('[quote]', '<blockquote class="forum_quote">', str_replace('[/quote]', '</blockquote>', $message_info['textof']));
            $msgtext .= '<div class="forum_post_title">' . $lang->def('_SUBJECT') . ' : '
                . ($search_arg !== ''
                    ? preg_replace($search_arg, '<span class="filter_evidence">' . $search_arg . '</span>', $message_info['title'])
                    : $message_info['title'])
                . '</div>';
            $msgtext .= '<div class="forum_post_text">'
                . ($search_arg !== ''
                    ? preg_replace($search_arg, '<span class="filter_evidence">' . $search_arg . '</span>', $textof)
                    : $textof)
                . '</div>';

            if ($message_info['modified_by'] != 0) {
                $modify_by = $message_info['modified_by'];
                $msgtext .= '<div class="forum_post_modified_by">'
                    . $lang->def('_MODIFY_BY') . ' : '
                    . (isset($authors_names[$modify_by])
                        ? ($authors_names[$modify_by][ACL_INFO_LASTNAME] . $authors_names[$modify_by][ACL_INFO_FIRSTNAME] == '' ?
                            $acl_man->relativeId($authors_names[$modify_by][ACL_INFO_USERID]) :
                            $authors_names[$modify_by][ACL_INFO_LASTNAME] . ' ' . $authors_names[$modify_by][ACL_INFO_FIRSTNAME])
                        : $lang->def('_UNKNOWN_AUTHOR')
                    )
                    . ' ' . $lang->def('_ON') . ' : '
                    . Format::date($message_info['modified_by_on'])
                    . '</div>';
            }

            if (isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_SIGNATURE] != '') {
                $msgtext .= '<div class="forum_post_sign_separator"></div>'
                    . '<div class="forum_post_sign">'
                    . $authors_names[$m_author][ACL_INFO_SIGNATURE]
                    . '</div>';
            }
        }
        $content = [$sender, $msgtext];
        $tb->addBody($content);

        // some action that you can do with this message
        $action = '';
        if ($moderate || $mod_perm) {
            if ($message_info['locked']) {
                $action .= '<a href="index.php?modname=forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                    . 'title="' . $lang->def('_DEMODERATE') . ' : ' . strip_tags($message_info['title']) . '">'
                    . '<img src="' . getPathImage() . 'standard/demoderate.png" alt="' . $lang->def('_DEMODERATE') . ' : ' . strip_tags($message_info['title']) . '" /> '
                    . $lang->def('_DEMODERATE') . '</a> ';
            } else {
                $action .= '<a href="index.php?modname=forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                    . 'title="' . $lang->def('_MODERATE') . ' : ' . strip_tags($message_info['title']) . '">'
                    . '<img src="' . getPathImage() . 'standard/moderate.png" alt="' . $lang->def('_MODERATE') . ' : ' . strip_tags($message_info['title']) . '" /> '
                    . $lang->def('_MODERATE') . '</a> ';
            }
        }
        if ((!$locked_t && !$locked_f) || $mod_perm || $moderate) {
            $action .= '<a href="index.php?modname=forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_REPLY') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<img src="' . getPathImage() . 'standard/reply.png" alt="' . $lang->def('_REPLY') . ' : ' . strip_tags($message_info['title']) . '" /> '
                . $lang->def('_QUOTE') . '</a>';
        }
        if ($moderate || $mod_perm || ($m_author == \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
            $action .= '<a href="index.php?modname=forum&amp;op=modmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_MOD_MESSAGE') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . ' : ' . strip_tags($message_info['title']) . '" /> '
                . $lang->def('_MOD') . '</a>'
                . '<a href="index.php?modname=forum&amp;op=delmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_DEL') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . ' : ' . strip_tags($message_info['title']) . '" /> '
                . $lang->def('_DEL') . '</a> ';
        }
        $tb->addBodyExpanded($action, 'forum_action');
    }
    if ((!$locked_t && !$locked_f) || $mod_perm || $moderate) {
        $tb->addActionAdd(
            '<a href="index.php?modname=forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '" title="' . $lang->def('_REPLY') . '">'
            . '<img src="' . getPathImage() . 'standard/add.png" alt="' . $lang->def('_ADD') . '" /> '
            . $lang->def('_REPLY') . '</a>'
        );
    }
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block fm-page fm-thread-page">'
        . Form::openForm('search_forum', 'index.php?modname=forum&amp;op=search&amp;idThread=' . $id_thread)
        . '<div class="quick_search_form">'
        . '<label for="search_arg">' . $lang->def('_SEARCH_LABEL') . '</label> '
        . Form::getInputTextfield('search_t',
            'search_arg',
            'search_arg',
            $search_arg,
            $lang->def('_SEARCH'), 255, '')
        . '<input class="search_b" type="submit" id="search_button" name="search_button" value="' . $lang->def('_SEARCH') . '" />'
        . '</div>'
        . Form::closeForm(), 'content');

    if ($moderate || $mod_perm) {
        $GLOBALS['page']->add(
            '<div class="forum_action_top">'
            . '<a href="index.php?modname=forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
            . ($locked_t
                ? '<img src="' . getPathImage() . 'standard/msg_read.png" alt="' . $lang->def('_FREE') . '" /> ' . $lang->def('_FREETHREAD')
                : '<img src="' . getPathImage() . 'standard/locked.png" alt="' . $lang->def('_LOCKTHREAD') . '" /> ' . $lang->def('_LOCKTHREAD'))
            . '</a> '
            . '<a href="index.php?modname=forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
            . ($erased_t
                ? '<img src="' . getPathImage() . 'standard/msg_read.png" alt="' . $lang->def('_UNERASE') . '" /> ' . $lang->def('_UNERASE')
                : '<img src="' . getPathImage() . 'standard/moderate.png" alt="' . $lang->def('_MODERATE') . '" /> ' . $lang->def('_MODERATE')
            )
            . '</a>'
            . '</div>', 'content');
    }
    $GLOBALS['page']->add($tb->getTable(), 'content');
    if ($moderate || $mod_perm) {
        $GLOBALS['page']->add(
            '<div class="forum_action_bottom">'
            . '<a href="index.php?modname=forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
            . ($locked_t
                ? '<img src="' . getPathImage() . 'standard/msg_read.png" alt="' . $lang->def('_FREE') . '" /> ' . $lang->def('_FREETHREAD')
                : '<img src="' . getPathImage() . 'standard/locked.png" alt="' . $lang->def('_LOCKTHREAD') . '" /> ' . $lang->def('_LOCKTHREAD'))
            . '</a> '
            . '<a href="index.php?modname=forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
            . ($erased_t
                ? '<img src="' . getPathImage() . 'standard/msg_read.png" alt="' . $lang->def('_UNERASE') . '" /> ' . $lang->def('_UNERASE')
                : '<img src="' . getPathImage() . 'standard/moderate.png" alt="' . $lang->def('_MODERATE') . '" /> ' . $lang->def('_MODERATE')
            )
            . '</a>'
            . '</div>', 'content');
    }
    $GLOBALS['page']->add(
        $tb->getNavBar($ini, $tot_message)
        . '</div>', 'content');
}

//-XXX: notify functions-----------------------------------------------------//

/**
 * Register a new notify.
 *
 * @param string $notify_is_a specifie if the notify is for a thread or for a forum
 * @param int    $id_notify   specifie the id of the resource
 * @param int    $id_user     the user
 *
 * @return bool true if success false otherwise
 */
function setNotify($notify_is_a, $id_notify, $id_user)
{
    checkPerm('view');

    $query_notify = '
	INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forum_notifier
	( id_notify, id_user, notify_is_a ) VALUES (
		'" . $id_notify . "',
		'" . $id_user . "',
		'" . ($notify_is_a == 'forum' ? 'forum' : 'thread') . "' )";

    return sql_query($query_notify);
}

/**
 * Erase a register notify.
 *
 * @param string $notify_is_a specifie if the notify is for a thread or for a forum
 * @param int    $id_notify   specifie the id of the resource
 * @param int    $id_user     the user
 *
 * @return bool true if success false otherwise
 */
function unsetNotify($notify_is_a, $id_notify, $id_user = false)
{
    checkPerm('view');

    $query_notify = '
	DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forum_notifier
	WHERE id_notify = '" . $id_notify . "' AND
		notify_is_a = '" . ($notify_is_a == 'forum' ? 'forum' : 'thread') . "' ";
    if ($id_user !== false) {
        $query_notify .= " AND id_user = '" . $id_user . "'";
    }

    return sql_query($query_notify);
}

/**
 * Return if a user as set a notify for a resource.
 *
 * @param string $notify_is_a specifie if the notify is for a thread or for a forum
 * @param int    $id_notify   specifie the id of the resource
 * @param int    $id_user     the user
 *
 * @return bool true if exists false otherwise
 */
function issetNotify($notify_is_a, $id_notify, $id_user)
{
    checkPerm('view');

    $query_notify = '
	SELECT id_notify
	FROM ' . $GLOBALS['prefix_lms'] . "_forum_notifier
	WHERE id_notify = '" . $id_notify . "' AND
		id_user = '" . $id_user . "' AND
		notify_is_a = '" . ($notify_is_a == 'forum' ? 'forum' : 'thread') . "'";
    $re = sql_query($query_notify);

    return sql_num_rows($re) == 0 ? false : true;
}

/**
 * Return all the users registered notify.
 *
 * @param int    $id_user     the user
 * @param string $notify_is_a specifie if the notify is for a thread or for a forum
 *
 * @return array [thread]=>(  [id] => id, ...), [forum]=>(  [id] => id, ...)
 */
function getAllNotify($id_user, $notify_is_a = false)
{
    checkPerm('view');

    $notify = [];
    $query_notify = '
	SELECT id_notify, notify_is_a
	FROM ' . $GLOBALS['prefix_lms'] . "_forum_notifier
	WHERE id_user = '" . $id_user . "'";
    if ($notify_is_a !== false) {
        $query_notify .= " AND notify_is_a = '" . ($notify_is_a == 'forum' ? 'forum' : 'thread') . "'";
    }
    $re = sql_query($query_notify);
    while (list($id_n, $n_is_a) = sql_fetch_row($re)) {
        $notify[$n_is_a][$id_n] = $id_n;
    }

    return $notify;
}

function launchNotify($notify_is_a, $id_notify, $description, &$msg_composer)
{
    require_once _base_ . '/lib/lib.eventmanager.php';

    $recipients = [];
    $query_notify = '
	SELECT id_user
	FROM ' . $GLOBALS['prefix_lms'] . "_forum_notifier
	WHERE id_notify = '" . $id_notify . "' AND
		notify_is_a = '" . ($notify_is_a == 'forum' ? 'forum' : 'thread') . "' AND
		id_user <> '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'";
    if ($notify_is_a !== false) {
        $query_notify .= " AND notify_is_a = '" . ($notify_is_a == 'forum' ? 'forum' : 'thread') . "'";
    }
    $re = sql_query($query_notify);
    echo $query_notify;
    while (list($id_user) = sql_fetch_row($re)) {
        $recipients[] = $id_user;
    }
    if (!empty($recipients)) {
        createNewAlert(($notify_is_a == 'forum' ? 'ForumNewThread' : 'ForumNewResponse'),
            'forum',
            ($notify_is_a == 'forum' ? 'new_thread' : 'responce'),
            1,
            $description,
            $recipients,
            $msg_composer);
    }

    return;
}

function moveThread($id_thread, $id_forum)
{
    require_once _base_ . '/lib/lib.form.php';

    $lang = &Tangerine365Language::CreateInstance('forum');

    $mod_perm = checkPerm('mod', true);
    $moderate = checkPerm('moderate', true);
    // staff only, and only into a forum of the current course: the confirm branch below moved any thread into any forum
    // (including another course's) for anyone who opened the URL
    if (!$mod_perm && !$moderate) {
        exit("You can't access");
    }
    if (isset($_GET['confirm']) && importVar('confirm', true, 0)) {
        [$dest_course] = sql_fetch_row(sql_query('SELECT idCourse FROM %lms_forum WHERE idForum = ' . (int) importVar('new_forum', true, 0))) ?: [null];
        if ($dest_course === null || (int) $dest_course !== (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse')) {
            exit("You can't access");
        }
    }

    $action = importVar('action', true, 0);

    if (isset($_GET['confirm'])) {
        $id_new_forum = importVar('new_forum', true, 0);
        $id_thread = importVar('id_thread', true, 0);
        $id_forum = importVar('id_forum', true, 0);
        $confirm = importVar('confirm', true, 0);

        if ($confirm) {
            // Move the thread to the new forum
            $query = 'UPDATE %lms_forumthread' .
                " SET idForum = '" . $id_new_forum . "'" .
                " WHERE idThread = '" . $id_thread . "'";

            $result = sql_query($query);

            // Select thenumber of the post in the thread
            $query_2 = 'SELECT num_post' .
                ' FROM %lms_forumthread' .
                " WHERE idThread = '" . $id_thread . "'";

            [$num_post] = sql_fetch_row(sql_query($query_2));

            // Update the forum info
            $query_3 = 'SELECT idForum, num_thread, num_post' .
                ' FROM %lms_forum' .
                " WHERE idForum = '" . $id_forum . "'" .
                " OR idForum = '" . $id_new_forum . "'";

            $result_3 = sql_query($query_3);

            $num_post_update = [];
            $num_thread_update = [];

            while (list($idForum, $num_thread_3, $num_post_3) = sql_fetch_row($result_3)) {
                if ($idForum == $id_forum) {
                    $num_post_update[$idForum] = $num_post_3 - $num_post;
                    $num_thread_update[$idForum] = $num_thread_3 - 1;
                } else {
                    $num_post_update[$idForum] = $num_post_3 + $num_post;
                    $num_thread_update[$idForum] = $num_thread_3 + 1;
                }
            }

            $last_message_update = [];

            $query_4 = 'SELECT idMessage' .
                ' FROM %lms_forummessage' .
                ' WHERE idThread IN' .
                '(' .
                ' SELECT idThread' .
                ' FROM %lms_forumthread' .
                " WHERE idForum = '" . $id_forum . "'" .
                ')' .
                ' ORDER BY posted DESC' .
                ' LIMIT 0,1';

            [$last_message_update[$id_forum]] = sql_fetch_row(sql_query($query_4));

            $query_5 = 'SELECT idMessage' .
                ' FROM %lms_forummessage' .
                ' WHERE idThread IN' .
                '(' .
                ' SELECT idThread' .
                ' FROM %lms_forumthread' .
                " WHERE idForum = '" . $id_new_forum . "'" .
                ')' .
                ' ORDER BY posted DESC' .
                ' LIMIT 0,1';

            [$last_message_update[$id_new_forum]] = sql_fetch_row(sql_query($query_5));

            $query_update_1 = 'UPDATE %lms_forum' .
                " SET num_post = '" . $num_post_update[$id_forum] . "'," .
                " num_thread='" . $num_thread_update[$id_forum] . "'," .
                " last_post = '" . $last_message_update[$id_forum] . "'" .
                " WHERE idForum = '" . $id_forum . "'";

            $result_update_1 = sql_query($query_update_1);

            $query_update_2 = 'UPDATE %lms_forum' .
                " SET num_post = '" . $num_post_update[$id_new_forum] . "'," .
                " num_thread='" . $num_thread_update[$id_new_forum] . "'," .
                " last_post = '" . $last_message_update[$id_new_forum] . "'" .
                " WHERE idForum = '" . $id_new_forum . "'";

            $result_update_2 = sql_query($query_update_2);
            // recount both forums from their rows (lib.forum_ui.php): the +/- above moved the reply count, not the messages
            forumRefreshLastPost((int) $id_forum);
            forumRefreshLastPost((int) $id_new_forum);
            forumAuditEvent('Forum Thread Move', 'Forum thread moved to another forum', 'forum.thread_moved', 'forum_thread', $id_thread, null, ['From forum ID' => $id_forum, 'To forum ID' => $id_new_forum]);
        }
        Util::jump_to('index.php?modname=forum&amp;op=thread&idForum=' . $id_forum);
    }

    if ($action) {
        $id_new_forum = importVar('new_forum', true, 0);
        $id_thread = importVar('id_thread', true, 0);
        $id_forum = importVar('id_forum', true, 0);

        [$title] = sql_fetch_row(sql_query('SELECT title' .
            ' FROM %lms_forumthread' .
            " WHERE idThread = '" . $id_thread . "'"));

        [$from_forum] = sql_fetch_row(sql_query('SELECT title' .
            ' FROM %lms_forum' . //thread" .
            " WHERE idForum = '" . $id_forum . "'"));

        [$to_forum] = sql_fetch_row(sql_query('SELECT title' .
            ' FROM %lms_forum' .
            " WHERE idForum = '" . $id_new_forum . "'"));

        $GLOBALS['page']->add(
            getTitleArea($lang->def('_MOVE'), 'forum')
            . '<div class="std_block">'
            . (use1GovBranding()
                ? ogForumConfirmUi('Move this discussion?', '<p class="og-confirm__subject">' . $title . '</p><p class="og-confirm__move"><span>' . $from_forum . '</span> <i data-lucide="arrow-right" aria-hidden="true"></i> <span>' . $to_forum . '</span></p>', true,
                    'index.php?modname=forum&amp;op=movethread&amp;new_forum=' . $id_new_forum . '&amp;id_thread=' . $id_thread . '&amp;id_forum=' . $id_forum . '&amp;confirm=1',
                    'index.php?modname=forum&amp;op=movethread&amp;id_forum=' . $id_forum . '&amp;confirm=0',
                    'Move discussion', 'Its messages move with it.', false)
                : getModifyUi($lang->def('_AREYOUSURE_MOVE'),
                '<span>' . $lang->def('_TITLE') . ' : </span> "' . $title . '"' . ' ' . $lang->def('_FROM_FORUM') . ' "' . $from_forum . '" ' . $lang->def('_TO_FORUM') . ' "' . $to_forum . '"',
                true,
                'index.php?modname=forum&amp;op=movethread&amp;new_forum=' . $id_new_forum . '&amp;id_thread=' . $id_thread . '&amp;id_forum=' . $id_forum . '&amp;confirm=1',
                'index.php?modname=forum&amp;op=movethread&amp;id_forum=' . $id_forum . '&amp;confirm=0'
            ))
            . '</div>', 'content'
        );
    } else {
        $id_course = (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        $id_forum = importVar('id_forum', true, 0);

        $list_forum = [];

        $query = 'SELECT idForum, title' .
            ' FROM %lms_forum' .
            " WHERE idCourse = '" . $id_course . "'" .
            " AND idForum <> '" . $id_forum . "'";

        $result = sql_query($query);

        while (list($id_forum_b, $title) = sql_fetch_row($result)) {
            $list_forum[$id_forum_b] = $title;
        }

        $GLOBALS['page']->add(
            getTitleArea($lang->def('_MOVE'), 'forum')
            . '<div class="std_block">'
            . Form::openForm('search_forum', 'index.php?modname=forum&amp;op=movethread&amp;id_thread=' . $id_thread . '&amp;id_forum=' . $id_forum . '&amp;action=1')
            . '<div class="form_line_l">'
            . Form::getDropdown($lang->def('_MOVE_TO_FORUM'), 'new_forum', 'new_forum', $list_forum)
            . '<input class="search_b" type="submit" id="move_thread" name="move_thread" value="' . $lang->def('_MOVE') . '" />'
            . '</div>'
            . Form::closeForm()
            . '</div>', 'content'
        );
    }
}

function addUnreadNotice($id_forum)
{
    $idCourse = (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $query_view_forum = 'SELECT idMember
	FROM ' . $GLOBALS['prefix_lms'] . "_forum_access
	WHERE idForum = '" . $id_forum . "'";
    $re_view = sql_query($query_view_forum);
    if (sql_num_rows($re_view)) {
        $members = [];
        while (list($idst) = sql_fetch_row($re_view)) {
            $members[] = $idst;
        }

        $interested_user = [];
        $aclman = \Tangerine365\lib\Tangerine365::getAclManager();
        $interested_user = $aclman->getGroupListMembers($members);
        $interested_user = array_merge($interested_user, $members);

        $query = 'UPDATE ' . $GLOBALS['prefix_lms'] . "_courseuser
		SET new_forum_post = new_forum_post + 1
		WHERE idCourse = '" . (int) $id . "' AND idUser IN (" . implode(',', $interested_user) . ') ';
        sql_query($query);
    } else {
        $query = 'UPDATE ' . $GLOBALS['prefix_lms'] . "_courseuser
		SET new_forum_post = new_forum_post + 1
		WHERE idCourse = '" . (int) $idCourse . "'";
        sql_query($query);
    }
}

function export()
{
    require_once _base_ . '/lib/lib.download.php';
    require_once _adm_ . '/lib/lib.tags.php';

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $tags = new Tags('lms_forum');
    $id_forum = Tangerine365\lib\Get::req('idForum', DOTY_INT, 0);
    // staff only (the export link is only shown to "mod"), and only a forum of the current course: the id was not checked,
    // so any course member could download every message of any forum, including other courses'
    $idCourse_export = (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    [$forum_course] = sql_fetch_row(sql_query('SELECT idCourse FROM %lms_forum WHERE idForum = ' . (int) $id_forum)) ?: [null];
    if (!checkPerm('mod', true) || $forum_course === null || (int) $forum_course !== $idCourse_export) {
        exit("You can't access");
    }
    $csv_string = '';
    $file_nme = '';
    $tag_list = [];

    if ($id_forum) {
        $query = 'SELECT idThread, title, num_post'
            . ' FROM %lms_forumthread'
            . " WHERE idForum = '" . $id_forum . "'";

        $result = sql_query($query);

        if (sql_num_rows($result));

        $tmp = [];
        $id_list = [];

        while (list($id_thread, $thread_title, $num_post) = sql_fetch_row($result)) {
            $tmp['int'] = '"nomethread";"n.msg";"titolomsg";"autore";"data";"corpomsg";"allegato";"id_msg"';

            $query_msg = 'SELECT title, author, posted, textof, attach, idMessage'
                . ' FROM %lms_forummessage'
                . " WHERE idThread = '" . $id_thread . "'";

            $result_msg = sql_query($query_msg);

            ++$num_post;

            while (list($message_title, $author, $posted, $textof, $attach, $idMessage) = sql_fetch_row($result_msg)) {
                $sender_info = $acl_man->getUser($author, false);
                $author = ($sender_info[ACL_INFO_LASTNAME] . $sender_info[ACL_INFO_FIRSTNAME] == '' ?
                    $acl_man->relativeId($sender_info[ACL_INFO_USERID]) :
                    $sender_info[ACL_INFO_LASTNAME] . ' ' . $sender_info[ACL_INFO_FIRSTNAME]);

                $posted = Format::date($posted);

                $tmp[$idMessage] = '"' . str_replace('"', '\"', $thread_title) . '";"' . $num_post . '";"' . str_replace('"', '\"', $message_title) . '";"' . $author . '";"' . $posted . '";"' . str_replace('"', '\"', $textof) . '";"' . $attach . '";"' . $idMessage . '"';
                $id_list[] = $idMessage;
            }
        }

        $tags_associated = $tags->getResourcesOccurrenceTags($id_list);

        $number_of_tag = 0;

        if (count($tags_associated)) {
            foreach ($tags_associated as $tag_tmp) {
                foreach ($tag_tmp as $tmp_tag) {
                    if (!in_array($tmp_tag['tag'], $tag_list)) {
                        $tag_list[] = $tmp_tag['tag'];
                        ++$number_of_tag;
                    }
                }
            }

            reset($tags_associated);

            foreach ($tag_list as $tag_name) {
                $tmp['int'] .= ';"' . str_replace('"', '\"', $tag_name) . '"';
            }

            reset($tag_list);
        }

        $csv_string .= $tmp['int'] . "\r\n";

        unset($tmp['int']);

        foreach ($tmp as $id_message => $string) {
            $csv_string .= $string;

            if (count($tags_associated)) {
                if (isset($tags_associated[$id_message])) {
                    foreach ($tag_list as $tag_name) {
                        if (isset($tags_associated[$id_message][$tag_name])) {
                            $csv_string .= ';"' . str_replace('"', '\"', $tags_associated[$id_message][$tag_name]['occurences']) . '"';
                        } else {
                            $csv_string .= ';"0"';
                        }
                    }
                } else {
                    for ($i = 0; $i < $number_of_tag; ++$i) {
                        $csv_string .= ';"0"';
                    }
                }
            }

            $csv_string .= "\r\n";
        }

        $query_forum = 'SELECT title'
            . ' FROM %lms_forum'
            . " WHERE idForum = '" . $id_forum . "'";

        [$forum_title] = sql_fetch_row(sql_query($query_forum));

        $file_name = str_replace(
                ['\\', '/', ':', '\'', '\*', '?', '"', '<', '>', '|'],
                ['', '', '', '', '', '', '', '', '', ''],
                $forum_title) . '.csv';

        sendStrAsFile($csv_string, $file_name);
    }
}

function getEmoticonsArr()
{
    return [
        'access',
        'agent',
        'amor',
        'angel_smile',
        'angry_smile',
        'arts',
        'atlantik',
        'background',
        'bell',
        'blank',
        'broken_heart',
        'browser',
        'bug',
        'cache',
        'cake',
        'clanbomber',
        'colors',
        'confused_smile',
        'cookie',
        'cry_smile',
        'date',
        'designer',
        'devil_smile',
        'edu_languages',
        'edu_mathematics',
        'edu_miscellaneous',
        'edu_science',
        'email',
        'embaressed_smile',
        'envelope',
        'error',
        'filetypes',
        'heart',
        'important',
        'irkick',
        'kalarm',
        'kalzium',
        'kasteroids',
        'kate',
        'kbrunch',
        'kcalc',
        'kchart',
        'kcoloredit',
        'kdict',
        'kdmconfig',
        'kfm_home',
        'kiss',
        'kjobviewer',
        'knewsticker',
        'knotes',
        'kopete',
        'kopete_offline',
        'kopete_some_online',
        'korganizer',
        'korn',
        'ktip',
        'kweather',
        'laptop_pcmcia',
        'licq',
        'lightbulb',
        'locale',
        'mycomputer',
        'omg_smile',
        'package_favorite',
        'package_games_strategy',
        'package_toys',
        'personal',
        'regular_smile',
        'sad_smile',
        'shades_smile',
        'teeth_smile',
        'thumbs_down',
        'thumbs_up',
        'tounge_smile',
        'whatchutalkingabout_smile',
        'wink_smile',
    ];
}

//---------------------------------------------------------------------------//

/**
 * 1Gov course forum list: same rows (already filtered by forum_access for learners), unread markers from
 * the session, the same move/permission/export/edit/delete links, as the Community forum list design.
 * Thread/post counts are counted live: forum.num_thread / num_post are NULL for forums created in 1Gov.
 */
function ogCourseForumList($re_forum, int $tot_forum, int $ini, array $last_post, array $authors_names, int $idCourse, bool $mod_perm, $tb, $lang, $acl_man): void
{
    $counts = [];
    $re_count = sql_query('SELECT t.idForum, COUNT(DISTINCT t.idThread), COUNT(m.idMessage)
        FROM %lms_forumthread AS t JOIN %lms_forum AS f ON f.idForum = t.idForum
        LEFT JOIN %lms_forummessage AS m ON m.idThread = t.idThread
        WHERE f.idCourse = ' . $idCourse . ' GROUP BY t.idForum');
    while ($re_count && (list($idF_c, $threads_c, $posts_c) = sql_fetch_row($re_count))) {
        $counts[(int) $idF_c] = [(int) $threads_c, (int) $posts_c];
    }
    $last = [];
    $re_last = sql_query('SELECT f.idForum, m.posted, m.title FROM %lms_forum AS f JOIN %lms_forummessage AS m ON f.last_post = m.idMessage WHERE f.idCourse = ' . $idCourse);
    while ($re_last && (list($idF_l, $posted_l, $title_l) = sql_fetch_row($re_last))) {
        $last[(int) $idF_l] = [$posted_l, $title_l];
    }
    $unreaded = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('unreaded_forum');

    $head = ['Forum', 'Threads', 'Posts', 'Last message'];
    $styles = ['', 'align_center', 'align_center', ''];
    if ($mod_perm) {
        $head[] = 'Actions';
        $styles[] = 'image';
    }
    $tb->setColsStyle($styles);
    $tb->addHead($head);
    $i = 1;
    $shown = 0;
    $sum_t = 0;
    $sum_p = 0;
    while (list($idF, $title, $descr, , , $locked) = sql_fetch_row($re_forum)) {
        ++$shown;
        [$num_thread, $num_post] = $counts[(int) $idF] ?? [0, 0];
        $sum_t += $num_thread;
        $sum_p += $num_post;
        $mess_notread = 0;
        $thread_notread = 0;
        foreach ((array) ($unreaded[$idCourse][$idF] ?? []) as $n_mess) {
            if ($n_mess != 'new_thread') {
                $mess_notread += (int) $n_mess;
            } else {
                ++$thread_notread;
            }
        }
        $url = 'index.php?modname=forum&amp;op=thread&amp;idForum=' . $idF;
        $descr = trim(strip_tags(stripslashes((string) $descr)));
        $row = [
            '<a class="og-forum__topic' . ($mess_notread || $thread_notread ? ' text_bold' : '') . '" href="' . $url . '">'
                . '<i data-lucide="' . ($locked ? 'lock' : 'message-square-text') . '" aria-hidden="true"></i> ' . $title . '</a>'
                . ($locked ? '<span class="og-forum__last-meta">' . Lang::t('_LOCKED', 'forum') . '</span>' : '')
                . ($descr !== '' ? '<div class="text-muted forum_desc text-truncate-2">' . ogForumE($descr) . '</div>' : ''),
            '<span class="og-count og-count--threads">' . $num_thread . '</span>' . ($thread_notread ? '<span class="og-count__new">' . $thread_notread . ' new</span>' : ''),
            '<span class="og-count og-count--posts">' . $num_post . '</span>' . ($mess_notread ? '<span class="og-count__new">' . $mess_notread . ' new</span>' : ''),
            ogForumLast($url, $last[(int) $idF][1] ?? null, $last[(int) $idF][0] ?? null,
                isset($last_post[$idF]) ? ogForumUserName($authors_names, $last_post[$idF]['author'], $acl_man) : '', 'No messages yet'),
        ];
        if ($mod_perm) {
            $t = strip_tags($title);
            $row[] = '<div class="og-forum__actions">'
                . ($i != 1 ? ogForumAct('index.php?modname=forum&amp;op=moveupforum&amp;idForum=' . $idF, 'arrow-up', $lang->def('_MOVE_UP')) : '')
                . ($i != $tot_forum ? ogForumAct('index.php?modname=forum&amp;op=downforum&amp;idForum=' . $idF, 'arrow-down', $lang->def('_MOVE_DOWN')) : '')
                . ogForumAct('index.php?modname=forum&amp;op=modforumaccess&amp;idForum=' . $idF . '&amp;load=1', 'user-round-pen', $lang->def('_VIEW_PERMISSION'))
                . ogForumAct('index.php?modname=forum&amp;op=export&amp;idForum=' . $idF, 'file-down', $lang->def('_EXPORT_CSV') . ': ' . $t)
                . ogForumAct('index.php?modname=forum&amp;op=modforum&amp;idForum=' . $idF, 'pencil', $lang->def('_MOD') . ': ' . $t)
                . ogForumAct('index.php?modname=forum&amp;op=delforum&amp;idForum=' . $idF, 'trash-2', $lang->def('_DEL') . ': ' . $t, true)
                . '</div>';
        }
        $tb->addBody($row);
        ++$i;
    }
    if ($mod_perm) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=delforum]');
    }
    $sub = sprintf('%d %s · %d %s · %d %s', $shown, $shown === 1 ? 'forum' : 'forums', $sum_t, $sum_t === 1 ? 'thread' : 'threads', $sum_p, $sum_p === 1 ? 'post' : 'posts');
    $GLOBALS['page']->add(
        getContentHeader('Course forum', [], 'Discussions for the people taking this course.',
            $mod_perm ? [['label' => $lang->def('_ADDFORUM'), 'url' => 'index.php?modname=forum&amp;op=addforum', 'icon' => '<i data-lucide="plus" aria-hidden="true"></i>']] : [])
        . '<div class="std_block og-forum">'
        . ogForumSearchPanel('index.php?modname=forum&amp;op=search', 'Search discussions in this course')
        . ogForumListPanel('Forums', $sub, $shown > 0
            ? $tb->getTable() . $tb->getNavBar($ini, $tot_forum)
            : ogForumEmpty('messages-square', 'No forums yet', $mod_perm ? 'Add a forum to start a discussion space for this course.' : 'Forums for this course will appear here.'))
        . '</div>', 'content');
}


function forumDispatch($op)
{
    require_once _base_ . '/lib/lib.urlmanager.php';
    $url_man = UrlManager::getInstance('forum');
    $url_man->setStdQuery('index.php?modname=forum&op=forum');

    $idForum = sanitizeInt($_GET['idForum']);

    switch ($op) {
        case 'forum':
            forum();
            break;
        //-----------------------------------------------//
        case 'addforum':
            addforum();
            break;
        case 'insforum':
            insforum();
            break;
        //-----------------------------------------------//
        case 'modforum':
            modforum();
            break;
        case 'upforum':
            upforum();
            break;
        case 'downforum':
            moveforum(sanitizeInt($idForum), 'down');
            break;
        case 'moveupforum':
            moveforum(sanitizeInt($idForum), 'up');
            break;
        case 'modstatus':
            changestatus();
            break;
        case 'export':
            export();
            break;
        //-----------------------------------------------//
        case 'delforum':
            delforum();
            break;
        //-----------------------------------------------//
        case 'modforumaccess':
            modforumaccess();
            break;
        //-----------------------------------------------//
        case 'thread':
            thread();
            break;
        //-----------------------------------------------//
        case 'addthread':
            addthread();
            break;
        case 'insthread':
            insthread();
            break;
        //-----------------------------------------------//
        case 'modthread':
            modthread();
            break;
        case 'movethread':
            $id_thread = importVar('id_thread', true, 0);
            $id_forum = importVar('id_forum', true, 0);
            moveThread($id_thread, $id_forum);

            break;
        case 'upthread':
            upthread();
            break;
        //-----------------------------------------------//
        case 'delthread':
            delthread();
            break;
        //-----------------------------------------------//
        case 'message':
            message();
            break;
        case 'moderatemessage':
            moderatemessage();
            break;
        case 'modstatusthread':
            modstatusthread();
            break;
        case 'changeerased':
            changeerase();
            break;
        //-----------------------------------------------//
        case 'addmessage':
            addmessage();
            break;
        case 'insmessage':
            insmessage();
            break;
        //-----------------------------------------------//
        case 'modmessage':
            modmessage();
            break;
        case 'upmessage':
            upmessage();
            break;
        //-----------------------------------------------//
        case 'delmessage':
            delmessage();
            break;
        //-----------------------------------------------//
        case 'viewprofile':
            viewprofile();
            break;
        //-----------------------------------------------//
        case 'editsema':
            editsema();
            break;
        case 'savesema':
            savesema();
            break;
        //-----------------------------------------------//
        case 'download':
            checkPerm('view');
            require_once _base_ . '/lib/lib.download.php';

            $id = sanitizeInt($_GET['id']);
            [$title, $attach] = sql_fetch_row(sql_query('
			SELECT title, attach
			FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
			WHERE idMessage=$id"));
            if (!$attach) {
                $GLOBALS['page']->add(getErrorUi('Sorry, such file does not exist!'), 'content');

                return;
            }
            //recognize mime type
            $expFileName = explode('.', $attach);
            $totPart = count($expFileName) - 1;

            $path = '/appLms/' . Tangerine365\lib\Get::sett('pathforum');
            //send file
            sendFile($path, $attach, $expFileName[$totPart]);
            break;
        //-----------------------------------------------//
        case 'search':
            forumsearch();
            break;
        case 'searchmessage':
            forumsearchmessage();
            break;
        //-----------------------------------------------//
    }
}
