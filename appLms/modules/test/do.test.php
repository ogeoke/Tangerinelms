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
    accessDenied();
}

function retriveTrack($id_reference, $id_test, $id_user, $do_not_create = false)
{
    $id_track = false;
    if (isset($_POST['idTrack']) || isset($_GET['idTrack'])) {
        return importVar('idTrack', true, 0);
    }
    if ($id_reference !== false) {
        if (Track_Test::isTrack(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $id_test, $id_reference)) {
            // Load existing info track
            $track_info = Track_Test::getTrackInfo($id_user, $id_test, $id_reference);
            $id_track = $track_info['idTrack'];
        } elseif ($do_not_create == false) {
            $id_track = Track_Test::createNewTrack($id_user, $id_test, $id_reference);
            if ($id_track) {
                (new Track_Object($id_track))->createTrack(
                    $id_reference,
                    $id_track,
                    $id_user,
                    date('Y-m-d H:i:s'),
                    'attempted',
                    'test'
                );
            } else {
                $id_track = false;
            }
        }
    } else {
        // try to retrive by user, test
        $id_track = Track_Test::getTrack($id_test, $id_user);
        if (!$id_track) {
            // create a new one
            $id_track = Track_Test::createNewTrack($id_user, $id_test, 0);
        }
    }

    return $id_track;
}

function intro($object_test, $id_param, $deleteLastTrack = false)
{
    if (!checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage')) {
        accessDenied();
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _lms_ . '/class.module/track.test.php';
    require_once _lms_ . '/lib/lib.param.php';
    require_once _lms_ . '/lib/lib.test.php';

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $lang = Tangerine365Language::createInstance('test');
    $id_test = $object_test->getId();
    $test_type = $object_test->getObjectType();
    $id_reference = getLoParam($id_param, 'idReference');
    $url_coded = urlencode(Util::serialize($object_test->back_url));
    $id_track = retriveTrack($id_reference, $id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst());

    if ($id_track === false) {
        $GLOBALS['page']->add(getErrorUi($lang->def('_TEST_TRACK_FAILURE')
            . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK'))), 'content');
    }

    $track_info = Track_Test::getTrackInfoById($id_track);

    $test_man = new TestManagement($id_test);
    $play_man = new PlayTestManagement($id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $id_track, $test_man);
    $test_info = $test_man->getTestAllInfo();

    $prerequisite = $test_man->getPrerequisite();

    $group_test_man = new GroupTestManagement();
    $tests_score = $group_test_man->getTestsScores([$id_test], [\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst()]);

    if ($test_info['time_dependent'] && $test_info['time_assigned']) {
        $minute_assigned = (int) ($test_info['time_assigned'] / 60);
        $second_assigned = (int) ($test_info['time_assigned'] % 60);
        if (strlen($second_assigned) == 1) {
            $second_assigned = '0' . $second_assigned;
        }
        $time_readable = str_replace('[time_assigned]' , $minute_assigned . ':' . $second_assigned . '',
            $lang->def('_TEST_TIME_ASSIGNED'));
        $time_readable = str_replace('[second_assigned]' , '' . $second_assigned,
            str_replace('[minute_assigned]', '' . $minute_assigned, $time_readable));
    }

    // $page_title = array(
    // 	Util::str_replace_once('&', '&amp;', $object_test->back_url) => $lang->def('_TITLE'),
    // 	$test_info['title']
    // );
    $page_title = $test_info['title'];

    $maxAttempts = false;

    //--- check max attempts
    /*
     * @todo rimuovere test360
     */
    if (method_exists($object_test, 'checkMaxDailyAttempts')) {
        $maxAttempts = $object_test->checkMaxDailyAttempts($id_track);
    }//--end check max attempts

    $GLOBALS['page']->add(
        getTitleArea($page_title, 'test', $lang->def('_TEST_INFO'))
        . '<div class="std_block">'
        . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK'))

        // .'<span class="text_bold">'.$lang->def('_TITLE').' : </span>'.$test_info['title'].'<br /><br />'
        . ($test_info['description'] != ''
            ? '<span class="text_bold">' . $lang->def('_DESCRIPTION') . ' : </span>' . $test_info['description'] . '<br /><br />'
            : '')
        . (!$maxAttempts && isset($track_info['score']) && $track_info['score'] >= $test_info['point_required'] ? '<span class="text_bold">' . str_replace('[score]', $track_info['score'], $lang->def('_RESTART_INFO')) . '</span><br /><br />' : ''), 'content');

    if ($test_info['hide_info'] == 0) {
        $GLOBALS['page']->add('<span class="text_bold">' . $lang->def('_TEST_INFO') . ' : </span><br />'
            . '<ul class="test_info_list">', 'content');

        if ($test_info['order_type'] != 2 && $test_type == 'test') {
            $GLOBALS['page']->add('<li>' . str_replace('[max_score]', '' . ($test_info['point_type'] != 1 ? $test_man->getMaxScore() : 100), $lang->def('_TEST_MAXSCORE')) . '</li>', 'content');
        }

        $GLOBALS['page']->add('<li>' . str_replace('[question_number]', '' . $test_man->getNumberOfQuestion(), $lang->def('_TEST_QUESTION_NUMBER')) . '</li>', 'content');

        if ($test_info['point_required'] != 0) {
            $GLOBALS['page']->add('<li>' . str_replace('[score_req]', '' . $test_info['point_required'], $lang->def('_TEST_REQUIREDSCORE')) . '</li>', 'content');
        }
        $GLOBALS['page']->add(
            '<li>' . ($test_info['save_keep'] ? $lang->def('_TEST_SAVEKEEP')
                : $lang->def('_TEST_SAVEKEEP_NO')) . '</li>'
            . '<li>' . ($test_info['mod_doanswer'] ? $lang->def('_TEST_MOD_DOANSWER')
                : $lang->def('_TEST_MOD_DOANSWER_NO')) . '</li>'
            . '<li>' . ($test_info['can_travel'] ? $lang->def('_TEST_CAN_TRAVEL')
                : $lang->def('_TEST_CAN_TRAVEL_NO')) . '</li>', 'content');
        if ($test_type == 'test') {
            $GLOBALS['page']->add(
                '<li>' . (($test_info['show_score'] || $test_info['show_score_cat']) ? $lang->def('_TEST_SHOW_SCORE')
                    : $lang->def('_TEST_SHOW_SCORE_NO')) . '</li>'
                . '<li>' . ($test_info['show_solution'] ? $lang->def('_TEST_SHOW_SOLUTION')
                    : $lang->def('_TEST_SHOW_SOLUTION_NO')) . '</li>', 'content');
        }
        $GLOBALS['page']->add('<li>', 'content');
        switch ($test_info['time_dependent']) {
            case 0:
                $GLOBALS['page']->add($lang->def('_TEST_TIME_ASSIGNED_NO'), 'content');
                break;
            case 1:
                $GLOBALS['page']->add($time_readable, 'content');
                break;
            case 2:
                $GLOBALS['page']->add($lang->def('_TEST_TIME_ASSIGNED_QUEST'), 'content');
                break;
        }

        if ($test_info['max_attempt'] > 0) {
            $GLOBALS['page']->add(
                '<li>'
                //.str_replace('[remaining_attempt]', ($test_info['max_attempt'] - $track_info['number_of_attempt']), $lang->def('_NUMBER_OF_ATTEMPT'))
                . str_replace('[remaining_attempt]', ($test_info['max_attempt'] - $track_info['number_of_attempt']), Lang::t('_NUMBER_OF_ATTEMPT', 'test'))
                . '</li>', 'content');
        }
        $GLOBALS['page']->add('</ul>'
            . '<br />', 'content');
    }

    if ($tests_score[$id_test][\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst()]['comment'] !== '') {
        $GLOBALS['page']->add('<span class="text_bold">' . $lang->def('_COMMENTS') . ' : </span>' . $tests_score[$id_test][\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst()]['comment'] . '<br /><br />', 'content');
    }

    // Actions
    $score_status = $play_man->getScoreStatus();
    $show_result = $test_info['show_score'] || $test_info['show_score_cat'] || $test_info['show_solution'];
    $is_end = $score_status == 'valid' || $score_status == 'not_checked' || $score_status == 'passed' || $score_status == 'not_passed';
    $last_page_seen = $play_man->getLastPageSeen();

    $GLOBALS['page']->add(
        Form::openForm('test_intro', 'index.php?modname=test&amp;op=play','mb-3')
        . Form::getHidden('id_test', 'id_test', $id_test)
        . Form::getHidden('test_type', 'test_type', $test_type)
        . Form::getHidden('id_param', 'id_param', $id_param)
        . Form::getHidden('idTrack', 'idTrack', $id_track)
        . Form::getHidden('back_url', 'back_url', $url_coded)
        . Form::getHidden('next_step', 'next_step', 'play'), 'content');

    // plugins add their own intro content (rules, consent, pre-checks) for this attempt
    $introEvent = Events::trigger('lms.test.intro.render', [
        'object_test' => $object_test,
        'id_test' => (int) $id_test,
        'id_track' => (int) $id_track,
        'id_user' => (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(),
        'html' => '',
    ]);
    $GLOBALS['page']->add($introEvent['html'] ?? '', 'content');

    if ($test_info['max_attempt'] > 0) {
        if ($test_info['max_attempt'] - $track_info['number_of_attempt'] <= 0) {
            //$GLOBALS['page']->add($lang->def('_MAX_ATTEMPT_REACH'), 'content');
            $GLOBALS['page']->add(Lang::t('_MAX_ATTEMPT_REACH', 'test'), 'content');
            if ($show_result) {
                $GLOBALS['page']->add(
                    '<div class="align_right">'
                    . Form::getHidden('show_result', 'show_result', 1)
                    . Form::getButton('show_review', 'show_review', $lang->def('_TEST_SHOW_REVIEW'))
                    . '</div>', 'content');
            }
            $GLOBALS['page']->add(
                Form::closeForm()
                . '</div>', 'content');

            return;
        }

        if ($is_end && ($track_info['score'] >= $test_info['point_required'])) {
            $GLOBALS['page']->add($lang->def('_YOU_HAVE_PASS_THIS_TEST'), 'content');
            if ($show_result) {
                $GLOBALS['page']->add(
                    '<div class="align_right">'
                    . Form::getHidden('show_result', 'show_result', 1)
                    . Form::getButton('show_review', 'show_review', $lang->def('_TEST_SHOW_REVIEW'))
                    . '</div>', 'content');
            }
            $GLOBALS['page']->add(
                Form::closeForm()
                . '</div>', 'content');

            return;
        }
    }

    //--- check for suspension condition -------------------------------------------
    if ($test_info['use_suspension']) {
        $attempts_until_now = $track_info['attempts_for_suspension'];
        $last_suspension_date = $track_info['suspended_until'];
        if ($last_suspension_date == '') {
            $last_suspension_date = null;
        }
        $now = date('Y-m-d H:i:s');

        //check remaining attempts
        $diff_attempts = $test_info['suspension_num_attempts'] - $attempts_until_now;

        if ($diff_attempts > 0 && ($last_suspension_date < $now || $test_info['suspension_num_hours'] <= 0)) {
            //warning: $diff_attempts remaining before suspesion
            cout(UIFeedback::pnotice($lang->def('_ATTEMPTS_REMAINING_BEFORE_SUSPENSION') . ' : ' . $diff_attempts) . '<br /><br />', 'content');
        } else {
            if ($test_info['suspension_num_hours'] <= 0) {
                cout(UIFeedback::pnotice($lang->def('_TEST_SUSPENDED')) . '<br /><br />', 'content');
                cout(Form::closeForm() . '</div>', 'content');

                return;
            } else {
                //check if last suspension date is prior to now
                if ($last_suspension_date > $now) { //user is suspended for this test until "last_suspension_date"
                    cout(UIFeedback::pnotice($lang->def('_TEST_SUSPENDED_UNTIL') . ' : ' . Format::date($last_suspension_date, 'datetime')) . '<br /><br />', 'content');
                    cout(Form::closeForm() . '</div>', 'content');

                    return;
                } else {
                    //we shouldn't get here, except if test options about suspension have been modified
                    //in a second time: in this case update test track data and go on
                    $suspend_info = ['attempts_for_suspension' => 0];
                    $re = Track_Test::updateTrack($id_track, $suspend_info);
                    $diff_attempts = $test_info['suspension_num_attempts'];
                    cout(UIFeedback::pnotice($lang->def('_ATTEMPTS_REMAINING_BEFORE_SUSPENSION') . ' : ' . $diff_attempts) . '<br /><br />', 'content');
                }
            }
        }

        //check if the user should re-play LO in prerequisites
        if ($test_info['suspension_prerequisites']) {
            if ($prerequisite != '') {
                //check all prerequisites conditions
                $query = 'SELECT idOrg FROM ' . $GLOBALS['prefix_lms'] . "_organization WHERE objectType='test' AND idResource=" . (int) $test_info['idTest'];
                list($idOrg) = sql_fetch_row(sql_query($query));

                $conditions = explode(',', $prerequisite);
                $req_arr = [];
                foreach ($conditions as $condition) {
                    if (is_numeric($condition) && (int) $condition != $idOrg) {
                        $req_arr[] = $condition;
                    }
                }

                if (count($req_arr) > 0) {
                    $query = 'SELECT * FROM %lms_commontrack WHERE idReference IN (' . implode(',', $req_arr) . ') '
                        . " AND dateAttempt>'" . $last_suspension_date . "' AND status IN ('completed','passed')";
                    $res = sql_query($query);
                    if (sql_num_rows($res) < count($req_arr)) {
                        cout(UIFeedback::pnotice($lang->def('_UNREACHED_PREREQUISITES')) . '<br /><br />', 'content');
                        cout(Form::closeForm() . '</div>', 'content');

                        return;
                    }
                }
            }
        }
    }

    //--- end suspension check -----------------------------------------------------

    if ($score_status == 'passed') {
        $incomplete = false;
    }
    elseif ($score_status == 'valid') {
        $track_info = $play_man->getTrackAllInfo();

        if ($track_info['score'] >= $test_info['point_required']) {
            $incomplete = false;
        } else {
            $incomplete = true;
        }
    }
    else {
        $incomplete = true;
    }

    if ($score_status == 'not_complete') {
        $GLOBALS['page']->add(Form::getHidden('page_continue', 'page_continue', $play_man->getLastPageSeen()), 'content');
    }

    if ($is_end) {
        $GLOBALS['page']->add(Form::getHidden('show_result', 'show_result', 1), 'content');
    }

    if ($test_info['save_keep'] && $score_status == 'not_complete' && $last_page_seen) {
        $GLOBALS['page']->add('<span class="text_bold">' . $lang->def('_TEST_SAVED') . '</span><br /><br />', 'content');
    }

    $GLOBALS['page']->add('<div class="align_right">', 'content');

    if ($is_end && $show_result) {
        $GLOBALS['page']->add(Form::getButton('show_review', 'show_review', $lang->def('_TEST_SHOW_REVIEW')), 'content');
    }
    elseif ($test_info['save_keep'] && $score_status == 'not_complete' && $last_page_seen) {
        $GLOBALS['page']->add(Form::getButton('continue', 'continue', $lang->def('_TEST_CONTINUE')), 'content');
    }

    if ($score_status == 'not_complete') {
        //--- check max attempts
        if ($maxAttempts) {
            $GLOBALS['page']->add('<span class="text_bold">' . $lang->def('_MAX_DAILY_ATTEMPT') . '</span><br /><br />', 'content');
            $GLOBALS['page']->add(Form::getButton('deleteandbegin', 'deleteandbegin', $lang->def('_DELETE_LAST_AND_TEST_BEGIN')), 'content');
        } //--- end check max attempts
        else {
            $GLOBALS['page']->add(Form::getButton('restart', 'restart', $lang->def('_TEST_BEGIN')), 'content');
        }
    }
    elseif ($is_end) {
        if ($session->get('levelCourse') > '3') {
            //--- check max attempts
            if ($maxAttempts) {
                $GLOBALS['page']->add('<span class="text_bold">' . $lang->def('_MAX_DAILY_ATTEMPT') . '</span><br /><br />', 'content');
                $GLOBALS['page']->add(Form::getButton('deleteandbegin', 'deleteandbegin', $lang->def('_DELETE_LAST_AND_TEST_BEGIN')), 'content');
            } //--- end check max attempts
            else {
                $GLOBALS['page']->add(Form::getButton('restart', 'restart', $lang->def('_TEST_RESTART')), 'content');
            }
        } elseif (str_replace('incomplete', '', $prerequisite) !== $prerequisite) {
            if ($incomplete) {
                //--- check max attempts
                if ($maxAttempts) {
                    $GLOBALS['page']->add('<span class="text_bold">' . $lang->def('_MAX_DAILY_ATTEMPT') . '</span><br /><br />', 'content');
                    $GLOBALS['page']->add(Form::getButton('deleteandbegin', 'deleteandbegin', $lang->def('_DELETE_LAST_AND_TEST_BEGIN')), 'content');
                } //--- end check max attempts
                else {
                    $GLOBALS['page']->add(Form::getButton('restart', 'restart', $lang->def('_TEST_RESTART')), 'content');
                }
            } else {
                $GLOBALS['page']->add($lang->def('_TEST_COMPLETED'), 'content');

                $event = [
                    'object_test' => $object_test,
                    'idst' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst (),
                    'acl' => \Tangerine365\lib\Tangerine365::getAclManager(),
                    'lang' => $lang,
                    'test_score' => $tests_score[ $id_test ][ \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst () ][ 'comment' ],
                    'date' => date ('Y-m-d H:i:s')
                ];
                Events::trigger('lms.test.complete', $event);
          }
        } elseif (str_replace('NULL', '', $prerequisite) !== $prerequisite) {
            if ($score_status !== 'valid' && $score_status !== 'passed') {
                //--- check max attempts
                if ($maxAttempts) {
                    $GLOBALS['page']->add('<span class="text_bold">' . $lang->def('_MAX_DAILY_ATTEMPT') . '</span><br /><br />', 'content');
                    $GLOBALS['page']->add(Form::getButton('deleteandbegin', 'deleteandbegin', $lang->def('_DELETE_LAST_AND_TEST_BEGIN')), 'content');
                } //--- end check max attempts
                else {
                    $GLOBALS['page']->add(Form::getButton('restart', 'restart', $lang->def('_TEST_RESTART')), 'content');
                }
            } else {
                $GLOBALS['page']->add($lang->def('_TEST_COMPLETED'), 'content');

                $event = [
                    'object_test' => $object_test,
                    'idst' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst (),
                    'acl' => \Tangerine365\lib\Tangerine365::getAclManager (),
                    'lang' => $lang,
                    'test_score' => $tests_score[ $id_test ][ \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst () ][ 'comment' ],
                    'date' => date ('Y-m-d H:i:s')
                ];
                Events::trigger('lms.test.complete', $event);  }
        } else {
            //--- check max attempts
            if ($maxAttempts) {
                $GLOBALS['page']->add('<span class="text_bold">' . $lang->def('_MAX_DAILY_ATTEMPT') . '</span><br /><br />', 'content');
                $GLOBALS['page']->add(Form::getButton('deleteandbegin', 'deleteandbegin', $lang->def('_DELETE_LAST_AND_TEST_BEGIN')), 'content');
            } //--- end check max attempts
            else {
                $GLOBALS['page']->add(Form::getButton('restart', 'restart', $lang->def('_TEST_RESTART')), 'content');
            }
        }
    }
    else {
        //--- check max attempts
        if ($maxAttempts) {
            $GLOBALS['page']->add('<span class="text_bold">' . $lang->def('_MAX_DAILY_ATTEMPT') . '</span><br /><br />', 'content');
            $GLOBALS['page']->add(Form::getButton('deleteandbegin', 'deleteandbegin', $lang->def('_DELETE_LAST_AND_TEST_BEGIN')), 'content');
        } //--- end check max attempts
        elseif ($score_status == 'doing' && in_array((int) $test_info['time_dependent'], [1, 2], true) && $play_man->getLastPageSeen()) {
            // a timed attempt that was left open (tab closed, connection lost, page left): its clock kept running,
            // so continue it rather than reset it, which handed out the full time again
            $GLOBALS['page']->add(
                Form::getHidden('page_continue', 'page_continue', $play_man->getLastPageSeen())
                . Form::getButton('continue', 'continue', $lang->def('_TEST_CONTINUE')), 'content');
        }
        else {
            resetTrack($object_test, $id_track);
            $GLOBALS['page']->add(Form::getButton('begin', 'begin', $lang->def('_TEST_BEGIN')), 'content');
        }
    }
    $GLOBALS['page']->add(
        '</div>'
        . Form::closeForm()
        . '</div>', 'content');
}

function resetTrack($testObj, $id_track)
{
    if (!checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage')) {
        accessDenied();
    }
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.test.php');
    require_once _base_ . '/lib/lib.upload.php';

    if (!$testObj->isRetainAnswersHistory()) {
        $quests = $testObj->getQuests();
        foreach ($quests as $quest_obj) {
            $quest_obj->deleteAnswer($id_track);
        }
    }

    $query_page = '
	DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_page
	WHERE idTrack = '" . $id_track . "'";
    $query_quest = '
	DELETE FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_quest
	WHERE idTrack = '" . $id_track . "'";

    sql_query($query_page);
    sql_query($query_quest);

    $now = date('Y-m-d H:i:s');
    $new_info = [
        'date_attempt' => $now,
        'date_end_attempt' => $now,
        'date_attempt_mod' => null,
        'last_page_seen' => 0,
        'last_page_saved' => 0,
        'score' => 0,
        'bonus_score' => 0,
        'score_status' => 'not_complete', ];
    $re_update = Track_Test::updateTrack($id_track, $new_info);

    \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Test Attempt Reset', 'Learner restarted a test (attempt reset)', 'learner.test_reset', 'test', $testObj->getId(), $testObj->title ?? null, [
        'category' => 'learner',
        'related' => array_filter([\Tangerine365\lib\Audit\AuditLog::currentCourse(), \Tangerine365\lib\Audit\AuditLog::user(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())]),
        'related_label' => 'Course and user',
        'context' => ['Track ID' => $id_track],
    ]);

    return $re_update;
}

function playTestDispatch($object_test, $id_param)
{
    if (!checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage')) {
        accessDenied();
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _lms_ . '/class.module/track.test.php';
    require_once _lms_ . '/lib/lib.param.php';
    require_once _lms_ . '/lib/lib.test.php';

    $lang = Tangerine365Language::createInstance('test');
    $id_test = $object_test->getId();
    $id_reference = getLoParam($id_param, 'idReference');
    $url_coded = urlencode(Util::serialize($object_test->back_url));
    $id_track = retriveTrack($id_reference, $id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst());

    $event = ['object_test' => $object_test ,
                'id_param' => $id_param ,
                'id_test' => $id_test ,
                'id_track' => $id_track,
                'idst' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst()];


    $event['action'] = 'action_play';
    if (isset($_POST[ 'deleteandbegin' ])) {
        $event['action'] = 'action_delete_and_begin';
    } else if (isset($_POST[ 'restart' ])) {
    	$event['action'] = 'action_restart';
    } elseif (isset($_POST[ 'test_save_keep' ])) {
        $event['action'] = 'action_test_save_keep';
    } elseif (isset($_POST[ 'show_result' ])) {
        $event['action'] = 'action_show_result';
    } elseif (isset($_POST[ 'time_elapsed' ]) && $_POST[ 'time_elapsed' ] == '1') {
    	$event['action'] = 'action_time_elapsed';
    }

    Events::trigger('lms.test.play.test.dispatch', $event);

    if (isset($_POST['deleteandbegin'])) {
        // play test
        play($object_test, $id_param);
    } elseif (isset($_POST['restart'])) {
        //delete existing track and begin the test
        $test_man = new TestManagement($id_test);
        $play_man = new PlayTestManagement($id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $id_track, $test_man);
        $score_status = $play_man->getScoreStatus();

        $max_attempt = $test_man->getTestInfo('max_attempt');

        if ($max_attempt > 0) {
            $track_info = Track_Test::getTrackInfoById($id_track);
            if ($max_attempt - $track_info['number_of_attempt'] <= 0) {
                //$GLOBALS['page']->add($lang->def('_MAX_ATTEMPT_REACH'), 'content');
                $GLOBALS['page']->add(Lang::t('_MAX_ATTEMPT_REACH', 'test'), 'content');

                $GLOBALS['page']->add(
                    Form::closeForm()
                    . '</div>', 'content');

                return;
            }
        }

        $is_end = $score_status == 'valid' || $score_status == 'not_checked' || $score_status == 'passed' || $score_status == 'not_passed';

        if ($score_status == 'not_complete' || $is_end) {
            resetTrack($object_test, importVar('idTrack', true, 0));
        }
        play($object_test, $id_param);
    } elseif (isset($_POST['test_save_keep'])) {
        // continue a test completed, show the result
        saveAndExit($object_test, $id_param);
    } elseif (isset($_POST['show_result'])) {
        // continue a test completed, show the result
        showResult($object_test, $id_param);
    } elseif (isset($_POST['time_elapsed']) && $_POST['time_elapsed'] == '1') {
        // continue a test completed, show the result
        showResult($object_test, $id_param);
    } else {
        // play test
        play($object_test, $id_param);
    }
}

/**
 * An attempt that was already submitted is asked to play or to show its result again (the learner reloaded the result page, or pressed Back and then Next):
 * instead of an error and a blank page, the saved result is shown.
 *
 * @return bool true when the attempt is complete and its result was shown
 */
/**
 * The button to take the test again, on the result page: shown when the attempt did not reach the pass mark and the test still allows an attempt
 * (a maximum of 0 means no limit). It leads to the first page of the test (rules, device test, start), the same as opening the test again.
 *
 * @return string the html, '' when there is nothing to offer
 */
function testRetakeUi($object_test, $id_param, $id_track, $test_info, $lang)
{
    $track = Track_Test::getTrackInfoById($id_track);
    if (!is_array($track) || !in_array($track['score_status'], ['valid', 'passed', 'not_passed', 'completed'], true)) {
        return '';
    }
    $needed = (float) $test_info['point_required'];
    $failed = $track['score_status'] === 'not_passed' || ($needed != 0 && (float) $track['score'] < $needed);
    if (!$failed) {
        return '';
    }
    $max = (int) $test_info['max_attempt'];
    $left = $max > 0 ? $max - (int) $track['number_of_attempt'] : null;
    if ($left !== null && $left <= 0) {
        return '';
    }

    return '<div class="tr-retake">'
        . ($left !== null ? '<p>You have ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' left.</p>' : '')
        . Form::openForm('test_retake', 'index.php?modname=test&amp;op=play', 'mb-3')
        . Form::getHidden('id_test', 'id_test', $object_test->getId())
        . Form::getHidden('test_type', 'test_type', $object_test->getObjectType())
        . Form::getHidden('id_param', 'id_param', $id_param)
        . Form::getHidden('back_url', 'back_url', urlencode(Util::serialize($object_test->back_url)))
        . Form::getButton('retake', 'retake', 'Take the test again')
        . Form::closeForm()
        . '</div>';
}

function showSavedResultIfComplete($object_test, $test_info, $track_info, $lang, $id_param = 0, $id_track = 0)
{
    if (!in_array($track_info['score_status'], ['valid', 'passed', 'not_passed', 'completed'], true)) {
        return false;
    }
    $needed = (float) $test_info['point_required'];
    $score = (float) $track_info['score'];
    $failed = $track_info['score_status'] === 'not_passed' || ($needed != 0 && $score < $needed);
    $tiles = '';
    if ($test_info['show_score']) {
        $tiles .= '<div class="tr-stat"><span>' . rtrim(trim($lang->def('_TEST_TOTAL_SCORE')), ':') . '</span><strong>' . $score . ($test_info['point_type'] == '1' ? ' %' : '') . '</strong></div>';
        if ($needed != 0) {
            $tiles .= '<div class="tr-stat"><span>' . rtrim(trim($lang->def('_TEST_REQUIREDSCORE_RESULT')), ':') . '</span><strong>' . $needed . '</strong></div>';
        }
    }
    $GLOBALS['page']->add(
        getTitleArea($test_info['title'], 'test', $lang->def('_TEST_INFO'))
        . '<div class="std_block"><div class="tr-page"><div class="tr-card tr-final">'
        . '<span class="tr-pill ' . ($failed ? 'is-failed' : 'is-passed') . '">' . ($failed ? $lang->def('_TEST_FAILED') : $lang->def('_TEST_COMPLETED')) . '</span>'
        . ($tiles !== '' ? '<div class="tr-summary tr-final-summary">' . $tiles . '</div>' : '')
        . '<p>This attempt was already submitted. This is its result.</p>'
        . '</div></div>'
        . '<div class="tr-actions">'
        . ($id_track ? testRetakeUi($object_test, $id_param, $id_track, $test_info, $lang) : '')
        . Form::openForm('test_show', Util::str_replace_once('&', '&amp;', $object_test->back_url), 'mb-3')
        . Form::getButton('end_test', 'end_test', $lang->def('_TEST_END_BACKTOLESSON'))
        . Form::closeForm()
        . '</div></div>', 'content');

    return true;
}

function play($object_test, $id_param)
{
    if (!checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage')) {
        accessDenied();
    }

    if(isMobileAppRequest()){
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/css/mobileapp_style.css', true, true);
    }

    $idQuest = null;

    require_once _base_ . '/lib/lib.form.php';
    require_once _lms_ . '/class.module/track.test.php';
    require_once _lms_ . '/lib/lib.param.php';
    require_once _lms_ . '/lib/lib.test.php';
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

    if (!$session->has('test_date_begin')) {
        $session->set('test_date_begin', date('Y-m-d H:i:s'));
        $session->save();
    }

    $lang = Tangerine365Language::createInstance('test');
    $id_test = $object_test->getId();

    $id_reference = getLoParam($id_param, 'idReference');
    $url_coded = urlencode(Util::serialize($object_test->back_url));
    $id_track = retriveTrack($id_reference, $id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst());

    if ($id_track === false) {
        $GLOBALS['page']->add(getErrorUi($lang->def('_TEST_TRACK_FAILURE')
            . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK'))), 'content');
    }
    // plugins may refuse a test page (e.g. a proctored test opened outside its proctoring session)
    // and add their own page content; nothing has been tracked for this page yet
    $playEvent = Events::trigger('lms.test.play.starting', [
        'object_test' => $object_test,
        'id_test' => (int) $id_test,
        'id_track' => (int) $id_track,
        'id_user' => (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(),
        'allow' => true,
        'message' => '',
        'html' => '',
    ]);
    if (empty($playEvent['allow'])) {
        $GLOBALS['page']->add(getErrorUi($playEvent['message'] ?: $lang->def('_OPERATION_FAILURE'))
            . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK')), 'content');

        return;
    }

    $test_man = new TestManagement($id_test);
    $play_man = new PlayTestManagement($id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $id_track, $test_man);
    $test_info = $test_man->getTestAllInfo();
    $track_info = $play_man->getTrackAllInfo();

    // cast display to one quest at time if the time is by quest
    if ($test_info['time_dependent'] == 2) {
        $test_info['display_type'] = 1;
    }

    //number of test pages-------------------------------------------
    $tot_page = $test_man->getTotalPageNumber();

    // find the page to display
    $previous_page = importVar('previous_page', false, false);
    if ($previous_page === false) {
        if (isset($_POST['page_continue']) && isset($_POST['continue'])) {
            $page_to_display = $_POST['page_continue'];
        } else {
            $page_to_display = 1;
        }
    } else {
        $page_to_display = $previous_page;
        if (isset($_POST['next_page'])) {
            ++$page_to_display;
        }
        if (isset($_POST['prev_page']) && $test_info['can_travel']) {
            --$page_to_display;
        }
    }
    if (($page_to_display < $track_info['last_page_seen']) && !$test_info['can_travel']) {
        //the page request is alredy displayed, but the user cannot travel trought page
        $GLOBALS['page']->add(getErrorUi($lang->def('_ERR_INCOERENCY_WITH_PAGE_NUMBER'))
            . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK')), 'content');

        return;
    }
    if ($track_info['score_status'] != 'not_complete' && $track_info['score_status'] != 'doing') {
        if (showSavedResultIfComplete($object_test, $test_info, $track_info, $lang, $id_param, $id_track)) {
            return;
        }
        $GLOBALS['page']->add(getErrorUi($lang->def('_ERR_INCOERENCY_WITH_PAGE_NUMBER'))
            . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK')), 'content');

        return;
    }
    $new_info = [
        'last_page_seen' => $page_to_display,
        'score_status' => 'doing', ];
    if (isset($_POST['page_to_save'])) {
        if ($test_info['mod_doanswer']) {
            $new_info['last_page_saved'] = $_POST['page_to_save'];
            $play_man->storePage($_POST['page_to_save'], $test_info['mod_doanswer']);
        } else {
            if ($_POST['page_to_save'] > $track_info['last_page_saved']) {
                $new_info['last_page_saved'] = $_POST['page_to_save'];
                $play_man->storePage($_POST['page_to_save'], $test_info['mod_doanswer']);
            }
        }
        // the learner left this page: stop its clock, whether or not its answers could be saved again
        $play_man->closeTrackPageSession($_POST['page_to_save']);
    }
    $re_update = Track_Test::updateTrack($id_track, $new_info);

    // save page track info
    $play_man->updateTrackForPage($page_to_display);

    $quest_sequence_number = $test_man->getInitQuestSequenceNumberForPage($page_to_display);
    $query_question = $play_man->getQuestionsForPage($page_to_display);
    $time_in_test = $play_man->userTimeInTheTest();

    $lock_edit = false;
    $time_string = '';
    if ($test_info['time_dependent'] == 1 || $test_info['time_dependent'] == 2) {
        if ($test_info['time_dependent'] == 1) {
            // time is for test
            $start_time = $test_info['time_assigned'] - $time_in_test;
            if ($start_time <= 0) {
                showResult($object_test, $id_param);

                return;
            }
        } elseif ($test_info['time_dependent'] == 2) {
            // time is for quest
            $re_question = sql_query($query_question);
            list($idQuest, $type_quest, $type_file, $type_class, $start_time) = sql_fetch_row($re_question);

            $time_in_quest = $play_man->userTimeInThePage($page_to_display);
            $start_time = $start_time - $time_in_quest;
            if ($start_time <= 0) {
                $lock_edit = true;
            }
        }

        $start_time = (int) $start_time;
        $shown = max(0, $start_time);
        $hours = intdiv($shown, 3600);
        $minutes = intdiv($shown, 60) % 60;
        $seconds = $shown % 60;

        $time_format = $hours > 0 ? sprintf("%02d:%02d:%02d", $hours, $minutes, $seconds) : sprintf("%02d:%02d", $minutes, $seconds);

        $time_string .= '<div class="tp-timer" id="tp_timer" role="timer" aria-live="off">'
            . '<i data-lucide="clock" aria-hidden="true"></i>'
            . '<div class="tp-timer__text"><span class="tp-timer__label">' . ($test_info['time_dependent'] == 2 ? 'Time for this question' : 'Time left') . '</span>'
            . '<span id="time_left">' . $time_format . '</span></div></div>';

        $submitAction = 'submit_to_end.submit();';
        // time per question: when a question's time is up, go on to the next one; only the last question ends the test
        $nextOnTimeout = $test_info['time_dependent'] == 2 && $page_to_display < $tot_page;
        if ($nextOnTimeout) {
            $submitAction = "time_elapsed.value = 0; var next = document.createElement('input'); next.type = 'hidden'; next.name = 'next_page'; next.value = '1'; submit_to_end.appendChild(next); submit_to_end.submit();";
        }

        // countdown against a fixed end time: a ticking interval drifts, and browsers slow timers down in background tabs
        $time_string .= '<script type="text/javascript">
        (function () {
            var total = ' . $start_time . ';
            var deadline = Date.now() + total * 1000;
            var done = false, interval = null;

            function format(sec) {
                var h = Math.floor(sec / 3600), m = Math.floor(sec % 3600 / 60), s = sec % 60;
                var pad = function (n) { return String(n).padStart(2, "0"); };
                return (h > 0 ? pad(h) + ":" : "") + pad(m) + ":" + pad(s);
            }

            function tick() {
                if (done) return;
                var left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
                var elem = document.getElementById("time_left");
                if (elem) elem.textContent = format(left);
                var box = document.getElementById("tp_timer");
                if (box) {
                    // amber at half the time (at most 5 min), red at a quarter (at most 1 min)
                    var critical = left <= Math.min(60, Math.ceil(total / 4));
                    box.classList.toggle("is-low", !critical && left <= Math.min(300, Math.ceil(total / 2)));
                    box.classList.toggle("is-critical", critical);
                }
                if (left <= 0) timeUp();
            }

            function timeUp() {
                if (done) return;
                done = true;
                clearInterval(interval);
                var submit_to_end = document.getElementById("test_play");
                var time_elapsed = document.getElementById("time_elapsed");
                time_elapsed.value = 1;
                // a cover instead of alert(): alert() blocks the page and drops fullscreen in the proctored exam room
                var cover = document.getElementById("test_page_loading");
                if (cover) {
                    cover.querySelector(".test-page-loading__text").textContent = ' . json_encode(($nextOnTimeout ? 'Time is up for this question. Loading the next question…' : 'Time is up. Submitting your answers…'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) . ';
                    cover.hidden = false;
                }
                setTimeout(function () { ' . $submitAction . ' }, 1500);
            }
            window.whenTimeElapsed = timeUp; // kept for anything that called the old function

            function start() {
                tick();
                interval = setInterval(tick, 250);
                // a background tab may have slept past the deadline: check as soon as it is shown again
                document.addEventListener("visibilitychange", function () { if (!document.hidden) tick(); });
            }
            // the time_elapsed field and the cover come later in the page
            if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start); else start();
        })();
        </script>';
        $time_string .= Form::getHidden('time_elapsed', 'time_elapsed', '0')
            . '<br />';
    }

    $checkState = "<script type=\"text/javascript\">
						function toggleNext(enable) {
							num_answer_tot = $('.test_answer_space .answer_question').length;
							num_answer_chk = 0;

							$('.answer_question').each(function(index, item) {
								if ($(item).find('input[type=\"checkbox\"]').is(':checked')) {
									num_answer_chk++;
								}
								else if ($(item).find('textarea').val()) {
									num_answer_chk++;
								}
								else if ($(item).find('select').val() != undefined && $(item).find('select').val() != 0) {
									num_answer_chk++;
								}
								else if ($(item).find('input[type=\"text\"]').val()) {
									num_answer_chk++;
								}
							});

							$('.answer_question').find('input[type=file]').each(function(index, item) {
								num_answer_chk += $(item)[0].files.length;
							});

                            num_answer_radio = $('.answer_question input[type=\"radio\"]:checked').length;
														num_answer_tot_chk = num_answer_radio + num_answer_chk;

							if (mandatory) {
								if (num_answer_tot_chk >= num_answer_tot) {
									$('#next_page').prop('disabled', false);
	                                if($('#answer_info'))
	                                    $('#answer_info').hide();
								    if($('#show_result'))
									    $('#show_result').prop('disabled', false);
								} else {
	                            	$('#next_page').prop('disabled', true);
	                                if($('#answer_info'))
	                                    $('#answer_info').show();
								    if($('#show_result'))
									    $('#show_result').prop('disabled', true);
								}
							} else {
								$('#next_page').prop('disabled', false);
                                if($('#answer_info'))
                                    $('#answer_info').hide();
							    if($('#show_result'))
								    $('#show_result').prop('disabled', false);
							}
						}

                        (function($) {
							// jQuery 3 no longer fires $(document).on('ready'): this block never ran, so answers saved earlier were not drawn as ticked when the page opened
							$(function() {
                                //LRZ
                                if(mandatory == true) {
                                    num_answer_radio = $('.answer_question input[type=\"radio\"]:checked').length;
                                    num_answer_chk = $('.answer_question input[type=\"checkbox\"]:checked').length;

                                    if((num_answer_radio + num_answer_chk) > 0 || $('.answer_question select').length > 0) {
                                    	toggleNext(true);
                                    } else {
                                        toggleNext(false);
                                    }
                                } else {
                                    toggleNext(true);
                                }

								$('.answer_question input[type=\"radio\"], .answer_question input[type=\"checkbox\"]').parent('.input-wrapper').removeClass('checked');
								$('.answer_question input[type=\"radio\"]:checked').parent('.input-wrapper').addClass('checked');
								$('.answer_question input[type=\"checkbox\"]:checked').parent('.input-wrapper').addClass('checked');
							});

							$(document).on('change', '.answer_question input[type=\"radio\"], .answer_question input[type=\"checkbox\"]', function() {
								  tot_question = $('.answer_question input:checked').length;
                                  if (tot_question > 0 ) {
                                        toggleNext(true);
                                    } else {
                                        toggleNext(false);
                                    }
  								    $('.answer_question input[type=\"radio\"], .answer_question input[type=\"checkbox\"]').parent('.input-wrapper').removeClass('checked');
  								    $('.answer_question input[type=\"radio\"]:checked').parent('.input-wrapper').addClass('checked');
  								    $('.answer_question input[type=\"checkbox\"]:checked').parent('.input-wrapper').addClass('checked');
							});

							$(document).on('keyup', '.answer_question textarea', function() {
								if ($('.answer_question textarea').val().length > 0) {
									toggleNext(true);
								} else {
                                	toggleNext(false);
                                }
							});

							$(document).on('keyup', '.answer_question input', function() {
								if ($('.answer_question input').val().length > 0) {
									toggleNext(true);
								} else {
                                	toggleNext(false);
                                }
							});

							$(document).on('change', '.answer_question input[type=file]', function() {
								if ($('.answer_question input').val().length > 0) {
									toggleNext(true);
								} else {
                                	toggleNext(false);
                                }
							});

							$(document).on('change', '.answer_question select', function() {
								if ($('.answer_question select').val().length > 0) {
									toggleNext(true);
								} else {
                                	toggleNext(false);
                                }
							});
						})(jQuery);
					</script>";


    $GLOBALS['page']->add($playEvent['html'] ?? '', 'content');

    // course banner: the LMS course header is hidden in the proctored exam room (its links would leave the exam),
    // so the test shows which course it belongs to itself; outside the room the course header already does (CSS)
    $courseBanner = '';
    $idCourse = (int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
    if ($idCourse) {
        [$courseName, $courseCode, $courseImg] = sql_fetch_row(sql_query('SELECT name, code, img_course FROM %lms_course WHERE idCourse = ' . $idCourse)) ?: ['', '', ''];
        if ($courseName !== '') {
            $coursePath = $GLOBALS['where_files_relative'] . '/appLms/' . Tangerine365\lib\Get::sett('pathcourse') . '/';
            $imgSrc = (!empty($courseImg) && is_file($coursePath . $courseImg)) ? $coursePath . $courseImg : Tangerine365\lib\Get::tmpl_path() . 'images/course/course_nologo.png';
            $e = static fn ($v) => htmlspecialchars(stripslashes((string) $v), ENT_QUOTES, 'UTF-8', false);
            $courseBanner = '<div class="tp-course">'
                . '<img class="tp-course__img" src="' . $e($imgSrc) . '" alt="">'
                . '<div class="tp-course__body">'
                . '<span class="tp-course__name">' . $e($courseName) . ($courseCode !== '' && $courseCode !== null ? ' <span class="tp-course__code">' . $e($courseCode) . '</span>' : '') . '</span>'
                . '<span class="tp-course__test">' . $e(mb_strtoupper(mb_substr((string) $test_info['title'], 0, 1)) . mb_substr((string) $test_info['title'], 1)) . '</span>'
                . '</div></div>';
        }
    }

    $GLOBALS['page']->add(
        '<div class="tp-title">' . getTitleArea($test_info['title'], 'test', $lang->def('_TEST_INFO')) . '</div>'
        . '<div class="std_block">'

        . Form::openForm('test_play', 'index.php?modname=test&amp;op=play', 'std_form mb-3 tp', 'post', 'multipart/form-data')
        // Standard info
        . Form::getHidden('next_step', 'next_step', 'play')
        . Form::getHidden('id_test', 'id_test', $id_test)
        . Form::getHidden('id_param', 'id_param', $id_param)
        . Form::getHidden('back_url', 'back_url', $url_coded)
        . Form::getHidden('idTrack', 'idTrack', $id_track)
        . $checkState, 'content');

    // header: where the learner is (question / page x of y), how much of this page is answered, and the timer
    $step = '';
    if ($tot_page > 1) {
        $step = ($test_info['display_type'] == 1 ? 'Question ' : 'Page ') . $page_to_display . ' of ' . $tot_page;
    }
    $GLOBALS['page']->add(
        '<link rel="stylesheet" href="' . Tangerine365\lib\Get::rel_path('lms') . '/modules/test/test-player.css?v=' . (int) @filemtime(__DIR__ . '/test-player.css') . '">'
        // the course banner (exam room only) and the header stick to the top together
        . '<div class="tp-sticky">' . $courseBanner
        . '<div class="tp-head" data-page="' . (int) $page_to_display . '" data-pages="' . (int) $tot_page . '">'
        . '<div class="tp-head__main"><div class="tp-head__row">'
        . '<span class="tp-head__step">' . htmlspecialchars($step, ENT_QUOTES, 'UTF-8') . '</span>'
        . '<span class="tp-head__answered" aria-live="polite"></span></div>'
        . '<div class="tp-progress" role="progressbar" aria-label="Progress" aria-valuemin="0" aria-valuemax="100"><span></span></div></div>'
        . $time_string
        . '</div></div>', 'content');

    // Page info
    $GLOBALS['page']->add(
        Form::getHidden('page_to_save', 'page_to_save', $page_to_display)
        . Form::getHidden('previous_page', 'previous_page', $page_to_display), 'content');

    // FIX sugli ordinamenti random e le risposte a tempo
    if ($idQuest) {
        $query_question = str_replace('WHERE', 'WHERE q.idQuest = ' . $idQuest . ' AND', $query_question);
    }
    // END FIX
    // Get question from database
    $re_question = sql_query($query_question);

    // Page display
    $GLOBALS['page']->add('<div class="test_answer_space">', 'content');

    $array_answer = [];
    $tot_question = 0;

    while (list($idQuest, $type_quest, $type_file, $type_class, $time_assigned) = sql_fetch_row($re_question)) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);
        $quest_obj = new $type_class($idQuest);

        $GLOBALS['page']->add(
            preg_replace(
                '/(<div class="title_question">(?:<label[^>]*>)?)\s*(\d+)\)\s*/',
                '$1<span class="tp-num">$2</span>',
                $quest_obj->play(
                    $quest_sequence_number,
                    $test_info['shuffle_answer'],
                    $id_track,
                    !$test_info['mod_doanswer'] && !$lock_edit,
                    ($track_info['number_of_save'] + 1)
                ),
                1
            ),
            'content'
        );

                switch ($type_quest) {
            case 'course_valutation':
            case 'choice_multiple':
            case 'choice':
            case 'associate':
            case 'text_entry':
                $query = 'SELECT idAnswer, is_correct'
                    . ' FROM %lms_testquestanswer'
                    . ' WHERE idQuest = ' . (int) $idQuest;
                $results = sql_query($query);

                if(is_countable($results)) {
                    foreach ($results as $result) {
                        $array_answer[$idQuest][$result['idAnswer']] = $result['is_correct'];
                    }
                }
                $array_answer[$idQuest]['type'] = $type_quest;
                ++$tot_question;
                break;
            default:
                break;
        }

        //check if the test already exist
        $test_exist = sql_query("SELECT 1 FROM %lms_testtrack_quest WHERE idTrack = '" . (int) $id_track . "' AND idQuest = '" . (int) $idQuest . "'");
        if ($test_exist && sql_num_rows($test_exist) > 0){
            $query = "UPDATE %lms_testtrack_quest SET page = '" . $page_to_display . "' WHERE idTrack = '" . (int) $id_track . "' AND idQuest = '" . (int) $idQuest . "'";
        }
        else{
            $query = "INSERT INTO %lms_testtrack_quest (idTrack, idQuest, page) VALUES ('" . (int) $id_track . "', '" . (int) $idQuest . "', '" . $page_to_display . "')";
        }

        // Save question visualization sequence
        sql_query($query);

        if (($type_quest != 'break_page') && ($type_quest != 'title')) {
            ++$quest_sequence_number;
        }
    }

    if ($test_info['mandatory_answer'] == 1) {
        YuiLib::load();
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/question/question.js', true, true);
        cout('<script type="text/javascript">', 'content');

        $tot_correct_array = [];

        foreach ($array_answer as $id_quest => $quest_info) {
            switch ($quest_info['type']) {
                case 'choice_multiple':
                    $tot_correct = 0;
                    foreach ($quest_info as $id_answer => $is_correct) {
                        if ($id_answer !== 'type') {
                            $tot_correct += $is_correct;
                        }
                    }
                    if ($tot_correct == 0) {
                        --$tot_question;
                    } else {
                        cout('YAHOO.util.Event.onDOMReady(configureMultiC, \'\', \'' . (int) $id_quest . '\');' . "\n", 'content');
                        $tot_correct_array[$id_quest] = $tot_correct;
                    }
                    break;
                case 'choice':
                case 'course_valutation':
                    cout('YAHOO.util.Event.onDOMReady(configureSingleC, \'\', \'' . (int) $id_quest . '\');' . "\n", 'content');
                    break;
                case 'text_entry':
                    cout('YAHOO.util.Event.onDOMReady(configureTextE, \'\', \'' . (int) $id_quest . '\');' . "\n", 'content');
                    break;
                case 'associate':
                    cout('YAHOO.util.Event.onDOMReady(configureAss, \'\', \'' . (int) $id_quest . '\');' . "\n", 'content');
                    break;
            }
        }

        $js_array = '{';
        $first = true;

        foreach ($tot_correct_array as $id_quest => $num_correct) {
            if ($first) {
                $js_array .= '\'_' . $id_quest . '\':' . $num_correct;
                $first = false;
            } else {
                $js_array .= ',\'_' . $id_quest . '\':' . $num_correct;
            }
        }

        $js_array .= '}';

        cout('
             var num_answer_control = ' . $js_array . ';' . "\n"
            . 'var tot_question = ' . (int) $tot_question . ';' . "\n"
            . 'var mandatory = true ;' . "\n"
            . '</script>', 'content');
    } else {
        //** NOT MANDATORY - LRZ **
        cout('<script type="text/javascript">', 'content');
        cout('var tot_question = ' . (int) $tot_question . ';' . "\n"
            . 'var mandatory = false ;' . "\n"
            . '</script>', 'content');
    }

    $GLOBALS['page']->add('</div>'
        . '<span id="answer_info" style="color:#FF0000;width:97%;float:right;margin-bottom:5px;text-align:right;padding-right:30px;' . ($tot_question > 0 && $test_info['mandatory_answer'] == 1 ? 'display:block;' : 'display:none;') . '"><b>' . $lang->def('_NEED_ANSWER') . '</b></span>'
        . '<div class="test_button_space">', 'content');

    if ($test_info['save_keep'] == 1) {
        //save and exit
        $GLOBALS['page']->add(Form::getButton('test_save_keep', 'test_save_keep', $lang->def('_TEST_SAVE_KEEP')), 'content');
    }
    if ($test_info['can_travel'] && ($page_to_display != 1)) {
        //back to the next page
        $GLOBALS['page']->add(Form::getButton('prev_page', 'prev_page', $lang->def('_TEST_PREV_PAGE')), 'content');
    }
    if ($page_to_display != $tot_page) {
        //button to the next page
        $GLOBALS['page']->add(Form::getButton('next_page', 'next_page', $lang->def('_TEST_NEXT_PAGE'), false, ($tot_question > 0 && $test_info['mandatory_answer'] == 1 ? ' disabled="disabled"' : '')), 'content');
    } else {
        //button to the result page
        $GLOBALS['page']->add(Form::getButton('show_result', 'show_result', 'Submit test', false, ($tot_question > 0 && $test_info['mandatory_answer'] == 1 ? ' disabled="disabled"' : '')), 'content');
    }
    $GLOBALS['page']->add('</div>'
        . Form::closeForm()
        . '</div>', 'content');

    // loading cover between pages (styles in test-player.css), and the header's live progress
    $GLOBALS['page']->add(''
        . '<div class="test-page-loading" id="test_page_loading" role="status" aria-live="polite" hidden><div class="test-page-loading__box"><span class="test-page-loading__spinner" aria-hidden="true"></span><span class="test-page-loading__text"></span></div></div>'
        . '<script>(function () {
            var form = document.getElementById("test_play"), cover = document.getElementById("test_page_loading");
            if (!form || !cover) return;
            var texts = ' . json_encode([
                'show_result' => 'Submitting your test…',
                'prev_page' => 'Loading the previous question…',
                'test_save_keep' => 'Saving your answers…',
                'next_page' => 'Loading the next question…',
            ], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) . ';
            form.addEventListener("submit", function (e) {
                var name = e.submitter && e.submitter.name;
                // after the other submit handlers: a cancelled submit (validation, confirm) shows nothing
                setTimeout(function () {
                    if (e.defaultPrevented) return;
                    cover.querySelector(".test-page-loading__text").textContent = texts[name] || texts.next_page;
                    cover.hidden = false;
                }, 0);
            });
            // back / forward from the cache: the page is shown again without loading
            window.addEventListener("pageshow", function () { cover.hidden = true; });

            // header: answered questions on this page and the progress bar
            var head = document.querySelector(".tp-head");
            if (!head) return;
            var page = +head.dataset.page || 1, pages = +head.dataset.pages || 1;
            var questions = [].filter.call(document.querySelectorAll(".test_answer_space .play_question"), function (q) {
                return q.querySelector("input:not([type=hidden]), select, textarea");
            });
            function answered(q) {
                if (q.querySelector("input[type=radio]:checked, input[type=checkbox]:checked")) return true;
                var file = q.querySelector("input[type=file]");
                if (file && file.files && file.files.length) return true;
                var fields = q.querySelectorAll("input[type=text], input[type=number], textarea, select");
                if (!fields.length) return false;
                // every blank / dropdown of the question filled (a matching question has one per item; "0" is "No answers")
                return [].every.call(fields, function (f) { return f.value.trim() !== "" && !(f.tagName === "SELECT" && f.value === "0"); });
            }
            function update() {
                var done = questions.filter(answered).length, total = questions.length;
                head.querySelector(".tp-head__answered").textContent = total > 1 ? done + " of " + total + " answered" + (pages > 1 ? " on this page" : "") : "";
                if (pages <= 1) head.querySelector(".tp-head__step").textContent = total === 1 ? "1 question" : total + " questions";
                var pct = pages > 1 ? ((page - 1) + (total ? done / total : 1)) / pages : (total ? done / total : 1);
                pct = Math.round(pct * 100);
                var bar = head.querySelector(".tp-progress");
                bar.firstElementChild.style.width = pct + "%";
                bar.setAttribute("aria-valuenow", pct);
            }
            form.addEventListener("change", update);
            form.addEventListener("input", update);
            update();

            // keep the header under the LMS top bar while scrolling
            var bar = document.querySelector(".main-header");
            if (bar && getComputedStyle(bar).position === "fixed" && bar.offsetHeight) {
                form.style.setProperty("--tp-sticky-top", (bar.offsetHeight + 8) + "px");
            }
        })();</script>', 'content');
}

function saveAndExit($object_test, $id_param)
{
    if (!checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage')) {
        accessDenied();
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _lms_ . '/class.module/track.test.php';
    require_once _lms_ . '/lib/lib.param.php';
    require_once _lms_ . '/lib/lib.test.php';

    $lang = Tangerine365Language::createInstance('test');
    $id_test = $object_test->getId();
    $id_reference = getLoParam($id_param, 'idReference');
    $url_coded = urlencode(Util::serialize($object_test->back_url));
    $id_track = retriveTrack($id_reference, $id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst());

    if ($id_track === false) {
        $GLOBALS['page']->add(getErrorUi($lang->def('_TEST_TRACK_FAILURE')
            . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK'))), 'content');
    }
    $test_man = new TestManagement($id_test);
    $play_man = new PlayTestManagement($id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $id_track, $test_man);
    $test_info = $test_man->getTestAllInfo();
    $track_info = $play_man->getTrackAllInfo();

    $GLOBALS['page']->add(
    // getTitleArea($lang->def('_TITLE').' : '.$test_info['title'], 'test', $lang->def('_TEST_INFO'))
        getTitleArea($test_info['title'], 'test', $lang->def('_TEST_INFO'))
        . '<div class="std_block">', 'content');

    // find the page to display
    $previous_page = importVar('previous_page', false, false);

    if ($test_info['save_keep']) {
        $new_info = [
            'last_page_seen' => $previous_page,
            'score_status' => 'not_complete', ];
        if (isset($_POST['page_to_save'])) {
            if ($test_info['mod_doanswer']) {
                $new_info['last_page_saved'] = $_POST['page_to_save'];
                $play_man->storePage($_POST['page_to_save'], $test_info['mod_doanswer']);
            } else {
                if ($_POST['page_to_save'] > $track_info['last_page_saved']) {
                    $new_info['last_page_saved'] = $_POST['page_to_save'];
                    $play_man->storePage($_POST['page_to_save'], $test_info['mod_doanswer']);
                }
            }
            // saved for later: the clock stops while the learner is away
            $play_man->closeTrackPageSession($_POST['page_to_save']);
        }
        $re_update = Track_Test::updateTrack($id_track, $new_info);

        if ($re_update) {
            $GLOBALS['page']->add(
                $lang->def('_OPERATION_SUCCESSFUL')
                . Form::openForm('test_savekeep', Util::str_replace_once('&', '&amp;', $object_test->back_url),'mb-3')
                . Form::openButtonSpace()
                . Form::getButton('test', 'test', $lang->def('_TEST_SAVEKEEP_BACK'))
                . Form::closeButtonSpace()
                . Form::closeForm(), 'content');
        } else {
            $GLOBALS['page']->add($lang->def('_OPERATION_FAILURE')
                . Form::openForm('test_savekeep', 'index.php?modname=test&amp;op=play','mb-3')
                //-standard info
                . Form::getHidden('next_step', 'next_step', 'play')
                . Form::getHidden('id_test', 'id_test', $id_test)
                . Form::getHidden('id_param', 'id_param', $id_param)
                . Form::getHidden('back_url', 'back_url', $url_coded)
                . Form::getHidden('idTrack', 'idTrack', $id_track), 'content');
            //page info
            $GLOBALS['page']->add(
                Form::getHidden('previous_page', 'previous_page', $previous_page)
                . Form::openButtonSpace()
                . Form::getButton('test', 'test', $lang->def('_TEST_SAVEKEEP_FAILURE_BACK'))
                . Form::closeButtonSpace()
                . Form::closeForm(), 'content');
        }
    } else {
        //this test doesn't support save and keep
        $GLOBALS['page']->add($lang->def('_TEST_YOUCANNOT_SAVEKEEP')
            . Form::openForm('test_savekeep', 'index.php?modname=test&amp;op=play','mb-3')
            //-standard info
            . Form::getHidden('next_step', 'next_step', 'play')
            . Form::getHidden('id_test', 'id_test', $id_test)
            . Form::getHidden('id_param', 'id_param', $id_param)
            . Form::getHidden('back_url', 'back_url', $url_coded)
            . Form::getHidden('idTrack', 'idTrack', $id_track), 'content');
        //page info
        $GLOBALS['page']->add(
            Form::getHidden('previous_page', 'previous_page', $previous_page)
            . Form::openButtonSpace()
            . Form::getButton('test', 'test', $lang->def('_TEST_SAVEKEEP_FAILURE_BACK'))
            . Form::closeButtonSpace()
            . Form::closeForm(), 'content');
    }
    $GLOBALS['page']->add('</div>', 'content');
}

/** Styles of the test result card (showResult), scoped to .test-result; colours follow the 1Gov tokens or the brand colour. */
function testResultStyles()
{
    return '<style>
.test-result { --tr-primary: var(--og-primary, var(--color-primary, #177248)); --tr-fg: var(--og-foreground, #18181b); --tr-muted: var(--og-muted, #f4f4f5); --tr-muted-fg: var(--og-muted-foreground, #71717a); --tr-border: var(--og-border, #e4e4e7); --tr-card: var(--og-card, #fff); --tr-tone: var(--tr-primary); padding: 1.75rem !important; border: 1px solid var(--tr-border); border-radius: 16px; background: var(--tr-card) !important; box-shadow: 0 1px 2px rgb(0 0 0 / .04); color: var(--tr-fg); }
.test-result--failed { --tr-tone: var(--og-destructive, #dc2626); }
.test-result--pending { --tr-tone: var(--og-warning, #d97706); }
.test-result__head { display: flex; gap: 1rem; align-items: flex-start; }
.test-result__icon { display: grid; place-items: center; flex: none; width: 3.25rem; height: 3.25rem; border-radius: 50%; background: color-mix(in srgb, var(--tr-tone) 12%, transparent); color: var(--tr-tone); }
.test-result__icon svg { width: 1.75rem; height: 1.75rem; }
.test-result__eyebrow { margin: 0; color: var(--tr-muted-fg); font-size: .8125rem; }
.test-result__title { margin: .125rem 0 .25rem; color: var(--tr-tone); font-size: 1.5rem; font-weight: 600; line-height: 1.25; }
.test-result__text { margin: 0; color: var(--tr-muted-fg); font-size: .9375rem; }
.test-result__stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: .75rem; margin: 1.5rem 0 0; }
.test-result__stat { padding: .875rem 1rem; border: 1px solid var(--tr-border); border-radius: 12px; background: var(--tr-muted); }
.test-result__stat dt { margin: 0 0 .25rem; color: var(--tr-muted-fg); font-size: .75rem; font-weight: 500; }
.test-result__stat dd { margin: 0; font-size: 1.375rem; font-weight: 600; line-height: 1.2; }
.test-result__stat small { color: var(--tr-muted-fg); font-size: .8125rem; font-weight: 500; }
.test-result__table { width: 100%; margin: 1.5rem 0 0; border-collapse: collapse; font-size: .875rem; }
.test-result__table caption { padding: 0 0 .5rem; caption-side: top; color: var(--tr-fg); font-weight: 600; text-align: left; }
.test-result__table th { padding: .5rem .75rem; border-bottom: 1px solid var(--tr-border); background: var(--tr-muted); color: var(--tr-muted-fg); font-size: .75rem; font-weight: 500; text-align: left; }
.test-result__table td { padding: .625rem .75rem; border-bottom: 1px solid var(--tr-border); }
.test-result__table .number { text-align: right; }
.test-result__chart { margin-top: 1.5rem; }
.test-result__feedback { margin-top: 1.5rem; padding: 1rem 1.25rem; border: 1px solid color-mix(in srgb, var(--tr-tone) 25%, var(--tr-border)); border-left: 4px solid var(--tr-tone); border-radius: 12px; background: color-mix(in srgb, var(--tr-tone) 6%, var(--tr-card)); }
.test-result__feedback h3 { display: flex; gap: .5rem; align-items: center; margin: 0 0 .5rem; color: var(--tr-fg); font-size: .9375rem; font-weight: 600; }
.test-result__feedback h3 svg { width: 1.125rem; height: 1.125rem; color: var(--tr-tone); }
.test-result__feedback-body { color: var(--tr-fg); font-size: .9375rem; line-height: 1.6; overflow-wrap: anywhere; }
.test-result__feedback-body > :first-child { margin-top: 0; } .test-result__feedback-body > :last-child { margin-bottom: 0; }
.test-result__feedback-body p, .test-result__feedback-body ul, .test-result__feedback-body ol { margin: 0 0 .75rem; }
.test-result__feedback-body img, .test-result__feedback-body video, .test-result__feedback-body iframe { max-width: 100%; height: auto; border-radius: 8px; }
.test-result__feedback-body table { max-width: 100%; }
.test-result__feedback-sep { height: 0; margin: .875rem 0; border: 0; border-top: 1px solid color-mix(in srgb, var(--tr-tone) 25%, var(--tr-border)); opacity: 1; }
.test-result__unlocked { margin-top: 1.5rem; }
.test-result__unlocked h3 { display: flex; gap: .5rem; align-items: center; margin: 0 0 .75rem; color: var(--tr-fg); font-size: .9375rem; font-weight: 600; }
.test-result__unlocked h3 svg { width: 1.125rem; height: 1.125rem; color: var(--tr-primary); }
.test-result__unlocked ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr)); gap: .75rem; margin: 0; padding: 0; list-style: none; }
.test-result__unlocked li { display: flex; gap: .75rem; align-items: center; padding: .75rem 1rem; border: 1px solid var(--tr-border); border-radius: 12px; background: var(--tr-card); }
.test-result__unlocked li > span:last-child { display: grid; min-width: 0; }
.test-result__unlocked a, .test-result__unlocked strong { overflow-wrap: anywhere; color: var(--tr-fg); font-weight: 600; text-decoration: none; }
.test-result__unlocked a:hover { color: var(--tr-primary); text-decoration: underline; }
.test-result__unlocked small { color: var(--tr-muted-fg); font-size: .8125rem; }
.test-result__unlock-icon { display: grid; place-items: center; flex: none; width: 2.25rem; height: 2.25rem; border-radius: 10px; background: color-mix(in srgb, var(--tr-primary) 12%, transparent); color: var(--tr-primary); }
.test-result__unlock-icon svg { width: 1.125rem; height: 1.125rem; }
.test-result__actions { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: flex-end; margin-top: 1.75rem; padding-top: 1.25rem; border-top: 1px solid var(--tr-border); }
.test-result__actions form { margin: 0; }
.test-result__actions [name="review"] { border: 1px solid var(--tr-border) !important; background: var(--tr-card) !important; color: var(--tr-fg) !important; }
.test-result__actions [name="review"]:hover { background: var(--tr-muted) !important; }
html[data-theme="dark"] .test-result, body.dark-skin .test-result { --tr-fg: var(--og-foreground, #f4f4f5); --tr-muted: var(--og-muted, #27272a); --tr-muted-fg: var(--og-muted-foreground, #a1a1aa); --tr-border: var(--og-border, #3f3f46); --tr-card: var(--og-card, #18181b); }
@media (max-width: 560px) { .test-result { padding: 1.25rem !important; } .test-result__actions { justify-content: stretch; } .test-result__actions form, .test-result__actions button { width: 100%; } }
</style>';
}

function showResult($object_test, $id_param)
{
    if (!checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage')) {
        accessDenied();
    }

    if(isMobileAppRequest()){
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/css/mobileapp_style.css', true, true);
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _lms_ . '/class.module/track.test.php';
    require_once _lms_ . '/lib/lib.param.php';
    require_once _lms_ . '/lib/lib.test.php';

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $tests_score = [];
    $score_status = '';
    $lang = Tangerine365Language::createInstance('test');
    $id_test = $object_test->getId();
    $id_reference = getLoParam($id_param, 'idReference');
    $url_coded = urlencode(Util::serialize($object_test->back_url));
    $id_track = retriveTrack($id_reference, $id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst());
    $trackObj = new Track_Test($id_track);

    if ($id_track === false) {
        $GLOBALS['page']->add(getErrorUi($lang->def('_TEST_TRACK_FAILURE')
            . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK'))), 'content');
    }
    $test_man = new TestManagement($id_test);
    $play_man = new PlayTestManagement($id_test, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $id_track, $test_man);
    $test_info = $test_man->getTestAllInfo();
    $track_info = $play_man->getTrackAllInfo();

    $previous_page = importVar('previous_page', false, false);

    $new_info = [
        'last_page_seen' => $previous_page,
        'score_status' => 'doing', ];

    if (isset($_POST['page_to_save']) && (($_POST['page_to_save'] > $track_info['last_page_saved']) || $test_info['mod_doanswer'])) {
        if ($track_info['score_status'] != 'not_complete' && $track_info['score_status'] != 'doing') {
            $GLOBALS['page']->add(getErrorUi($lang->def('_ERR_INCOERENCY_WITH_PAGE_NUMBER'))
                . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK')), 'content');

            return;
        }

        $play_man->storePage($_POST['page_to_save'], $test_info['mod_doanswer']);
        $play_man->closeTrackPageSession($_POST['page_to_save']);
    }

    $now = date('Y-m-d H:i:s');

    $point_do = 0;
    $max_score = 0;
    $num_manual = 0;
    $manual_score = 0;
    $point_do_cat = [];

    $re_visu_quest = sql_query('SELECT idQuest
	FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_quest
	WHERE idTrack = '" . $id_track . "' ");

    while (list($id_q) = sql_fetch_row($re_visu_quest)) {
        $quest_see[] = $id_q;
    }

    $reQuest = sql_query('
	SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.idCategory
	FROM %lms_testquest AS q
    JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t ON q.type_quest = t.type_quest
	WHERE q.idTest = '" . $id_test . "' AND q.idQuest IN (" . implode(',',$quest_see) . ')
	ORDER BY q.sequence');

    //#2093: Conto le domande
    $tot_questions = 0;
    $tot_answers = 0;
    $tot_rightanswers = 0;
    $tot_questions = $test_man->getNumberOfQuestion();

    while (list($id_quest, $type_quest, $type_file, $type_class, $id_cat) = sql_fetch_row($reQuest)) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);

        $quest_point_do = 0;

        $quest_obj = new $type_class($id_quest);

        $numberOfattempt = 0;

        if ($object_test->isRetainAnswersHistory()) {
            if (!isset($_POST['show_review'])) {
                $numberOfattempt = $trackObj->getNumberOfAttempt() + 1;
            } else {
                $numberOfattempt = $trackObj->getNumberOfAttempt();
            }
        }

        $quest_point_do = $quest_obj->userScore($id_track, $numberOfattempt);

        $quest_max_score = $quest_obj->getMaxScore();
        if ($quest_obj->getScoreSetType() == 'manual') {
            ++$num_manual;
            $manual_score = round($manual_score + $quest_max_score, 2);
        }

        //#2093: Conto le risposte, conto le risposte corrette
        ++$tot_answers;
        if ($quest_point_do == $quest_max_score) {
            ++$tot_rightanswers;
        }

        $point_do = round($point_do + $quest_point_do, 2);
        $max_score = round($max_score + $quest_max_score, 2);
        if (isset($point_do_cat[$id_cat])) {
            $point_do_cat[$id_cat] = round($quest_point_do + $point_do_cat[$id_cat], 2);
        } else {
            $point_do_cat[$id_cat] = round($quest_point_do, 2);
        }
    }

    if ($test_info['point_type'] == '1') { // percentage score (%)
        // x:100=$point_do:$max_score
        //#2093: calcolo effettivo solo se ho tutte le risposte
        if ($tot_questions == $tot_answers && $max_score) {
            $point_do = round(100 * $point_do / $max_score); //$max_score$test_info['point_required']
        } else {
            $point_do = round(100 * $tot_rightanswers / $tot_questions); //$max_score$test_info['point_required']
        }
    }
    $save_score = $point_do;

    // save new status in track
    if ($point_do >= $test_info['point_required']) {
        $next_status = 'passed';
        if ($test_info['show_only_status']) {
            $score_status = 'passed';
        }
    } else {
        $next_status = 'failed';
        if ($test_info['show_only_status']) {
            $score_status = 'not_passed';
        }
    }
    if (array_key_exists('show_only_status', $test_info) && !$test_info['show_only_status']) {
        if ($num_manual != 0) {
            $score_status = 'not_checked';
        } else {
            $score_status = 'valid';
        }
    }
    $test_track = new Track_Test($id_track);
    $test_track->setDate($now);
    if (!in_array($test_track->status, ['passed', 'completed', 'valid'])) {
        $test_track->status = $next_status;
        if(in_array($next_status, ['passed', 'completed', 'valid'])){
            Events::trigger('core.tiga.test_completion', ['userIdst' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), 'testId' => $id_test]);
        }
    }
    $test_track->update();

    // --
    require_once _lms_ . '/lib/lib.assessment_rule.php';
    $score_arr = [];
    $i = 0;
    if ($test_info['point_type'] == '1') {
        $score_arr[$i]['score'] = $point_do;
        $score_arr[$i]['category_id'] = 0;
    } else {
        foreach ($point_do_cat as $cat_id => $score) {
            $score_arr[$i]['score'] = $score;
            $score_arr[$i]['category_id'] = $cat_id;
            ++$i;
        }
    }
    $asrule = new AssessmentRuleManager($id_test);
    $feedback_txt = $asrule->setRulesFromScore($score_arr);
    $asrule->loadJs();
    // --

    // the outcome card: passed, not passed, or waiting for a teacher to grade some answers
    $resultTone = $next_status == 'failed' ? 'failed' : ($num_manual != 0 ? 'pending' : 'passed');
    $resultHeading = ['failed' => $lang->def('_TEST_FAILED'), 'pending' => 'Submitted, awaiting grading', 'passed' => 'Passed'][$resultTone];
    $resultText = [
        'failed' => 'You did not reach the pass mark for this test.',
        'pending' => 'Some of your answers are graded by a teacher. Your final result will appear once they are.',
        'passed' => 'Well done, you passed this test.',
    ][$resultTone];
    $resultIcon = ['failed' => 'circle-x', 'pending' => 'clock', 'passed' => 'circle-check'][$resultTone];
    // display only: a title typed in lower case ("test") reads better capitalised
    $resultTitle = (string) $test_info['title'];
    $resultTitle = mb_strtoupper(mb_substr($resultTitle, 0, 1)) . mb_substr($resultTitle, 1);
    $GLOBALS['page']->add(
        getTitleArea($resultTitle, 'test', $lang->def('_TEST_INFO'))
        . testResultStyles()
        . '<div class="std_block test-result test-result--' . $resultTone . '">'
        . '<div class="test-result__head">'
        . '<span class="test-result__icon" aria-hidden="true"><i data-lucide="' . $resultIcon . '"></i></span>'
        . '<div><p class="test-result__eyebrow">Test result</p>'
        . '<h2 class="test-result__title">' . $resultHeading . '</h2>'
        . '<p class="test-result__text">' . $resultText . '</p></div>'
        . '</div>', 'content');

    if ($next_status != 'failed') {
        $event = [
            'object_test' => $object_test,
            'idst' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst (),
            'acl' => \Tangerine365\lib\Tangerine365::getAclManager (),
            'lang' => $lang,
            'test_score' => count($tests_score) ? $tests_score[ $id_test ][ \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst () ][ 'comment' ] : 0,
            'date' => date ('Y-m-d H:i:s')
        ];
        Events::trigger('lms.test.complete', $event);  }

    if ($test_info['point_type'] != '1') {
        $save_score = $point_do;
    } else {
        $save_score = $point_do; //round(round($point_do / $max_score, 2) * 100, 2);
    }

    $track_info = Track_Test::getTrackInfo(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $id_test, $id_reference);
    if ($score_status == 'valid' || $score_status == 'not_checked' || $score_status == 'passed' || $score_status == 'not_passed') {
        $new_info['date_end_attempt'] = $now;
        $new_info['number_of_save'] = $track_info['number_of_save'] + 1;
        $new_info['score'] = $save_score;
        $new_info['score_status'] = $score_status;
        $new_info['number_of_attempt'] = $track_info['number_of_attempt'] + 1;

        $re_update = Track_Test::updateTrack($id_track, $new_info);
        if (!isset($_POST['show_review'])) {
            $testDateBegin = $session->get('test_date_begin');
            $time = fromDatetimeToTimestamp(date('Y-m-d H:i:s')) - fromDatetimeToTimestamp($testDateBegin);

            sql_query('
            INSERT INTO ' . $GLOBALS['prefix_lms'] . "_testtrack_times
            (idTrack, idReference, idTest, date_attempt, number_time, score, score_status, date_begin, date_end, time) VALUES
            ('" . $id_track . "', '" . $id_reference . "', '" . $id_test . "', GETDATE(), '" . $new_info['number_of_save'] . "', '" . $new_info['score'] . "', '" . $new_info['score_status'] . "', '" . $testDateBegin . "', '" . date('Y-m-d H:i:s') . "', '" . $time . "')");

            \Tangerine365\lib\Audit\AuditLog::recordLearningObject('Test Submission', 'Learner submitted a test attempt', 'learner.test_submitted', 'test', $id_test, $test_info['title'] ?? null, [
                'category' => 'learner',
                'related' => array_filter([\Tangerine365\lib\Audit\AuditLog::currentCourse(), \Tangerine365\lib\Audit\AuditLog::user(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())]),
                'related_label' => 'Course and user',
                'context' => ['Score' => $new_info['score'], 'Outcome' => $next_status, 'Score status' => $new_info['score_status'], 'Attempt number' => $new_info['number_of_save']],
            ]);

            $event = [
                'object_test' => $object_test,
                'idst' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst (),
                'acl' => \Tangerine365\lib\Tangerine365::getAclManager (),
                'lang' => $lang,
                'test_score' => $tests_score[ $id_test ][ \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst () ][ 'comment' ],
                'date' => date ('Y-m-d H:i:s')
            ];
            Events::trigger('lms.test.complete', $event);
            $session->remove('test_date_begin');
            $session->save();
        }
    }

    //--- check suspension conditions ----------------------------------------------

    if ($test_info['use_suspension']) {
        $suspend_info = [];
        if ($next_status == 'failed') {
            $suspend_info['attempts_for_suspension'] = $track_info['attempts_for_suspension'] + 1;

            if ($suspend_info['attempts_for_suspension'] >= $test_info['suspension_num_attempts']) {
                if ($prerequisite = $test_man->getPrerequisite()) {
                    $sql = "DELETE FROM %lms_materials_track WHERE idReference IN ($prerequisite) AND idUser = " . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst();
                    $q = sql_query($sql);

                    Events::trigger('lms.lo_user.deleting', [
                        'ids_reference' => $prerequisite,
                        'id_user' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(),
                        'environment' => 'course_lo',
                    ]);

                    $sql = "DELETE FROM %lms_commontrack WHERE idReference IN ($prerequisite) AND idUser = " . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst();
                    $q = sql_query($sql);

                    Events::trigger('lms.lo_user.deleted', [
                        'ids_reference' => $prerequisite,
                        'id_user' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(),
                        'environment' => 'course_lo',
                    ]);

                    $sql = "SELECT idscorm_tracking FROM %lms_scorm_tracking WHERE idReference IN ($prerequisite) AND idUser = " . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst();
                    $q = sql_query($sql);

                    while ($row = sql_fetch_row($q)) {
                        $idscorm_tracking = $row[0];
                        $sql = "DELETE FROM %lms_scorm_tracking WHERE idscorm_tracking = $idscorm_tracking AND idUser = " . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst();
                        $q = sql_query($sql);
                    }
                    $sql = "DELETE FROM %lms_scorm_items_track WHERE idReference IN ($prerequisite) AND idUser = " . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst();
                    $q = sql_query($sql);
                }
                $suspend_info['attempts_for_suspension'] = 0;
            }
            if ($suspend_info['attempts_for_suspension'] >= $test_info['suspension_num_attempts'] && $test_info['suspension_num_hours'] > 0) {
                //should we reset learning_test.suspension_num_attempts ??
                $suspend_info['attempts_for_suspension'] = 0; //from now on, it uses the suspended_until parameter, so only the date is needed, we can reset the attempts count
                $suspend_info['suspended_until'] = date('Y-m-d H:i:s', time() + $test_info['suspension_num_hours'] * 3600);
            } //if num_hours is <= 0, never update attempts counter, so user won't never be de-suspended
            $re = Track_Test::updateTrack($id_track, $suspend_info);
        } else {
            if ($next_status == 'completed' || $next_status == 'passed') {
                $suspend_info['attempts_for_suspension'] = 0;
                $re = Track_Test::updateTrack($id_track, $suspend_info);
            }
        }
    }

    //--- end suspensions check ----------------------------------------------------

    list($bonus_score, $score_status) = sql_fetch_row(sql_query('
	SELECT bonus_score, score_status
	FROM ' . $GLOBALS['prefix_lms'] . "_testtrack
	WHERE idTrack = '" . (int) $id_track . "'"));

    // score tiles (only when the test shows the score): score, pass mark, points still to be graded
    $resultStats = [];
    if ($test_info['show_score'] && $test_info['point_type'] != '1') {
        $resultStats[] = ['Your score', ($point_do + $bonus_score) . ' <small>/ ' . $max_score . '</small>'];
        if ($test_info['point_required'] != 0) {
            $resultStats[] = ['Pass mark', $test_info['point_required']];
        }
        if ($num_manual != 0 && $score_status != 'valid') {
            $resultStats[] = ['Still to be graded', 'up to ' . $manual_score . ' <small>' . $lang->def('_TEST_SCORES') . '</small>'];
        }
    }
    if ($test_info['show_score'] && $test_info['point_type'] == '1') {
        $resultStats[] = ['Your score', $save_score . '<small>%</small>'];
        if ($test_info['point_required'] != 0) {
            $resultStats[] = ['Pass mark', $test_info['point_required'] . '<small>%</small>'];
        }
        if ($num_manual != 0) {
            $resultStats[] = ['Still to be graded', 'up to ' . $manual_score . ' <small>' . $lang->def('_TEST_SCORES') . '</small>'];
        }
    }
    if ($resultStats) {
        $GLOBALS['page']->add('<dl class="test-result__stats">' . implode('', array_map(static function ($stat) {
            return '<div class="test-result__stat"><dt>' . $stat[0] . '</dt><dd>' . $stat[1] . '</dd></div>';
        }, $resultStats)) . '</dl>', 'content');
    }
    if ($test_info['show_score_cat']) {
        /*
       $sql_test = "
       SELECT c.idCategory, c.name, COUNT(q.idQuest) ,
       FROM " . $GLOBALS['prefix_lms'] . "_testquest AS q
           JOIN " . $GLOBALS['prefix_lms'] . "_quest_category AS c
       WHERE c.idCategory = q.idCategory AND q.idTest = '" . $id_test . "' AND q.idCategory != 0
       GROUP BY c.idCategory
       ORDER BY c.name";
        */

        //** LRZ    bug fix #9171
        //** in caso di partizioni di domande a categorie ( e no a tutte le domande della categoria)
        $sql_test = 'SELECT c.idCategory, c.name, COUNT(q.idQuest)
            FROM learning_testquest AS q , learning_quest_category AS c
            WHERE  c.idCategory = q.idCategory
            AND q.idTest = ' . $id_test . '
            AND q.idCategory != 0

             AND idQuest IN (
             SELECT idQuest FROM learning_testtrack_answer AS a , learning_testtrack   AS b
             WHERE a.idTrack = b.idTrack AND idUser = ' . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst() . ' )
              GROUP BY c.idCategory
            ORDER BY c.name';

        $re_category = sql_query($sql_test);

        $array_question_number = [];
        list($random_question) = sql_fetch_row(sql_query('SELECT order_info FROM ' . $GLOBALS['prefix_lms'] . "_test WHERE idTest='" . $id_test . "'"));
        $json = new Services_JSON(SERVICES_JSON_LOOSE_TYPE);
        $json_random = $json->decode($random_question);
        if (is_array($json_random)) {
            foreach ($json_random as $value) {
                $array_question_number[$value['id_category']] = $value['selected'];
            }
        }

        if (sql_num_rows($re_category)) {
            $categorytable = '<table summary="' . $lang->def('_TEST_CATEGORY_SCORE') . '" class="category_score test-result__table">'
                . '<caption>' . $lang->def('_TEST_CATEGORY_SCORE') . '</caption>'
                . '<thead>'
                . '<tr>'
                . '<th>' . $lang->def('_TEST_QUEST_CATEGORY') . '</th>'
                . '<th class="number">' . $lang->def('_TEST_QUEST_NUMBER') . '</th>'
                . '<th class="number">' . $lang->def('_TEST_TOTAL_SCORE') . '</th>'
                . '</tr>'
                . '</thead>'
                . '<tbody>';

            $i = 0;
            $categoryScoreData = [];
            while (list($id_cat, $name_cat, $quest_number) = sql_fetch_row($re_category)) {
                $categorytable .= '<tr><td>' . $name_cat . '</td>'
                   . '<td class="number">' . $array_question_number[(int) $id_cat] . '</td>'
                   . '<td class="number">' . (isset($point_do_cat[$id_cat]) ? $point_do_cat[$id_cat] : 0) . '</td></tr>';

                $categoryScoreData[] = [
                   'idCategory' => $id_cat,
                   'nameCategory' => $name_cat,
                   'maxCategoryQuestions' => $array_question_number[(int) $id_cat],
                   'score' => (isset($point_do_cat[$id_cat]) ? $point_do_cat[$id_cat] : 0),
               ];
                ++$i;
            }

            $categorytable .= '</tbody></table>';

            $eventResult = Events::trigger('lms.test.completed.category.showing',
               [
                   'objectTest' => $object_test,
                   'user' => \Tangerine365\lib\Tangerine365User::getCurrentUser(),
                   'scoreCategoryData' => $categoryScoreData,
                   'scoreCategoryTable' => $categorytable,
               ]);

            /*
            $GLOBALS['page']->add('<br />'
                .'<span class="test_score_note">'.$lang->def('_TEST_CATEGORY_SCORE').'</span><br />', 'content');
            while(list($id_cat, $name_cat, $quest_number) = sql_fetch_row($re_category)) {

                $GLOBALS['page']->add($name_cat.', '.$lang->def('_TEST_SCORES').': '
                    .( isset($point_do_cat[$id_cat]) ? $point_do_cat[$id_cat] : 0 ).'<br />', 'content');
            }
            */
            $GLOBALS['page']->add($eventResult['scoreCategoryTable'], 'content');
        }
    }
    //--- if chart visualization enabled, then show it ---------------------------

    require_once _base_ . '/lib/lib.json.php';
    $json = new Services_JSON();
    if ($test_info['chart_options'] !== '') {
        $chart_options = $json->decode($test_info['chart_options']);
    } else {
        $chart_options = new stdClass();
    }
    if(empty($chart_options)){
        $chart_options = new stdClass();
    }

    if (!property_exists($chart_options, 'use_charts')) {
        $chart_options->use_charts = false;
    }
    if (!property_exists($chart_options, 'selected_chart')) {
        $chart_options->selected_chart = 'column';
    }
    if (!property_exists($chart_options, 'show_chart')) {
        $chart_options->show_chart = 'teacher';
    }

    if ($chart_options->use_charts && $chart_options->show_chart == 'course') {
        cout('<div class="align-center test-result__chart">', 'content');
        $chart = new Test_Charts($test_info['idTest'], \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $chart->render($chart_options->selected_chart, true);
        cout('</div>', 'content');
    }

    //--- end show chart ---------------------------------------------------------

    if ($feedback_txt) {
        // the test's feedback for this score (assessment rules): rich text from the editor, kept as it is
        cout('<section class="test-result__feedback" aria-labelledby="test-result-feedback">'
            . '<h3 id="test-result-feedback"><i data-lucide="message-square-text" aria-hidden="true"></i>Feedback</h3>'
            . '<div class="test-result__feedback-body">'
            // one block per matching rule (they used to be glued with blank lines)
            . implode('<hr class="test-result__feedback-sep">', $asrule->feedbackParts ?: [$feedback_txt])
            . '</div></section>', 'content');
    }

    // what the test's rules gave for this score: course enrolments and competences (they used to happen silently)
    $awarded = $asrule->awarded;
    if (!empty($awarded['courses']) || !empty($awarded['competences'])) {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $courseNames = [];
        if ($awarded['courses']) {
            $res = sql_query('SELECT idCourse, code, name FROM %lms_course WHERE idCourse IN (' . implode(',', array_map('intval', array_keys($awarded['courses']))) . ')');
            while ($row = sql_fetch_assoc($res)) {
                $courseNames[(int) $row['idCourse']] = $row['name'];
            }
        }
        $items = '';
        foreach ($awarded['courses'] as $idCourse => $title) {
            $items .= '<li><span class="test-result__unlock-icon" aria-hidden="true"><i data-lucide="book-open"></i></span>'
                . '<span><a href="index.php?modname=course&amp;op=aula&amp;idCourse=' . (int) $idCourse . '">' . $esc($courseNames[$idCourse] ?? $title) . '</a>'
                . '<small>Course · you are enrolled</small></span></li>';
        }
        foreach ($awarded['competences'] as [$title, $score]) {
            $items .= '<li><span class="test-result__unlock-icon" aria-hidden="true"><i data-lucide="award"></i></span>'
                . '<span><strong>' . $esc($title ?: 'Competence') . '</strong>'
                . '<small>' . ($score !== null ? 'Competence score +' . $esc(rtrim(rtrim(number_format($score, 2, '.', ''), '0'), '.')) : 'Competence gained') . '</small></span></li>';
        }
        cout('<section class="test-result__unlocked" aria-labelledby="test-result-unlocked">'
            . '<h3 id="test-result-unlocked"><i data-lucide="sparkles" aria-hidden="true"></i>Unlocked by this result</h3>'
            . '<ul>' . $items . '</ul></section>', 'content');
    }

    // the same rules as before for offering the review of the answers, in one place
    $points = $point_do + $bonus_score;
    $passedPoints = $points >= $test_info['point_required'];
    $canReview = ($test_info['show_solution'] == 2 && $passedPoints)
        || ($test_info['show_doanswer'] == 2 && $passedPoints)
        || $test_info['show_doanswer'] == 1
        || ($test_info['show_solution'] != 2 && $test_info['show_doanswer'] != 2 && ($test_info['show_solution'] || $test_info['show_doanswer']));

    if(isMobileAppRequest()){
        $GLOBALS['page']->add('<p class="mobile-test-end">You can now close this window</p>', 'content');
    }

    // the button to take the test again (when the attempt did not pass and attempts are left) sits with the other buttons
    $GLOBALS['page']->add('<div class="test-result__actions">' . testRetakeUi($object_test, $id_param, $id_track, $test_info, $lang), 'content');
    if ($canReview) {
        $GLOBALS['page']->add(Form::openForm('test_show', 'index.php?modname=test&amp;op=play')
            . Form::getHidden('next_step', 'next_step', 'test_review')
            . Form::getHidden('id_test', 'id_test', $id_test)
            . Form::getHidden('id_param', 'id_param', $id_param)
            . Form::getHidden('back_url', 'back_url', $url_coded)
            . Form::getHidden('idTrack', 'idTrack', $id_track)
            . Form::getButton('review', 'review', $lang->def('_TEST_REVIEW_ANSWER'), 'forma-button forma-button--light')
            . Form::closeForm(), 'content');
    }
    $GLOBALS['page']->add(Form::openForm('test_end', Util::str_replace_once('&', '&amp;', $object_test->back_url))
        . Form::getButton('end_test', 'end_test', 'Back to the course', 'forma-button')
        . Form::closeForm(), 'content');
    $GLOBALS['page']->add('</div>', 'content');

    $GLOBALS['page']->add('</div>', 'content');
}

function review($object_test, $id_param)
{
    $lang = Tangerine365Language::createInstance('test');

    require_once _lms_ . '/lib/lib.param.php';
    require_once _lms_ . '/class.module/track.test.php';
    require_once _lms_ . '/lib/lib.test.php';

    $idTest = $object_test->getId();
    $idTrack = importVar('idTrack', true, 0);
    $idReference = getLOParam($id_param, 'idReference');

    $test_man = new TestManagement($idTest);
    $play_man = new PlayTestManagement($idTest, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $idTrack, $test_man);
    $test_info = $test_man->getTestAllInfo();
    $score_status = $play_man->getScoreStatus();

    if ($score_status == 'passed') {
        $incomplete = false;
    } elseif ($score_status == 'valid') {
        $track_info = $play_man->getTrackAllInfo();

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

    //questions------------------------------------------------------
    if ($test_info['order_type'] >= 2) {
        $re_visu_quest = sql_query('SELECT idQuest
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_quest
		WHERE idTrack = '" . (int) $idTrack . "' ");

        while (list($id_q) = sql_fetch_row($re_visu_quest)) {
            $quest_see[] = $id_q;
        }

        $query_question = '
		SELECT q.idQuest, q.type_quest, t.type_file, t.type_class
		FROM %lms_testquest AS q JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t
        ON q.type_quest = t.type_quest
		WHERE q.idTest = '" . $idTest . "' AND q.idQuest IN (" . implode(',',$quest_see) . ")
			 AND q.type_quest <> 'break_page' AND q.type_quest <> 'title'
		ORDER BY q.sequence";
    }
    else {
        $query_question = '
		SELECT q.idQuest, q.type_quest, t.type_file, t.type_class
		FROM %lms_testquest AS q JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t
        ON q.type_quest = t.type_quest
		WHERE q.idTest = '" . $idTest . "'
			 AND q.type_quest <> 'break_page'
		ORDER BY q.sequence";
    }
    $reQuest = sql_query($query_question);

    //display-----------------------------------------------------------
    $GLOBALS['page']->add('<div class="std_block">'
        . '<div class="test_title_play">' . $lang->def('_TITLE') . ' : ' . $test_info['title'] . '</div>'
        . getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK'))
        . '<br />', 'content');

    //page display---------------------------------------------------
    $GLOBALS['page']->add('<div class="test_answer_space">', 'content');
    $quest_sequence_number = 1;
    while (list($idQuest, $type_quest, $type_file, $type_class) = sql_fetch_row($reQuest)) {
        require_once _lms_ . '/modules/question/' . $type_file;
        $quest_obj = new $type_class($idQuest);

        $review = $quest_obj->displayUserResult($idTrack,
                                                    ($type_quest != 'title' ? $quest_sequence_number++ : $quest_sequence_number),
                                                     $show_solution);

        $GLOBALS['page']->add('<div class="test_quest_review_container">'
            . $review['quest'], 'content');

        if ($review['score'] !== false) {
            $GLOBALS['page']->add(
                '<div class="test_answer_comment">'
                . '<div class="test_score_note">' . $lang->def('_SCORE') . ' : ', 'content');
            if ($quest_obj->getScoreSetType() == 'manual' && !$review['manual_assigned']) {
                $GLOBALS['page']->add($lang->def('_NOT_ASSIGNED'), 'content');
            } else {
                if ($review['score'] > 0) {
                    $GLOBALS['page']->add('<span class="test_score_positive">' . $review['score'] . '</span>', 'content');
                } else {
                    $GLOBALS['page']->add('<span class="test_score_negative">' . $review['score'] . '</span>', 'content');
                }
            }
            $GLOBALS['page']->add(
                '</div>'
                . ($review['comment'] != '' ? $review['comment'] : '')
                . '</div>', 'content');
        }
        $GLOBALS['page']->add(
            '</div>', 'content');
    }
    $GLOBALS['page']->add('</div>', 'content');
    $GLOBALS['page']->add(getBackUi(Util::str_replace_once('&', '&amp;', $object_test->back_url), $lang->def('_BACK'))
        . '</div>', 'content');
}

function user_report($idUser, $idTest, $id_param = false, $id_track = false, $mvc = false)
{
    if (!checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage')) {
        accessDenied();
    }
    $lang = Tangerine365Language::createInstance('test');

    if ($id_param !== false) {
        require_once _lms_ . '/lib/lib.param.php';

        $idReference = getLOParam($id_param, 'idReference');

        if (!Track_Test::isTrack($idUser, $idTest, $idReference)) {
            return;
        }

        //load existing info track
        $track_info = Track_Test::getTrackInfo($idUser, $idTest, $idReference);
        $idTrack = $track_info['idTrack'];
    } else {
        $idTrack = $id_track;
    }
    //test info---------------------------------------------------------
    list($title , $mod_doanswer , $point_type , $point_required , $question_random_number,
        $show_score, $show_score_cat, $show_doanswer, $order_type) = sql_fetch_row(sql_query("
	SELECT  title, mod_doanswer, point_type, point_required, question_random_number,
			show_score, show_score_cat, show_doanswer,
			 order_type
	FROM %lms_test
	WHERE idTest = '" . (int) $idTest . "'"));

    list($score, $bonus_score, $date_attempt, $date_attempt_mod) = sql_fetch_row(sql_query("
	SELECT score, bonus_score, date_attempt, date_attempt_mod
	FROM %lms_testtrack
	WHERE idTrack = '" . (int) $idTrack . "'"));

    require_once _lms_ . '/class.module/track.test.php';
    require_once _lms_ . '/lib/lib.test.php';

    $test_man = new TestManagement($idTest);
    $play_man = new PlayTestManagement($idTest, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), $idTrack, $test_man);
    $test_info = $test_man->getTestAllInfo();
    $score_status = $play_man->getScoreStatus();

    if ($score_status === 'passed') {
        $incomplete = false;
    } elseif ($score_status === 'valid') {
        $track_info = $play_man->getTrackAllInfo();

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

    $point_do = $bonus_score;
    $max_score = 0;
    $num_manual = 0;
    $manual_score = 0;
    $quest_sequence_number = 1;
    $report_test = '';
    $point_do_cat = [];
    $quest_see = [];
    /*
    $reQuest = sql_query("
    SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.idCategory
    FROM ".$GLOBALS['prefix_lms']."_testquest AS q JOIN ".$GLOBALS['prefix_lms']."_quest_type AS t
    WHERE q.idTest = '".$idTest."' AND q.type_quest = t.type_quest
    ORDER BY q.sequence");*/
    if ($order_type >= 2) {
        $re_visu_quest = sql_query("SELECT idQuest
		FROM %lms_testtrack_quest
		WHERE idTrack = '" . (int) $idTrack . "' ");

        while (list($id_q) = sql_fetch_row($re_visu_quest)) {
            $quest_see[] = $id_q;
        }
        $query_question = "
		SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.idCategory
		FROM %lms_testquest AS q JOIN %lms_quest_type AS t
        ON q.type_quest = t.type_quest
		WHERE q.idTest = '" . $idTest . "' AND q.idQuest IN (" . implode(',',$quest_see) . ')
		ORDER BY q.sequence';
    } else {
        $query_question = "
		SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.idCategory
		FROM %lms_testquest AS q JOIN %lms_quest_type AS t
        ON q.type_quest = t.type_quest
		WHERE q.idTest = '" . $idTest . "'
		ORDER BY q.sequence";
    }
    $reQuest = sql_query($query_question);
    while (list($id_quest, $type_quest, $type_file, $type_class, $id_cat) = sql_fetch_row($reQuest)) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);

        $quest_point_do = 0;

        $quest_obj = new $type_class($id_quest);
        $quest_point_do = $quest_obj->userScore($idTrack);

        $quest_max_score = $quest_obj->getMaxScore();
        if (($type_quest != 'title') && ($type_quest != 'break_page')) {
            $review = $quest_obj->displayUserResult($idTrack ,
                ($type_quest != 'title' ? $quest_sequence_number++ : $quest_sequence_number),
                $show_solution);

            $report_test .= '<div class="test_quest_review_container">'
                . $review['quest'];

            if ($review['score'] !== false) {
                $report_test .= '<div class="test_answer_comment">'
                    . '<div class="test_score_note">' . $lang->def('_SCORE') . ' : ';
                if ($quest_obj->getScoreSetType() == 'manual' && !$review['manual_assigned']) {
                    $report_test .= $lang->def('_NOT_ASSIGNED');
                } else {
                    if ($review['score'] > 0) {
                        $report_test .= '<span class="test_score_positive">' . $review['score'] . '</span>';
                    } else {
                        $report_test .= '<span class="test_score_negative">' . $review['score'] . '</span>';
                    }
                }
                $report_test .= '</div>'
                    . ($review['comment'] != '' ? $review['comment'] : '')
                    . '</div>';
            }

            $report_test .=
                //.( $review['comment'] != '' ? $review['comment'] : '' )
                '</div>' . "\n";
        }
        if ($quest_obj->getScoreSetType() == 'manual') {
            ++$num_manual;
            $manual_score = round($manual_score + $quest_max_score, 2);
        }

        $point_do = round($point_do + $quest_point_do, 2);

        $max_score = round($max_score + $quest_max_score, 2);
        if (isset($point_do_cat[$id_cat])) {
            //** LRZ    bug fix #9171
            //$point_do_cat[$id_cat] = round(point_do + $point_do_cat[$id_cat], 2);
            $point_do_cat[$id_cat] = round($quest_point_do + $point_do_cat[$id_cat], 2);
        } else {
            //** LRZ    bug fix #9171
            //$point_do_cat[$id_cat] = point_do;
            $point_do_cat[$id_cat] = $quest_point_do;
        }
    }

    //output variable, used in mvc mode
    $output = '';

    $str = '';
    if (!$mvc) {
        $str .= '<div class="std_block">';
    }
    $str .= '<div class="title">' . $lang->def('_TITLE') . ' : ' . $title . '</div><br />';
    if ($mvc) {
        $output .= $str;
    } else {
        $GLOBALS['page']->add($str, 'content');
    }

    if ($point_type != '1') {
        $save_score = $point_do;
    } else {
        $save_score = round(round($point_do / $max_score, 2) * 100, 2);
    }

    if ($show_score && $point_type != '1') {
        $str = '<span class="test_score_note">' . $lang->def('_TEST_TOTAL_SCORE') . '</span> ' . $point_do . ' / ' . $max_score . '<br />';
        if ($mvc) {
            $output .= $str;
        } else {
            $GLOBALS['page']->add($str, 'content');
        }
        if ($num_manual != 0) {
            $str = '<br /><span class="test_score_note">' . $lang->def(/*'_TEST_MANUAL_SCORE_REPORT'*/
                    '_TEST_MANUAL_SCORE') . '</span> '
                . $manual_score . ' ' . $lang->def('_TEST_SCORES') . '<br />';
            if ($mvc) {
                $output .= $str;
            } else {
                $GLOBALS['page']->add($str, 'content');
            }
        }
    }
    if ($show_score && $point_type == '1') {
        $str = '<span class="test_score_note">' . $lang->def('_TEST_TOTAL_SCORE') . '</span> ' . $save_score . ' %' . '<br />';
        if ($mvc) {
            $output .= $str;
        } else {
            $GLOBALS['page']->add($str, 'content');
        }
        if ($num_manual != 0) {
            $str = '<br /><span class="test_score_note">' . $lang->def(/*'_TEST_MANUAL_SCORE_REPORT'*/
                    '_TEST_MANUAL_SCORE') . '</span> '
                . $manual_score . ' ' . $lang->def('_TEST_SCORES') . '<br />';
            if ($mvc) {
                $output .= $str;
            } else {
                $GLOBALS['page']->add($str, 'content');
            }
        }
    }
    if ($show_score_cat) {
        $category = [];
        $reQuestCat = sql_query("
		SELECT idCategory
		FROM %lms_testquest
		WHERE idTest = '" . $idTest . "' AND idCategory != 0");
        while (list($id_cat) = sql_fetch_row($reQuestCat)) {
            $category[] = $id_cat;
        }

        if (!empty($category)) {
            require_once _lms_ . '/lib/lib.questcategory.php';

            $categories = Questcategory::getInfoAboutCategory($category);
            $str = '<br /><span class="test_score_note">' . $lang->def('_TEST_CATEGORY_SCORE') . '</span><br />';
            if ($mvc) {
                $output .= $str;
            } else {
                $GLOBALS['page']->add($str, 'content');
            }

            while (list($id_cat, $name_cat) = each($categories)) {
                $str = $name_cat . ', ' . $lang->def('_TEST_SCORES') . ': '
                    . (isset($point_do_cat[$id_cat]) ? $point_do_cat[$id_cat] : 0) . '<br />';
                if ($mvc) {
                    $output .= $str;
                } else {
                    $GLOBALS['page']->add($str, 'content');
                }
            }
        }
    }
    $str = '<br /><br /><div class="test_answer_space">' . $report_test . '</div>';
    if (!$mvc) {
        $str .= '</div>';
    } //end stdblock div
    if ($mvc) {
        return $output;
    } else {
        $GLOBALS['page']->add($str, 'content');
    }
}

function editUserReport($id_user, $id_test, $id_track, $number_time = null, $edit_new_score = true)
{
    $lang = Tangerine365Language::createInstance('test');

    //test info---------------------------------------------------------
    list($title , $mod_doanswer , $point_type , $point_required , $question_random_number ,
        $show_score , $show_score_cat , $show_doanswer,
        $show_solution, $order_type) = sql_fetch_row(sql_query('
	SELECT  title, mod_doanswer, point_type, point_required, question_random_number,
			show_score, show_score_cat, show_doanswer,
			show_solution, order_type
	FROM ' . $GLOBALS['prefix_lms'] . "_test
	WHERE idTest = '" . (int) $id_test . "'"));

    list($score, $bonus_score, $date_attempt, $date_attempt_mod, $date_end_attempt) = sql_fetch_row(sql_query('
	SELECT score, bonus_score, date_attempt, date_attempt_mod, date_end_attempt
	FROM ' . $GLOBALS['prefix_lms'] . "_testtrack
	WHERE idTrack = '" . (int) $id_track . "'"));

    $point_do = 0;
    $max_score = 0;
    $num_manual = 0;
    $manual_score = 0;
    $quest_sequence_number = 1;
    $report_test = '';
    $point_do_cat = [];

    if ($order_type >= 2) {
        $re_visu_quest = sql_query('SELECT idQuest
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_quest
		WHERE idTrack = '" . (int) $id_track . "' ");

        while (list($id_q) = sql_fetch_row($re_visu_quest)) {
            $quest_see[] = $id_q;
        }

        $query_question = '
		SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.idCategory
		FROM %lms_testquest AS q JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t
        ON q.type_quest = t.type_quest
		WHERE q.idTest = '" . $id_test . "' AND  q.idQuest IN (" . implode(',',$quest_see) . ')
		ORDER BY q.sequence';
    } else {
        $query_question = '
		SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.idCategory
		FROM %lms_testquest AS q JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t
        ON q.type_quest = t.type_quest
		WHERE q.idTest = '" . $id_test . "'
		ORDER BY q.sequence";
    }
    $reQuest = sql_query($query_question);
    while (list($id_quest, $type_quest, $type_file, $type_class, $id_cat) = sql_fetch_row($reQuest)) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);

        $quest_point_do = 0;

        $quest_obj = new $type_class($id_quest);
        $quest_point_do = $quest_obj->userScore($id_track, $number_time);
        $quest_max_score = $quest_obj->getMaxScore();
        if (($type_quest != 'title') && ($type_quest != 'break_page')) {
            $review = $quest_obj->displayUserResult($id_track ,
                ($type_quest != 'title' ? $quest_sequence_number++ : $quest_sequence_number) ,
                true,
                $number_time);

            $report_test .= '<div class="test_quest_review_container">'
                . $review['quest'];

            if ($review['score'] !== false) {
                $report_test .= '<div class="test_answer_comment_nomargin">'
                    . '<div class="test_score_note">' . $lang->def('_SCORE') . ' : ';
                if ($quest_obj->getScoreSetType() == 'manual' && !$review['manual_assigned']) {
                    $report_test .= $lang->def('_NOT_ASSIGNED');
                } else {
                    if ($review['score'] > 0) {
                        $report_test .= '<span class="test_score_positive">' . $review['score'] . '</span>';
                    } else {
                        $report_test .= '<span class="test_score_negative">' . $review['score'] . '</span>';
                    }
                }
                $report_test .= '</div>'
                    . ($review['comment'] != '' ? $review['comment'] : '')
                    . '</div>';
            }
            if ($edit_new_score) {
                $report_test .=
                    '<div class="test_edit_scores">'
                    . Form::getTextfield($lang->def('_NEW_SCORE_FOR_QUESTION') ,
                        'new_user_score_' . $id_quest ,
                        'new_user_score[' . $id_quest . ']' ,
                        8,
                        '')
                    . '</div>' . "\n"
                    . '</div>' . "\n";
            }
        }
    }


    if (!empty($date_end_attempt) ) {
        $total_time = fromDatetimeToTimestamp($date_end_attempt) - fromDatetimeToTimestamp($date_attempt);
    } else {
        $total_time = 0;
    }
    if ($total_time > 0) {
        $seconds = $total_time % 60;
        $total_time -= $seconds;
        $minutes = $total_time / 60;
    }

    $GLOBALS['page']->add(
        '<div class="title">' . $lang->def('_TITLE') . ' : ' . $title . '</div>', 'content');

    if (!$quest_obj instanceof CourseValutation_Question) {
        $GLOBALS['page']->add('<br />'
            . Form::getTextfield($lang->def('_BONUS_SCORE_FOR_TEST') ,
                'bonus_score' ,
                'bonus_score' ,
                8,
                $bonus_score)
            . '<br />'
            . ($total_time > 0 ? '<b>' . Lang::t('_DATE_BEGIN', 'standard') . '</b> : ' . Format::date($date_attempt, 'datetime')
                . '<br />'
                . '<b>' . Lang::t('_DATE_END', 'standard') . '</b> : ' . Format::date($date_end_attempt, 'datetime')
                . '<br />'
                . '<b>' . Lang::t('_TOTAL_TIME', 'test') . '</b> : ' . $minutes . ':' . $seconds
                . '<br />'
                . '<br />' : ''), 'content');
    }
    $GLOBALS['page']->add('<div class="test_answer_space">'
        . $report_test
        . '</div>', 'content');
}

/**
 * Prende in ingresso id utente, id test, id track e numero di compilazione ed elimina la compilazione.
 * Se $number_time è null viene automaticamente preso l'ultima compilazione eseguita.
 *
 * @param $id_user
 * @param $id_test
 * @param $id_track
 * @param null $number_time
 */
function deleteUserReport($id_user, $id_test, $id_track, $number_time = null)
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');

    list($idTrack, $idUser, $idReference, $idTest, $number_of_save) = $res = sql_fetch_row(sql_query('SELECT idTrack,idUser,idReference,idTest,number_of_save FROM %lms_testtrack
    WHERE idTrack=' . $id_track . ' AND idUser=' . $id_user . ' AND idTest=' . $id_test));

    if ($res) {
        if ($number_time === null) {
            list($number_of_attempt) = $attemptRes = sql_fetch_row(sql_query('SELECT MAX(number_time) FROM %lms_testtrack_times WHERE idTrack=' . $idTrack . ' AND idReference=' . $idReference . ' AND idTest=' . $idTest));

            $number_time = $number_of_attempt;
        }

        sql_query('DELETE FROM %lms_testtrack_times WHERE idTrack=' . $idTrack . ' AND idReference=' . $idReference . ' AND idTest=' . $idTest . ' AND number_time=' . $number_time);

        $response = sql_query('SELECT idQuest,idAnswer FROM %lms_testtrack_answer WHERE idTrack=' . $idTrack . ' AND number_time=' . $number_time);

        $quests = [];

        while (list($idQuest, $idAnswer) = sql_fetch_row($response)) {
            $quests[] = $idQuest;
        }

        $deleteQuery = 'DELETE FROM %lms_testtrack_quest WHERE idTrack=' . $idTrack . ' AND idQuest IN(' . implode(',', $quests) . ')';

        sql_query($deleteQuery);

        $deleteQuery = 'DELETE FROM %lms_testtrack_answer WHERE idTrack=' . $idTrack . ' AND number_time=' . $number_time;

        sql_query($deleteQuery);

        $new_save = max(0, $number_of_save - 1);
        $new_attempt = max(0, $number_of_attempt - 1);

        sql_query('UPDATE learning_testtrack SET number_of_save=' . $new_save . ', number_of_attempt=' . $new_attempt . ' WHERE idTrack=' . $id_track . ' AND idUser=' . $id_user . ' AND idTest=' . $id_test);

        return true;
    }

    return false;
}

function saveManualUserReport($id_user, $id_test, $id_track)
{
    require_once _lms_ . '/class.module/track.test.php';

    list($title , $mod_doanswer , $point_type , $point_required , $question_random_number ,
        $show_score , $show_score_cat , $show_doanswer,
        $show_solution, $show_only_status, $order_type) = sql_fetch_row(sql_query('
	SELECT  title, mod_doanswer, point_type, point_required, question_random_number,
			show_score, show_score_cat, show_doanswer,
			show_solution, show_only_status, order_type
	FROM ' . $GLOBALS['prefix_lms'] . "_test
	WHERE idTest = '" . (int) $id_test . "'"));

    list($score, $bonus_score, $date_attempt, $date_attempt_mod, $score_status) = sql_fetch_row(sql_query('
	SELECT score, bonus_score, date_attempt, date_attempt_mod, score_status
	FROM ' . $GLOBALS['prefix_lms'] . "_testtrack
	WHERE idTrack = '" . (int) $id_track . "'"));

    if ($order_type >= 2) {
        $re_visu_quest = sql_query('SELECT idQuest
		FROM ' . $GLOBALS['prefix_lms'] . "_testtrack_quest
		WHERE idTrack = '" . (int) $id_track . "' ");

        while (list($id_q) = sql_fetch_row($re_visu_quest)) {
            $quest_see[] = $id_q;
        }

        $query_question = '
		SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.idCategory
		FROM %lms_testquest AS q JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t
        ON q.type_quest = t.type_quest
		WHERE q.idTest = '" . $id_test . "' AND  q.idQuest IN (" . implode(',',$quest_see) . ')
		ORDER BY q.sequence';
    } else {
        $query_question = '
		SELECT q.idQuest, q.type_quest, t.type_file, t.type_class, q.idCategory
		FROM %lms_testquest AS q JOIN ' . $GLOBALS['prefix_lms'] . "_quest_type AS t
        ON q.type_quest = t.type_quest
		WHERE q.idTest = '" . $id_test . "'
		ORDER BY q.sequence";
    }

    $point_do = 0;
    $reQuest = sql_query($query_question);
    while (list($id_quest, $type_quest, $type_file, $type_class, $id_cat) = sql_fetch_row($reQuest)) {
        // instance question class
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);
        $quest_obj = new $type_class($id_quest);

        // check score
        if (($type_quest != 'title') && ($type_quest != 'break_page')) {
            $quest_max_score = $quest_obj->getMaxScore();
            if (isset($_POST['new_user_score'][$id_quest]) && $_POST['new_user_score'][$id_quest] != '') {
                if (!$quest_obj->setUserScore($id_track, $id_quest, $_POST['new_user_score'][$id_quest])) {
                    $quest_point_do = $quest_obj->userScore($id_track);
                } else {
                    $quest_point_do = $_POST['new_user_score'][$id_quest];
                }
            } else {
                $quest_point_do = $quest_obj->userScore($id_track);
            } // end else

            $point_do = round($point_do + $quest_point_do, 2);
            $max_score = round($max_score + $quest_max_score, 2);
        } // end if
    }
    if ($point_type != '1') {
        $save_score = $point_do;
    } else {
        $save_score = round(round($point_do / $max_score, 2) * 100, 2);
    }

    //if($score_status == 'valid') {

    $query_scores = '
	UPDATE ' . $GLOBALS['prefix_lms'] . "_testtrack
	SET score = '" . $save_score . "',
		bonus_score = '" . sanitizeData($_POST['bonus_score']) . "'
	WHERE idTest = '" . $id_test . "' AND idUser = '" . $id_user . "'";
    $re = $re && sql_query($query_scores);

    // update status in lesson
    if ($point_do >= $point_required) {
        $next_status = 'passed';
    } else {
        $next_status = 'failed';
    }

    $test_track = new Track_Test($id_track);
    $test_track->setDate(date('Y-m-d H:i:s'));
    $test_track->status = $score_status;
    $test_track->update();

    //}
}
