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

function decodeSessionTime($stime)
{
    $output = $stime;
    if (strpos($stime, 'P') !== false) {
        $re1 = preg_match('/^P((\d*)Y)?((\d*)M)?((\d*)D)?(T((\d*)H)?((\d*)M)?((\d*)(\.(\d{1,2}))?S)?)?$/', $stime, $t1_s);
        if (!isset($t1_s[15]) || $t1_s[15] == '') {
            $t1_s[15] = '00';
        }
        if (!isset($t1_s[13]) || $t1_s[13] == '') {
            $t1_s[13] = '00';
        }
        if (!isset($t1_s[11]) || $t1_s[11] == '') {
            $t1_s[11] = '00';
        }
        if (!isset($t1_s[9]) || $t1_s[9] == '') {
            $t1_s[9] = '0000';
        }
        $output = ($t1_s[9] == '0000' || $t1_s[9] == '' ? '' : $t1_s[9] . ':')
            . sprintf("%'02s:%'02s.%'02s", $t1_s[11], $t1_s[13], $t1_s[15]);
    }

    return $output;
}

function getCompilationTable($id_user, $id_test)
{
    require_once _base_ . '/lib/lib.table.php';
    require_once _lms_ . '/lib/lib.param.php';
    require_once _lms_ . '/class.module/track.test.php';
    require_once _lms_ . '/lib/lib.test.php';

    $test_man = new TestManagement($id_test);

    if (isset($_GET['back']) && $_GET['back']) {
        $back = getBackUi('index.php?modname=course&amp;op=mycourses&amp;sop=unregistercourse', Lang::t('_BACK', 'standard', 'framework'));
    } else {
        $back = getBackUi('index.php?r=lms/lo/show', Lang::t('_BACK', 'standard', 'framework'));
    }

    // Parch per link in reportcard
    if (isset($_GET['back']) && $_GET['back'] && $_GET['back'] == 'gradebook') {
        $back = getBackUi('index.php?modname=gradebook&op=showgrade', Lang::t('_BACK', 'standard', 'framework'));
    }

    $query = 'SELECT *'
                . ' FROM %lms_testtrack'
                . ' WHERE idTest = ' . (int) $id_test
                . ' AND idUser = ' . (int) $id_user;

    $result = sql_query($query);

    $testTitle = (string)($test_man->getTestAllInfo()['title'] ?? '');
    // the back link is drawn once, above the title (getBackUi gives it as a link in a block of its own)
    cout('<div class="std_block tr-page">'
            . $back
            . '<h1 class="tr-heading">' . Lang::t('_TR_TITLE', 'organization') . '</h1>'
            . '<p class="tr-subtitle">' . htmlspecialchars($testTitle, ENT_QUOTES, 'UTF-8') . '</p>', 'content');

    if (sql_num_rows($result) > 0) {
        $track_info = sql_fetch_assoc($result);
        $play_man = new PlayTestManagement($id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $track_info['idTrack'], $test_man);
        $test_info = $test_man->getTestAllInfo();
        $score_status = $play_man->getScoreStatus();

        if ($score_status == 'passed') {
            $incomplete = false;
        } elseif ($score_status == 'valid') {
            if ($track_info['score'] >= $test_info['point_required']) {
                $incomplete = false;
            } else {
                $incomplete = true;
            }
        } else {
            $incomplete = true;
        }
        $show_solution = false;
        if ($test_info['show_solution'] == 1) {
            $show_solution = true;
        } elseif ($test_info['show_solution'] == 2 && !$incomplete) {
            $show_solution = true;
        }
        $unfinished = in_array($track_info['score_status'], ['doing', 'not_complete', ''], true) || $track_info['score'] === null || $track_info['score'] === '';
        $statusText = $unfinished ? Lang::t('_TR_IN_PROGRESS', 'organization') : ($incomplete ? Lang::t('_TR_NOT_PASSED', 'organization') : Lang::t('_TR_PASSED', 'organization'));
        $statusClass = $unfinished ? 'is-progress' : ($incomplete ? 'is-failed' : 'is-passed');
        $cards = '<div class="tr-stat"><span>' . Lang::t('_DATE', 'organization') . '</span><strong>' . Format::date($track_info['date_end_attempt'], 'datetime') . '</strong></div>';
        if ($test_info['show_score'] == 1) {
            $cards .= '<div class="tr-stat"><span>' . Lang::t('_SCORE', 'organization') . '</span><strong>' . ($unfinished ? Lang::t('_NOT_ASSIGNED', 'test') : ($track_info['score'] + 0)) . '</strong></div>';
            if (!empty($test_info['point_required'])) {
                $cards .= '<div class="tr-stat"><span>' . Lang::t('_TR_REQUIRED', 'organization') . '</span><strong>' . ($test_info['point_required'] + 0) . '</strong></div>';
            }
        }
        $cards .= '<div class="tr-stat"><span>' . Lang::t('_TR_STATUS', 'organization') . '</span><strong><em class="tr-pill ' . $statusClass . '">' . $statusText . '</em></strong></div>';
        cout('<div class="tr-summary">' . $cards . '</div>', 'content');

        $query = 'SELECT date_attempt, score'
                    . ' FROM %lms_testtrack_times'
                    . ' WHERE idTrack = ' . (int) $track_info['idTrack'];

        $result = sql_query($query);

        if (sql_num_rows($result) > 1) {
            cout('<div id="hystoric" class="tr-card"><h2 class="tr-card-title">' . ucfirst(Lang::t('_HISTORIC_TABLE', 'organization')) . '</h2><div class="tr-scroll">', 'content');

            $tb = new Table(0, Lang::t('_HISTORIC_TABLE', 'organization'), Lang::t('_HISTORIC_TABLE', 'organization'));

            $tb_h = [Lang::t('_DATE', 'organization'), Lang::t('_SCORE', 'organization')];
            $tb_s = ['align-center', 'align-center'];

            $tb->setColsStyle($tb_s);
            $tb->addHead($tb_h);

            while ($row = sql_fetch_assoc($result)) {
                $tb->addBody([Format::date($row['date_attempt'], 'datetime'), $row['score']]);
            }

            cout($tb->getTable()
                    . '</div></div>', 'content');
        }
        $query_passed = 'SELECT status FROM %lms_commontrack WHERE idTrack = ' . (int) $track_info['idTrack'] . " AND objectType = 'test' AND idUser = " . (int) $id_user;
        $result_passed = sql_query($query_passed);
        $test_passed = false;
        if (sql_num_rows($result_passed) > 0) {
            list($test_status) = sql_fetch_row($result_passed);
            if ($test_status == 'passed') {
                $test_passed = true;
            }
        }
        if ($test_info['show_doanswer'] == 1 || ($test_info['show_doanswer'] == 2 && $test_passed)) {
            $re_visu_quest = sql_query("SELECT idQuest
            FROM %lms_testtrack_quest
            WHERE idTrack = '" . (int) $track_info['idTrack'] . "' ");

            $quest_see = [];
            while (list($id_q) = sql_fetch_row($re_visu_quest)) {
                $quest_see[] = $id_q;
            }

            $query_question = "
            SELECT q.idQuest, q.type_quest, t.type_file, t.type_class
            FROM %lms_testquest AS q JOIN %lms_quest_type AS t
            ON q.type_quest = t.type_quest
            WHERE q.idTest = '" . $id_test . "' AND q.idQuest IN (" . implode(',', $quest_see) . ")
                 AND q.type_quest <> 'break_page' AND q.type_quest <> 'title'
            ORDER BY q.sequence";

            $reQuest = sql_query($query_question);

            cout('<div class="test_answer_space tr-card"><h2 class="tr-card-title">' . Lang::t('_TR_ANSWERS', 'organization') . '</h2>', 'content');

            $quest_sequence_number = 1;

            while (list($idQuest, $type_quest, $type_file, $type_class) = sql_fetch_row($reQuest)) {
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);
                $quest_obj = new $type_class($idQuest);

                $review = $quest_obj->displayUserResult($track_info['idTrack'],
                                                            ($type_quest != 'title' ? $quest_sequence_number++ : $quest_sequence_number),
                                                            $show_solution);

                cout('<div class="test_quest_review_container">'
                        . $review['quest'], 'content');

                if ($review['score'] !== false) {
                    cout('<div class="test_answer_comment">'
                            . '<div class="test_score_note">' . Lang::t('_SCORE', 'test') . ' : ', 'content');

                    if ($quest_obj->getScoreSetType() == 'manual' && !$review['manual_assigned']) {
                        cout(Lang::t('_NOT_ASSIGNED', 'test'), 'content');
                    } else {
                        if ($review['score'] > 0) {
                            cout('<span class="test_score_positive">' . $review['score'] . '</span>', 'content');
                        } else {
                            cout('<span class="test_score_negative">' . $review['score'] . '</span>', 'content');
                        }
                    }

                    cout('</div>'
                            . ($review['comment'] != '' ? $review['comment'] : '')
                            . '</div>', 'content');
                }

                cout('</div>', 'content');
            }

            cout('</div>', 'content');
        }
    } else {
        cout(Lang::t('_NO_TEST_STATS', 'organization'), 'content');
    }

    cout('</div>', 'content');
}

function getTrackingTable($id_user, $id_org)
{
    require_once _base_ . '/lib/lib.table.php';
    $tb = new Table(Tangerine365\lib\Get::sett('visu_course'));

    $lang = Tangerine365Language::CreateInstance('organization', 'lms');

    $h_type = ['', '', 'image', 'image', '', 'nowrap', 'image', 'image nowrap'];
    $h_content = [
        $lang->def('_NAME'),
        $lang->def('_STATUS'),
        $lang->def('_SCORE'),
        $lang->def('_MAX_SCORE'),
        $lang->def('_DATE_LAST_ACCESS'),
        $lang->def('_TIME'),
        $lang->def('_ATTEMPTS'),
        '',
    ];

    $tb->setColsStyle($h_type);
    $tb->addHead($h_content);

    $query = 'SELECT idscorm_item, status ' .
        ' FROM %lms_scorm_items_track  ' .
        " WHERE idscorm_organization=$id_org " .
        " AND idUser=$id_user ";
    $lessons_status = [];
    $res = sql_query($query);
    while (list($id, $s) = sql_fetch_row($res)) {
        $lessons_status[$id] = $s;
    }

    $qry = 'SELECT t3.title, t1.lesson_status, t1.score_raw, t1.score_max, t1.session_time, ' .
        ' MAX(t2.date_action) as last_access, COUNT(*) as attempts, t1.idscorm_item as item, t1.idscorm_tracking as id_track ' .
        ' FROM %lms_scorm_tracking as t1, ' .
        ' %lms_scorm_tracking_history as t2, ' .
        ' %lms_scorm_items as t3 ' .
        ' WHERE t1.idscorm_item=t3.idscorm_item AND ' .
        " t2.idscorm_tracking=t1.idscorm_tracking AND t3.idscorm_organization=$id_org " .
        " AND t1.idUser=$id_user " .
        ' GROUP BY t2.idscorm_tracking, t3.title, t1.lesson_status, t1.score_raw, t1.score_max, t1.session_time, t1.idscorm_item, t1.idscorm_tracking ' .
        ' ORDER BY t1.idscorm_item ';

    $res = sql_query($qry);
    if (use1GovBranding()) {
        ogTrackingTable($res, $lessons_status, (int) $id_user, (int) $id_org, $lang);

        return;
    }
    while ($row = sql_fetch_assoc($res)) {
        $line = [];

        $interactions = '<a href="index.php?modname=organization&op=scorm_interactions&amp;id_user=' . $id_user . '&amp;id_org=' . $id_org . '&amp;id_track=' . $row['id_track'] . '">' . $lang->def('_SHOW_INTERACTIONS') . '</a>';
        $scorm_history = '<a href="index.php?modname=organization&op=scorm_history&amp;id_user=' . $id_user . '&amp;id_org=' . $id_org . '&amp;id_obj=' . $row['item'] . '">' . $lang->def('_HISTORY') . '</a>';

        $line[] = $row['title'];
        //$line[] = $lessons_status[$row['item']];
        if ($lessons_status[$row['item']] === 'completed') {
            $line[] = Lang::t('_COMPLETED', 'standard');
        } elseif ($lessons_status[$row['item']] == 'incomplete') {
            $line[] = Lang::t('_INCOMPLETE', 'standard');
        } else {
            $line[] = $lessons_status[$row['item']];
        }

        $line[] = $row['score_raw'];
        $line[] = $row['score_max'];
        $line[] = Format::date($row['last_access']);
        $line[] = decodeSessionTime($row['session_time']);
        $line[] = $row['attempts'];
        //$line[] = ($row['score_raw']!='' ? $interactions : '');
        $line[] = ($row['attempts'] > 1 ? $scorm_history : '')
            . ($row['score_raw'] != '' ? '<br />' . $interactions : '');

        $tb->addBody($line);
    }

    //title
    cout(getTitleArea(''), 'content');
    cout('<div class="std_block">', 'content');

    //back button, back to treeview
    if (isset($_GET['back']) && $_GET['back']) {
        $back = getBackUi('index.php?modname=course&amp;op=mycourses&amp;sop=unregistercourse', $lang->def('_BACK', 'standard', 'framework'));
    } else {
        $back = getBackUi('index.php?r=lms/lo/show', $lang->def('_BACK'));
    }
    cout($back, 'content');
    cout($tb->getTable(), 'content');
    cout($back, 'content');
    cout('</div>', 'content');
} //end function

/**
 * 1Gov view of the SCORM tracking details (getTrackingTable): same rows, links and back destinations,
 * as a header + status badges + responsive table, with an empty state instead of a bare table.
 */
function ogTrackingTable($res, array $lessons_status, int $id_user, int $id_org, $lang): void
{
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
    $back_url = !empty($_GET['back']) ? 'index.php?modname=course&amp;op=mycourses&amp;sop=unregistercourse' : 'index.php?r=lms/lo/show';
    $back_label = !empty($_GET['back']) ? 'My Courses' : 'Learning Objects';

    $lo_title = '';
    $id_course = (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    $re = sql_query("SELECT title FROM %lms_organization WHERE idResource = $id_org AND objectType = 'scormorg'" . ($id_course ? " AND idCourse = $id_course" : ''));
    if ($re && ($r = sql_fetch_row($re))) {
        $lo_title = strip_tags((string) $r[0]);
    }

    $badge = static function ($status) use ($e) {
        $map = [
            'completed' => ['success', Lang::t('_COMPLETED', 'standard')],
            'passed' => ['success', Lang::t('_PASSED', 'standard')],
            'incomplete' => ['warning', Lang::t('_INCOMPLETE', 'standard')],
            'failed' => ['danger', Lang::t('_FAILED', 'standard')],
        ];
        [$tone, $label] = $map[$status] ?? ['info', $status !== '' ? $status : 'Not started'];

        return '<span class="og-badge og-badge--' . $tone . '">' . $e(ucfirst((string) $label)) . '</span>';
    };

    $rows = '';
    while ($row = sql_fetch_assoc($res)) {
        $links = [];
        if ($row['attempts'] > 1) {
            $links[] = '<a class="btn btn-default btn-sm" href="index.php?modname=organization&amp;op=scorm_history&amp;id_user=' . $id_user . '&amp;id_org=' . $id_org . '&amp;id_obj=' . (int) $row['item'] . '"><i data-lucide="history" aria-hidden="true"></i> ' . $lang->def('_HISTORY') . '</a>';
        }
        if ($row['score_raw'] != '') {
            $links[] = '<a class="btn btn-default btn-sm" href="index.php?modname=organization&amp;op=scorm_interactions&amp;id_user=' . $id_user . '&amp;id_org=' . $id_org . '&amp;id_track=' . (int) $row['id_track'] . '"><i data-lucide="list-checks" aria-hidden="true"></i> ' . $lang->def('_SHOW_INTERACTIONS') . '</a>';
        }
        $rows .= '<tr>'
            . '<th scope="row" class="og-track__name">' . $e(strip_tags((string) $row['title'])) . '</th>'
            . '<td data-label="' . $e($lang->def('_STATUS')) . '">' . $badge((string) ($lessons_status[$row['item']] ?? '')) . '</td>'
            . '<td data-label="' . $e($lang->def('_SCORE')) . '">' . ($row['score_raw'] !== null && $row['score_raw'] !== '' ? $e($row['score_raw']) . ($row['score_max'] != '' ? ' <span class="og-track__muted">/ ' . $e($row['score_max']) . '</span>' : '') : '<span class="og-track__muted">&mdash;</span>') . '</td>'
            . '<td data-label="' . $e($lang->def('_DATE_LAST_ACCESS')) . '">' . $e(Format::date($row['last_access'])) . '</td>'
            . '<td data-label="' . $e($lang->def('_TIME')) . '">' . $e(decodeSessionTime((string) $row['session_time'])) . '</td>'
            . '<td data-label="' . $e($lang->def('_ATTEMPTS')) . '">' . (int) $row['attempts'] . '</td>'
            . '<td class="og-track__links">' . implode(' ', $links) . '</td>'
            . '</tr>';
    }

    $body = $rows !== ''
        ? '<div class="table-responsive"><table class="table table-hover align-middle og-track__table">'
            . '<caption class="screenreader">Tracking for each part of this learning object</caption><thead><tr>'
            . '<th scope="col">' . $lang->def('_NAME') . '</th><th scope="col">' . $lang->def('_STATUS') . '</th>'
            . '<th scope="col">' . $lang->def('_SCORE') . '</th><th scope="col">' . $lang->def('_DATE_LAST_ACCESS') . '</th>'
            . '<th scope="col">' . $lang->def('_TIME') . '</th><th scope="col">' . $lang->def('_ATTEMPTS') . '</th>'
            . '<th scope="col"><span class="screenreader">Details</span></th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
        : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="activity" aria-hidden="true"></i></span>'
            . '<p class="og-empty__title">No tracking recorded yet</p>'
            . '<p class="og-empty__text">Progress, scores and time appear here once this learning object has been opened.</p></div>';

    cout(getContentHeader('Learning object tracking',
            [], // the course header above already carries the breadcrumb
            $lo_title !== '' ? 'Your progress in ' . html_entity_decode($lo_title, ENT_QUOTES, 'UTF-8') : null,
            [['label' => 'Back to ' . $back_label, 'url' => $back_url, 'class' => 'btn btn-default', 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
        . '<div class="std_block og-track">' . ($rows !== '' ? '<section class="og-panel og-track__panel">' . $body . '</section>' : $body) . '</div>', 'content');
}

function getHistoryTable($id_user, $id_obj)
{
    require_once _base_ . '/lib/lib.table.php';
    $tb = new Table(Tangerine365\lib\Get::sett('visu_course'));

    $id_org = Tangerine365\lib\Get::req('id_org', DOTY_INT, 0);

    $lang = Tangerine365Language::CreateInstance('organization', 'lms');

    $h_type = ['', '', '', '', ''];
    $h_content = [
        $lang->def('_ATTEMPT'),
        $lang->def('_STATUS'),
        $lang->def('_SCORE'),
        $lang->def('_DATE'),
        $lang->def('_TIME'),
    ];

    $tb->setColsStyle($h_type);
    $tb->addHead($h_content);

    $qry = 'SELECT t1.* FROM ' .
        $GLOBALS['prefix_lms'] . '_scorm_tracking_history as t1 JOIN ' .
        $GLOBALS['prefix_lms'] . '_scorm_tracking as t2 ON (t1.idscorm_tracking=t2.idscorm_tracking) ' .
        " WHERE t2.idscorm_item=$id_obj AND t2.idUser=$id_user " .
        ' ORDER BY t1.date_action ASC ';
    $res = sql_query($qry);
    $i = 1;
    while ($row = sql_fetch_assoc($res)) {
        $line = [];

        $line[] = $lang->def('_ATTEMPT') . ' ' . $i;
        $line[] = $row['lesson_status'];
        $line[] = $row['score_raw'];
        $line[] = Format::date($row['date_action']);
        $line[] = decodeSessionTime($row['session_time']);

        $tb->addBody($line);
        ++$i;
    }

    //title
    cout(getTitleArea(''), 'content');
    cout('<div class="std_block">', 'content');

    //back button, back to treeview
    $back = getBackUi('index.php?modname=organization&amp;op=scorm_track&amp;id_user=' . $id_user . '&amp;id_org=' . $id_org, $lang->def('_BACK'));

    //back button, back to treeview
    cout($back, 'content');
    cout($tb->getTable(), 'content');
    cout($back, 'content');
    cout('</div>', 'content');
}

function getInteractionsTable($id_user, $idtrack)
{
    require_once _base_ . '/lib/lib.domxml.php';
    require_once _base_ . '/lib/lib.table.php';
    $tb = new Table(Tangerine365\lib\Get::sett('visu_course'));

    $lang = Tangerine365Language::CreateInstance('organization', 'lms');

    $id_org = Tangerine365\lib\Get::req('id_org', DOTY_INT, 0);

    $h_type = ['', '', ''];
    $h_content = [
        $lang->def('_DESCRIPTION'),
        $lang->def('_TYPE'),
        $lang->def('_RESULT'),
    ];

    $tb->setColsStyle($h_type);
    $tb->addHead($h_content);

    $qry = 'SELECT xmldata FROM ' . $GLOBALS['prefix_lms'] . "_scorm_tracking WHERE idscorm_tracking=$idtrack AND idUser=$id_user";
    $res = sql_query($qry);
    $row = sql_fetch_array($res);

    $doc = new Tangerine365DOMDocument();
    $doc->loadXML($row['xmldata']);

    $context = new Tangerine365DOMXPath($doc);
    $root = $doc->documentElement;

    $temp = $context->query('//interactions');

    $lines = [];
    for ($i = 0; $i < $temp->length; ++$i) {
        $arr = [];
        $node = &$temp->item($i);

        //interaction index
        //$arr['index'] = $node->getAttribute('index');

        //get description
        $elem = $context->query('description/text()', $node);
        $elemNode = &$elem->item(0);
        if ($elemNode && isset($elemNode->textContent)) {
            $arr['description'] = $elemNode->textContent;

            //get type
            $elem = $context->query('type/text()', $node);
            $elemNode = &$elem->item(0);
            $arr['type'] = $elemNode->textContent;

            //get result
            $elem = $context->query('result/text()', $node);
            $elemNode = &$elem->item(0);
            $arr['result'] = $elemNode->textContent;

            //get id
            $elem = $context->query('id/text()', $node);
            $elemNode = &$elem->item(0);
            $id = $elemNode->textContent;

            if ($arr['result'] == '1') {
                $arr['result'] = 'true';
            } else {
                $arr['result'] = 'false';
            }

            $lines[$id] = [$arr['description'], $arr['type'], $arr['result']];
        }
    }

    foreach ($lines as $key => $line) {
        $tb->addBody($line);
    }

    //title
    cout(getTitleArea($lang->def('_SCORM_INTERACTIONS_TABLE')), 'content');
    cout('<div class="std_block">', 'content');

    //back button, back to treeview
    $back = getBackUi(
        'index.php?modname=organization&amp;op=scorm_track&amp;id_user=' . $id_user . '&amp;id_org=' . $id_org,
        $lang->def('_BACK_TO_TRACK')); //'index.php?modname=organization&amp;op=history&amp;id_user='.$id_user.'&amp;id_org='.$org , $lang->def('_BACK_TO_TRACK') );

    //back button, back to treeview
    cout($back, 'content');
    cout($tb->getTable(), 'content');
    cout($back, 'content');
    cout('</div>', 'content');
}
