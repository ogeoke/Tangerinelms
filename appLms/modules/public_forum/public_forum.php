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

define('PUBLIC_FORUM_COURSE_ID', 0);
define('PUBLIC_FORUM_EDITION_ID', 0);
define('PUBLIC_FORUM_COURSE_NAME', 'Public Forum');

/**
 * Audit helper for public forum events (creation, edits, moderation, deletions...).
 */
function publicForumAuditEvent($action, $summary, $eventType, $resourceType, $id, $name = null, array $context = [])
{
    \Tangerine365\lib\Audit\AuditLog::record($action, [
        'summary' => $summary,
        'event_type' => $eventType,
        'category' => 'forum',
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource($resourceType, $id, $name !== null ? stripslashes(strip_tags((string) $name)) : null),
        'context' => ['Public forum' => 'Yes'] + $context,
    ]);
}

function loadUnreaded()
{
    $id_course = PUBLIC_FORUM_COURSE_ID;

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $unreadedForum = $session->get('unreaded_forum');
    if (!isset($unreadedForum[$id_course])) {
        $session->remove('unreaded_forum');
        $session->save();
        //-find last access---------------------------------------------------------------
        $no_entry = false;
        $reLast = sql_query('SELECT UNIX_TIMESTAMP(lastenter)' .
            ' FROM core_user' .
            " WHERE idst = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "'");
        if (sql_num_rows($reLast)) {
            list($last_forum_access_time) = sql_fetch_row($reLast);
        } else {
            $last_forum_access_time = 0;
            $no_entry = true;
        }
        $unreaded = [];
        $reUnreaded = sql_query('
		SELECT t.idThread, t.idForum, m.generator, COUNT(m.idMessage)
		FROM %lms_forumthread AS t JOIN ' . $GLOBALS['prefix_lms'] . "_forummessage AS m
        ON t.idThread = m.idThread
		WHERE m.author <> '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND UNIX_TIMESTAMP(m.posted) >= '" . $last_forum_access_time . "'
		GROUP BY t.idThread, t.idForum, m.generator");

        while (list($id_thread, $id_forum, $is_generator, $how_much_mess) = sql_fetch_row($reUnreaded)) {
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
            sql_query("
            INSERT INTO " . $GLOBALS['prefix_lms'] . "_forum_timing
            (last_access, idUser, idCourse)
            VALUES
            (GETDATE(), '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "', '" . PUBLIC_FORUM_COURSE_ID . "')");

        } else {
            sql_query('
			UPDATE %lms_forum_timing
			SET  last_access = NOW()
			WHERE idUser = ' . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . " AND idCourse = '" . PUBLIC_FORUM_COURSE_ID . "'");
        }
    }
}

function forum()
{
    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::CreateInstance('forum');
    $isAdmin = isAdmin();
    $mod_perm = $isAdmin || checkPerm('mod', true);
    $moderate = $isAdmin || checkPerm('moderate', true);
    $add_perm = $isAdmin ||checkPerm('add', true);
    $base_link = 'index.php?modname=public_forum&amp;op=forum';
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // Find and set unreaded message
    loadUnreaded();

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), '', $lang->def('_ELEFORUM'), 'table-hover align-middle');
    $tb->initNavBar('ini', 'link');
    $tb->setLink($base_link);

    $ini = $tb->getSelectedElement();
    $tenant_query = getTenantQuery($GLOBALS['prefix_lms'] . "_forum","f");

    // Construct query for forum display
    if ($mod_perm) {
        $query_view_forum = '
		SELECT f.idForum, f.title, f.description, f.num_thread, f.num_post, f.locked, f.emoticons
		FROM ' . $GLOBALS['prefix_lms'] . "_forum AS f
		WHERE f.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' $tenant_query
		ORDER BY f.sequence
		LIMIT $ini, " . Tangerine365\lib\Get::sett('visuItem');

        $query_num_view = '
		SELECT COUNT(*) FROM ' . $GLOBALS['prefix_lms'] . "_forum AS f
		WHERE f.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' $tenant_query";
    } else {
        $acl = \Tangerine365\lib\Tangerine365::getAcl();;
        $all_user_idst = $acl->getSTGroupsST(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_user_idst[] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $query_view_forum = '
		SELECT DISTINCT f.idForum, f.title, f.description, f.num_thread, f.num_post, f.locked, f.emoticons,f.sequence
		FROM ' . $GLOBALS['prefix_lms'] . "_forum AS f
		WHERE f.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' $tenant_query
		ORDER BY f.sequence ";

        $query_view_forum = '
		SELECT DISTINCT f.idForum, f.title, f.description, f.num_thread, f.num_post, f.locked, f.emoticons,f.sequence
		FROM %lms_forum AS f
			LEFT JOIN ' . $GLOBALS['prefix_lms'] . "_forum_access AS fa ON ( f.idForum = fa.idForum )
		WHERE f.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND
			( fa.idMember IS NULL OR fa.idMember IN (" . implode(',', $all_user_idst) . ' )  ) '. $tenant_query .'
		ORDER BY f.sequence ';

        $query_num_view = '
		SELECT COUNT( DISTINCT f.idForum )
		FROM ' . $GLOBALS['prefix_lms'] . "_forum AS f
		WHERE f.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' $tenant_query";
    }

    $re_forum = sql_query($query_view_forum);
    list($tot_forum) = sql_fetch_row(sql_query($query_num_view));

    $re_last_post = sql_query('
	SELECT f.idForum, m.idThread, m.posted, m.title, m.author
	FROM %lms_forum AS f LEFT JOIN
		' . $GLOBALS['prefix_lms'] . "_forummessage AS m ON ( f.last_post = m.idMessage )
	WHERE f.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' $tenant_query");
    while (list($idF_p, $idT_p, $posted, $title_p, $id_a) = sql_fetch_row($re_last_post)) {
        if ($posted !== null) {
            $last_post[$idF_p]['info'] = Format::date($posted) . '<br />' . substr(strip_tags($title_p), 0, 15) . ' ...';
            $last_post[$idF_p]['author'] = $id_a;
            $last_post[$idF_p]['posted'] = $posted;
            $last_post[$idF_p]['title'] = strip_tags($title_p);
            $last_authors[] = $id_a;
        }
    }

    // 1Gov: live thread / post counts (the stored forum.num_thread / num_post counters can be NULL or stale)
    $og_counts = [];
    if (use1GovBranding()) {
        $re_count = sql_query('SELECT t.idForum, COUNT(DISTINCT t.idThread), COUNT(m.idMessage)
            FROM %lms_forumthread AS t JOIN %lms_forum AS f ON f.idForum = t.idForum
            LEFT JOIN %lms_forummessage AS m ON m.idThread = t.idThread
            WHERE f.idCourse = ' . (int) PUBLIC_FORUM_COURSE_ID . ' ' . $tenant_query . '
            GROUP BY t.idForum');
        while ($re_count && (list($idF_c, $threads_c, $posts_c) = sql_fetch_row($re_count))) {
            $og_counts[(int) $idF_c] = [(int) $threads_c, (int) $posts_c];
        }
    }

    // find authors names
    if (isset($last_authors)) {
        $authors_names = &$acl_man->getUsers($last_authors);
    }
    // switch to one of the 2 visualization method
    if (Tangerine365\lib\Get::sett('forum_as_table', 'on') == 'on') {
        // show forum list in a table -----------------------------------------
        // table header
        $type_h = ['title', 'thread', 'posts', 'last_msg'];
        if ($mod_perm) {
            $type_h[] = 'actions text-center';
        }
        $tb->setColsStyle($type_h);

        $cont_h = [
        '<span class="primary-color">' . $lang->def('_TITLE') . '</span>',
        '<span class="primary-color">' . $lang->def('_NUMTHREAD') . '</span>',
        '<span class="primary-color">' . $lang->def('_NUMPOST') . '</span>',
        '<span class="primary-color">Last Message</span>',
        ];
        if ($mod_perm) {
            $cont_h[] = '<span class="primary-color">Actions</span>';

        }
        $tb->addHead($cont_h);

        // table body
        $i = 1;
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $unreadedForum = $session->get('unreaded_forum');

        while (list($idF, $title, $descr, $num_thread, $num_post, $locked, $emoticons) = sql_fetch_row($re_forum)) {
            if (checkPublicForumPerm('view', $idF) || checkPerm('mod', true)) {
                if (use1GovBranding()) {
                    [$num_thread, $num_post] = $og_counts[(int) $idF] ?? [0, 0];
                }
                $shown_forums = ($shown_forums ?? 0) + 1;
                $shown_threads = ($shown_threads ?? 0) + (int) $num_thread;
                $shown_posts = ($shown_posts ?? 0) + (int) $num_post;
                $c_css = '';
                $mess_notread = 0;
                $thread_notread = 0;
                // NOTES: status
                if ($locked) {
                    $status = '<span data-lucide="lock"></span>';
                } elseif (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$idF])) {
                    if (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$idF]) && is_array($unreadedForum[PUBLIC_FORUM_COURSE_ID][$idF])) {
                        foreach ($unreadedForum[PUBLIC_FORUM_COURSE_ID][$idF] as $k => $n_mess) {
                            if ($n_mess != 'new_thread') {
                                $mess_notread += $n_mess;
                            } else {
                                ++$thread_notread;
                            }
                        }
                    }
                    if ($mess_notread > 0 || $thread_notread > 0) {
                        $status = '<i data-lucide="mail-open"></i>';
                        $c_css = ' class="text_bold"';
                    } else {
                        $status = '';
                    }
                } else {
                    $status = '';
                }
                $descr = stripslashes($descr);

                // NOTES: other content
                $content = [
                    '<a class="primary-color" ' . $c_css . ' href="index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $idF . '"><i data-lucide="message-square-text" class="me-2"></i>' . $status . ' ' . $title . '</a>
                    <div class="text-muted forum_desc text-truncate-2">'.$descr.'</div>
                    ',
                    $num_thread . ($thread_notread ? '<div class="forum_notread">' . $thread_notread . ' ' . $lang->def('_ADD') . '</div>' : ''),
                    $num_post . ($mess_notread ? '<div class="forum_notread">' . $mess_notread . ' ' . $lang->def('_ADD') . '</div>' : ''), ];
                $author_name = '';
                if (isset($last_post[$idF])) {
                    $author = $last_post[$idF]['author'];
                    $author_name = isset($authors_names[$author])
                        ? ($authors_names[$author][ACL_INFO_LASTNAME] . $authors_names[$author][ACL_INFO_FIRSTNAME] == ''
                            ? $acl_man->relativeId($authors_names[$author][ACL_INFO_USERID])
                            : $authors_names[$author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$author][ACL_INFO_FIRSTNAME])
                        : $lang->def('_UNKNOWN_AUTHOR');
                }
                if (use1GovBranding()) {
                    // Gov Knowledge design, page 4: count pills, last message title over "date · by author"
                    $content[1] = '<span class="og-count og-count--threads">' . (int) $num_thread . '</span>'
                        . ($thread_notread ? '<span class="og-count__new">' . $thread_notread . ' new</span>' : '');
                    $content[2] = '<span class="og-count og-count--posts">' . (int) $num_post . '</span>'
                        . ($mess_notread ? '<span class="og-count__new">' . $mess_notread . ' new</span>' : '');
                    $last_title = isset($last_post[$idF]) ? $last_post[$idF]['title'] : '';
                    $content[] = isset($last_post[$idF])
                        ? '<a class="og-forum__last" href="index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $idF . '">'
                            . '<span class="og-forum__last-title" title="' . htmlspecialchars($last_title, ENT_QUOTES) . '">'
                            . htmlspecialchars(mb_strimwidth($last_title, 0, 40, '…'), ENT_QUOTES) . '</span>'
                            . '<span class="og-forum__last-meta">' . Format::date($last_post[$idF]['posted']) . ' · by ' . htmlspecialchars($author_name, ENT_QUOTES) . '</span></a>'
                        : '<span class="og-forum__last-meta">No messages yet</span>';
                } elseif (isset($last_post[$idF])) {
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
                if ($mod_perm && use1GovBranding()) {
                    // same links as below, as labelled square buttons (design page 4)
                    $og_act = function ($href, $icon, $label, $extra = '') {
                        $label = htmlspecialchars($label, ENT_QUOTES, 'UTF-8', false);

                        return '<a class="og-forum__act' . $extra . '" href="' . $href . '" title="' . $label . '" aria-label="' . $label . '"><i data-lucide="' . $icon . '" aria-hidden="true"></i></a>';
                    };
                    $actions = '<div class="og-forum__actions">';
                    if ($i != 1) {
                        $actions .= $og_act('index.php?modname=public_forum&amp;op=moveupforum&amp;idForum=' . $idF, 'arrow-up', $lang->def('_MOVE_UP'));
                    }
                    if ($i != $tot_forum) {
                        $actions .= $og_act('index.php?modname=public_forum&amp;op=downforum&amp;idForum=' . $idF, 'arrow-down', $lang->def('_MOVE_DOWN'));
                    }
                    $actions .= $og_act('index.php?modname=public_forum&amp;op=modforumaccess&amp;idForum=' . $idF . '&amp;load=1', 'user-round-pen', $lang->def('_VIEW_PERMISSION'))
                        . $og_act('index.php?modname=public_forum&amp;op=export&amp;idForum=' . $idF, 'file-down', 'Export forum : ' . strip_tags($title)) // _EXPORTFORUM has no translation
                        . $og_act('index.php?modname=public_forum&amp;op=modforum&amp;idForum=' . $idF, 'pencil', $lang->def('_MOD'))
                        . $og_act('index.php?modname=public_forum&amp;op=delforum&amp;idForum=' . $idF, 'trash-2', $lang->def('_DEL') . ' : ' . strip_tags($title), ' og-forum__act--danger');
                    $content[] = $actions . '</div>';
                } elseif ($mod_perm) {
                    $actions = '<div class="forum-actions">';

                    if ($i != $tot_forum) {
                       $actions.= '<a href="index.php?modname=public_forum&amp;op=downforum&amp;idForum=' . $idF . '">
						<i data-lucide="arrow-down" class="me-2" title="' . $lang->def('_MOVE_DOWN') . '" alt="' . $lang->def('_DOWN') . '"></i></a>';
                    }

                    if ($i != 1) {
                       $actions.= '<a href="index.php?modname=public_forum&amp;op=moveupforum&amp;idForum=' . $idF . '">
						<i data-lucide="arrow-up" class="me-2" title="' . $lang->def('_MOVE_UP') . '" alt="' . $lang->def('_UP') . '"></i></a>';
                    }

                   $actions.= '<a href="index.php?modname=public_forum&amp;op=modforumaccess&amp;idForum=' . $idF . '&amp;load=1">
						<i data-lucide="user-round-pen" title="' . $lang->def('_VIEW_PERMISSION') . '" alt="' . $lang->def('_VIEW_PERMISSION') . '"></i></a>';
                   $actions.= '<a href="index.php?modname=public_forum&amp;op=export&amp;idForum=' . $idF . '" ' .
                        'title="' . $lang->def('_EXPORTFORUM') . ' : ' . strip_tags($title) . '">
						<i data-lucide="file-down" aria-hidden="true"></i></a>';
                   $actions.= '<a href="index.php?modname=public_forum&amp;op=modforum&amp;idForum=' . $idF . '">
						<i data-lucide="pencil" aria-hidden="true"></i></a>';
                   $actions.= '<a href="index.php?modname=public_forum&amp;op=delforum&amp;idForum=' . $idF . '" title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '">
						<i data-lucide="trash-2" aria-hidden="true"></i></a>';

                      $content[] =   $actions.'</div>';
                }
                $tb->addBody($content);
                ++$i;
            }
        }
        if ($mod_perm && !use1GovBranding()) { // on 1Gov "Add new forum" is in the page head
            $tb->addActionAdd(
                '<div>
                    <a href="index.php?modname=public_forum&amp;op=addforum" class="forma-button forma-button-v1">
                        <i data-lucide="pencil"></i> ' . $lang->def('_ADDFORUM') . '
                    </a>
                </div>'
            );
        }
        // if ($mod_perm) {
        //     $tb->addActionAdd('<a class="ico-wt-sprite subs_add" href="index.php?modname=public_forum&amp;op=addforum"><span>'
        //         . $lang->def('_ADDFORUM')
        //         . '</span></a>');
        // }
        if (use1GovBranding()) {
            // 1Gov Community Forum (Gov Knowledge learner design, page 4): same table and actions; the search
            // box posts to forumsearch() like the non-table view does
            $summary = sprintf('%d %s · %d %s · %d %s',
                $shown_forums ?? 0, ($shown_forums ?? 0) === 1 ? 'forum' : 'forums',
                $shown_threads ?? 0, ($shown_threads ?? 0) === 1 ? 'thread' : 'threads',
                $shown_posts ?? 0, ($shown_posts ?? 0) === 1 ? 'post' : 'posts');
            $GLOBALS['page']->add(
                getContentHeader('Community Forum', [['label' => 'Community']], 'Ask questions, share knowledge and learn with colleagues.',
                    $mod_perm ? [['label' => $lang->def('_ADDFORUM'), 'url' => 'index.php?modname=public_forum&amp;op=addforum', 'icon' => '<i data-lucide="plus" aria-hidden="true"></i>']] : [])
                . '<div class="std_block og-forum">'
                . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search', 'og-panel og-forum__search')
                . '<label for="og_forum_search" class="og-panel__title">Find Topic</label>
                   <div class="og-forum__search-row">
                       <div class="og-input-icon flex-grow-1"><i data-lucide="search" aria-hidden="true"></i>
                           <input class="form-control" type="search" id="og_forum_search" name="search_arg" placeholder="Search forums and topics" required />
                       </div>
                       <button type="submit" class="btn btn-primary">' . $lang->def('_SEARCH') . '</button>
                   </div>'
                . Form::closeForm()
                . '<section class="og-panel og-forum__list">
                       <header class="og-panel__head"><div><h2 class="og-panel__title">Forums</h2><p class="og-panel__sub">' . $summary . '</p></div></header>'
                . (($shown_forums ?? 0) > 0
                    ? $tb->getTable() . $tb->getNavBar($ini, $tot_forum)
                    : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="messages-square" aria-hidden="true"></i></span>
                           <p class="og-empty__title">No forums yet</p>
                           <p class="og-empty__text">' . ($mod_perm ? 'Add a forum to start a discussion space for your colleagues.' : 'Forums you can take part in will appear here.') . '</p></div>')
                . '</section></div>', 'content');
        } else {
        $GLOBALS['page']->add(
            getTitleArea($lang->def('_FORUM'), 'forum')
            . '<div class="std_block">'
            .'<div class="box">
						<div class="p-20 primary-bg">
							<div>
								<h4 class="fw-bold secondary-text">Find Topic</h4>
							</div>
							<div>
								<input class="form-control" type="search" name="search_arg" placeholder="Search..." />
							</div>
						</div>
                </div>'
            // . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search')
            // . '<div class="quick_search_form">'
            // . '<label for="search_arg">' . $lang->def('_SEARCH_LABEL') . '</label> '
            // . Form::getInputTextfield('search_t' ,
            //     'search_arg' ,
            //     'search_arg' ,
            //     '',
            //     $lang->def('_SEARCH'), 255, '')
            // . '<input class="search_b" type="submit" id="search_button" name="search_button" value="' . $lang->def('_SEARCH') . '" />'
            // . '</div>'
            // . Form::closeForm()
            . $tb->getTable()
            . $tb->getNavBar($ini, $tot_forum)
            . '</div>', 'content');
        }
    } else {
        // second view styles
        $i = 1;
        $GLOBALS['page']->add(
            getTitleArea($lang->def('_FORUM'), 'forum')
            . '<div class="std_block">'

            . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search')
            .'<div class="box">
                <div class="p-20 primary-bg">
                    <div>
                        <h4 class="fw-bold secondary-text">Find Topic</h4>
                    </div>
                    <div>
                        <input class="form-control" type="search" name="search_arg" placeholder="Search" />
                    </div>
                </div>
            </div>'
            . Form::closeForm(), 'content');

            // $GLOBALS['page']->add('
            // <div class="row">
			// 			<div class="col-12">
			// 				<div class="box">
			// 					<div class="box-body no-padding">
			// 						<div class="table-responsive">
			// 							<table class="table table-hover align-middle">
            //                             <thead>
            //                                 <tr>
            //                                     <th>Forums</th>
            //                                     <th>Threads</th>
            //                                     <th>Messages</th>
            //                                     <th>Last Message</th>
            //                                 </tr>
            //                             </thead>
			// 								<tbody>
			// 									<tr>
			// 										<td>
			// 											<a href="#" >
			// 												<i class="mdi mdi-message-text-outline me-2"></i> Lorem, ipsum.

			// 											</a>
			// 										</td>
			// 										<td>6</td>
			// 										<td>18</td>
			// 										<td>
			// 											Lorem ipsum dolor sit amet.<br>
			// 											<small class="text-muted">Today at 8:36 AM by <strong>jane Doe</strong></small>
			// 										</td>
            //                                         <td>
            //                                             <a href="index.php?modname=public_forum&amp;op=downforum&amp;idForum=1">
            //                                                 <img src="' . getPathImage() . 'standard/down.png" title="' . $lang->def('_MOVE_DOWN') . '" alt="' . $lang->def('_DOWN') . '" />
            //                                             </a>
            //                                             <a href="index.php?modname=public_forum&amp;op=moveupforum&amp;idForum=1">
            //                                                 <img src="' . getPathImage() . 'standard/up.png" title="' . $lang->def('_UP') . '" alt="' . $lang->def('_UP') . '" />
            //                                             </a>
            //                                             <a href="index.php?modname=public_forum&amp;op=modforumaccess&amp;idForum=1&amp;load=1">
            //                                                 <img src="' . getPathImage() . 'standard/moduser.png" title="' . $lang->def('_VIEW_PERMISSION') . '" alt="' . $lang->def('_VIEW_PERMISSION') . '" />
            //                                             </a>
            //                                             <a href="index.php?modname=public_forum&amp;op=export&amp;idForum=1" title="' . $lang->def('_EXPORTFORUM') . ' : ' . strip_tags($title) . '">
            //                                                 <img src="' . getPathImage() . 'standard/download.png" alt="' . $lang->def('_EXPORTFORUM') . '" />
            //                                             </a>
            //                                             <a href="index.php?modname=public_forum&amp;op=modforum&amp;idForum=1">
            //                                                 <img src="' . getPathImage() . 'standard/edit.png" title="' . $lang->def('_MOD') . '" alt="' . $lang->def('_MOD') . '" />
            //                                             </a>
            //                                             <a href="index.php?modname=public_forum&amp;op=delforum&amp;idForum=1" title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '">
            //                                                 <img src="' . getPathImage() . 'standard/delete.png" title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '" alt="' . $lang->def('_DEL') . '" />
            //                                             </a>
            //                                         </td>
			// 									</tr>
			// 									<tr>
			// 										<td>
			// 											<a href="#" >
			// 												<i class="mdi mdi-message-text-outline me-2"></i> Lorem, ipsum dolor.

			// 											</a>
			// 										</td>
			// 										<td>5</td>
			// 										<td>3</td>
			// 										<td>
			// 											Lorem ipsum dolor sit.<br>
			// 											<small class="text-muted">Yesterday at 5:16 PM by <strong>jane Doe</strong></small>
			// 										</td>
			// 									</tr>
			// 									<tr>
			// 										<td>
			// 											<a href="#" >
			// 												<i class="mdi mdi-message-text-outline me-2"></i> Lorem, ipsum.

			// 											</a>
			// 										</td>
			// 										<td>2</td>
			// 										<td>1</td>
			// 										<td>
			// 											Lorem ipsum dolor sit amet consectetur.<br>
			// 											<small class="text-muted">Today at 8:57 AM by <strong>jane Doe</strong></small>
			// 										</td>
			// 									</tr>
			// 									<tr>
			// 										<td>
			// 											<a href="#" >
			// 												<i class="mdi mdi-message-text-outline me-2"></i>Lorem, ipsum dolor.

			// 											</a>
			// 											<div class="text-muted">Lorem ipsum dolor sit amet consectetur.</div>
			// 										</td>
			// 										<td>1</td>
			// 										<td>9</td>
			// 										<td>
			// 											Lorem ipsum dolor sit amet.<br>
			// 											<small class="text-muted">Today at 7:08 AM by <strong>jane Doe</strong></small>
			// 										</td>
			// 									</tr>
			// 									<tr>
			// 										<td>
			// 											<a href="#" >
			// 												<i class="mdi mdi-message-text-outline me-2"></i> Lorem, ipsum.

			// 											</a>
			// 											<p class="text-muted ms-20"><i class="mdi mdi-comment-processing-outline me-2"></i>Lorem
			// 												ipsum
			// 												dolor sit.</p>
			// 										</td>
			// 										<td>3</td>
			// 										<td>2</td>
			// 										<td>
			// 											Lorem ipsum dolor sit amet consectetur.<br>
			// 											<small class="text-muted">9 minutes ago by <strong>jane Doe</strong></small>
			// 										</td>
			// 									</tr>
			// 								</tbody>
			// 							</table>
			// 						</div>
			// 					</div>
			// 				</div>
			// 			</div>
			// 		</div>
            // ','content');


        while (list($idF, $title, $descr, $num_thread, $num_post, $locked) = sql_fetch_row($re_forum)) {
            if (checkPublicForumPerm('view', $idF) || checkPerm('mod', true)) {
                $c_css = '';
                $thread_notread = 0;
                $mess_notread = 0;
                // NOTES: status
                if ($locked) {
                    $status = '<span class="ico-sprite subs_locked"><span>' . Lang::t('_LOCKED', 'forum') . '</span></span>';
                } elseif (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$idF])) {
                    if (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$idF]) && is_array($unreadedForum[PUBLIC_FORUM_COURSE_ID][$idF])) {
                        foreach ($unreadedForum[PUBLIC_FORUM_COURSE_ID][$idF] as $k => $n_mess) {
                            if ($n_mess != 'new_thread') {
                                $mess_notread += $n_mess;
                            } else {
                                ++$thread_notread;
                            }
                        }
                    }
                    if ($mess_notread > 0 || $thread_notread > 0) {
                        $status = '<img src="' . getPathImage() . 'standard/msg_unread.png" alt="' . $lang->def('_UNREAD') . '" /> ';
                        $c_css = ' class="text_bold"';
                    } else {
                        $status = '';
                    }
                } else {
                    $status = '';
                }
                $descr = stripslashes($descr);
                $GLOBALS['page']->add(
                    '<table class="forum_table" cellspacing="0" summary="' . $lang->def('_FORUM_INFORMATION') . '">'
                    . '<tr class="forum_header">'
                    . '<th class="forum_title">' . $status . '&nbsp;'
                    . '<img src="' . getPathImage('fw') . 'emoticons/' . $emoticons . '.gif" title="' . $lang->def('_EMOTICONS') . '" alt="' . $lang->def('_EMOTICONS') . '" />'
                    . '&nbsp;'
                    . '<a' . $c_css . ' href="index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $idF . '">' . $title . '</a>'
                    . '</th>'
                    . '<th class="image" nowrap="nowrap">' . $lang->def('_NUMTHREAD') . '</th>'
                    . '<th class="image" nowrap="nowrap">' . $lang->def('_NUMPOST') . '</th>'
                    . '</tr>'
                    . '<tr>'
                    . '<td>' . $descr . '</td>'
                    . '<td class="image" nowrap="nowrap">' . $num_thread
                    . ($thread_notread ? '<div class="forum_notread">' . $thread_notread . ' ' . $lang->def('_UNREAD') . '</div>' : '')
                    . '</td>'
                    . '<td class="image" nowrap="nowrap">' . $num_post
                    . ($mess_notread ? '<div class="forum_notread">' . $mess_notread . ' ' . $lang->def('_UNREAD') . '</div>' : '')
                    . '</td>'
                    . '</tr>'
                    . '<tr>'
                    . '<td colspan="3">', 'content');

                if (isset($last_post[$idF])) {
                    $author = $last_post[$idF]['author'];
                    $GLOBALS['page']->add('<span class="forum_lastpost">' . $lang->def('_LASTPOST') . ' : ' . $last_post[$idF]['info'] . ' ( ' . $lang->def('_BY') . ': <span class="mess_author">'
                        . (isset($authors_names[$author])
                            ? ($authors_names[$author][ACL_INFO_LASTNAME] . $authors_names[$author][ACL_INFO_FIRSTNAME] == ''
                                ? $acl_man->relativeId($authors_names[$author][ACL_INFO_USERID])
                                : $authors_names[$author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$author][ACL_INFO_FIRSTNAME])
                            : $lang->def('_UNKNOWN_AUTHOR')
                        ) . '</span> )'
                        . '</span>', 'content');
                } else {
                    //$GLOBALS['page']->add($lang->def('_NONE'), 'content');
                }
                $GLOBALS['page']->add(
                    '</td>'
                    . '</tr>'
                    . '<tr>'
                    . '<td colspan="3" class="forum_manag">', 'content');
                if ($mod_perm) {
                    $GLOBALS['page']->add('<ul class="link_list_inline">', 'content');
                    if ($i != $tot_forum) {
                        $GLOBALS['page']->add('<li><a href="index.php?modname=public_forum&amp;op=downforum&amp;idForum=' . $idF . '">
					<img src="' . getPathImage() . 'standard/down.png" title="' . $lang->def('_MOVE_DOWN') . '" alt="' . $lang->def('_DOWN') . '" /></a></li>', 'content');
                    }
                    if ($i != 1) {
                        $GLOBALS['page']->add('<li><a href="index.php?modname=public_forum&amp;op=moveupforum&amp;idForum=' . $idF . '">
					<img src="' . getPathImage() . 'standard/up.png" title="' . $lang->def('_UP') . '" alt="' . $lang->def('_UP') . '" /></a></li>', 'content');
                    } else {
                        $GLOBALS['page']->add('<li><div style=" display: inline; margin: 0px 11px;"></div></li>', 'content');
                    }
                    $GLOBALS['page']->add(
                        '<li><a href="index.php?modname=public_forum&amp;op=modforumaccess&amp;idForum=' . $idF . '&amp;load=1">
						<img src="' . getPathImage() . 'standard/moduser.png" title="' . $lang->def('_VIEW_PERMISSION') . '" alt="' . $lang->def('_VIEW_PERMISSION') . '" /></a></li>'
                        . '<li><a href="index.php?modname=public_forum&amp;op=export&amp;idForum=' . $idF . '" title="' . $lang->def('_EXPORTFORUM') . ' : ' . strip_tags($title) . '">
						<img src="' . getPathImage() . 'standard/download.png" alt="' . $lang->def('_EXPORTFORUM') . '" /></a></li>'
                        . '<li><a href="index.php?modname=public_forum&amp;op=modforum&amp;idForum=' . $idF . '">
						<img src="' . getPathImage() . 'standard/edit.png" title="' . $lang->def('_MOD') . '" alt="' . $lang->def('_MOD') . '" /></a></li>'
                        . '<li><a href="index.php?modname=public_forum&amp;op=delforum&amp;idForum=' . $idF . '" title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '">
						<img src="' . getPathImage() . 'standard/delete.png" title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '" alt="' . $lang->def('_DEL') . '" /></a></li>', 'content');
                    $GLOBALS['page']->add('</ul>', 'content');
                }
                $GLOBALS['page']->add('</td>'
                    . '</tr>'
                    . '</table>', 'content');
                ++$i;
            }
        }
        if ($add_perm) {
            $GLOBALS['page']->add(
                '<div class="table-container-below">'
                . '<a class="ico-wt-sprite subs_add" href="index.php?modname=public_forum&amp;op=addforum"><span>'
                . $lang->def('_ADDFORUM')
                . '</span></a>'
                . '</div>', 'content');
        }
        $GLOBALS['page']->add(
            $tb->getNavBar($ini, $tot_forum)
            . '</div>', 'content');
    }
    if ($mod_perm) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=delforum]');
    }
}

//---------------------------------------------------------------------------//

function addforum()
{
    $isAdmin = isAdmin();
    $isAdmin || checkPerm('add');

    require_once _base_ . '/lib/lib.form.php';

    if (use1GovBranding()) {
        // 1Gov: same form id, action and fields (title, description, all_threads_private, insforum/undo)
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => 'Add a forum',
            'subtitle' => 'Create a space for a topic; members can then start discussions in it.',
            'crumbs' => [['label' => 'Community', 'url' => 'index.php?modname=public_forum&amp;op=forum'], ['label' => 'Add a forum']],
            'formId' => 'addforumform',
            'action' => 'index.php?modname=public_forum&amp;op=insforum',
            'subject' => ['Forum name', '', 'Shown in the forum list.'],
            'text' => ['Description', 'description', '', 'Tell members what belongs in this forum.'],
            'options' => [['all_threads_private', 'Make all discussions private', 'Every discussion started here is private.', false]],
            'submit' => ['insforum', 'Create forum'],
        ]), 'content');

        return;
    }

    $default = 'blank';
    $GLOBALS['page']->add(
        getTitleArea(Lang::t('_FORUM'), 'forum')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=public_forum&amp;op=forum', Lang::t('_BACK'))
        . Form::openForm('addforumform', 'index.php?modname=public_forum&amp;op=insforum')
        . Form::openElementSpace()
        . Form::getTextfield(Lang::t('_TITLE'), 'title', 'title', 255)
        . Form::getTextarea(Lang::t('_DESCRIPTION'), 'description', 'description')
        . Form::openFormLine()

        //.Form::getLabel('emoticons', $lang->def('_EMOTICONS'))
        //.'<select class="dropdown" id="emoticons" name="emoticons">'
        . Form::getCheckbox(Lang::t('_ALL_THREADS_PRIVATE'), 'all_threads_private', 'all_threads_private', 1), 'content');
        // . '<div id="emoticon_menu_box">
		// <input type="button" id="emoticon_btn" name="emoticon_btn" value="' . Lang::t('_EMOTICONS') . '">
		// </div>'
        //. Form::getCheckbox (Lang::t ('_ALL_THREADS_PRIVATE') , 'all_threads_private' , 'all_threads_private' , 1)
        //. Form::getTextfield (Lang::t ('_MAX_THREADS_PER_USER') , 'max_threads_per_user' , 'max_threads_per_user' , Lang::t ('_MAX_THREADS_PER_USER') , '' , '' , '' , '' , 'number')
        // . '<select class="dropdown" style="display: none;" id="emoticons" name="emoticons">', 'content');

    /*$templ = dir(getPathImage('fw').'emoticons/');
    while($elem = $templ->read()) {

        if(strpos($elem, '.gif') !== false) {
            $GLOBALS['page']->add(
                '<option value="'.$elem.'" class="option_with_image" style="background-image: url(\''.getPathImage('fw').'emoticons/'.$elem.'\');"'
                .( $elem == $default ? ' selected="selected"' : '' )
                .'>'
                .$elem.'</option>'
            , 'content');
        }
    }
    closedir($templ->handle);*/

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
        . Form::getButton('insforum', 'insforum', Lang::t('_INSERT'))
        . Form::getButton('undo', 'undo', Lang::t('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
}

function insforum()
{
    $isAdmin = isAdmin();
    $isAdmin || checkPerm('add');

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
    list($seq) = sql_fetch_row(sql_query('
	SELECT MAX(sequence) + 1
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "'"));

    $ins_query = '
	INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forum
	( idCourse, title, description, num_thread, num_post, sequence, emoticons, max_threads, threads_are_private ) VALUES
	( '" . (int) PUBLIC_FORUM_COURSE_ID . "',
		'" . $title . "',
		" . $description . ",
        0,
        0,
		'$seq',
		'" . $emoticons . "',
		$maxThreads,
		$allThreadsPrivate)";
    if (!sql_query($ins_query)) {
        Util::jump_to('index.php?modname=public_forum&op=forum&result=err');
    }
    list($idForum) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
    updateTenantIdAfterInsert( $GLOBALS['prefix_lms'] . "_forum", null, "idForum");
    publicForumAuditEvent('Forum Creation', 'Public forum created', 'forum.created', 'forum', $idForum, $title);
    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
        $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $perm = [];

        $perm['view'] = [$id_user];
        $perm['write'] = [$id_user];
        $perm['upload'] = [$id_user];
        $perm['moderate'] = [$id_user];

        saveForumPerm($idForum, $perm, []);

        \Tangerine365\lib\Tangerine365User::getCurrentUser()->loadUserSectionST();
        \Tangerine365\lib\Tangerine365User::getCurrentUser()->saveInSession();
    }
    Events::trigger('core.tiga.discussion_initiated', ['userIdst' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(),'discussionId' => $idForum]);
    $recipients = '';
    if (!empty($recipients)) {
        require_once _base_ . '/lib/lib.eventmanager.php';
        $course_dates = getCourseDates(PUBLIC_FORUM_COURSE_ID);

        $msg_composer = new EventMessageComposer();

        $msg_composer->setSubjectLangText('email', '_NEW_FORUM', false);
        $msg_composer->setBodyLangText('email', '_NEW_FORUM_BODY', ['[url]' => Tangerine365\lib\Get::site_url(),
            '[course]' => PUBLIC_FORUM_COURSE_NAME,
            '[title]' => $_POST['title'],
            '[text]' => $_POST['description'],
            '[course_start_date]' => $course_dates[0],
            '[course_end_date]' => $course_dates[1],
        ]);

        $msg_composer->setBodyLangText('sms', '_NEW_FORUM_BODY_SMS', ['[url]' => Tangerine365\lib\Get::site_url(),
            '[course]' => PUBLIC_FORUM_COURSE_NAME,
            '[title]' => $_POST['title'],
            '[text]' => $_POST['description'], ]);

        createNewAlert('ForumNewCategory' ,
            'forum' ,
            'addforum' ,
            1 ,
            Lang::t('_NEW_FORUM') ,
            $recipients,
            $msg_composer);
    }

    if (!empty($recipients)) {
        require_once _adm_ . '/lib/lib.usernotifier.php';

        $can_notify = usernotifier_getUserEventStatus(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), 'ForumNewResponse');

        if ($can_notify) {
            /* Abilito di default le notifiche per l'utente che sta inserendo il forum */
            if (!issetNotify('forum', $idForum, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
                setNotify('forum', $idForum, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            }

            /* Abilito di default le notifiche per gli utenti del corso*/

            foreach ($recipients as $recipient) {
                if (!issetNotify('forum', $idForum, $recipient)) {
                    setNotify('forum', $idForum, $recipient);
                }
            }
        }
    }

    Util::jump_to('index.php?modname=public_forum&op=forum&result=ok');
}

//---------------------------------------------------------------------------//

function modforum()
{
    $isAdmin = isAdmin();
    $isAdmin || checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';

    list($title, $text, $emoticons, $maxThreads, $threadsArePrivate) = sql_fetch_row(sql_query('
	SELECT title, description, emoticons, max_threads, threads_are_private
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . (int) $_GET['idForum'] . "'"));
    $text = stripslashes($text);
    $GLOBALS['page']->add(
        getTitleArea(Lang::t('_FORUM'), 'forum', Lang::t('_FORUM'))
        . '<div class="std_block">'
        . Form::openForm('addforumform', 'index.php?modname=public_forum&amp;op=upforum')
        . Form::openElementSpace()
        . Form::getHidden('idForum', 'idForum', (int) $_GET['idForum'])
        . Form::getTextfield(Lang::t('_TITLE'), 'title', 'title', 255, $title)
        . Form::getTextarea(Lang::t('_DESCRIPTION'), 'description', 'description', $text)
        . Form::openFormLine()
        //.Form::getLabel('emoticons', $lang->def('_EMOTICONS'))
        //.'<select id="emoticons" name="emoticons">'
        . Form::getCheckbox(Lang::t('_ALL_THREADS_PRIVATE'), 'all_threads_private', 'all_threads_private', 1, ($threadsArePrivate === '1' ? true : false)), 'content');
        // . '<div id="emoticon_menu_box">
		//         <input type="button" id="emoticon_btn" name="emoticon_btn" value="' . Lang::t('_EMOTICONS') . '">
		//    </div>'
        //. Form::getCheckbox (Lang::t ('_ALL_THREADS_PRIVATE') , 'all_threads_private' , 'all_threads_private' , 1 , ($threadsArePrivate === '1' ? true : false))
        //. Form::getTextfield (Lang::t ('_MAX_THREADS_PER_USER') , 'max_threads_per_user' , 'max_threads_per_user' , Lang::t ('_MAX_THREADS_PER_USER') , $maxThreads , '' , '' , '' , 'number')
        // . '<select class="dropdown" style="display: none;" id="emoticons" name="emoticons">', 'content');

    /* $templ = dir(getPathImage('fw').'emoticons/');
    while($elem = $templ->read()) {

        if(strpos($elem, '.gif') !== false) {
            $GLOBALS['page']->add(
                '<option value="'.$elem.'" class="option_with_image" style="background-image: url(\''.getPathImage('fw').'emoticons/'.$elem.'\');"'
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
        . Form::getButton('insforum', 'insforum', Lang::t('_SAVE'))
        . Form::getButton('undo', 'undo', Lang::t('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
}

function upforum()
{
    $isAdmin = isAdmin();
    $isAdmin ||checkPerm('mod');

    $idForum = Tangerine365\lib\Get::pReq('idForum', DOTY_INT, 0);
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

    $ins_query = '
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
	SET title = '" . $title . "',
		description = " . $description . ",
		emoticons = '" . $emoticons . "',
		max_threads = " . $maxThreads . ',
		threads_are_private = ' . $allThreadsPrivate . "
	WHERE idForum = '" . $idForum . "'AND idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "'";
    if (!sql_query($ins_query)) {
        Util::jump_to('index.php?modname=public_forum&op=forum&result=err');
    }
    publicForumAuditEvent('Forum Update', 'Public forum updated', 'forum.updated', 'forum', $idForum, $title);
    Util::jump_to('index.php?modname=public_forum&op=forum&result=ok');
}

function moveforum($idForum, $direction)
{
    $isAdmin = isAdmin();
    $isAdmin ||checkPerm('mod');

    $idForum = sanitizeInt($idForum);
    $idCourse = sanitizeInt(PUBLIC_FORUM_COURSE_ID);
    list($seq) = sql_fetch_row(sql_query('
	SELECT sequence
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $idForum . "'"));

    if ($direction == 'up') {
        //move up
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = '$seq'
		WHERE idCourse = '" . $idCourse . "' AND sequence = '" . ($seq - 1) . "'");
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = sequence - 1
		WHERE idCourse = '" . $idCourse . "' AND idForum = '" . $idForum . "'");
    }
    if ($direction == 'down') {
        //move down
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = '$seq'
		WHERE idCourse = '" . $idCourse . "' AND sequence = '" . ($seq + 1) . "'");
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = sequence + 1
		WHERE idCourse = '" . $idCourse . "' AND idForum = '" . $idForum . "'");
    }
    Util::jump_to('index.php?modname=public_forum&op=forum');
}

function changestatus()
{
    $isAdmin = isAdmin();
    $isAdmin ||checkPerm('mod');

    $idForum = sanitizeInt($_GET['idForum']);
    $idCourse = sanitizeInt(PUBLIC_FORUM_COURSE_ID);

    list($lock) = sql_fetch_row(sql_query('
	SELECT locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $idForum . "'"));

    if ($lock == 1) {
        $new_status = 0;
    } else {
        $new_status = 1;
    }

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
	SET locked = '$new_status'
	WHERE idCourse = '" . $idCourse . "' AND idForum = '" . $idForum . "'");
    publicForumAuditEvent('Forum Lock Change', $new_status ? 'Public forum locked' : 'Public forum unlocked', 'forum.status_changed', 'forum', $idForum, null, ['Locked' => $new_status ? 'Yes' : 'No']);
    Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $idForum);
}

//---------------------------------------------------------------------------//

function delforum()
{
    $isAdmin = isAdmin();
    $isAdmin ||checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum');
    $id_forum = importVar('idForum', true, 0);
    $idForum = sanitizeInt($_GET['idForum']);

    list($title, $text, $seq) = sql_fetch_row(sql_query('
	SELECT title, description, sequence
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'"));

    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=public_forum&op=forum');
    }
    if (isset($_GET['confirm'])) {
        $re_thread = sql_query('
		SELECT idThread
		FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
		WHERE idForum = '" . $idForum . "'");
        while (list($idT) = sql_fetch_row($re_thread)) {
            $idT = sanitizeInt($idT);
            if (!sql_query('
			DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
			WHERE idThread = '$idT'")
            ) {
                Util::jump_to('index.php?modname=public_forum&op=forum&result=err_del');
            }
            unsetNotify('thread', $idT);
        }
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
		WHERE idForum= '" . $id_forum . "'")
        ) {
            Util::jump_to('index.php?modname=public_forum&op=forum&result=err_del');
        }
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forum_access
		WHERE idForum='" . $id_forum . "'")
        ) {
            Util::jump_to('index.php?modname=public_forum&op=forum&result=err_del');
        }
        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forum
		WHERE idForum='" . $id_forum . "'")
        ) {
            Util::jump_to('index.php?modname=public_forum&op=forum&result=err_del');
        }

        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forum
		SET sequence = sequence - 1
		WHERE idForum = '" . $id_forum . "' AND sequence > '" . $seq . "'");

        unsetNotify('forum', $id_forum);
        publicForumAuditEvent('Forum Deletion', 'Public forum deleted', 'forum.deleted', 'forum', $id_forum, $title);
        Util::jump_to('index.php?modname=public_forum&op=forum&result=ok');
    } else {
        $GLOBALS['page']->add(
            getTitleArea($lang->def('_FORUM'), 'forum', $lang->def('_FORUM'))
            . '<div class="std_block">'
            . getDeleteUi($lang->def('_AREYOUSURE') ,
                '<span class="text_bold">' . $lang->def('_TITLE') . ' :</span> ' . $title . '<br />'
                . '<span class="text_bold">' . $lang->def('_DESCRIPTION') . ' :</span> ' . $text ,
                true ,
                'index.php?modname=public_forum&amp;op=delforum&amp;idForum=' . $_GET['idForum'] . '&amp;confirm=1',
                'index.php?modname=public_forum&amp;op=forum')
            . '</div>', 'content');
    }
}

//---------------------------------------------------------------------------//

function modforumaccess()
{
    $isAdmin = isAdmin();
    $isAdmin ||checkPerm('mod');

    require_once _base_ . '/lib/lib.userselector.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $out = &$GLOBALS['page'];
    $id_forum = importVar('idForum', true, 0);

    $aclManager = new Tangerine365ACLManager();
    $user_select = new UserSelector();
    $user_select->show_user_selector = true;
    $user_select->show_group_selector = true;
    $user_select->show_orgchart_selector = true;
    $user_select->show_fncrole_selector = false;

    $user_select->nFields = 0;

    if (isset($_POST['cancelselector'])) {
        Util::jump_to('index.php?modname=public_forum&amp;op=forum');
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
                $idst = sanitizeInt($idst);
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
                $idst = sanitizeInt($idst);
                $query_delete = '
				DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forum_access
				WHERE idForum = '" . $id_forum . "' AND idMember = '" . $idst . "'";
                sql_query($query_delete);
            }
        }
        publicForumAuditEvent('Forum Access Change', 'Public forum access list updated', 'forum.access_changed', 'forum', $id_forum, null, [
            'Users granted access' => is_array($add_reader) ? count($add_reader) : 0,
            'Users removed' => is_array($del_reader) ? count($del_reader) : 0,
        ]);
        Util::jump_to('index.php?modname=public_forum&amp;op=forum&amp;result=ok');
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
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $unreadedForum = $session->get('unreaded_forum');
    $idCourse = $session->get('idCourse');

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
            'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
            $lang->def('_FORUM_ACCESS') . ' "' . $forum_name . '" ' . $lang->def('_TO') . '',
        ], 'forum')
        . '<div class="std_block">', 'content');
    $user_select->loadSelector('index.php?modname=public_forum&amp;op=modforumaccess&amp;idForum=' . $id_forum ,
        '' ,
        $lang->def('_CHOOSE_FORUM_ACCESS'),
        true);
    cout('</div>', 'content');
}

function modforumaccess_old()
{
    checkPerm('mod');

    require_once _adm_ . '/lib/lib.simplesel.php';

    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');

    $lang = Tangerine365Language::createInstance('public_forum', 'lms');

    $idForum = (int) importVar('idForum');

    $ssel = new SimpleSelector(true, $lang);

    $perm = [];
    $perm['view']['img'] = getPathImage() . 'standard/view.png';
    $perm['view']['alt'] = $lang->def('_VIEW');
    $perm['write']['img'] = getPathImage() . 'standard/reply.png';
    $perm['write']['alt'] = $lang->def('_ADD');
    $perm['upload']['img'] = getPathImage() . 'standard/download.png';
    $perm['upload']['alt'] = $lang->def('_ALT_UPLOAD');
    /*$perm["add"]["img"] = getPathImage()."standard/add.png";
    $perm["add"]["alt"] = $lang->def("_ADD");
    $perm["mod"]["img"] = getPathImage()."standard/edit.png";
    $perm["mod"]["alt"] = $lang->def("_MOD");
    $perm["del"]["img"] = getPathImage()."standard/delete.png";
    $perm["del"]["alt"] = $lang->def("_DEL");*/
    $perm['moderate']['img'] = '';
    $perm['moderate']['alt'] = $lang->def('_MODERATE');

    $ssel->setPermList($perm);

    $url = 'index.php?modname=public_forum&amp;op=modforumaccess&amp;idForum=' . $idForum;
    $back_url = 'index.php?modname=public_forum&amp;op=forum';
    $ssel->setLinks($url, $back_url);

    $op = $ssel->getOp();

    if (($op == 'main') || ($op == 'manual_init') || ($op == 'orgchartselector')) {
        $saved_data = loadForumSavedPerm($idForum);
    }

    $page_body = '';
    $full_page = '';

    switch ($op) {
        case 'main':
            $ssel->setSavedData($saved_data);
            $page_body = $ssel->loadSimpleSelector(false, true);

            break;

        case 'manual_init':
            // Saving permissions of simple selector
            $save_info = $ssel->getSaveInfo();
            saveForumPerm($idForum, $save_info['selected'], $save_info['database']);

            $ssel->setSavedData($saved_data);
            $full_page = $ssel->loadManualSelector($lang->def('_FORUM_PERM'));

            break;
        case 'manual':
            $full_page = $ssel->loadManualSelector($lang->def('_FORUM_PERM'));

            break;

        case 'save_manual':
            // Saving permissions of manual selector
            $save_info = $ssel->getSaveInfo();
            saveForumPerm($idForum, $save_info['selected'], $save_info['database']);

            Util::jump_to(str_replace('&amp;', '&', $url));

            break;

        case 'save':
            // Saving permissions of simple selector
            $save_info = $ssel->getSaveInfo();
            saveForumPerm($idForum, $save_info['selected'], $save_info['database']);

            Util::jump_to(str_replace('&amp;', '&', $back_url));

            break;

        case 'orgchartselector':
            $ssel->setSavedData($saved_data);
            $page_body = $ssel->orgchartSelector();
            break;

        case 'save_org':
            $save_info = $ssel->getSaveInfoOrg();
            saveForumPerm($idForum, $save_info['selected'], $save_info['database']);
            Util::jump_to(str_replace('&amp;', '&', $back_url));
            break;
    }

    if (!empty($full_page)) {
        $out->add($full_page);
    }

    if (!empty($page_body)) {
        // If we have only the page body, then better to add the area title.
        $ta_array = [];
        $ta_array['index.php?modname=public_forum&amp;op=forum'] = $lang->def('_FORUM');
        $ta_array[] = $lang->def('_FORUM_PERM');

        $out->add(getTitleArea($ta_array, 'forum', $lang->def('_FORUM')));
        $out->add('<div class="std_block">');
        $out->add($page_body);
        $out->add('</div>');
    }
}

function saveForumPerm($idForum, $selected_items, $database_items)
{
    $pl = getForumPermList();
    $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();;
    foreach ($pl as $key => $val) {
        if ((isset($selected_items[$val])) && (is_array($selected_items[$val]))) {
            $role_id = '/lms/course/public/public_forum/' . $idForum . '/' . $val;
            $role = $acl_manager->getRole(false, $role_id);
            if (!$role) {
                $idst = $acl_manager->registerRole($role_id, '');
            } else {
                $idst = $role[ACL_INFO_IDST];
            }

            foreach ($selected_items[$val] as $pk => $pv) {
                if ((!isset($database_items[$val])) || (!is_array($database_items[$val])) ||
                    (!in_array($pv, array_keys($database_items[$val])))
                ) {
                    $acl_manager->addToRole($idst, $pv);
                }
            }

            if ((isset($database_items[$val])) && (is_array($database_items[$val]))) {
                $to_rem = array_diff(array_keys($database_items[$val]), $selected_items[$val]);
            } else {
                $to_rem = [];
            }
            foreach ($to_rem as $pk => $pv) {
                $acl_manager->removeFromRole($idst, $pv);
            }
        }
    }

    include_once $GLOBALS['where_cms'] . '/lib/lib.reloadperm.php';
    // setCmsReloadPerm();
}

function getForumPermList()
{
    return ['view', 'write', 'upload', /*"add", "mod", "del",*/
        'moderate', ];
}

function loadForumSavedPerm($idForum)
{
    $res = [];
    $pl = getForumPermList();
    $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();;

    foreach ($pl as $key => $val) {
        $role_id = '/lms/course/public/public_forum/' . $idForum . '/' . $val;
        $role = $acl_manager->getRole(false, $role_id);

        if (!$role) {
            $res[$val] = [];
        } else {
            $idst = $role[ACL_INFO_IDST];
            $res[$val] = array_flip($acl_manager->getRoleMembers($idst));
        }
    }

    return $res;
}

//---------------------------------------------------------------------------//

function thread()
{
    if (!checkPublicForumPerm('view', (int) $_GET['idForum'])) {
        exit("You can't access'");
    }

    $idForum = Tangerine365\lib\Get::gReq('idForum', DOTY_INT, 0);

    $moderate = checkPublicForumPerm('moderate', $idForum);
    $canInsert = true;

    if ($moderate === false) {
        list($title, $threadsArePrivate, $maxThreads) = sql_fetch_row(sql_query('
	SELECT title, threads_are_private, max_threads
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND idForum = '" . $idForum . "'"));

        $authorId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId();
        $query = 'SELECT COUNT(*) AS numThread FROM %lms_forumthread WHERE author=' . $authorId . ' AND idForum= ' . $idForum;

        list($numThread) = sql_fetch_row(sql_query($query));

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

    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.navbar.php';
    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('forum');

    $mod_perm = checkPerm('mod', true);
    $id_forum = importVar('idForum', true, 0);

    $moderate = checkPublicForumPerm('moderate', $id_forum);

    $ord = importVar('ord');
    $jump_url = 'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum;
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $all_read = importVar('allread', true, 0);

    if ($all_read) {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $unreadedForum = $session->get('unreaded_forum');
        unset($unreadedForum[PUBLIC_FORUM_COURSE_ID]);
        $session->set('unreaded_forum', $unreadedForum);
        $session->save();
    }

    list($title, $tot_thread, $locked_f, $forum_descr) = sql_fetch_row(sql_query('
	SELECT title, num_thread, locked, description
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND idForum = '$id_forum'"));
    $og = use1GovBranding();
    $forum_title = $title;
    if ($og) {
        // forum.num_thread can be NULL or stale: count the threads (drives the summary and the pager)
        list($tot_thread) = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_forumthread WHERE idForum = ' . (int) $id_forum
            . (PUBLIC_FORUM_EDITION_ID ? " AND id_edition = '" . PUBLIC_FORUM_EDITION_ID . "'" : '')));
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

    if (PUBLIC_FORUM_EDITION_ID) {
        $query_thread .= " AND id_edition = '" . PUBLIC_FORUM_EDITION_ID . "'";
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
            $last_post[$idT_p]['title'] = strip_tags($title_p);
            $last_authors[$id_a] = $id_a;
        }
    }
    if (isset($last_authors)) {
        $authors_names = &$acl_man->getUsers($last_authors);
    }
    $page_title = [
        'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
        $title,
    ];
    if (!$og) {
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search&amp;idForum=' . $id_forum)
        .'<div class="box">
                <div class="p-20 primary-bg">
                    <div>
                        <h4 class="fw-bold secondary-text">Find Topic</h4>
                    </div>
                    <div>
                        <input class="form-control" type="search" name="search_arg" placeholder="Search" />
                    </div>
                </div>
            </div>'
        . Form::closeForm(), 'content');
    }

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'),
    $og ? '' : '<span class="p-10">List of Threads</span>',
    '', 'table-hover align-middle');
    $img_up = '<i data-lucide="arrow-up" class="me-5" aria-hidden="true"></i>';
    $img_down = '<i data-lucide="arrow-down" class="me-5" aria-hidden="true"></i>';

    $cont_h = [
        '<i data-lucide="mail" class="me-5" ></i>',
    '<a class="primary-color" href="' . $jump_url . '&amp;ord=' . ($ord == 'obj' ? 'obji' : 'obj') . '" title="' . $lang->def('_ORDER_BY') . '">'
        . ($ord == 'obj' ? $img_up : ($ord == 'obji' ? $img_down : '')) . $lang->def('_THREAD') . '</a>',
    '<span class="primary-color">' . $lang->def('_NUMREPLY') . '</span>',
    '<span class="primary-color">' . $lang->def('_NUMVIEW') . '</span>',
    '<a class="primary-color" href="' . $jump_url . '&amp;ord=' . ($ord == 'post' ? 'posti' : 'post') . '" title="' . $lang->def('_ORDER_BY') . '">'
        . ($ord == 'post' ? $img_up : ($ord == 'posti' ? $img_down : '')) . 'Last Message' . '</a>',

    ];
    $type_h = ['image', '', 'align_center', 'align_center',//'image',
     'align_center',
    //   'align_center',
    ];
    if ($mod_perm || $moderate) {
        // $cont_h[] = '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" title="' . $lang->def('_MOD') . '" />';
        // $type_h[] = 'image';
        // $cont_h[] = '<img src="' . getPathImage() . 'standard/move.png" alt="' . $lang->def('_MOVE') . '" title="' . $lang->def('_MOVETHREAD_TITLE') . '" />';
        // $type_h[] = 'image';
        // $cont_h[] = '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" title="' . $lang->def('_DEL') . '" />';
        // $type_h[] = 'image';
       $cont_h[] = '<span class="primary-color">Actions</span>';
        $type_h[] = 'text-center';
    }
    if ($og) {
        $cont_h[0] = '<span class="visually-hidden">Status</span>';
        $cont_h[1] = '<a class="primary-color" href="' . $jump_url . '&amp;ord=' . ($ord == 'obj' ? 'obji' : 'obj') . '" title="' . $lang->def('_ORDER_BY') . '">'
            . ($ord == 'obj' ? $img_up : ($ord == 'obji' ? $img_down : '')) . 'Discussion</a>';
        $cont_h[2] = '<span class="primary-color">Replies</span>';
        $cont_h[3] = '<span class="primary-color">Views</span>';
    }
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);
    $og_shown = 0;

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
            list($lvl) = sql_fetch_row($res);
        }

        if (isset($arr_levels_id[$lvl])) {
            $user_level = $arr_levels_id[$lvl];
        } else {
            $user_level = array_search(ADMIN_GROUP_USER, $arr_levels_id);
        }

        $authorIsAdmin = ($user_level === ADMIN_GROUP_GODADMIN || $user_level === ADMIN_GROUP_ADMIN);

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $unreadedForum = $session->get('unreaded_forum');

        if ((int) $isPrivate === 0 || ((int) $isPrivate === 1 && ($t_author === $currentUserId || $authorIsAdmin) || $moderate)) {
            $msg_for_page = Tangerine365\lib\Get::sett('visuItem');
            if (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT]) && $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] != 'new_thread') {
                $unread_message = $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT];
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
            // status of the thread

            if ($erased) {
                $status = '<img src="' . getPathImage() . 'standard/cancel.png" alt="' . $lang->def('_FREE') . '" />';
            } elseif ($locked) {
                $status = '<i data-lucide="lock" title="' . $lang->def('_LOCKED') . '"></i>';
            } elseif (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT])) {
                $status = '<i data-lucide="mail" class="me-5" ></i>';
                $c_css = ' class="text_bold"';
            } else {
                $status = '<i data-lucide="mail-open" class="me-5" ></i>';
            }
            $content = [$status];
            //'<img src="'.getPathImage().'standard/important.png" alt="'.$lang->def('_IMPORTANT').'" />'
            $content_temp = ($erased && !$mod_perm ?
                '<div class="forumErased">' . $lang->def('_OPERATION_SUCCESSFUL') . '</div>' :
                ($important ? '<i data-lucide="circle-alert"></i>' : '') . ' <a' . $c_css . ' href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '">' . $title . '</a>');

            $content_temp .= '<p class="forum_pages">';
            if ($first_unread_message_in_page != 1) {
                $content_temp .= '<a' . $c_css . ' href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '&amp;firstunread=' . $first_unread_message_in_page . '&amp;ini=' . $ini_unread . ($first_unread_message_in_page != 1 ? '&#firstunread' : '') . '">' . $lang->def('_FIRST_UNREAD') . '</a> ';
            }
            if ($number_of_pages > 1) {
                if ($number_of_pages > 4) {
                    $content_temp .= '( <a href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=1">1</a> ... ';
                    $content_temp .= ' <a href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=' . ($number_of_pages - 2) . '">' . ($number_of_pages - 2) . '</a> ';
                    $content_temp .= ' <a href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=' . ($number_of_pages - 1) . '">' . ($number_of_pages - 1) . '</a> ';
                    $content_temp .= ' <a href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=' . $number_of_pages . '">' . $number_of_pages . '</a> )';
                } else {
                    $content_temp .= '(';
                    for ($i = 1; $i <= $number_of_pages; ++$i) {
                        $content_temp .= ' <a href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '&amp;ini=' . $i . '">' . $i . '</a> ';
                    }
                    $content_temp .= ')';
                }
            }
            $content_temp .= '</p>';
            // $content[] = $content_temp;

            // $content[] = $num_post
            //     . (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT]) && $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] != 'new_thread'
            //         ? '<br />(<span class="forum_notread">' . $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] . ' ' . $lang->def('_ADD') . ')</span>'
            //         : (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT]) && $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] == 'new_thread'
            //             ? '<br />(<span class="forum_notread">' . $lang->def('_NEW_THREAD') . ')</span>'
            //             : ''));

            $thread_link = '<a class="primary-color"' . $c_css . ' href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '">' . $title . '</a>';
$author_html = '<div class="forum-thread-author text-muted small mt-1">' . $t_author . '</div>';
$content[] = $thread_link . $author_html;

$content[] = $num_post
    . (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT]) && $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] != 'new_thread'
        ? '<br />(<span class="forum_notread">' . $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] . ' ' . $lang->def('_ADD') . ')</span>'
        : (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT]) && $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] == 'new_thread'
            ? '<br />(<span class="forum_notread">' . $lang->def('_NEW_THREAD') . ')</span>'
            : ''));
            // $content[] = $t_author;
            $content[] = $num_view;
            //$content[] = Format::date($posted);
            $content[] = $last_mess_write;
            if ($og) {
                // Gov Knowledge design (as the forum list, page 4): status chip, title over author and date,
                // count pills, last message title over "date · by author"
                ++$og_shown;
                $unread = $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] ?? null;
                $content[0] = '<span class="og-forum__status' . ($unread !== null ? ' is-unread' : '') . '">' . $status . '</span>';
                $content[1] = ($erased && !$mod_perm
                        ? '<div class="forumErased">' . $lang->def('_OPERATION_SUCCESSFUL') . '</div>'
                        : '<a class="og-forum__topic"' . $c_css . ' href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '">'
                            . ($important ? '<i data-lucide="pin" aria-label="Important"></i> ' : '') . $title . '</a>')
                    . '<span class="og-forum__last-meta">' . $t_author . ' · ' . Format::date($posted) . '</span>'
                    . ($unread === 'new_thread' ? '<span class="og-count__new">New discussion</span>' : '');
                $content[2] = '<span class="og-count og-count--threads">' . (int) $num_post . '</span>'
                    . ($unread !== null && $unread !== 'new_thread' ? '<span class="og-count__new">' . (int) $unread . ' new</span>' : '');
                $content[3] = '<span class="og-count og-count--posts">' . (int) $num_view . '</span>';
                if (isset($last_post[$idT])) {
                    $l_author = $last_post[$idT]['author'];
                    $l_name = isset($authors_names[$l_author])
                        ? ($authors_names[$l_author][ACL_INFO_LASTNAME] . $authors_names[$l_author][ACL_INFO_FIRSTNAME] == ''
                            ? $acl_man->relativeId($authors_names[$l_author][ACL_INFO_USERID])
                            : $authors_names[$l_author][ACL_INFO_LASTNAME] . ' ' . $authors_names[$l_author][ACL_INFO_FIRSTNAME])
                        : $lang->def('_UNKNOWN_AUTHOR');
                    $last_title = $last_post[$idT]['title'];
                    $content[4] = '<a class="og-forum__last" href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $idT . '">'
                        . '<span class="og-forum__last-title" title="' . htmlspecialchars($last_title, ENT_QUOTES) . '">' . htmlspecialchars(mb_strimwidth($last_title, 0, 40, '…'), ENT_QUOTES) . '</span>'
                        . '<span class="og-forum__last-meta">' . Format::date($last_post[$idT]['posted']) . ' · by ' . htmlspecialchars($l_name, ENT_QUOTES) . '</span></a>';
                } else {
                    $content[4] = '<span class="og-forum__last-meta">No replies yet</span>';
                }
            }
            if ($og && ($mod_perm || $moderate)) {
                $og_act = function ($href, $icon, $label, $extra = '') {
                    $label = htmlspecialchars($label, ENT_QUOTES, 'UTF-8', false);

                    return '<a class="og-forum__act' . $extra . '" href="' . $href . '" title="' . $label . '" aria-label="' . $label . '"><i data-lucide="' . $icon . '" aria-hidden="true"></i></a>';
                };
                $content[] = '<div class="og-forum__actions">'
                    . $og_act('index.php?modname=public_forum&amp;op=modthread&amp;idThread=' . $idT, 'pencil', $lang->def('_MOD') . ' : ' . strip_tags($title))
                    . $og_act('index.php?modname=public_forum&amp;op=movethread&amp;id_forum=' . $id_forum . '&amp;id_thread=' . $idT, 'folder-input', $lang->def('_MOVE') . ' : ' . strip_tags($title))
                    . $og_act('index.php?modname=public_forum&amp;op=delthread&amp;idThread=' . $idT, 'trash-2', $lang->def('_DEL') . ' : ' . strip_tags($title), ' og-forum__act--danger')
                    . '</div>';
            } elseif ($mod_perm || $moderate) {
                // $content[] = '<a href="index.php?modname=public_forum&amp;op=modthread&amp;idThread=' . $idT . '" '
                //     . 'title="' . $lang->def('_MOD') . ' : ' . strip_tags($title) . '">'
                //     . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . ' : ' . strip_tags($title) . '" /></a>';
                // $content[] = '<a href="index.php?modname=public_forum&amp;op=movethread&amp;id_forum=' . $id_forum . '&amp;id_thread=' . $idT . '"><img src="' . getPathImage() . 'standard/move.png" alt="' . $lang->def('_MOVE') . '" title="' . $lang->def('_MOVETHREAD_TITLE') . '" /></a>';
                // $content[] = '<a href="index.php?modname=public_forum&amp;op=delthread&amp;idThread=' . $idT . '" '
                //     . 'title="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '">'
                //     . '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . ' : ' . strip_tags($title) . '" /></a>';
                $actions = '<div class="forum-actions">';
                $actions .= '<a href="index.php?modname=public_forum&amp;op=modthread&amp;idThread=' . $idT . '" title="' . $lang->def('_MOD') . '"><i data-lucide="pencil"></i></a> ';
                $actions .= '<a href="index.php?modname=public_forum&amp;op=movethread&amp;id_forum=' . $id_forum . '&amp;id_thread=' . $idT . '" title="' . $lang->def('_MOVE') . '"><i data-lucide="refresh-cw"></i></a> ';
                $actions .= '<a href="index.php?modname=public_forum&amp;op=delthread&amp;idThread=' . $idT . '" title="' . $lang->def('_DEL') . '"><i data-lucide="trash-2"></i></a>';
                $actions .= '</div>';
                $content[] = $actions;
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
        $og_notice = $re ? getResultUi($lang->def('_NOTIFY_CHANGE_STATUS_CORRECT')) : getErrorUi($lang->def('_NOTIFY_CHANGE_STATUS_FAILED'));
        if (!$og) {
            $GLOBALS['page']->add($og_notice, 'content');
        }
    } elseif ($can_notify) {
        $is_notify = issetNotify('forum', $id_forum, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    }

   $text_inner = '';

if (!$locked_f && checkPublicForumPerm('view', $id_forum)) {
    $text_inner .= '<div class="d-flex align-items-center gap-2" style="flex-wrap: wrap;">';

    if ($canInsert) {
        $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=public_forum&amp;op=addthread&amp;idForum=' . $id_forum . '"><i data-lucide="pencil" class="me-5"></i><span>'
            . $lang->def('_ADDTHREAD') . '</span></a>';
    } else {
        $text_inner .= '<div class="forum__remaining-thread"><span>' . strtoupper($remainingThreadsString) . '</span></div>';
    }

    if ($can_notify) {
        $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=public_forum&amp;op=thread&amp;notify=1&amp;idForum=' . $id_forum . '&amp;ini=' . $ini_page . '" '
            . (!$is_notify ? '><i data-lucide="send" class="me-5" ></i><span>'
                . $lang->def('_NOTIFY_ME_FORUM') . '</span></a>'
                : '><i class=""></i><span>'
                . $lang->def('_UNNOTIFY_ME_FORUM') . '</span></a>');
    }

    if ($mod_perm) {
        $text_inner .= '<a class="forma-button__action forma-delete" href="index.php?modname=public_forum&amp;op=modstatus&amp;idForum=' . $id_forum . '">'
            . ($locked_f
                ? '<i data-lucide="mail-open" class="me-5" ></i>' . $lang->def('_UNLOCKFORUM')
                : '<i data-lucide="lock" class="me-2" title="' . $lang->def('_LOCKFORUMALT') . '"></i> ' . $lang->def('_LOCKFORUM'))
            . '</a>';
    }

    $text_inner .= '</div>';

} else {
    // even if the thread is locked or has no view permissions, still show mod buttons
    $text_inner .= '<div class="d-flex align-items-center gap-2" style="flex-wrap: wrap;">';

    if ($can_notify) {
        $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=public_forum&amp;op=thread&amp;notify=1&amp;idForum=' . $id_forum . '&amp;ini=' . $ini_page . '" '
            . (!$is_notify ? '><i data-lucide="send" class="me-5" ></i><span>'
                . $lang->def('_NOTIFY_ME_FORUM') . '</span></a>'
                : 'class="ico-wt-sprite fd_error"><span>'
                . $lang->def('_UNNOTIFY_ME_FORUM') . '</span></a>');
    }

    if ($mod_perm) {
        $text_inner .= '<a class="forma-button forma-button-v1" href="index.php?modname=public_forum&amp;op=modstatus&amp;idForum=' . $id_forum . '">'
            . ($locked_f
                ? '<i data-lucide="mail-open" class="me-5" ></i>' . $lang->def('_UNLOCKFORUM')
                : '<i data-lucide="lock" class="me-5" ></i>' . $lang->def('_LOCKFORUM'))
            . '</a>';
    }

    $text_inner .= '</div>';
}

if ($og) {
    // 1Gov: the same actions in the page header (Gov Knowledge design), then search, then the discussions panel
    $og_actions = [];
    $og_note = '';
    if ($can_notify) {
        $og_actions[] = ['label' => $lang->def($is_notify ? '_UNNOTIFY_ME_FORUM' : '_NOTIFY_ME_FORUM'), 'class' => 'btn btn-default',
            'url' => 'index.php?modname=public_forum&amp;op=thread&amp;notify=1&amp;idForum=' . $id_forum . '&amp;ini=' . $ini_page,
            'icon' => '<i data-lucide="' . ($is_notify ? 'bell-off' : 'bell') . '" aria-hidden="true"></i>'];
    }
    if ($mod_perm) {
        $og_actions[] = ['label' => $lang->def($locked_f ? '_UNLOCKFORUM' : '_LOCKFORUM'), 'class' => 'btn btn-default og-btn-danger-outline',
            'url' => 'index.php?modname=public_forum&amp;op=modstatus&amp;idForum=' . $id_forum,
            'icon' => '<i data-lucide="' . ($locked_f ? 'lock-open' : 'lock') . '" aria-hidden="true"></i>'];
    }
    if (!$locked_f && checkPublicForumPerm('view', $id_forum)) {
        if ($canInsert) {
            $og_actions[] = ['label' => $lang->def('_ADDTHREAD'), 'url' => 'index.php?modname=public_forum&amp;op=addthread&amp;idForum=' . $id_forum,
                'icon' => '<i data-lucide="plus" aria-hidden="true"></i>'];
        }
    }
    if (!empty($remainingThreadsString)) {
        $og_note = ' · ' . htmlspecialchars($remainingThreadsString, ENT_QUOTES);
    }
    $og_descr = trim(html_entity_decode(strip_tags((string) $forum_descr), ENT_QUOTES));
    $og_unread = isset($unreadedForum[PUBLIC_FORUM_COURSE_ID]) && count($unreadedForum[PUBLIC_FORUM_COURSE_ID]);
    $GLOBALS['page']->add(
        getContentHeader($forum_title, [['label' => 'Community', 'url' => 'index.php?modname=public_forum&amp;op=forum'], ['label' => $forum_title]],
            $og_descr !== '' ? mb_strimwidth($og_descr, 0, 180, '…') : null, $og_actions)
        . '<div class="std_block og-forum">'
        . ($og_notice ?? '')
        . ($locked_f ? '<div class="og-forum__locked"><i data-lucide="lock" aria-hidden="true"></i> This forum is locked: new discussions are closed.</div>' : '')
        . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search&amp;idForum=' . $id_forum, 'og-panel og-forum__search')
        . '<label for="og_forum_search" class="og-panel__title">Find Topic</label>
           <div class="og-forum__search-row">
               <div class="og-input-icon flex-grow-1"><i data-lucide="search" aria-hidden="true"></i>
                   <input class="form-control" type="search" id="og_forum_search" name="search_arg" placeholder="Search topics in this forum" required />
               </div>
               <button type="submit" class="btn btn-primary">' . $lang->def('_SEARCH') . '</button>
           </div>'
        . Form::closeForm()
        . '<section class="og-panel og-forum__list">
               <header class="og-panel__head"><div><h2 class="og-panel__title">Discussions</h2><p class="og-panel__sub">'
               . (int) $tot_thread . ' ' . ((int) $tot_thread === 1 ? 'discussion' : 'discussions') . $og_note . '</p></div>'
               . ($og_unread ? '<a class="og-link" href="index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum . '&amp;allread=1">' . $lang->def('_ALL_THREAD_READ') . '</a>' : '')
               . '</header>'
        . ($og_shown > 0
            ? $tb->getTable() . $nav_bar->getNavBar($ini)
            : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="messages-square" aria-hidden="true"></i></span>
                   <p class="og-empty__title">No discussions yet</p>
                   <p class="og-empty__text">' . (!$locked_f && $canInsert ? 'Start the first discussion in this forum.' : 'Discussions will appear here.') . '</p></div>')
        . '</section></div>', 'content');
    if ($mod_perm || $moderate) {
        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=delthread]');
    }

    return;
}

if ($text_inner != '') {
    $tb->addActionAdd($text_inner);
}

if ($mod_perm || $moderate) {
    require_once _base_ . '/lib/lib.dialog.php';
    setupHrefDialogBox('a[href*=delthread]');
}


    $GLOBALS['page']->add($nav_bar->getNavBar($ini), 'content');
    //if($text_inner != '') $GLOBALS['page']->add('<div class="forum_action_top"><ul class="link_list_inline">'.$text_inner.'</ul></div>', 'content');
    if (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID]) && count($unreadedForum[PUBLIC_FORUM_COURSE_ID])) {
        $GLOBALS['page']->add('<div><p align="right"><a href="index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;allread=1">' . $lang->def('_ALL_THREAD_READ') . '</a></p>', 'content');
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
    $idForum = Tangerine365\lib\Get::gReq('idForum', DOTY_INT, 0);

    checkPublicForumPerm('view', (int) $idForum);

    $moderate = checkPublicForumPerm('moderate', $idForum);

    require_once _base_ . '/lib/lib.form.php';
    $idForum = importVar('idForum', true, 0);

    list($title, $threadsArePrivate, $maxThreads) = sql_fetch_row(sql_query('
	SELECT title, threads_are_private, max_threads
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND idForum = '" . $idForum . "'"));

    $canInsert = true;
    if ($moderate === false) {
        $authorId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId();
        $query = 'SELECT COUNT(*) AS numThread FROM %lms_forumthread WHERE author=' . $authorId . ' AND idForum= ' . $idForum;

        list($numThread) = sql_fetch_row(sql_query($query));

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

    $page_title = [
        'index.php?modname=public_forum&amp;forum' => Lang::t('_FORUM'),
        'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $idForum => $title,
        Lang::t('_NEW_THREAD'),
    ];

    if (use1GovBranding()) {
        // 1Gov: same form (form_forum -> insthread), fields and permission checks as below
        $og_crumbs = [['label' => 'Community', 'url' => 'index.php?modname=public_forum&amp;op=forum'],
            ['label' => $title, 'url' => 'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $idForum], ['label' => 'New discussion']];
        $og_notice = (false === $moderate && (int) $maxThreads > 0 && isset($remainingThreadsString))
            ? '<p class="og-forum-form__notice' . ($canInsert ? '' : ' is-blocked') . '"><i data-lucide="info" aria-hidden="true"></i>' . $remainingThreadsString . '</p>' : '';
        if (!$canInsert) {
            $GLOBALS['page']->add(getContentHeader('Start a discussion', $og_crumbs) . '<div class="og-pform og-forum-form">' . $og_notice
                . '<a class="btn btn-default" href="index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $idForum . '">Back to ' . htmlspecialchars(strip_tags($title), ENT_QUOTES, 'UTF-8', false) . '</a></div>', 'content');

            return;
        }
        $og_options = [];
        if (checkPerm('mod', true) || checkPublicForumPerm('moderate', (int) $_GET['idForum'])) {
            $og_options[] = ['important', 'Mark as important', 'Pinned to the top of the forum.', false];
        }
        $og_hidden = Form::getHidden('idForum', 'idForum', $idForum);
        if ((int) $threadsArePrivate == 1) {
            $og_hidden .= Form::getHidden('private', 'private', 1);
        } else {
            $og_options[] = ['private', 'Private discussion', 'Only you and moderators can read it.', false];
        }
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => 'Start a discussion',
            'subtitle' => 'Ask a question or share something with ' . html_entity_decode(strip_tags($title), ENT_QUOTES) . '.',
            'crumbs' => $og_crumbs,
            'formId' => 'form_forum',
            'action' => 'index.php?modname=public_forum&amp;op=insthread',
            'hidden' => $og_hidden,
            'notice' => $og_notice,
            'subject' => ['Subject', '', 'Optional: the start of your message is used if you leave it empty.'],
            'text' => ['Message', 'textof', '', ''],
            'upload' => checkPublicForumPerm('upload', (int) $_GET['idForum']),
            'options' => $og_options,
            'submit' => ['post_thread', 'Post discussion'],
        ]), 'content');

        return;
    }
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum', Lang::t('_FORUM'))
        . '<div class="std_block">'
        . getBackUi('index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $idForum, Lang::t('_BACK'))
        . ((false === $moderate && (int) $maxThreads > 0) ? '<div class="forum__remaining-thread"><span>' . strtoupper($remainingThreadsString) . '</span></div>' : ''), 'content');

    if ($canInsert) {
        $GLOBALS['page']->add(
            Form::openForm('form_forum', 'index.php?modname=public_forum&amp;op=insthread', false, false, 'multipart/form-data')
            . Form::openElementSpace()

            . Form::getHidden('idForum', 'idForum', $idForum)
            . Form::getTextfield(Lang::t('_SUBJECT'), 'title', 'title', 255)
            . Form::getTextarea(Lang::t('_TEXTOF'), 'textof', 'textof'), 'content');
        if (checkPublicForumPerm('upload', (int) $_GET['idForum'])) {
            $GLOBALS['page']->add(Form::getFilefield(Lang::t('_UPLOAD'), 'attach', 'attach'), 'content');
        }

        if (checkPerm('mod', true) || checkPublicForumPerm('moderate', (int) $_GET['idForum'])) {
            $GLOBALS['page']->add(Form::getCheckbox(Lang::t('_IMPORTANT_THREAD'), 'important', 'important', 1), 'content');
        }

        if ((int) $threadsArePrivate == 1) {
            $GLOBALS['page']->add(Form::getHidden('private', 'private', 1), 'content');
        } else {
            $GLOBALS['page']->add(Form::getCheckbox(Lang::t('_PRIVATE_THREAD'), 'private', 'private', 1), 'content');
        }

        $GLOBALS['page']->add(
            Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('post_thread', 'post_thread', Lang::t('_SAVE'))
            . Form::getButton('undp', 'undo', Lang::t('_UNDO'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>', 'content');
    }
}

//---------------------------------------------------------------------------//

function save_file($file)
{
    require_once _base_ . '/lib/lib.upload.php';

    $path = '/appLms/' . Tangerine365\lib\Get::sett('pathforum');

    if ($file['name'] != '') {
        $savefile = PUBLIC_FORUM_COURSE_ID . '_' . rand(0, 100) . '_' . time() . '_' . sanitize_filename($file['name']);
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
    checkPublicForumPerm('write', (int) $_GET['idForum']);

    $lang = Tangerine365Language::createInstance('forum');
    $id_forum = importVar('idForum', true, 0);
    $isPrivate = Tangerine365\lib\Get::pReq('private', DOTY_INT, 0);

    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum);
    }

    list($forum_title) = sql_fetch_row(sql_query('
	SELECT title
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND idForum = '" . $id_forum . "'"));

    $locked = false;
    if (!checkPublicForumPerm('moderate', (int) $_GET['idForum'])) {
        $query_view_forum = '
		SELECT fa.idMember, f.locked
		FROM ' . $GLOBALS['prefix_lms'] . "_forum AS f
		JOIN " . $GLOBALS['prefix_lms'] . "_forum_access AS fa ON f.idForum = fa.idForum
		WHERE f.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND f.idForum = '" . $id_forum . "'";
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
        Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=err_cannotsee');
    }
    if ($locked) {
        Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=err_lock');
    }

    $id_edition = PUBLIC_FORUM_EDITION_ID;
    $author = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    
    if ($_POST['title'] == '') {
        if ($_POST['textof'] != '') {
            $_POST['title'] = substr(strip_tags($_POST['textof']), 0, 50) . (strlen(strip_tags($_POST['textof'])) > 50 ? '...' : '') /* was count() on a string: TypeError on PHP 8 */;
        } else {
            $_POST['title'] = $lang->def('_NOTITLE');
        }
    }
    $title = sanitizeData($_POST['title']);
    $now = date('Y-m-d H:i:s');
    $important = importVar('important', true, '0');
    $ins_query = '
	INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forumthread
	( idForum, id_edition, title, author, num_post, last_post, posted, rilevantForum, privateThread )
	VALUES (
		'" . $id_forum . "',
		'" . $id_edition . "',
		'" . $title . "',
		'" . $author . "',
		 0,
		 0,
		 '" . $now . "',
		 '" . $important . "',
		 $isPrivate)";
    if (!sql_query($ins_query)) {
        Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=err_ins');
    }
    list($id_thread) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
    Events::trigger('core.tiga.discussion_initiated', ['userIdst' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(),'discussionId' => $id_thread]);
    $name_file = '';
    if (($_FILES['attach']['name'] != '') && checkPublicForumPerm('upload', (int) $_GET['idForum'])) {
        $name_file = save_file($_FILES['attach']);
    }

    $ins_mess_query = '
	INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forummessage
	( idThread, idCourse, title, textof, author, posted, answer_tree, attach, generator )
	VALUES (
		'" . $id_thread . "',
		'" . (int) PUBLIC_FORUM_COURSE_ID . "',
		'" . $title . "',
		" . sql_encodeStringForDB($_POST['textof']) . ",
		'" . $author . "',
		'" . $now . "',
		'/" . $now . "',
		'" . $name_file . "',
		'1' ) ";

    if (!sql_query($ins_mess_query)) {
        sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
		WHERE idThread = '$id_thread'");
        delete_file($name_file);

        Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=err_ins2');
    }
    list($id_message) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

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

    $course_name = PUBLIC_FORUM_COURSE_NAME;
    $course_dates = getCourseDates(PUBLIC_FORUM_COURSE_ID);
    // launch notify
    require_once _base_ . '/lib/lib.eventmanager.php';

    $msg_composer = new EventMessageComposer();

    $msg_composer->setSubjectLangText('email', '_SUBJECT_NOTIFY_THREAD', false);
    $msg_composer->setBodyLangText('email', '_NEW_THREAD_INSERT_IN_FORUM', ['[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => PUBLIC_FORUM_COURSE_NAME,
        '[forum_title]' => $forum_title,
        '[thread_title]' => $_POST['title'], 
        '[course_start_date]' => $course_dates[0],
        '[course_end_date]' => $course_dates[1],
    ]);

    $msg_composer->setBodyLangText('sms', '_NEW_THREAD_INSERT_IN_FORUM_SMS', ['[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => PUBLIC_FORUM_COURSE_NAME,
        '[forum_title]' => $forum_title,
        '[thread_title]' => $_POST['title'], ]);

    publicForumAuditEvent('Forum Thread Creation', 'Public forum thread created', 'forum.thread_created', 'forum_thread', $id_thread, $title, ['Forum ID' => $id_forum, 'Has attachment' => $name_file ? 'Yes' : 'No']);
    launchNotify('forum', $id_forum, $lang->def('_NEW_THREAD'), $msg_composer);

    Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread);
}

//---------------------------------------------------------------------------//

function modthread()
{
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_thread = importVar('idThread', true, 0);
    $ini = importVar('ini');

    $mod_perm = checkPerm('mod', true);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // retrive info about message
    $mess_query = "
	SELECT idMessage, title, textof, author
	FROM " . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idThread = '" . $id_thread . "' AND generator = '1'";
    list($id_message, $title, $textof, $author) = sql_fetch_row(sql_query($mess_query));

    // Some info about forum and thread
    $thread_query = '
	SELECT idForum
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    list($id_forum) = sql_fetch_row(sql_query($thread_query));

    $moderate = checkPublicForumPerm('moderate', $id_forum);

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    $forum_query = '
	SELECT title, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    list($forum_title, $locked_f) = sql_fetch_row(sql_query($forum_query));

    $page_title = [
        'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
        $lang->def('_MOD'),
    ];

    if (use1GovBranding()) {
        // 1Gov: same form (form_forum -> upthread) and hidden search/ini/idThread fields as below
        $og_options = [];
        if (checkPublicForumPerm('moderate', $id_forum) || checkPerm('mod', true)) {
            $og_options[] = ['important', 'Mark as important', 'Pinned to the top of the forum.', false];
        }
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => 'Edit discussion',
            'subtitle' => html_entity_decode(strip_tags($title), ENT_QUOTES),
            'crumbs' => [['label' => 'Community', 'url' => 'index.php?modname=public_forum&amp;op=forum'],
                ['label' => $forum_title, 'url' => 'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum],
                ['label' => $title, 'url' => 'index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread], ['label' => 'Edit']],
            'formId' => 'form_forum',
            'action' => 'index.php?modname=public_forum&amp;op=upthread',
            'hidden' => Form::getHidden('search', 'search', (isset($_GET['search']) ? '1' : '0'))
                . Form::getHidden('ini', 'ini', (int) importVar('ini'))
                . Form::getHidden('idThread', 'idThread', $id_thread),
            'subject' => ['Subject', $title, ''],
            'text' => ['Message', 'textof', $textof, ''],
            'upload' => checkPublicForumPerm('upload', $id_forum),
            'options' => $og_options,
            'submit' => ['post_thread', 'Save changes'],
        ]), 'content');

        return;
    }

    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . (isset($_GET['search'])
            ? getBackUi('index.php?modname=public_forum&op=search&amp;ini=' . $ini, $lang->def('_BACK'))
            : getBackUi('index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum, $lang->def('_BACK'))
        )
        . Form::openForm('form_forum', 'index.php?modname=public_forum&amp;op=upthread', false, false, 'multipart/form-data')
        . Form::openElementSpace()

        . Form::getHidden('search', 'search', (isset($_GET['search']) ? '1' : '0'))
        . Form::getHidden('ini', 'ini', importVar('ini'))
        . Form::getHidden('idThread', 'idThread', $id_thread)
        . Form::getTextfield($lang->def('_SUBJECT'), 'title', 'title', 255, $title)
        . Form::getTextarea($lang->def('_TEXTOF'), 'textof', 'textof', $textof), 'content');
    if (checkPublicForumPerm('upload', $id_forum)) {
        $GLOBALS['page']->add(Form::getFilefield($lang->def('_UPLOAD'), 'attach', 'attach'), 'content');
    }
    $is_important = 1; //array($lang->def('_NO'), $lang->def('_YES'));
    if (checkPublicForumPerm('moderate', $id_forum) || checkPerm('mod', true)) {
        $GLOBALS['page']->add(Form::getCheckbox($lang->def('_IMPORTANT_THREAD'), 'important', 'important', $is_important), 'content');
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
    $id_thread = importVar('idThread', true, 0);
    $ini = importVar('ini');

    $query_id_forum = 'SELECT idForum' .
        ' FROM %lms_forumthread' .
        " WHERE idThread = '" . $id_thread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    $moderate = checkPublicForumPerm('moderate', $id_forum);
    $mod_perm = checkPerm('mod', true);

    $lang = Tangerine365Language::createInstance('forum');

    // retrive info about message
    $mess_query = '
	SELECT idMessage, author, attach
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE  idThread = '" . $id_thread . "' AND generator = '1'";
    list($id_message, $author, $attach) = sql_fetch_row(sql_query($mess_query));
    if (isset($_POST['undo'])) {
        if ($_POST['search'] == 1) {
            Util::jump_to('index.php?modname=public_forum&op=search&amp;ini=' . $ini);
        } else {
            Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini);
        }
    }

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    list($id_forum, $locked_t, $erased_t) = sql_fetch_row(sql_query('
	SELECT idForum, locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'"));

    if ($locked_t || $erased_t && (!$mod_perm && !$moderate)) {
        if ($_POST['search'] == 1) {
            Util::jump_to('index.php?modname=public_forum&op=search&amp;ini=' . $ini);
        } else {
            Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_lock');
        }
    }
    if ($_POST['title'] == '') {
        $_POST['title'] = substr(strip_tags($_POST['textof']), 0, 50) . '...';
    }

    $title = sanitizeData($_POST['title']);
    $id_course = PUBLIC_FORUM_COURSE_ID;
    $now = date('Y-m-d H:i:s');

    //save attachment
    $name_file = $attach;
    if ($_FILES['attach']['name'] != '' && checkPublicForumPerm('upload', $id_forum)) {
        delete_file($attach);
        $name_file = save_file($_FILES['attach']);
    }
    $upd_mess_query = '
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forummessage
	SET title = '" . $title . "',
		textof = " . sql_encodeStringForDB($_POST['textof']) . ",
		attach = '" . $name_file . "',
		modified_by = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "',
		modified_by_on = '" . $now . "'
	WHERE idMessage = '" . $id_message . "' AND idCourse = '" . $id_course . "'";
    if (!sql_query($upd_mess_query)) {
        delete_file($name_file);
        if ($_POST['search'] == 1) {
            Util::jump_to('index.php?modname=public_forum&op=search&amp;ini=' . $ini);
        } else {
            Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=err_ins');
        }
    }
    $is_rilevant = importVar('important', true, 0);
    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
	SET title = '" . $title . "'," .
        " rilevantForum = '" . $is_rilevant . "'
	WHERE idThread = '" . $id_thread . "'");
    publicForumAuditEvent('Forum Thread Update', 'Public forum thread updated', 'forum.thread_updated', 'forum_thread', $id_thread, $title, ['Forum ID' => $id_forum, 'Message ID' => $id_message]);
    if ($_POST['search'] == 1) {
        Util::jump_to('index.php?modname=public_forum&op=search&amp;ini=' . $ini);
    } else {
        Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=ok');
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
    list($id_forum, $thread_title, $last_post) = sql_fetch_row(sql_query($thread_query));

    if (isset($_POST['undo'])) {
        if (Tangerine365\lib\Get::req('search', DOTY_INT) == 1) {
            Util::jump_to('index.php?modname=public_forum&op=search&amp;ini=' . $ini);
        } else {
            Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum);
        }
    }
    $confirm = isset($_POST['confirm']);
    if (!$confirm) {
        $confirm = Tangerine365\lib\Get::req('confirm', DOTY_INT, 0);
    }
    if ($confirm) {
        $forum_query = '
		SELECT last_post
		FROM ' . $GLOBALS['prefix_lms'] . "_forum
		WHERE idForum = '" . $id_forum . "'";
        list($last_post_forum) = sql_fetch_row(sql_query($forum_query));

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
            if (Tangerine365\lib\Get::req('search', DOTY_INT) == 1) {
                Util::jump_to('index.php?modname=public_forum&op=search&amp;ini=' . $ini);
            } else {
                Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=err_del');
            }
        }

        if ($last_post_forum == $last_post) {
            $query_text = '
			SELECT idThread, posted
			FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
			WHERE idForum = '" . $id_forum . "'
			ORDER BY posted DESC";
            $re = sql_query($query_text);
            list($id_new, $post) = sql_fetch_row($re);
        }

        if (!sql_query('
		UPDATE %lms_forum
		SET num_thread = num_thread - 1,
			num_post = num_post - ' . $post_deleted
            . ($last_post_forum == $last_post ? " , last_post = '" . $id_new . "' " : ' ')
            . " WHERE idForum = '" . $id_forum . "'")
        ) {
            if ($_POST['search'] == 1) {
                Util::jump_to('index.php?modname=public_forum&op=search&amp;ini=' . $ini);
            } else {
                Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=err_del');
            }
        }

        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
		WHERE idThread = '" . $id_thread . "'")
        ) {
            if ($_POST['search'] == 1) {
                Util::jump_to('index.php?modname=public_forum&op=search&amp;ini=' . $ini);
            } else {
                Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=err_del');
            }
        }

        unsetNotify('thread', $id_thread);
        publicForumAuditEvent('Forum Thread Deletion', 'Public forum thread deleted', 'forum.thread_deleted', 'forum_thread', $id_thread, $thread_title, ['Forum ID' => $id_forum, 'Messages deleted' => $post_deleted]);
        if ($_POST['search'] == 1) {
            Util::jump_to('index.php?modname=public_forum&op=search');
        } else {
            Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=ok');
        }
    } else {
        $forum_query = '
		SELECT title
		FROM ' . $GLOBALS['prefix_lms'] . "_forum
		WHERE idForum = '" . $id_forum . "'";
        list($forum_title) = sql_fetch_row(sql_query($forum_query));

        $page_title = [
            'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
            'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
            $lang->def('_DEL'),
        ];
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'forum')
            . '<div class="std_block">'
            . Form::openForm('del_thread', 'index.php?modname=public_forum&amp;op=delthread')
            . Form::getHidden('idThread', 'idThread', $id_thread)
            . Form::getHidden('search', 'search', (isset($_GET['search']) ? '1' : '0'))
            . Form::getHidden('ini', 'ini', importVar('ini'))
            . getDeleteUi(
                $lang->def('_AREYOUSURE'),
                '<span>' . $lang->def('_TITLE') . ' :</span> ' . $thread_title,
                false,
                'confirm',
                'undo'
            )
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
    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.user_profile.php';

    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_thread = importVar('idThread', true, 0);

    $query_id_forum = 'SELECT idForum' .
        ' FROM %lms_forumthread' .
        " WHERE idThread = '" . $id_thread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    if (!checkPublicForumPerm('view', $id_forum)) {
        exit('You can\'t access!');
    }

    $sema_perm = checkPerm('sema', true);

    $moderate = checkPublicForumPerm('moderate', $id_forum);
    $mod_perm = checkPerm('mod', true);
    $write_perm = checkPublicForumPerm('view', $id_forum);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $profile_man = new UserProfile(0);
    $profile_man->init('profile', 'framework', 'index.php?modname=public_forum&op=forum');

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), '<span class="p-10">Messages for this Thread</span>', '', 'table-hover align-middle');
    $tb->initNavBar('ini', 'link');
    $tb->setLink('index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread);
    $ini = $tb->getSelectedElement();
    $ini_page = $tb->getSelectedPage();
    $first_unread_message = importVar('firstunread', true, 0);
    $ini_first_unread_message = importVar('ini', true, 0);

    $set_important = importVar('important', true, 0);
    if ($set_important == 1) {
        $query_set_important = 'UPDATE %lms_forumthread' .
            ' SET rilevantForum = 1' .
            " WHERE idThread = '" . $id_thread . "'";

        $result_set_important = sql_query($query_set_important);
        publicForumAuditEvent('Forum Thread Important Flag', 'Public forum thread marked as important', 'forum.thread_status_changed', 'forum_thread', $id_thread, null, ['Important' => 'Yes']);
    }
    if ($set_important == 2) {
        $query_set_important = 'UPDATE %lms_forumthread' .
            ' SET rilevantForum = 0' .
            " WHERE idThread = '" . $id_thread . "'";

        $result_set_important = sql_query($query_set_important);
        publicForumAuditEvent('Forum Thread Important Flag', 'Public forum thread no longer marked as important', 'forum.thread_status_changed', 'forum_thread', $id_thread, null, ['Important' => 'No']);
    }

    $result = sql_fetch_row(sql_query('SELECT rilevantForum FROM ' . $GLOBALS['prefix_lms'] . "_forumthread WHERE idThread = '" . $id_thread . "'"));
    $is_important = $result[0];

    // Some info about forum and thread
    $thread_query = '
	SELECT idForum, title, num_post, locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    list($id_forum, $thread_title, $tot_message, $locked_t, $erased_t) = sql_fetch_row(sql_query($thread_query));

    $forum_query = '
	SELECT title, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    list($forum_title, $locked_f) = sql_fetch_row(sql_query($forum_query));
    ++$tot_message;
    $og = use1GovBranding();
    if ($og) {
        // forumthread.num_post can be stale: count the messages (drives the summary and the pager)
        list($tot_message) = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_forummessage WHERE idThread = ' . (int) $id_thread));
        $og_crumbs = [['label' => 'Community', 'url' => 'index.php?modname=public_forum&amp;op=forum'],
            ['label' => $forum_title, 'url' => 'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum],
            ['label' => $thread_title]];
    }

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $unreadedForum = $session->get('unreaded_forum');
    //set as readed if needed
    if (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$id_thread])) {
        unset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$id_thread]);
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
        'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
        $thread_title,
    ];
    if ($erased_t && !$mod_perm && !$moderate) {
        $GLOBALS['page']->add(
            ($og ? getContentHeader($thread_title, $og_crumbs) : getTitleArea($page_title, 'forum'))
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
        $messages[$record['idMessage']]['textof'] = sanitizeData($record['textof']);
    }
    $authors_names = &$acl_man->getUsers($authors);
    $level_name = CourseLevel::getLevels();

    // Retriving level and number of post of the authors
    if (!empty($authors)) {
        $re_num_post = sql_query('
		SELECT u.idUser, u.level, COUNT(DISTINCT m.idMessage)
		FROM %lms_forummessage AS m, ' . $GLOBALS['prefix_lms'] . "_courseuser AS u
		WHERE m.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND m.author = u.idUser AND m.author IN ( " . implode(',', $authors) . ' )
		GROUP BY u.idUser, u.level');
        while (list($id_u, $level_u, $num_post_a) = sql_fetch_row($re_num_post)) {
            $authors_info[$id_u] = ['num_post' => $num_post_a, 'level' => $level_name[$level_u]];
        }
        $profile_man->setCahceForUsers($authors);
    }
    // 1Gov: posts per author in the public forum (the course-level count above needs a course enrolment)
    $og_posts = [];
    if ($og && !empty($authors)) {
        $re_og_posts = sql_query('SELECT author, COUNT(*) FROM %lms_forummessage WHERE idCourse = ' . (int) PUBLIC_FORUM_COURSE_ID
            . ' AND author IN (' . implode(',', array_map('intval', $authors)) . ') GROUP BY author');
        while ($re_og_posts && (list($og_a, $og_n) = sql_fetch_row($re_og_posts))) {
            $og_posts[(int) $og_a] = (int) $og_n;
        }
    }
    $type_h = ['forum_sender', 'forum_text'];
    $cont_h = [$lang->def('_AUTHOR'), $lang->def('_TEXTOF')];
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);

    // Compose messagges display
    $path = $GLOBALS['where_files_relative'] . '/appCore/' . Tangerine365\lib\Get::sett('pathphoto');
    $counter = 0;
    $output ='';
    $og_output = '';
    foreach ($messages as $id_message => $message_info) {
        ++$counter;
        // sender info
        $m_author = $message_info['author'];

        //if(isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_AVATAR] != '') $img_size = @getimagesize($path.$authors_names[$m_author][ACL_INFO_AVATAR]);

        $profile_man->setIdUser($m_author);

        $author = $profile_man->getUserPanelData(false, 'normal');
        $sender = '';

        $sender .= '<div class="forum_author text-center">';

        // $sender .= $author['actions']
        //     . $author['display_name']

        //     . (isset($authors_info[$m_author])
        //         ? '<div class="forum_level">' . $authors_info[$m_author]['level'] . '</div>' : '')
        //     . '<br/>'
        //     . (strstr($author['avatar'], './templates/standard/images/standard/default-avatar.png') ? $author['avatar'] : $author['avatar'])
        //     . '<div class="forum_numpost">' . $lang->def('_NUMPOST') . ' : '
        //     . (isset($authors_info[$m_author]['num_post'])
        //         ? $authors_info[$m_author]['num_post']
        //         : 0)
        //     . '</div>'

        //     . '<a  href="index.php?modname=public_forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread . '">'
        //     . '<i data-lucide="user" class="me-5" ></i><span>' . $lang->def('_VIEW_PROFILE') . '</span></a>';

        // $sender .="</div>";

        $sender .= $author['avatar']
            . '<br/>'

            . $author['actions']
            . $author['display_name']

            . (isset($authors_info[$m_author])
            ? '<div class="forum_level">' . $authors_info[$m_author]['level'] . '</div>' : '')

            . '<div class="forum_numpost">' . $lang->def('_NUMPOST') . ' : '
            . (isset($authors_info[$m_author]['num_post'])
                ? $authors_info[$m_author]['num_post']
                : 0)
            . '</div>'

            . '<a class="primary-color" href="index.php?modname=public_forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread . '">'
            . '<i data-lucide="user" class="primary-color me-5"></i><span>' . $lang->def('_VIEW_PROFILE') . '</span></a>';

        $sender .= "</div>";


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
            .'<a href="index.php?modname=public_forum&amp;op=viewprofile&amp;idMessage='.$id_message.'&amp;ini='.$ini_page.'">'.$lang->def('_VIEW_PROFILE').'</a>';
        */
        // msg info
        $msgtext = '';
        if ($counter == $first_unread_message) {
            $msgtext .= '<a name="firstunread"></a><div class="">';
        } else {
            $msgtext .= '<div class="">';
        }

        $msgtext .= $lang->def('_DATE') . ' : ' . Format::date($message_info['posted'])
            . ' ( ' . loadDistance($message_info['posted']) . ' )'
            . '</div>';
        if ($message_info['locked']) {
            $msgtext .= '<div class="forum_post_locked">' . $lang->def('_LOCKEDMESS') . '</div>';
        } else {
            if ($message_info['attach'] != '') {
                $msgtext .= '<div class="forum_post_attach">'
                    . '<a href="index.php?modname=public_forum&amp;op=download&amp;id=' . $id_message . '">'
                    . $lang->def('_ATTACHMENT') . ' : '
                    . '<img src="' . getPathImage('fw') . mimeDetect($message_info['attach']) . '" alt="' . $lang->def('_ATTACHMENT') . '" /></a>'
                    . '</div>';
            }

            $msgtext .= '<div class="forum_post_title">' . $lang->def('_SUBJECT') . ' : ' . $message_info['title'] . '</div>';

            $msgtext .= '<div class="">' . formatForumMessage($message_info['textof']) . '</div>';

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
        }
        $content = [$sender, $msgtext];
        $tb->addBody($content);

        // some action that you can do with this message
        $action = '';
        if ($moderate || $mod_perm) {
            if ($message_info['locked']) {
                $action .= '<a class="primary-color me-10" href="index.php?modname=public_forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                    . 'title="' . $lang->def('_DEMODERATE') . ' : ' . strip_tags($message_info['title']) . '">'
                    . '<i data-lucide="unlock" class="me-5" ></i> '
                    . $lang->def('_DEMODERATE') . '</a>';
            } else {
                $action .= '<a class="primary-color me-10" href="index.php?modname=public_forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                    . 'title="' . $lang->def('_MODERATE') . ' : ' . strip_tags($message_info['title']) . '">'
                    . '<i data-lucide="lock" class="me-5" ></i> '
                    . $lang->def('_MODERATE') . '</a>';
            }
        }
        if (!$locked_t && !$locked_f && !$message_info['locked'] && $write_perm) {
            $action .= '<a class="primary-color me-10" href="index.php?modname=public_forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_REPLY') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<i data-lucide="quote" class="me-5" ></i> '
                . $lang->def('_QUOTE') . '</a>';
        }
        if ($moderate || $mod_perm || ($m_author == \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
            $action .= '<a class="primary-color me-10" href="index.php?modname=public_forum&amp;op=modmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_MOD_MESSAGE') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<i data-lucide="pencil" class="me-5" ></i> '
                . $lang->def('_MOD') . '</a>'
                . '<a class="text-danger me-10" href="index.php?modname=public_forum&amp;op=delmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_DEL') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<i data-lucide="trash-2" class="me-5" ></i>'
                . $lang->def('_DEL') . '</a>';
        }
        $tb->addBodyExpanded('<ul class="link_list_inline align-right">' . $action . '</ul>', 'forum_action');

        if ($og) {
            // Gov Knowledge design: author column + message, actions as small buttons (same links as $action)
            $og_btn = function ($href, $icon, $label, $title, $extra = '') {
                return '<a class="btn btn-default btn-sm og-forum__msg-btn' . $extra . '" href="' . $href . '" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8', false) . '">'
                    . '<i data-lucide="' . $icon . '" aria-hidden="true"></i> ' . $label . '</a>';
            };
            $m_title = strip_tags($message_info['title']);
            $og_actions = '';
            if ($moderate || $mod_perm) {
                $og_actions .= $og_btn('index.php?modname=public_forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                    $message_info['locked'] ? 'lock-open' : 'eye-off', $lang->def($message_info['locked'] ? '_DEMODERATE' : '_MODERATE'),
                    $lang->def($message_info['locked'] ? '_DEMODERATE' : '_MODERATE') . ' : ' . $m_title);
            }
            if (!$locked_t && !$locked_f && !$message_info['locked'] && $write_perm) {
                $og_actions .= $og_btn('index.php?modname=public_forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                    'quote', $lang->def('_QUOTE'), $lang->def('_REPLY') . ' : ' . $m_title);
            }
            if ($moderate || $mod_perm || ($m_author == \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
                $og_actions .= $og_btn('index.php?modname=public_forum&amp;op=modmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                        'pencil', $lang->def('_MOD'), $lang->def('_MOD_MESSAGE') . ' : ' . $m_title)
                    . $og_btn('index.php?modname=public_forum&amp;op=delmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page,
                        'trash-2', $lang->def('_DEL'), $lang->def('_DEL') . ' : ' . $m_title, ' og-forum__msg-btn--danger');
            }
            $og_modified = '';
            if ($message_info['modified_by'] != 0 && isset($authors_names[$message_info['modified_by']])) {
                $mb = $authors_names[$message_info['modified_by']];
                $og_modified = '<p class="og-forum__msg-note">' . $lang->def('_MODIFY_BY') . ' '
                    . ($mb[ACL_INFO_LASTNAME] . $mb[ACL_INFO_FIRSTNAME] == '' ? $acl_man->relativeId($mb[ACL_INFO_USERID]) : $mb[ACL_INFO_LASTNAME] . ' ' . $mb[ACL_INFO_FIRSTNAME])
                    . ' · ' . Format::date($message_info['modified_by_on']) . '</p>';
            }
            $og_is_first = ($ini == 0 && $counter == 1);
            $og_name = trim(strip_tags((string) $author['display_name']));
            if ($og_name === '') {
                $an = $authors_names[$m_author] ?? null;
                $og_name = $an ? ($an[ACL_INFO_LASTNAME] . $an[ACL_INFO_FIRSTNAME] == '' ? $acl_man->relativeId($an[ACL_INFO_USERID]) : $an[ACL_INFO_FIRSTNAME] . ' ' . $an[ACL_INFO_LASTNAME])
                    : $lang->def('_UNKNOWN_AUTHOR');
            }
            $og_n = $og_posts[(int) $m_author] ?? 0;
            $og_output .= ($counter == $first_unread_message ? '<a name="firstunread"></a>' : '')
                . '<article class="og-forum__msg' . ($og_is_first ? ' is-first' : '') . '" id="msg' . $id_message . '">'
                . '<aside class="og-forum__msg-author">'
                .   '<div class="og-forum__msg-avatar">' . $author['avatar'] . '</div>'
                .   '<div class="og-forum__msg-who"><span class="og-forum__msg-name"><strong>' . htmlspecialchars($og_name, ENT_QUOTES, 'UTF-8', false) . '</strong>' . $author['actions'] . '</span>'
                .   (isset($authors_info[$m_author]['level']) ? '<span>' . $authors_info[$m_author]['level'] . '</span>' : '')
                .   '<span>' . $og_n . ' ' . ($og_n === 1 ? 'post' : 'posts') . '</span>'
                .   '<a class="og-link" href="index.php?modname=public_forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread . '"><i data-lucide="user" aria-hidden="true"></i> ' . $lang->def('_VIEW_PROFILE') . '</a></div>'
                . '</aside>'
                . '<div class="og-forum__msg-main">'
                .   '<header class="og-forum__msg-head"><h3>' . $message_info['title'] . '</h3>'
                .     ($og_is_first ? '<span class="og-badge og-badge--success">Original post</span>' : '')
                .     '<time class="og-forum__msg-date" datetime="' . htmlspecialchars((string) $message_info['posted'], ENT_QUOTES) . '">' . Format::date($message_info['posted']) . '</time></header>'
                .   ($message_info['locked']
                        ? '<div class="og-forum__locked"><i data-lucide="eye-off" aria-hidden="true"></i> ' . $lang->def('_LOCKEDMESS') . '</div>'
                        : '<div class="og-forum__msg-body">' . formatForumMessage($message_info['textof']) . '</div>'
                            . ($message_info['attach'] != ''
                                ? '<a class="og-forum__msg-attach" href="index.php?modname=public_forum&amp;op=download&amp;id=' . $id_message . '"><i data-lucide="paperclip" aria-hidden="true"></i> ' . $lang->def('_ATTACHMENT') . '</a>' : '')
                            . $og_modified
                            . (isset($authors_names[$m_author]) && $authors_names[$m_author][ACL_INFO_SIGNATURE] != ''
                                ? '<div class="og-forum__msg-sign">' . $authors_names[$m_author][ACL_INFO_SIGNATURE] . '</div>' : ''))
                .   ($og_actions !== '' ? '<footer class="og-forum__msg-actions">' . $og_actions . '</footer>' : '')
                . '</div></article>';
        }

        $output .='
        <div class="card mb-4 p-3" style="background-color: #fff;">
            <div class="d-flex align-items-center justify-content-center gap-4 flex-column flex-sm-row">
                <div class=" text-center">
                    <div class="forum_avatar mb-3 rounded-circle overflow-hidden w-100 h-100 mx-auto">
                        ' . $author['avatar'] . (!empty($message_info['attach'])
                            ? '<img class="" src="' . getPathImage('fw') . mimeDetect($message_info['attach']) . '" alt="' . $lang->def('_ATTACHMENT') . '" />'
                            : '') . '
                    </div>
                    <h6 class="forum_author d-flex mb-0 px-3 text-nowrap">'   . $author['display_name'] . $author['actions'] . '</h6>

                    ' . (isset($authors_info[$m_author]['level']) ? '<div class="forum_level">' . $authors_info[$m_author]['level'] . '<br>' . '<strong>' . $lang->def('_NUMPOST') . ' :</strong> ' . (isset($authors_info[$m_author]['num_post']) ? $authors_info[$m_author]['num_post'] : 0)  . '</div>' : '') . '
                    <a class="primary-color" href="index.php?modname=public_forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread . '" class=" small">
                        <i data-lucide="user"></i> ' . $lang->def('_VIEW_PROFILE') . '
                    </a>
                </div>

                <div class="d-block d-sm-none w-p100 my-3" style="height:2px; background-color:#e0e0e0;"></div>
                <div class="d-none d-sm-block vr mx-4" style="width:2px; background-color:#e0e0e0; min-height:120px;"></div>


                <div class="flex-grow-1 w-sm-p70">
                    <div class="">' . $lang->def('_DATE') . ' : ' . Format::date($message_info['posted']) . ' ( ' . loadDistance($message_info['posted']) . ' )'. '</div>
                    <div class="forum_post_title">' . $message_info['title'] . '</div>
                    <p class="text-muted"><em></em></p>

                    <div class="">' . formatForumMessage($message_info['textof']) . '</div>


                    <div class="mt-3 text-end">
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
    if (!$og) {
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search&amp;idThread=' . $id_thread)
        .'<div class="box">
                <div class="p-20 primary-bg">
                    <div>
                        <h4 class="fw-bold secondary-text">Find Topic</h4>
                    </div>
                    <div>
                        <input class="form-control" type="search" name="search_arg" placeholder="Search" />
                    </div>
                </div>
            </div>'
        . Form::closeForm(), 'content');
    }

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
        $og_notice = $re ? getResultUi($lang->def('_NOTIFY_CHANGE_STATUS_CORRECT')) : getErrorUi($lang->def('_NOTIFY_CHANGE_STATUS_FAILED'));
        if (!$og) {
            $GLOBALS['page']->add($og_notice, 'content');
        }
    } elseif ($can_notify) {
        $is_notify = issetNotify('thread', $id_thread, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    }

    if ($og) {
        // 1Gov: the same thread actions in the page header, then the messages and the pager
        $og_head = [];
        $thread_url = 'index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page;
        if ($can_notify) {
            // _UNNOTIFY_ME_THREAD is translated as "Activate notifications" (the opposite); say what the button does
            $og_head[] = ['label' => $is_notify ? 'Stop notifications for this thread' : $lang->def('_NOTIFY_ME_THREAD'), 'class' => 'btn btn-default',
                'url' => 'index.php?modname=public_forum&amp;op=message&amp;notify=1&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="' . ($is_notify ? 'bell-off' : 'bell') . '" aria-hidden="true"></i>'];
        }
        if ($moderate || $mod_perm) {
            $og_head[] = ['label' => $lang->def($is_important ? '_SET_NOT_IMPORTANT_THREAD' : '_MARK_AS_IMPORTANT'), 'class' => 'btn btn-default',
                'url' => $thread_url . '&amp;important=' . ($is_important ? 2 : 1), 'icon' => '<i data-lucide="' . ($is_important ? 'pin-off' : 'pin') . '" aria-hidden="true"></i>'];
        }
        if ($mod_perm) {
            $og_head[] = ['label' => $lang->def($erased_t ? '_UNERASE' : '_MODERATE'), 'class' => 'btn btn-default',
                'url' => 'index.php?modname=public_forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="' . ($erased_t ? 'eye' : 'eye-off') . '" aria-hidden="true"></i>'];
            $og_head[] = ['label' => $lang->def($locked_t ? '_FREETHREAD' : '_LOCKTHREAD'), 'class' => 'btn btn-default og-btn-danger-outline',
                'url' => 'index.php?modname=public_forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="' . ($locked_t ? 'lock-open' : 'lock') . '" aria-hidden="true"></i>'];
        }
        if (!$locked_t && !$locked_f && $write_perm) {
            $og_head[] = ['label' => $lang->def('_REPLY'), 'url' => 'index.php?modname=public_forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page,
                'icon' => '<i data-lucide="reply" aria-hidden="true"></i>'];
        }
        $GLOBALS['page']->add(
            getContentHeader($thread_title, $og_crumbs, (int) $tot_message . ' ' . ((int) $tot_message === 1 ? 'message' : 'messages') . ' in ' . html_entity_decode(strip_tags($forum_title), ENT_QUOTES), $og_head)
            . '<div class="std_block og-forum og-forum--thread">'
            . ($og_notice ?? '')
            . ($locked_t || $locked_f ? '<div class="og-forum__locked"><i data-lucide="lock" aria-hidden="true"></i> ' . ($locked_f ? 'This forum is locked.' : 'Replies to this discussion are locked.') . '</div>' : '')
            . ($erased_t ? '<div class="og-forum__locked"><i data-lucide="eye-off" aria-hidden="true"></i> This discussion is hidden from learners (moderated).</div>' : '')
            . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search&amp;idThread=' . $id_thread, 'og-panel og-forum__search')
            . '<label for="og_forum_search" class="og-panel__title">Find Topic</label>
               <div class="og-forum__search-row">
                   <div class="og-input-icon flex-grow-1"><i data-lucide="search" aria-hidden="true"></i>
                       <input class="form-control" type="search" id="og_forum_search" name="search_arg" placeholder="Search forums and topics" required />
                   </div>
                   <button type="submit" class="btn btn-primary">' . $lang->def('_SEARCH') . '</button>
               </div>'
            . Form::closeForm()
            . '<section class="og-forum__msgs" aria-label="Messages">' . $og_output . '</section>'
            . $tb->getNavBar($ini, $tot_message)
            . '</div>', 'content');

        return;
    }

    $text_inner = '<div class="mb-15">';
    if (!$locked_t && !$locked_f && $write_perm) {
        $text_inner .= '<div class="d-flex align-items-center gap-2 mb-15 flex-wrap"><a class="forma-button forma-button-v1"  href="index.php?modname=public_forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '" title="' . $lang->def('_REPLY') . '">'
            . '<i data-lucide="reply" class="me-5" ></i><span>' . $lang->def('_REPLY') . '</span></a>';
    }
    if ($can_notify) {
        $text_inner .= ' <a class="forma-button forma-button-v1" href="index.php?modname=public_forum&amp;op=message&amp;notify=1&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '" '
            . (!$is_notify ?
                '><i data-lucide="send" class="me-5" ></i><span>'
                . $lang->def('_NOTIFY_ME_THREAD') . '</span></a> '
                :
                '><i class=""></i><span>'
                . $lang->def('_UNNOTIFY_ME_THREAD') . '</span></a> '
            ) . '';
    }
    if ($mod_perm) {
        $text_inner .= ' <a class="forma-button__action forma-delete" href="index.php?modname=public_forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
            . ($locked_t
                ? '<i data-lucide="mail-open" class="me-5" ></i>' . $lang->def('_FREETHREAD')
                : '<i data-lucide="lock" class="me-5" ></i>' . $lang->def('_LOCKTHREAD'))
            . '</a>';
    }
    if ($mod_perm) {
        $text_inner .= ' <a class="forma-button forma-button-v1" href="index.php?modname=public_forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
            . ($erased_t
                ? '<i data-lucide="mail-open" class="me-5" ></i>' . $lang->def('_UNERASE')
                : '<i data-lucide="lock" class="me-5" ></i>' . $lang->def('_MODERATE')
            )
            . '</a>';
    }
    if (checkPublicForumPerm('moderate', $id_forum) || checkPerm('mod', true)) {
        if ($is_important) {
            $text_inner .= ' <a class="forma-button forma-button-v1" href="index.php?modname=public_forum&op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '&amp;important=2"><i data-lucide="circle-alert" class="me-5"></i> ' . $lang->def('_SET_NOT_IMPORTANT_THREAD') . '</a>';
        } else {
            $text_inner .= ' <a class="forma-button forma-button-v1" href="index.php?modname=public_forum&op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '&amp;important=1"><i data-lucide="circle-alert" class="me-5"></i> ' . $lang->def('_MARK_AS_IMPORTANT') . '</a>';
        }
    }

    if ($text_inner != '</div>') {
        $tb->addActionAdd($text_inner);
    }
    // $GLOBALS['page']->add($tb->getNavBar($ini, $tot_message), 'content');
    // $GLOBALS['page']->add($tb->getTable(), 'content');

    // $GLOBALS['page']->add(
    //     $tb->getNavBar($ini, $tot_message)
    //     . '</div>', 'content');

    $GLOBALS['page']->add($text_inner."</div>".$output, 'content');


}

//---------------------------------------------------------------------------//

function moderatemessage()
{
    $id_message = sanitizeInt($_GET['idMessage']);
    $id_thread = sanitizeInt($_GET['idThread']);
    list($id_thread, $lock) = sql_fetch_row(sql_query('
	SELECT idThread, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idMessage = '" . $id_message . "'"));
    $query_id_forum = 'SELECT idForum' .
    ' FROM %lms_forumthread' .
        " WHERE idThread = '" . $id_thread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    if (!checkPublicForumPerm('moderate', $id_forum) && !checkPerm('mod', true)) {
        exit("You can't access");
    }

    if ($lock == 1) {
        $new_status = 0;
    } else {
        $new_status = 1;
    }

    sql_query('
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forummessage
	SET locked = '$new_status'
	WHERE idMessage = '" . $id_message . "'");
    publicForumAuditEvent('Forum Message Moderation', $new_status ? 'Public forum message locked' : 'Public forum message unlocked', 'forum.message_moderated', 'forum_message', $id_message, null, ['Thread ID' => $id_thread, 'Locked' => $new_status ? 'Yes' : 'No']);

    Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&ini=' . $_GET['ini']);
}

function modstatusthread()
{
    $id_thread = importVar('idThread', true, 0);

    $query_id_forum = 'SELECT idForum' .
        ' FROM %lms_forumthread' .
        " WHERE idThread = '" . $id_thread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    if (!checkPublicForumPerm('moderate', $id_forum) && !checkPerm('mod', true)) {
        exit("You can't access");
    }

    list($idF, $lock) = sql_fetch_row(sql_query('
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
    publicForumAuditEvent('Forum Thread Lock Change', $new_status ? 'Public forum thread locked' : 'Public forum thread unlocked', 'forum.thread_status_changed', 'forum_thread', $id_thread, null, ['Forum ID' => $idF, 'Locked' => $new_status ? 'Yes' : 'No']);

    Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&ini=' . $_GET['ini']);
}

function changeerase()
{
    $id_thread = importVar('idThread', true, 0);

    $query_id_forum = 'SELECT idForum' .
        ' FROM %lms_forumthread' .
        " WHERE idThread = '" . $id_thread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    if (!checkPublicForumPerm('moderate', $id_forum) && !checkPerm('mod', true)) {
        exit("You can't access");
    }

    list($idF, $erased) = sql_fetch_row(sql_query('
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
    publicForumAuditEvent('Forum Thread Moderation', $new_status ? 'Public forum thread hidden (erased flag set)' : 'Public forum thread restored (erased flag cleared)', 'forum.thread_moderated', 'forum_thread', $id_thread, null, ['Forum ID' => $idF, 'Erased' => $new_status ? 'Yes' : 'No']);

    Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&ini=' . $_GET['ini']);
}

//---------------------------------------------------------------------------//

function showMessageForAdd($id_thread, $how_much)
{
    require_once _base_ . '/lib/lib.table.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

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
        $messages[$record['idMessage']]['textof'] = sanitizeData($record['textof']);
    }
    $authors_names = &$acl_man->getUsers($authors);
    $level_name = CourseLevel::getLevels();

    // Retriving level and number of post of th authors
    $re_num_post = sql_query('
	SELECT u.idUser, u.level, COUNT(DISTINCT m.idMessage)
	FROM %lms_forummessage AS m, ' . $GLOBALS['prefix_lms'] . "_courseuser AS u
	WHERE m.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND m.author = u.idUser AND m.author IN ( " . implode(',', $authors) . ' )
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
            . '<a href="index.php?modname=public_forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '">' . $lang->def('_VIEW_PROFILE') . '</a>';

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

            $msgtext .= '<div class="forum_post_text">' . formatForumMessage($message_info['textof']) . '</div>';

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
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_thread = importVar('idThread', true, 0);
    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini');

    $query_id_forum = 'SELECT idForum' .
        ' FROM %lms_forumthread' .
        " WHERE idThread = '" . $id_thread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    if (!checkPublicForumPerm('write', $id_forum)) {
        $moderate = checkPublicForumPerm('moderate', $id_forum);
    }
    $mod_perm = checkPerm('mod', true);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // Some info about forum and thread
    $thread_query = '
	SELECT idForum, title , locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    list($id_forum, $thread_title, $locked_t, $erased_t) = sql_fetch_row(sql_query($thread_query));
    $forum_query = '
	SELECT title, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    list($forum_title, $locked_f) = sql_fetch_row(sql_query($forum_query));

    $page_title = [
        'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
        'index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini => $thread_title,
        $lang->def('_REPLY'),
    ];
    $og_crumbs = [['label' => 'Community', 'url' => 'index.php?modname=public_forum&amp;op=forum'],
        ['label' => $forum_title, 'url' => 'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum],
        ['label' => $thread_title, 'url' => 'index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . (int) $ini]];
    if (($erased_t || $locked_t) && !$mod_perm && !$moderate && use1GovBranding()) {
        $GLOBALS['page']->add(getContentHeader('Reply', array_merge($og_crumbs, [['label' => 'Reply']]))
            . '<div class="og-empty" role="status"><span class="og-empty__icon"><i data-lucide="lock" aria-hidden="true"></i></span>'
            . '<p class="og-empty__title">This discussion is closed</p><p class="og-empty__text">' . $lang->def('_CANNOTENTER') . '</p>'
            . '<a class="btn btn-default" href="index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . (int) $ini . '">Back to the discussion</a></div>', 'content');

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
    if ($id_message != 0) {
        $message_query = '
		SELECT title, textof, locked, author
		FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
		WHERE idMessage = '" . $id_message . "'";
        list($m_title, $m_textof, $m_locked, $author) = sql_fetch_row(sql_query($message_query));
        if ($m_locked) {
            unset($m_title , $m_textof);
            $id_message = 0;
        }
    }
    if(!empty($acl_man->getUserName($author))){
        $writtenby = '<em>' . $lang->def('_WRITTED_BY') . ': ' . $acl_man->getUserName($author) . '</em><br /><br />';
    }else{
        $writtenby = '';
    }
    if (use1GovBranding()) {
        // 1Gov: same form (form_forum -> insmessage), hidden idThread/idMessage/ini and quote prefill as below
        $og_quote = !empty($id_message);
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => $og_quote ? 'Quote and reply' : 'Reply',
            'subtitle' => html_entity_decode(strip_tags($thread_title), ENT_QUOTES),
            'crumbs' => array_merge($og_crumbs, [['label' => $og_quote ? 'Quote' : 'Reply']]),
            'formId' => 'form_forum',
            'action' => 'index.php?modname=public_forum&amp;op=insmessage',
            'hidden' => Form::getHidden('idThread', 'idThread', $id_thread)
                . Form::getHidden('idMessage', 'idMessage', $id_message)
                . Form::getHidden('ini', 'ini', (int) $ini),
            'subject' => ['Subject', ($og_quote ? $m_title : $thread_title), ''],
            'text' => ['Message', 'textof', ($og_quote ? $writtenby . '[quote]' . $m_textof . '[/quote]' : ''),
                $og_quote ? 'The quoted message is kept between [quote] and [/quote].' : ''],
            'upload' => checkPublicForumPerm('upload', $id_forum),
            'submit' => ['post_thread', 'Post reply'],
            'after' => ogForumRecentMessages($id_thread, 3),
        ]), 'content');

        return;
    }
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini, $lang->def('_BACK'))
        . Form::openForm('form_forum', 'index.php?modname=public_forum&amp;op=insmessage', false, false, 'multipart/form-data')
        . Form::openElementSpace()

        . Form::getHidden('idThread', 'idThread', $id_thread)
        . Form::getHidden('idMessage', 'idMessage', $id_message)
        . Form::getHidden('ini', 'ini', $ini)
        . Form::getTextfield($lang->def('_SUBJECT'), 'title', 'title', 255, (!empty($id_message) ? $m_title : $thread_title))
        . Form::getTextarea($lang->def('_TEXTOF'), 'textof', 'textof', (!empty($id_message) ? $writtenby . '[quote]' . $m_textof . '[/quote]' : '')), 'content');
    if (checkPublicForumPerm('upload', $id_forum)) {
        $GLOBALS['page']->add(Form::getFilefield($lang->def('_UPLOAD'), 'attach', 'attach'), 'content');
    }
    $GLOBALS['page']->add(
        Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('post_thread', 'post_thread', $lang->def('_SEND'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace(), 'content');
    showMessageForAdd($id_thread, 3);
    $GLOBALS['page']->add(
        Form::openButtonSpace()
        . Form::getButton('post_thread_2', 'post_thread', $lang->def('_SEND'))
        . Form::getButton('undo_2', 'undo', $lang->def('_UNDO'))
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
}

function insmessage()
{
    $id_thread = sanitizeInt(importVar('idThread', true, 0));
    $id_message = sanitizeInt(importVar('idMessage', true, 0));
    $ini = importVar('ini');

    $query_id_forum = 'SELECT idForum' .
        ' FROM %lms_forumthread' .
        " WHERE idThread = '" . $id_thread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    if (!checkPublicForumPerm('write', $id_forum)) {
        $moderate = checkPublicForumPerm('moderate', $id_forum);
    }
    $mod_perm = checkPerm('mod', true);

    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini);
    }

    $lang = Tangerine365Language::createInstance('forum');

    // Some info about forum and thread
    list($id_forum, $thread_title, $locked_t, $erased_t) = sql_fetch_row(sql_query('
	SELECT idForum, title, locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'"));
    $forum_query = '
	SELECT title
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    list($forum_title) = sql_fetch_row(sql_query($forum_query));

    $locked_f = false;
    if (!checkPublicForumPerm('moderate', $id_forum)) {
        $query_view_forum = '
		SELECT fa.idMember, f.locked
		FROM ' . $GLOBALS['prefix_lms'] . "_forum AS f
        LEFT JOIN " . $GLOBALS['prefix_lms'] . "_forum_access AS fa ON ( f.idForum = fa.idForum )
		WHERE f.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND f.idForum = '" . $id_forum . "'";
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
        Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_cannotsee');
    }
    if ($locked_f || $locked_t || $erased_t && (!$mod_perm && !$moderate)) {
        Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_lock');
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
    if ($_FILES['attach']['name'] != '' && checkPublicForumPerm('upload', $id_forum)) {
        $name_file = save_file($_FILES['attach']);
    }
    $answer_tree = '';
    if ($id_message != 0) {
        list($answer_tree) = sql_fetch_row(sql_query('
		SELECT answer_tree
		FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
		WHERE idMessage = '" . $id_message . "'"));
    }
    $answer_tree .= '/' . $now;

    $idCourse = sanitizeInt(PUBLIC_FORUM_COURSE_ID);
    $title = sanitizeData($_POST['title']);
    $author = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    $textof = sql_encodeStringForDB($_POST['textof']);

    $ins_mess_query = '
	INSERT INTO ' . $GLOBALS['prefix_lms'] . "_forummessage
	( idThread, idCourse, title, textof, author, posted, answer_tree, attach ) VALUES
	( 	'" . $id_thread . "',
		'" . $idCourse . "',
		'" . $title . "',
		" . $textof . ",
		'" . $author . "',
		'" . $now . "',
		'" . $answer_tree . "',
		'" . $name_file . "' )";
    if (!sql_query($ins_mess_query)) {
        delete_file($name_file);
        Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_ins');
    }
    list($new_id_message) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
    Events::trigger('core.tiga.discussion_initiated', ['userIdst' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(),'discussionId' => $new_id_message]);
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
    $course_dates = getCourseDates(PUBLIC_FORUM_COURSE_ID);
    $msg_composer = new EventMessageComposer();

    $msg_composer->setSubjectLangText('email', '_SUBJECT_NOTIFY_MESSAGE', false);
    $msg_composer->setBodyLangText('email', '_NEW_MESSAGE_INSERT_IN_THREAD', ['[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => PUBLIC_FORUM_COURSE_NAME,
        '[forum_title]' => $forum_title,
        '[thread_title]' => $_POST['title'], 
        '[course_start_date]' => $course_dates[0],
        '[course_end_date]' => $course_dates[1],
    ]);

    $msg_composer->setBodyLangText('sms', '_NEW_MESSAGE_INSERT_IN_THREAD_SMS', ['[url]' => Tangerine365\lib\Get::site_url(),
        '[course]' => PUBLIC_FORUM_COURSE_NAME,
        '[forum_title]' => $forum_title,
        '[thread_title]' => $_POST['title'], ]);

    publicForumAuditEvent('Forum Message Creation', 'Public forum message posted', 'forum.message_created', 'forum_message', $new_id_message, $title, ['Thread ID' => $id_thread, 'Forum ID' => $id_forum, 'Has attachment' => $name_file ? 'Yes' : 'No']);
    launchNotify('thread', $id_thread, $lang->def('_NEW_MESSAGE'), $msg_composer);

    Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=ok');
}

//---------------------------------------------------------------------------//

function modmessage()
{
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini');

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    // retrive info about message
    $mess_query = '
	SELECT idThread, title, textof, author
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE  idMessage = '" . $id_message . "'";
    list($id_thread, $title, $textof, $author) = sql_fetch_row(sql_query($mess_query));

    $query_id_forum = 'SELECT idForum' .
        ' FROM %lms_forumthread' .
        " WHERE idThread = '" . $id_thread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    if (!checkPublicForumPerm('view', $id_forum)) {
        exit("You can't access!'");
    }

    $moderate = checkPublicForumPerm('moderate', $id_forum);
    $mod_perm = checkPerm('mod', true);

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    // Some info about forum and thread
    $thread_query = '
	SELECT idForum, title , locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    list($id_forum, $thread_title, $locked_t, $erased_t) = sql_fetch_row(sql_query($thread_query));
    $forum_query = '
	SELECT title, locked
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    list($forum_title, $locked_f) = sql_fetch_row(sql_query($forum_query));

    $page_title = [
        'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
        'index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini => $thread_title,
        $lang->def('_MOD_MESSAGE'),
    ];
    if (use1GovBranding() && !($erased_t && !$mod_perm && !$moderate)) {
        // 1Gov: same form (form_forum -> upmessage) and hidden idMessage/ini as below
        $GLOBALS['page']->add(ogForumFormPage([
            'title' => 'Edit message',
            'subtitle' => html_entity_decode(strip_tags($thread_title), ENT_QUOTES),
            'crumbs' => [['label' => 'Community', 'url' => 'index.php?modname=public_forum&amp;op=forum'],
                ['label' => $forum_title, 'url' => 'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum],
                ['label' => $thread_title, 'url' => 'index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . (int) $ini], ['label' => 'Edit message']],
            'formId' => 'form_forum',
            'action' => 'index.php?modname=public_forum&amp;op=upmessage',
            'hidden' => Form::getHidden('idMessage', 'idMessage', $id_message) . Form::getHidden('ini', 'ini', (int) $ini),
            'subject' => ['Subject', $title, ''],
            'text' => ['Message', 'textof', $textof, ''],
            'upload' => checkPublicForumPerm('upload', $id_forum),
            'submit' => ['post_thread', 'Save changes'],
            'after' => ogForumRecentMessages($id_thread, 3),
        ]), 'content');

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

    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . getBackUi('index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini, $lang->def('_BACK'))
        . Form::openForm('form_forum', 'index.php?modname=public_forum&amp;op=upmessage', false, false, 'multipart/form-data')
        . Form::openElementSpace()

        . Form::getHidden('idMessage', 'idMessage', $id_message)
        . Form::getHidden('ini', 'ini', $ini)
        . Form::getTextfield($lang->def('_SUBJECT'), 'title', 'title', 255, $title)
        . Form::getTextarea($lang->def('_TEXTOF'), 'textof', 'textof', $textof), 'content');
    if (checkPublicForumPerm('upload', $id_forum)) {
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
    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini');

    $lang = Tangerine365Language::createInstance('forum');

    // retrive info about message
    $mess_query = '
	SELECT idThread, author, attach, generator
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE  idMessage = '" . $id_message . "'";
    list($id_thread, $author, $attach, $is_generator) = sql_fetch_row(sql_query($mess_query));
    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini);
    }

    list($id_forum, $locked_t, $erased_t) = sql_fetch_row(sql_query('
	SELECT idForum, locked, erased
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'"));

    if (!checkPublicForumPerm('view', $id_forum)) {
        exit("You can't access!'");
    }

    $moderate = checkPublicForumPerm('moderate', $id_forum);
    $mod_perm = checkPerm('mod', true);

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    if ($locked_t || $erased_t && (!$mod_perm && !$moderate)) {
        Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_lock');
    }
    if ($_POST['title'] == '') {
        $_POST['title'] = substr(strip_tags($_POST['textof']), 0, 50) . '...';
    }

    $now = date('Y-m-d H:i:s');

    //save attachment
    $name_file = $attach;
    if ($_FILES['attach']['name'] != '' && checkPublicForumPerm('upload', $id_forum)) {
        delete_file($attach);
        $name_file = save_file($_FILES['attach']);
    }

    $idCourse = sanitizeInt(PUBLIC_FORUM_COURSE_ID);
    $title = sanitizeData($_POST['title']);
    $textof = sql_encodeStringForDB($_POST['textof']);

    $upd_mess_query = '
	UPDATE ' . $GLOBALS['prefix_lms'] . "_forummessage
	SET title = '" . $title . "',
		textof = " . $textof . ",
		attach = '" . $name_file . "',
		modified_by = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "',
		modified_by_on = '" . $now . "'
	WHERE idMessage = '" . $id_message . "' AND idCourse = '" . $idCourse . "'";
    if (!sql_query($upd_mess_query)) {
        delete_file($name_file);
        Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=err_ins');
    }

    if ($is_generator) {
        sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forumthread
		SET title = '" . $title . "'
		WHERE idThread = '" . $id_thread . "'");
    }
    publicForumAuditEvent('Forum Message Update', 'Public forum message edited', 'forum.message_updated', 'forum_message', $id_message, $title, ['Thread ID' => $id_thread]);
    Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;result=ok');
}

//---------------------------------------------------------------------------//

function delmessage()
{
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');

    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini');

    $mess_query = '
	SELECT idThread, title, textof, author, attach, answer_tree
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idMessage = '" . $id_message . "'";
    list($id_thread, $title, $textof, $author, $file, $answer_tree) = sql_fetch_row(sql_query($mess_query));

    $thread_query = '
	SELECT idForum, title, num_post, last_post
	FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    list($id_forum, $thread_title, $num_post, $last_post) = sql_fetch_row(sql_query($thread_query));

    if (!checkPublicForumPerm('view', $id_forum)) {
        exit("You can't access");
    }

    $moderate = checkPublicForumPerm('moderate', $id_forum);
    $mod_perm = checkPerm('mod', true);

    if (!$moderate && !$mod_perm && ($author != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
        exit("You can't access");
    }

    $forum_query = '
	SELECT title
	FROM ' . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    list($forum_title) = sql_fetch_row(sql_query($forum_query));

    if (isset($_POST['undo'])) {
        Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;ini=' . $ini);
    }
    if (isset($_POST['confirm']) || Tangerine365\lib\Get::req('confirm', DOTY_INT)) {
        $new_answer_tree = substr($answer_tree, 0, -21);
        if (!sql_query('
		UPDATE ' . $GLOBALS['prefix_lms'] . "_forummessage
		SET answer_tree = CONCAT( '$new_answer_tree', SUBSTRING( answer_tree FROM " . strlen($answer_tree) . " ) )
		WHERE answer_tree LIKE '" . $answer_tree . "/%' AND idCourse = '" . PUBLIC_FORUM_COURSE_ID . "'")
        ) {
            Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
        }

        if (!sql_query('
		UPDATE %lms_forum
		SET num_post = num_post - 1
			' . ($num_post == 0 ? ' ,num_thread = num_thread - 1 ' : ' ') . "
		WHERE idForum = '" . $id_forum . "'")
        ) {
            Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
        }

        if (($num_post != 0) && ($last_post == $id_message)) {
            $query_text = '
			SELECT idMessage
			FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
			WHERE idThread = '" . $id_thread . "'
			ORDER BY posted DESC";
            $re = sql_query($query_text);
            list($id_new, $post) = sql_fetch_row($re);
        }
        if ($num_post == 0) {
            if (!sql_query('
			DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forumthread
			WHERE idThread = '" . $id_thread . "'")
            ) {
                Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
            }
            unsetNotify('thread', $id_thread);
        } else {
            if (!sql_query('
			UPDATE %lms_forumthread
			SET num_post = num_post - 1 '
                . (($last_post == $id_message) ? " , last_post = '" . $id_new . "'" : '') . "
			WHERE idThread = '" . $id_thread . "'")
            ) {
                Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
            }
        }
        delete_file($file);

        if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
		WHERE idMessage = '" . $id_message . "' AND idCourse = '" . PUBLIC_FORUM_COURSE_ID . "'")
        ) {
            Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;result=err_del');
        }

        publicForumAuditEvent('Forum Message Deletion', 'Public forum message deleted', 'forum.message_deleted', 'forum_message', $id_message, $title, ['Thread ID' => $id_thread, 'Forum ID' => $id_forum, 'Thread deleted' => $num_post == 0 ? 'Yes' : 'No']);
        if ($num_post == 0) {
            Util::jump_to('index.php?modname=public_forum&op=thread&idForum=' . $id_forum . '&amp;result=ok');
        } else {
            Util::jump_to('index.php?modname=public_forum&op=message&idThread=' . $id_thread . '&amp;result=ok');
        }
    } else {
        $page_title = [
            'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
            'index.php?modname=public_forum&amp;op=thread&amp;idForum=' . $id_forum => $forum_title,
            'index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini => $thread_title,
            $lang->def('_DEL'),
        ];
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'forum')
            . '<div class="std_block">'
            . Form::openForm('del_thread', 'index.php?modname=public_forum&amp;op=delmessage')
            . Form::getHidden('idMessage', 'idMessage', $id_message)
            . Form::getHidden('ini', 'ini', $ini)
            . getDeleteUi(
                $lang->def('_AREYOUSURE'),
                '<span>' . $lang->def('_SUBJECT') . ' :</span> ' . $title . '<br />'
                . $textof,
                false,
                'confirm',
                'undo')
            . Form::closeForm()
            . '</div>', 'content');
    }
}

//---------------------------------------------------------------------------//

function viewprofile()
{
    //checkPerm('view');

    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.usermanager.php');
    $lang = Tangerine365Language::createInstance('forum');

    $id_message = importVar('idMessage', true, 0);
    $ini = importVar('ini', true, 1);
    $idThread = importVar('idThread', true, 1);

    list($id_thread, $idst_user) = sql_fetch_row(sql_query('
	SELECT idThread, author
	FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idMessage = '" . $id_message . "'"));

    $query_id_forum = 'SELECT idForum' .
        ' FROM %lms_forumthread' .
        " WHERE idThread = '" . $idThread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    if (!checkPublicForumPerm('view', $id_forum)) {
        exit("You can't access");
    }

    require_once _lms_ . '/lib/lib.lms_user_profile.php';

    $lang = Tangerine365Language::createInstance('profile', 'framework');

    $profile = new LmsUserProfile($idst_user);
    $profile->init('profile', 'framework', 'modname=public_forum&op=viewprofile&idMessage=' . $id_message . '&ini=' . $ini, 'ap');

    $GLOBALS['page']->add(
        $profile->getTitleArea()

        . $profile->getHead()

        . $profile->performAction()

        . forumBackUrl()
        . $profile->getFooter(), 'content');
}

//---------------------------------------------------------------------------//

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

function forumBackUrl()
{
    $lang = Tangerine365Language::createInstance('profile', 'framework');
    $id_user = importVar('id_user', true, 0);
    $ap = importVar('ap', true, 0);
    $ini = importVar('ini', true, 0);
    $id_thread = importVar('idThread', true, 0);
    $id_message = importVar('idMessage', true, 0);
    if ($id_user === 0) {
        return getBackUi('index.php?modname=public_forum&amp;op=message&amp;idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;idMessage=' . $id_message . '', '<< ' . $lang->def('_BACK') . '');
    }

    return getBackUi('index.php?modname=public_forum&amp;op=viewprofile&amp;idThread=' . $id_thread . '&amp;ini=' . $ini . '&amp;idMessage=' . $id_message . '', '<< ' . $lang->def('_BACK') . '');
}

//---------------------------------------------------------------------------//

function forumsearch()
{
    //checkPerm('view');

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $unreadedForum = $session->get('unreaded_forum');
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

    if ($mod_perm) {
        $query_view_forum = '
		SELECT DISTINCT idForum
		FROM ' . $GLOBALS['prefix_lms'] . "_forum
		WHERE idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "'";
    } else {
        $acl = \Tangerine365\lib\Tangerine365::getAcl();;
        $all_user_idst = $acl->getSTGroupsST(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $all_user_idst[] = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $query_view_forum = '
		SELECT DISTINCT f.idForum
		FROM ' . $GLOBALS['prefix_lms'] . "_forum AS f
		WHERE f.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' ";
    }
    $forums = [];
    $re_forum = sql_query($query_view_forum);
    while (list($id_f) = sql_fetch_row($re_forum)) {
        if (checkPublicForumPerm('view', $id_f) || checkPerm('mod', true)) {
            $forums[] = $id_f;
        }
    }
    if (empty($forums) && use1GovBranding()) {
        // No forum the user can open: say so instead of running the search with an empty IN ().
        $GLOBALS['page']->add(
            getContentHeader('Search results', [['label' => 'Community', 'url' => 'index.php?modname=public_forum&amp;op=forum'], ['label' => 'Search']])
            . '<div class="std_block og-forum"><div class="og-empty"><span class="og-empty__icon"><i data-lucide="search-x" aria-hidden="true"></i></span>'
            . '<p class="og-empty__title">There are no forums to search</p>'
            . '<p class="og-empty__text">' . $lang->def('_NO_PLACEFORSEARCH') . '</p>'
            . '<a class="btn btn-default" href="index.php?modname=public_forum&amp;op=forum">Back to Community</a></div></div>', 'content');

        return;
    }
    if (empty($forums)) {
        $page_title = [
            'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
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
            ON  t.idThread = m.idThread
	WHERE t.idForum IN ( ' . implode(',', $forums) . ' )';

    if (isset($search_arg)) {
        $query_num_thread .= " AND ( m.title LIKE '%" . $search_arg . "%' OR m.textof LIKE '%" . $search_arg . "%' ) ";
    }

    list($tot_thread) = sql_fetch_row(sql_query($query_num_thread));

    $jump_url = 'index.php?modname=public_forum&amp;op=search';
    $nav_bar = new NavBar('ini', Tangerine365\lib\Get::sett('visuItem'), $tot_thread, 'link');
    $nav_bar->setLink($jump_url . '&amp;ord=' . $ord);
    $ini = $nav_bar->getSelectedElement();
    $ini_page = $nav_bar->getSelectedPage();

    $query_thread = '
	SELECT t.idThread, t.idForum, t.author AS thread_author, t.posted, t.title, t.num_post, t.num_view, t.locked, t.erased, MAX(m.posted) AS match_posted
	FROM %lms_forumthread AS t JOIN
			%lms_forummessage AS m ON t.idThread = m.idThread
	WHERE t.idForum IN ( ' . implode(',', $forums) . " )
		AND ( m.title LIKE '%" . $search_arg . "%' OR m.textof LIKE '%" . $search_arg . "%' )
	GROUP BY t.idThread, t.idForum, t.author, t.posted, t.title, t.num_post, t.num_view, t.locked, t.erased ";
    // One row per thread (DISTINCT … m.posted returned a thread once per matching message, so pages disagreed with the count).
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

    $re_last_post = sql_query("
	SELECT m.idThread, t.author AS thread_author, m.posted, m.title, m.author  AS mess_author, m.generator
	FROM %lms_forumthread AS t LEFT JOIN
		%lms_forummessage AS m ON ( t.last_post = m.idMessage )
	WHERE t.idForum IN ( " . implode(',', $forums) . " )");
    while (list($idT_p, $id_ta, $posted, $title_p, $id_a, $is_gener) = sql_fetch_row($re_last_post)) {
        $last_authors[$id_ta] = $id_ta;
        if ($posted !== null) {
            $last_post[$idT_p]['info'] = Format::date($posted) . '<br />' . substr(strip_tags($title_p), 0, 15) . ' ...';
            $last_post[$idT_p]['author'] = $id_a;
            $last_authors[$id_a] = $id_a;
        }
    }
    if (isset($last_authors)) {
        $authors_names = &$acl_man->getUsers($last_authors);
    }

    if (use1GovBranding()) {
        // 1Gov: same query, ordering, paging and permissions as below; rows use the discussion-list markup.
        // The legacy title highlight called preg_replace($search_arg, …) with the raw search text as the
        // pattern, which fails (no delimiters) and blanks every title; this escapes it and ignores case.
        $og_arg = stripslashes((string) $search_arg); // request input arrives slash-escaped (kept for the SQL above)
        $authors_names = $authors_names ?? [];
        // Highlight on the decoded plain text and escape each piece, so a match can never split an entity or a tag.
        $og_mark = static function ($text) use ($og_arg) {
            $plain = html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8');
            $parts = $og_arg === '' ? false : preg_split('/(' . preg_quote($og_arg, '/') . ')/iu', $plain, -1, PREG_SPLIT_DELIM_CAPTURE);
            if ($parts === false) {
                return htmlspecialchars($plain, ENT_QUOTES, 'UTF-8');
            }
            $out = '';
            foreach ($parts as $i => $part) {
                $out .= $i % 2 ? '<mark>' . htmlspecialchars($part, ENT_QUOTES, 'UTF-8') . '</mark>' : htmlspecialchars($part, ENT_QUOTES, 'UTF-8');
            }

            return $out;
        };
        $og_forum_names = [];
        $re_fn = sql_query('SELECT idForum, title FROM %lms_forum WHERE idForum IN (' . implode(',', array_map('intval', $forums)) . ')');
        while ($re_fn && (list($fid, $ftitle) = sql_fetch_row($re_fn))) {
            $og_forum_names[(int) $fid] = $ftitle;
        }
        $og_name = static function ($idst) use ($authors_names, $acl_man, $lang) {
            if (!isset($authors_names[$idst])) {
                return $lang->def('_UNKNOWN_AUTHOR');
            }
            $u = $authors_names[$idst];
            $n = trim($u[ACL_INFO_FIRSTNAME] . ' ' . $u[ACL_INFO_LASTNAME]);

            return $n !== '' ? $n : (string) $acl_man->relativeId($u[ACL_INFO_USERID]);
        };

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
        $og_rows = 0;
        while (list($idT, $id_forum, $t_author, $posted, $title, $num_post, $num_view, $locked, $erased) = sql_fetch_row($re_thread)) {
            ++$og_rows;
            $icon = $erased ? 'circle-x' : ($locked ? 'lock' : 'message-square');
            $row = ['<span class="og-forum__status"><i data-lucide="' . $icon . '" aria-hidden="true"></i></span>'];
            $row[] = ($erased && !$mod_perm
                    ? '<div class="forumErased">' . $lang->def('_OPERATION_SUCCESSFUL') . '</div>'
                    : '<a class="og-forum__topic" href="index.php?modname=public_forum&amp;op=searchmessage&amp;idThread=' . $idT . '&amp;ini_thread=' . $ini_page . '"><span>' . $og_mark($title) . '</span></a>')
                . '<span class="og-forum__last-meta">in ' . htmlspecialchars(strip_tags((string) ($og_forum_names[(int) $id_forum] ?? '')), ENT_QUOTES, 'UTF-8', false)
                . ' · ' . htmlspecialchars($og_name($t_author), ENT_QUOTES, 'UTF-8', false) . '</span>';
            $row[] = '<span class="og-count og-count--threads">' . (int) $num_post . '</span>';
            $row[] = '<span class="og-count og-count--posts">' . (int) $num_view . '</span>';
            $row[] = isset($last_post[$idT])
                ? '<span class="og-forum__last-meta">' . str_replace('<br />', ' · ', $last_post[$idT]['info']) . ' · by ' . htmlspecialchars($og_name($last_post[$idT]['author']), ENT_QUOTES, 'UTF-8', false) . '</span>'
                : '<span class="og-forum__last-meta">No replies yet</span>';
            if ($mod_perm) {
                $t_plain = htmlspecialchars(strip_tags((string) $title), ENT_QUOTES, 'UTF-8', false);
                $row[] = '<div class="og-forum__actions">'
                    . '<a class="og-forum__act" href="index.php?modname=public_forum&amp;op=modthread&amp;idThread=' . $idT . '&amp;search=1&amp;ini=' . $ini_page . '" title="' . $lang->def('_MOD') . ': ' . $t_plain . '" aria-label="' . $lang->def('_MOD') . ': ' . $t_plain . '"><i data-lucide="pencil" aria-hidden="true"></i></a>'
                    . '<a class="og-forum__act og-forum__act--danger" href="index.php?modname=public_forum&amp;op=delthread&amp;idThread=' . $idT . '&amp;search=1&amp;ini=' . $ini_page . '" title="' . $lang->def('_DEL') . ': ' . $t_plain . '" aria-label="' . $lang->def('_DEL') . ': ' . $t_plain . '"><i data-lucide="trash-2" aria-hidden="true"></i></a>'
                    . '</div>';
            }
            $tb->addBody($row);
        }
        $og_q = htmlspecialchars($og_arg, ENT_QUOTES, 'UTF-8', false);
        $GLOBALS['page']->add(
            getContentHeader('Search results', [['label' => 'Community', 'url' => 'index.php?modname=public_forum&amp;op=forum'], ['label' => 'Search']],
                'Discussions in every forum you can open whose subject or messages mention your search.')
            . '<div class="std_block og-forum og-forum--search">'
            . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search', 'og-panel og-forum__search')
            . '<label for="og_forum_search" class="og-panel__title">Search the community</label>
               <div class="og-forum__search-row">
                   <div class="og-input-icon flex-grow-1"><i data-lucide="search" aria-hidden="true"></i>
                       <input class="form-control" type="search" id="og_forum_search" name="search_arg" value="' . $og_q . '" placeholder="Search forums and topics" required />
                   </div>
                   <button type="submit" class="btn btn-primary" id="search_button" name="search_button" value="1">' . $lang->def('_SEARCH') . '</button>
                   <a class="btn btn-default" href="index.php?modname=public_forum&amp;op=forum">Clear</a>
               </div>'
            . Form::closeForm()
            . '<section class="og-panel og-forum__list">'
            . '<header class="og-panel__head"><div><h2 class="og-panel__title">Results</h2><p class="og-panel__sub">'
            . (int) $tot_thread . ' ' . ((int) $tot_thread === 1 ? 'discussion matches' : 'discussions match') . ' &ldquo;' . $og_q . '&rdquo;</p></div></header>'
            . ($og_rows > 0
                ? $tb->getTable() . $nav_bar->getNavBar($ini)
                : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="search-x" aria-hidden="true"></i></span>'
                    . '<p class="og-empty__title">No discussions match &ldquo;' . $og_q . '&rdquo;</p>'
                    . '<p class="og-empty__text">Try another word, or browse the forums.</p>'
                    . '<a class="btn btn-default" href="index.php?modname=public_forum&amp;op=forum">Back to Community</a></div>')
            . '</section></div>', 'content');

        return;
    }

    $page_title = [
        'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
        $lang->def('_SEARCH_RESULT_FOR') . ' : ' . $search_arg,
    ];
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search')
        . '<div class="quick_search_form">'
        . '<label for="search_arg">' . $lang->def('_SEARCH_LABEL') . '</label> '
        . Form::getInputTextfield('search_t' ,
            'search_arg' ,
            'search_arg' ,
            '',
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
        // status of the thread
        if ($erased) {
            $status = '<img src="' . getPathImage() . 'standard/cancel.png" alt="' . $lang->def('_FREE') . '" />';
        } elseif ($locked) {
            $status = '<img src="' . getPathImage() . 'standard/locked.png" alt="' . $lang->def('_LOCKED') . '" />';
        } elseif (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT])) {
            $status = '<img src="' . getPathImage() . 'standard/msg_unread.png" alt="' . $lang->def('_UNREAD') . '" />';
            $c_css = ' class="text_bold"';
        } else {
            $status = '<img src="' . getPathImage() . 'standard/msg_read.png" alt="' . $lang->def('_FREE') . '" />';
        }
        $content = [$status];
        $content[] = ($erased && !$mod_perm ?
            '<div class="forumErased">' . $lang->def('_OPERATION_SUCCESSFUL') . '</div>' :
            '<a' . $c_css . ' href="index.php?modname=public_forum&amp;op=searchmessage&amp;idThread=' . $idT . '&amp;ini_thread=' . $ini_page . '">'
            . ($search_arg !== ''
                ? preg_replace($search_arg, '<span class="filter_evidence">' . $search_arg . '</span>', $title)
                : $title) . '</a>');
        $content[] = $num_post
            . (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT]) && $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] != 'new_thread'
                ? '<br />(<span class="forum_notread">' . $unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$idT] . ' ' . $lang->def('_ADD') . ')</span>'
                : '');
        $content[] = $t_author;
        $content[] = $num_view;
        //$content[] = Format::date($posted);
        $content[] = $last_mess_write;
        if ($mod_perm) {
            $content[] = '<a href="index.php?modname=public_forum&amp;op=modthread&amp;idThread=' . $idT . '&amp;search=1&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_MOD') . ' : ' . strip_tags($title) . '">'
                . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . ' : ' . strip_tags($title) . '" /></a>';
            $content[] = '<a href="index.php?modname=public_forum&amp;op=delthread&amp;idThread=' . $idT . '&amp;search=1&amp;ini=' . $ini_page . '" '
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
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $forum = $session->get('forum', []);

    $search_arg = $forum['search_arg'];

    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.form.php';
    $lang = Tangerine365Language::createInstance('forum', 'lms');
    $id_thread = importVar('idThread', true, 0);
    $ini_thread = importVar('ini_thread');

    $query_id_forum = "SELECT idForum" .
        " FROM %lms_forumthread" .
        " WHERE idThread = '" . $id_thread . "'";

    list($id_forum) = sql_fetch_row(sql_query($query_id_forum));

    if (!checkPublicForumPerm('view', $id_forum)) {
        exit("You can't access");
    }

    $sema_perm = checkPerm('sema', true);

    $moderate = checkPublicForumPerm('moderate', $id_forum);
    $mod_perm = checkPerm('mod', true);
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_CAPTION_FORUM_MESSAGE'), $lang->def('_CAPTION_FORUM_MESSAGE'));
    $tb->initNavBar('ini', 'link');
    $tb->setLink('index.php?modname=public_forum&amp;op=searchmessage&amp;idThread=' . $id_thread . '&amp;ini_thread=' . $ini_thread);
    $ini = $tb->getSelectedElement();
    $ini_page = $tb->getSelectedPage();

    // Some info about forum and thread
    $thread_query = "
	SELECT idForum, title, num_post, locked, erased
	FROM " . $GLOBALS['prefix_lms'] . "_forumthread
	WHERE idThread = '" . $id_thread . "'";
    list($id_forum, $thread_title, $tot_message, $locked_t, $erased_t) = sql_fetch_row(sql_query($thread_query));
    $forum_query = "
	SELECT title, locked
	FROM " . $GLOBALS['prefix_lms'] . "_forum
	WHERE idForum = '" . $id_forum . "'";
    list($forum_title, $locked_f) = sql_fetch_row(sql_query($forum_query));
    ++$tot_message;

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $unreadedForum = $session->get('unreaded_forum');

    //set as readed if needed
    if (isset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$id_thread])) {
        unset($unreadedForum[PUBLIC_FORUM_COURSE_ID][$id_forum][$id_thread]);
        $session->set('unreaded_forum', $unreadedForum);
        $session->save();
    }

    if (($ini == 0) && (!isset($_GET['result']))) {
        sql_query("
		UPDATE " . $GLOBALS['prefix_lms'] . "_forumthread
		SET num_view = num_view + 1
		WHERE idThread = '" . $id_thread . "'");
    }
    $page_title = [
        'index.php?modname=public_forum&amp;op=forum' => $lang->def('_FORUM'),
        'index.php?modname=public_forum&amp;op=search&amp;ini=' . $ini_thread => $thread_title,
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
    $re_message = sql_query("
	SELECT idMessage, posted, title, textof, attach, locked, author, modified_by, modified_by_on
	FROM " . $GLOBALS['prefix_lms'] . "_forummessage
	WHERE idThread = '" . $id_thread . "'
	ORDER BY posted
	LIMIT $ini, " . Tangerine365\lib\Get::sett('visuItem'));
    while ($record = sql_fetch_assoc($re_message)) {
        $messages[$record['idMessage']] = $record;
        $authors[$record['author']] = $record['author'];
        if ($record['modified_by'] != 0) {
            $authors[$record['modified_by']] = $record['modified_by'];
        }
        $messages[$record['idMessage']]['textof'] = sanitizeData($record['textof']);
    }
    $authors_names = &$acl_man->getUsers($authors);
    $level_name = CourseLevel::getLevels();

    // Retriving level and number of post of th authors
    $re_num_post = sql_query("
	SELECT u.idUser, u.level, COUNT(DISTINCT m.idMessage)
	FROM %lms_forummessage AS m, " . $GLOBALS['prefix_lms'] . "_courseuser AS u
	WHERE m.idCourse = '" . (int) PUBLIC_FORUM_COURSE_ID . "' AND m.author = u.idUser AND m.author IN ( " . implode(',', $authors) . ' )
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
            . '<a href="index.php?modname=public_forum&amp;op=viewprofile&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '&amp;idThread=' . $id_thread . '">' . $lang->def('_VIEW_PROFILE') . '</a>';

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
                    . '<a href="index.php?modname=public_forum&amp;op=download&amp;id=' . $id_message . '">'
                    . $lang->def('_ATTACHMENT') . ' : '
                    . '<img src="' . getPathImage('fw') . mimeDetect($message_info['attach']) . '" alt="' . $lang->def('_ATTACHMENT') . '" /></a>'
                    . '</div>';
            }

            $textof = formatForumMessage($message_info['textof']);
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
        if ($sema_perm) {
            if (isset($forum_sema[$id_message])) {
                $img_sema = 'sema_check';
            } else {
                $img_sema = 'sema';
            }
            $action .= '<a href="index.php?modname=public_forum&amp;op=editsema&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_MOD') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<img src="' . getPathImage() . 'forum/' . $img_sema . '.gif" alt="' . $lang->def('_MOD') . ' : ' . strip_tags($message_info['title']) . '" /> '
                . $lang->def('_SEMATAG') . '</a> ';
        }
        if ($moderate || $mod_perm) {
            if ($message_info['locked']) {
                $action .= '<a href="index.php?modname=public_forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                    . 'title="' . $lang->def('_DEMODERATE') . ' : ' . strip_tags($message_info['title']) . '">'
                    . '<img src="' . getPathImage() . 'standard/demoderate.png" alt="' . $lang->def('_DEMODERATE') . ' : ' . strip_tags($message_info['title']) . '" /> '
                    . $lang->def('_DEMODERATE') . '</a> ';
            } else {
                $action .= '<a href="index.php?modname=public_forum&amp;op=moderatemessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                    . 'title="' . $lang->def('_MODERATE') . ' : ' . strip_tags($message_info['title']) . '">'
                    . '<img src="' . getPathImage() . 'standard/moderate.png" alt="' . $lang->def('_MODERATE') . ' : ' . strip_tags($message_info['title']) . '" /> '
                    . $lang->def('_MODERATE') . '</a> ';
            }
        }
        if ((!$locked_t && !$locked_f) || $mod_perm || $moderate) {
            $action .= '<a href="index.php?modname=public_forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_REPLY') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<img src="' . getPathImage() . 'standard/reply.png" alt="' . $lang->def('_REPLY') . ' : ' . strip_tags($message_info['title']) . '" /> '
                . $lang->def('_QUOTE') . '</a>';
        }
        if ($moderate || $mod_perm || ($m_author == \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())) {
            $action .= '<a href="index.php?modname=public_forum&amp;op=modmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_MOD_MESSAGE') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . ' : ' . strip_tags($message_info['title']) . '" /> '
                . $lang->def('_MOD') . '</a>'
                . '<a href="index.php?modname=public_forum&amp;op=delmessage&amp;idMessage=' . $id_message . '&amp;ini=' . $ini_page . '" '
                . 'title="' . $lang->def('_DEL') . ' : ' . strip_tags($message_info['title']) . '">'
                . '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . ' : ' . strip_tags($message_info['title']) . '" /> '
                . $lang->def('_DEL') . '</a> ';
        }
        $tb->addBodyExpanded($action, 'forum_action');
    }
    if ((!$locked_t && !$locked_f) || $mod_perm || $moderate) {
        $tb->addActionAdd(
            '<a href="index.php?modname=public_forum&amp;op=addmessage&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '" title="' . $lang->def('_REPLY') . '">'
            . '<img src="' . getPathImage() . 'standard/add.png" alt="' . $lang->def('_ADD') . '" /> '
            . $lang->def('_REPLY') . '</a>'
        );
    }
    $GLOBALS['page']->add(
        getTitleArea($page_title, 'forum')
        . '<div class="std_block">'
        . Form::openForm('search_forum', 'index.php?modname=public_forum&amp;op=search&amp;idThread=' . $id_thread)
        . '<div class="quick_search_form">'
        . '<label for="search_arg">' . $lang->def('_SEARCH_LABEL') . '</label> '
        . Form::getInputTextfield('search_t' ,
            'search_arg' ,
            'search_arg' ,
            '',
            $lang->def('_SEARCH'), 255, '')
        . '<input class="search_b" type="submit" id="search_button" name="search_button" value="' . $lang->def('_SEARCH') . '" />'
        . '</div>'
        . Form::closeForm(), 'content');

    if ($moderate || $mod_perm) {
        $GLOBALS['page']->add(
            '<div class="forum_action_top">'
            . '<a href="index.php?modname=public_forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
            . ($locked_t
                ? '<img src="' . getPathImage() . 'standard/msg_read.png" alt="' . $lang->def('_FREE') . '" /> ' . $lang->def('_FREETHREAD')
                : '<img src="' . getPathImage() . 'standard/locked.png" alt="' . $lang->def('_LOCKTHREAD') . '" /> ' . $lang->def('_LOCKTHREAD'))
            . '</a> '
            . '<a href="index.php?modname=public_forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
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
            . '<a href="index.php?modname=public_forum&amp;op=modstatusthread&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
            . ($locked_t
                ? '<img src="' . getPathImage() . 'standard/msg_read.png" alt="' . $lang->def('_FREE') . '" /> ' . $lang->def('_FREETHREAD')
                : '<img src="' . getPathImage() . 'standard/locked.png" alt="' . $lang->def('_LOCKTHREAD') . '" /> ' . $lang->def('_LOCKTHREAD'))
            . '</a> '
            . '<a href="index.php?modname=public_forum&amp;op=changeerased&amp;idThread=' . $id_thread . '&amp;ini=' . $ini_page . '">'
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
    $query_notify = "
	INSERT INTO " . $GLOBALS['prefix_lms'] . "_forum_notifier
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
    $id_user = sanitizeData($id_user);
    $id_notify = sanitizeData($id_notify);
    $notify_is_a = ($notify_is_a == 'forum' ? 'forum' : 'thread');
    $query_notify = "
	DELETE FROM " . $GLOBALS['prefix_lms'] . "_forum_notifier
	WHERE id_notify = '" . $id_notify . "' AND
		notify_is_a = '" . $notify_is_a . "' ";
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
    $query_notify = "
	SELECT id_notify
	FROM " . $GLOBALS['prefix_lms'] . "_forum_notifier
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
    $notify = [];
    $query_notify = "
	SELECT id_notify, notify_is_a
	FROM " . $GLOBALS['prefix_lms'] . "_forum_notifier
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
    $query_notify = "
	SELECT id_user
	FROM " . $GLOBALS['prefix_lms'] . "_forum_notifier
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
        createNewAlert(($notify_is_a == 'forum' ? 'ForumNewThread' : 'ForumNewResponse') ,
            'forum' ,
            ($notify_is_a == 'forum' ? 'new_thread' : 'responce') ,
            1 ,
            $description ,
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
    $moderate = checkPublicForumPerm('moderate', $id_forum);

    $action = importVar('action', true, 0);

    if (isset($_GET['confirm'])) {
        $id_new_forum = importVar('new_forum', true, 0);
        $id_thread = importVar('id_thread', true, 0);
        $id_forum = importVar('id_forum', true, 0);
        $confirm = importVar('confirm', true, 0);

        if ($confirm) {
            // Move the thread to the new forum
            $query = "UPDATE %lms_forumthread" .
                " SET idForum = '" . $id_new_forum . "'" .
                " WHERE idThread = '" . $id_thread . "'";

            $result = sql_query($query);

            // Select thenumber of the post in the thread
            $query_2 = "SELECT num_post" .
                " FROM %lms_forumthread" .
                " WHERE idThread = '" . $id_thread . "'";

            list($num_post) = sql_fetch_row(sql_query($query_2));

            // Update the forum info
            $query_3 = "SELECT idForum, num_thread, num_post" .
                " FROM %lms_forum" .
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

            $query_4 = "SELECT idMessage" .
                " FROM %lms_forummessage" .
                " WHERE idThread IN" .
                "(" .
                " SELECT idThread" .
                " FROM %lms_forumthread" .
                " WHERE idForum = '" . $id_forum . "'" .
                ")" .
                " ORDER BY posted DESC" .
                " LIMIT 0,1";

            list($last_message_update[$id_forum]) = sql_fetch_row(sql_query($query_4));

            $query_5 = "SELECT idMessage" .
                " FROM %lms_forummessage" .
                " WHERE idThread IN" .
                "(" .
                " SELECT idThread" .
                " FROM %lms_forumthread" .
                " WHERE idForum = '" . $id_new_forum . "'" .
                ")" .
                " ORDER BY posted DESC" .
                " LIMIT 0,1";

            list($last_message_update[$id_new_forum]) = sql_fetch_row(sql_query($query_5));

            $query_update_1 = "UPDATE %lms_forum" .
                " SET num_post = '" . $num_post_update[$id_forum] . "'," .
                " num_thread='" . $num_thread_update[$id_forum] . "'," .
                " last_post = '" . $last_message_update[$id_forum] . "'" .
                " WHERE idForum = '" . $id_forum . "'";

            $result_update_1 = sql_query($query_update_1);

            $query_update_2 = "UPDATE %lms_forum" .
                " SET num_post = '" . $num_post_update[$id_new_forum] . "'," .
                " num_thread='" . $num_thread_update[$id_new_forum] . "'," .
                " last_post = '" . $last_message_update[$id_new_forum] . "'" .
                " WHERE idForum = '" . $id_new_forum . "'";

            $result_update_2 = sql_query($query_update_2);
            publicForumAuditEvent('Forum Thread Move', 'Public forum thread moved to another forum', 'forum.thread_moved', 'forum_thread', $id_thread, null, ['From forum ID' => $id_forum, 'To forum ID' => $id_new_forum]);
        }
        Util::jump_to('index.php?modname=public_forum&amp;op=thread&idForum=' . $id_forum);
    }

    if ($action) {
        $id_new_forum = importVar('new_forum', true, 0);
        $id_thread = importVar('id_thread', true, 0);
        $id_forum = importVar('id_forum', true, 0);

        list($title) = sql_fetch_row(sql_query("SELECT title" .
            " FROM %lms_forumthread" .
            " WHERE idThread = '" . $id_thread . "'"));

        list($from_forum) = sql_fetch_row(sql_query("SELECT title" .
            " FROM %lms_forumthread" .
            " WHERE idForum = '" . $id_forum . "'"));

        list($to_forum) = sql_fetch_row(sql_query("SELECT title" .
            " FROM %lms_forum" .
            " WHERE idForum = '" . $id_new_forum . "'"));

        $GLOBALS['page']->add(
            getTitleArea($lang->def('_MOVE_TITLE'), 'forum')
            . '<div class="std_block">'
            . getModifyUi($lang->def('_AREYOUSURE_MOVE'),
                '<span>' . $lang->def('_TITLE') . ' : </span> "' . $title . '"' . ' ' . $lang->def('_FROM_FORUM') . ' "' . $from_forum . '" ' . $lang->def('_TO_FORUM') . ' "' . $to_forum . '"',
                true,
                'index.php?modname=public_forum&amp;op=movethread&amp;new_forum=' . $id_new_forum . '&amp;id_thread=' . $id_thread . '&amp;id_forum=' . $id_forum . '&amp;confirm=1',
                'index.php?modname=public_forum&amp;op=movethread&amp;id_forum=' . $id_forum . '&amp;confirm=0'
            )
            . '</div>', 'content'
        );
    } else {
        $id_course = (int) PUBLIC_FORUM_COURSE_ID;
        $id_forum = importVar('id_forum', true, 0);

        $list_forum = [];

        $query = "SELECT idForum, title" .
            " FROM %lms_forum" .
            " WHERE idCourse = '" . $id_course . "'" .
            " AND idForum <> '" . $id_forum . "'";

        $result = sql_query($query);

        while (list($id_forum_b, $title) = sql_fetch_row($result)) {
            $list_forum[$id_forum_b] = $title;
        }

        $GLOBALS['page']->add(
            getTitleArea($lang->def('_MOVE_TITLE'), 'forum')
            . '<div class="std_block">'
            . Form::openForm('move_forum', 'index.php?modname=public_forum&amp;op=movethread&amp;id_thread=' . $id_thread . '&amp;id_forum=' . $id_forum . '&amp;action=1')
            . '<div class="form_line_l">'
            . Form::getDropdown($lang->def('_MOVE_TO_FORUM'), 'new_forum', 'new_forum', $list_forum)
            . ' <input class="button_nowh" type="submit" id="move_thread" name="move_thread" value="' . $lang->def('_MOVE') . '" />'
            . '</div>'
            . Form::closeForm()
            . '</div>', 'content'
        );
    }
}

function export()
{
    require_once _base_ . '/lib/lib.download.php';
    require_once _adm_ . '/lib/lib.tags.php';

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $tags = new Tags('lms_forum');
    $id_forum = Tangerine365\lib\Get::req('idForum', DOTY_INT, 0);
    $csv_string = '';
    $file_nme = '';
    $tag_list = [];

    if ($id_forum) {
        $query = "SELECT idThread, title, num_post"
            . " FROM %lms_forumthread"
            . " WHERE idForum = '" . $id_forum . "'";

        $result = sql_query($query);

        if (sql_num_rows($result));

        $tmp = [];
        $id_list = [];

        while (list($id_thread, $thread_title, $num_post) = sql_fetch_row($result)) {
            $tmp['int'] = '"nomethread";"n.msg";"titolomsg";"autore";"data";"corpomsg";"allegato";"id_msg"';

            $query_msg = "SELECT title, author, posted, textof, attach, idMessage"
                    . " FROM %lms_forummessage"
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
                            $csv_string .= ';"' . $tags_associated[$id_message][$tag_name]['occurences'] . '"';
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

        $query_forum = "SELECT title"
                . " FROM %lms_forum"
                . " WHERE idForum = '" . $id_forum . "'";

        list($forum_title) = sql_fetch_row(sql_query($query_forum));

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

function checkPublicForumPerm($role, $id_forum)
{
    if ($role == 'view') {
        return true;
    }
    if (checkPerm('mod', true)) {
        return true;
    } else {
        return false;
    }
}

function checkPublicForumPerm_old($role, $id_forum)
{
    if (checkPerm('mod', true)) {
        return true;
    }

    $res = false;
    $role_id = '';
    $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
    $acl = new Tangerine365ACL();

    $role_id = '/lms/course/public/public_forum/' . $id_forum . '/' . $role;

    if (($role_id !== '') && ($acl->getRoleST($role_id) != false)) {
        $res = $user->matchUserRole($role_id);
    }

    return $res;
}

function forumDispatch($op)
{
    require_once _base_ . '/lib/lib.urlmanager.php';
    $url_man = UrlManager::getInstance('forum');
    $url_man->setStdQuery('index.php?modname=public_forum&op=forum');
    $idForum = sanitizeInt($_GET['idForum']);

    switch ($op) {
        case 'public_forum':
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
            moveforum($idForum, 'down');

            break;
        case 'moveupforum':
            moveforum($idForum, 'up');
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
            $id_message = sanitizeInt($_GET['id']);
            $query = 'SELECT idForum' .
                ' FROM %lms_forumthread' .
                ' WHERE idThread = ' .
                '(' .
                ' SELECT idThread' .
                ' FROM %lms_forummessage' .
                " WHERE idMessage = '" . $id_message . "'" .
                ')';

            list($id_forum) = sql_fetch_row(sql_query($query));

            checkPublicForumPerm('view', $id_forum);

            require_once _base_ . '/lib/lib.download.php';

            //find file
            list($title, $attach) = sql_fetch_row(sql_query('
			SELECT title, attach
			FROM ' . $GLOBALS['prefix_lms'] . "_forummessage
			WHERE idMessage='" . $id_message . "'"));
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
