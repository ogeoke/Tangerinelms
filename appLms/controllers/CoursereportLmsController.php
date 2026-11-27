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

require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.json.php');
require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.field.php');

class CoursereportLmsController extends LmsController
{
    private $baseUserFieldListArray;

    private $completeFieldListArray;

    /** @var int */
    protected $idCourse;

    protected $json;

    protected $permissions;


    protected $model;

    /**
     * Audit helper for gradebook operations performed by a teacher/admin in the current course.
     */
    protected function _auditGradebook($action, $summary, $eventType, array $extra = [])
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, $extra + [
            'summary' => $summary,
            'event_type' => $eventType,
            'category' => 'gradebook',
            'resource' => \Tangerine365\lib\Audit\AuditLog::currentCourse() ?: \Tangerine365\lib\Audit\AuditLog::course($this->idCourse),
        ]);
    }

    public function init()
    {
        $this->idCourse = (int) $this->session->get('idCourse');
        if ($this->idCourse <= 0) {
            // no course selected (superadmin only; checkPerm stops everyone else): the report code below is course-scoped
            Util::jump_to('index.php?r=lms/mycourses/show');
        }
        // the grade book is a staff tool (learners have their report card in modname=gradebook): every task needs the
        // course's coursereport/view. The checks in the tasks were written checkPerm(..., true, ...) and never enforced,
        // so a learner could open it and reach the write actions (scores, final grade, activities) by URL.
        if (!checkPerm('view', true, 'coursereport')) {
            http_response_code(403);
            accessDenied();
        }

        /* @var Services_JSON json */
        $this->json = new Services_JSON();
        $this->_mvc_name = 'coursereport';
        $this->permissions = [
            'view' => true,
            'mod' => true,
        ];

        $this->baseUserFieldListArray = [
            'id' => Lang::t('_USER_ID', 'standard'),
            'userid' => Lang::t('_USERNAME', 'standard'),
            'firstname' => Lang::t('_FIRSTNAME', 'standard'),
            'lastname' => Lang::t('_LASTNAME', 'standard'),
            'email' => Lang::t('_EMAIL', 'standard'),
            'lastenter' => Lang::t('_DATE_LAST_ACCESS', 'profile'),
            'register_date' => Lang::t('_DIRECTORY_FILTER_register_date', 'admin_directory'),
        ];

        $this->completeFieldListArray = $this->baseUserFieldListArray;

        $fman = new FieldList();
        $fields = $fman->getFlatAllFields(['framework', 'lms']);

        foreach ($fields as $key => $val) {
            $this->completeFieldListArray["$key"] = $val;
        }
    }

    public function coursereport()
    {
        checkPerm('view', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');

        $view_perm = checkPerm('view', true, $this->_mvc_name);
        $view_all_perm = checkPerm('view_all', true, $this->_mvc_name);
        $mod_perm = checkPerm('mod', true, $this->_mvc_name);
        $this->model = new CoursereportLms($this->idCourse);

        // XXX: Instance management
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $test_man = new GroupTestManagement();
        $report_man = new CourseReportManager();

        // XXX: Find test from organization
        $org_tests = &$report_man->getTest();
        $tests_info = $test_man->getTestInfo($org_tests);

        $type_filter = Tangerine365\lib\Get::pReq('type_filter', DOTY_MIXED, false);

        if ($type_filter == 'false') {
            $type_filter = false;
        }

        $students = getSubscribedInfo((int) $this->idCourse, false, $type_filter, true, false, false, true);
        $score = 0;
        //apply sub admin filters, if needed
        if (!$view_all_perm) {
            //filter users
            require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.preference.php');
            $ctrlManager = new ControllerPreference();
            $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            foreach ($students as $idst => $user_course_info) {
                if (!in_array($idst, $ctrl_users)) {
                    // Elimino gli studenti non amministrati
                    unset($students[$idst]);
                }
            }
        }

        $id_students = array_keys($students);
        $students_info = $acl_man->getUsers($id_students);

        $included_test = $this->model->getSourcesId(CoursereportLms::SOURCE_OF_TEST);
        $reports_id = $this->model->getReportsId();
        $included_test_report_id = $this->model->getReportsId(CoursereportLms::SOURCE_OF_TEST);

        $tests_score = $test_man->getTestsScores($included_test, $id_students);

        $reports_scores = $report_man->getReportsScores((isset($included_test_report_id) && is_array($included_test_report_id) ? array_diff($reports_id, $included_test_report_id) : $reports_id), $id_students);

        // XXX: Calculate statistic
        $test_details = [];

        if (is_array($included_test)) {
            foreach ($tests_score as $id_test => $users_result) {
                foreach ($users_result as $id_user => $single_test) {
                    if ($single_test['score_status'] == 'valid') {
                        // max
                        if (!isset($test_details[$id_test]['max_score'])) {
                            $test_details[$id_test]['max_score'] = $single_test['score'];
                        } elseif ($single_test['score'] > $test_details[$id_test]['max_score']) {
                            $test_details[$id_test]['max_score'] = $single_test['score'];
                        }

                        // min
                        if (!isset($test_details[$id_test]['min_score'])) {
                            $test_details[$id_test]['min_score'] = $single_test['score'];
                        } elseif ($single_test['score'] < $test_details[$id_test]['min_score']) {
                            $test_details[$id_test]['min_score'] = $single_test['score'];
                        }

                        //number of valid score
                        if (!isset($test_details[$id_test]['num_result'])) {
                            $test_details[$id_test]['num_result'] = 1;
                        } else {
                            ++$test_details[$id_test]['num_result'];
                        }

                        // average
                        if (!isset($test_details[$id_test]['average'])) {
                            $test_details[$id_test]['average'] = $single_test['score'];
                        } else {
                            $test_details[$id_test]['average'] += $single_test['score'];
                        }
                    }
                }
            }
            foreach ($test_details as $id_test => $single_detail) {
                if (isset($single_detail['num_result'])) {
                    $test_details[$id_test]['average'] /= $test_details[$id_test]['num_result'];
                }
            }
            reset($test_details);
        }

        $report_details = [];
        foreach ($reports_scores as $id_report => $users_result) {
            foreach ($users_result as $id_user => $single_report) {
                if ($single_report['score_status'] == 'valid') {
                    // max
                    if (!isset($report_details[$id_report]['max_score'])) {
                        $report_details[$id_report]['max_score'] = $single_report['score'];
                    } elseif ($single_report['score'] > $report_details[$id_report]['max_score']) {
                        $report_details[$id_report]['max_score'] = $single_report['score'];
                    }

                    // min
                    if (!isset($report_details[$id_report]['min_score'])) {
                        $report_details[$id_report]['min_score'] = $single_report['score'];
                    } elseif ($single_report['score'] < $report_details[$id_report]['min_score']) {
                        $report_details[$id_report]['min_score'] = $single_report['score'];
                    }

                    //number of valid score
                    if (!isset($report_details[$id_report]['num_result'])) {
                        $report_details[$id_report]['num_result'] = 1;
                    } else {
                        ++$report_details[$id_report]['num_result'];
                    }

                    // average
                    if (!isset($report_details[$id_report]['average'])) {
                        $report_details[$id_report]['average'] = $single_report['score'];
                    } else {
                        $report_details[$id_report]['average'] += $single_report['score'];
                    }
                }
            }
        }
        foreach ($report_details as $id_report => $single_detail) {
            if (isset($single_detail['num_result'])) {
                $report_details[$id_report]['average'] /= $report_details[$id_report]['num_result'];
            }
        }

        reset($report_details);

        $total_weight = 0;

        $tests = [];
        if (!empty($students_info)) {
            $results_test = [];

            foreach ($students_info as $idst_user => $user_info) {
                foreach ($this->model->getCourseReports() as $info_report) {
                    if ($info_report->getSourceOf() != CoursereportLms::SOURCE_OF_FINAL_VOTE) {
                        switch ($info_report->getSourceOf()) {
                            case CoursereportLms::SOURCE_OF_TEST:
                                    $testObj = Learning_Test::load($info_report->getIdSource());
                                    if (isset($tests_score[$info_report->getIdSource()][$idst_user])) {
                                        $scoreStatus = $tests_score[$info_report->getIdSource()][$idst_user]['score_status'];
                                        switch ($scoreStatus) {
                                            case CoursereportLms::TEST_STATUS_NOT_COMPLETED:
                                            case CoursereportLms::TEST_STATUS_NOT_CHECKED:
                                            case CoursereportLms::TEST_STATUS_NOT_PASSED:
                                            case CoursereportLms::TEST_STATUS_PASSED:
                                                    if (!isset($test_details[$info_report->getIdSource()][$scoreStatus])) {
                                                        $test_details[$info_report->getIdSource()][$scoreStatus] = 1;
                                                    } else {
                                                        ++$test_details[$info_report->getIdSource()][$scoreStatus];
                                                    }

                                                break;
                                            case CoursereportLms::TEST_STATUS_DOING:
                                            case CoursereportLms::TEST_STATUS_VALID:
                                                    $score = $tests_score[$info_report->getIdSource()][$idst_user]['score'];

                                                    if ($score >= $info_report->getRequiredScore()) {
                                                        if (!isset($test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_PASSED])) {
                                                            $test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_PASSED] = 1;
                                                        } else {
                                                            ++$test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_PASSED];
                                                        }
                                                    } else {
                                                        if (!isset($test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_NOT_PASSED])) {
                                                            $test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_NOT_PASSED] = 1;
                                                        } else {
                                                            ++$test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_NOT_PASSED];
                                                        }
                                                    }

                                                break;
                                        }
                                    }
                                    $results_activity[] = ['id' => CoursereportLms::SOURCE_OF_TEST . '_' . $info_report->getIdSource(), 'name' => $testObj->getTitle()];
                                    if ($info_report->isUseForFinal()) {
                                        $results_test[] = $score * $info_report->getWeight();
                                    }

                                break;
                            case CoursereportLms::SOURCE_OF_SCOITEM:
                                break;
                            case CoursereportLms::SOURCE_OF_ACTIVITY:
                                    if (isset($tests_score[$info_report->getIdReport()][$idst_user])) {
                                        $scoreStatus = $tests_score[$info_report->getIdReport()][$idst_user]['score_status'];
                                        switch ($scoreStatus) {
                                            case CoursereportLms::TEST_STATUS_PASSED:
                                            case CoursereportLms::TEST_STATUS_NOT_PASSED:
                                            case CoursereportLms::TEST_STATUS_NOT_COMPLETED:
                                            case CoursereportLms::TEST_STATUS_NOT_CHECKED:
                                                    if (!isset($report_details[$info_report->getIdReport()][$scoreStatus])) {
                                                        $report_details[$info_report->getIdReport()][$scoreStatus] = 1;
                                                    } else {
                                                        ++$report_details[$info_report->getIdReport()][$scoreStatus];
                                                    }

                                                break;
                                            case CoursereportLms::TEST_STATUS_DOING:
                                            case CoursereportLms::TEST_STATUS_VALID:
                                                    $score = $tests_score[$info_report->getIdReport()][$idst_user]['score'];

                                                    if ($score >= $info_report->getRequiredScore()) {
                                                        if (!isset($report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_PASSED])) {
                                                            $report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_PASSED] = 1;
                                                        } else {
                                                            ++$report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_PASSED];
                                                        }
                                                    } else {
                                                        if (!isset($report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_NOT_PASSED])) {
                                                            $report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_NOT_PASSED] = 1;
                                                        } else {
                                                            ++$report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_NOT_PASSED];
                                                        }
                                                    }

                                                break;
                                        }
                                    }

                                break;
                            default:
                                $name = '';
                        }

                        if ($info_report->isUseForFinal()) {
                            $total_weight += $info_report->getWeight();
                        }
                    }
                }
            }

            $results_activity = [];

            foreach ($this->model->getCourseReports() as $info_report) {
                if ($info_report->getSourceOf() != CoursereportLms::SOURCE_OF_FINAL_VOTE) {
                    $passedLink = 'javascript:void(0)';
                    $passedLinkActive = false;
                    $notPassedLink = 'javascript:void(0)';
                    $notPassedLinkActive = false;
                    $notCheckedLink = 'javascript:void(0)';
                    $notCheckedLinkActive = false;

                    $chartLink = 'javascript:void(0)';
                    $chartLinkVisible = true;
                    $editLink = 'javascript:void(0)';
                    $editLinkVisible = true;
                    $trashLink = 'javascript:void(0)';
                    $trashLinkVisible = true;

                    $passed = '-';
                    $notPassed = '-';
                    $notChecked = '-';
                    $average = '-';
                    $maxScore = '-';
                    $minScore = '-';
                    $varianza = '-';

                    switch ($info_report->getSourceOf()) {
                        case CoursereportLms::SOURCE_OF_TEST:
                                $testObj = Learning_Test::load($info_report->getIdSource());
                                $type = $testObj->getObjectType();
                                $id = $info_report->getIdSource();
                                $name = $testObj->getTitle();

                                $results_activity[] = ['id' => $testObj->getObjectType() . '_' . $info_report->getIdSource(), 'name' => $name];

                                if ($mod_perm) {
                                    $chartLink = 'index.php?r=lms/coursereport/testQuestion&type_filter=' . $type_filter . '&id_test=' . $info_report->getIdSource();


                                    $editLink = 'index.php?r=lms/coursereport/testvote&type_filter=' . $type_filter . '&id_test=' . $info_report->getIdSource();
                                    $trashLinkVisible = false;
                                } elseif ($view_perm) {
                                    $chartLink = 'index.php?r=lms/coursereport/testQuestion&type_filter=' . $type_filter . '&id_test=' . $info_report->getIdSource();

                                    $trashLinkVisible = false;
                                }

                                if (isset($test_details[$info_report->getIdSource()]['passed']) || isset($test_details[$info_report->getIdSource()]['not_passed'])) {
                                    if (!isset($test_details[$info_report->getIdSource()]['passed'])) {
                                        $test_details[$info_report->getIdSource()]['passed'] = 0;
                                    }
                                    if (!isset($test_details[$info_report->getIdSource()]['not_passed'])) {
                                        $test_details[$info_report->getIdSource()]['not_passed'] = 0;
                                    }

                                    if(!isset($test_details[$id_test]['varianza'])) {
                                        $test_details[$id_test]['varianza'] = 0;
                                    }
                                    if(array_key_exists('passed', $test_details[$id_test]) && array_key_exists('not_passed', $test_details[$id_test])) {
                                        ($test_details[$id_test]['passed'] + $test_details[$id_test]['not_passed']) > 0 ? $test_details[$id_test]['varianza'] /= ($test_details[$id_test]['passed'] + $test_details[$id_test]['not_passed']) : $test_details[$id_test]['varianza'] = 0;
                                        $test_details[$id_test]['varianza'] = array_key_exists('varianza', $test_details[$id_test]) ? sqrt($test_details[$id_test]['varianza']) : 0;

                                    }
                                }

                                $passed = (isset($test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_PASSED]) ? round($test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_PASSED], 2) : '-');
                                $notPassed = (isset($test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_NOT_PASSED]) ? round($test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_NOT_PASSED], 2) : '-');
                                $notChecked = (isset($test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_NOT_CHECKED]) ? round($test_details[$info_report->getIdSource()][CoursereportLms::TEST_STATUS_NOT_CHECKED], 2) : '-');
                                $average = (isset($test_details[$info_report->getIdSource()]['average']) ? round($test_details[$info_report->getIdSource()]['average'], 2) : '-');
                                $maxScore = (isset($test_details[$info_report->getIdSource()]['max_score']) ? round($test_details[$info_report->getIdSource()]['max_score'], 2) : '-');
                                $minScore = (isset($test_details[$info_report->getIdSource()]['min_score']) ? round($test_details[$info_report->getIdSource()]['min_score'], 2) : '-');

                                $eventResult = Events::trigger('lms.test.coursereport.coursereport', ['object_test' => $testObj, 'overViewTestQuestionLink' => $chartLink]);
                                $chartLink = $eventResult['overViewTestQuestionLink'];

                            break;
                        case CoursereportLms::SOURCE_OF_SCOITEM:
                                $id = $info_report->getIdReport();
                                $name = strip_tags($info_report->getTitle());
                                $type = $info_report->getSourceOf();

                                if ($mod_perm) {
                                    //$chartLink = 'index.php?modname=coursereport&op=testQuestion&type_filter=' . $type_filter . '&id_test=' . $info_report->getIdSource();
                                    $chartLink = 'index.php?r=lms/coursereport/testQuestion&type_filter=' . $type_filter . '&id_report=' . $info_report->getIdReport();
                                    $chartLinkVisible = false;
                                    $editLink = 'index.php?r=lms/coursereport/modactivityscore&type_filter=' . $type_filter . '&id_report=' . $info_report->getIdReport() . '&source_of=' . $info_report->getSourceOf() . '&id_source=' . $info_report->getIdSource();

                                    $trashLink = 'index.php?r=lms/coursereport/delactivity&type_filter=' . $type_filter . '&id_report=' . $info_report->getIdReport();
                                }
                                // a SCORM item follows the SCORM object of the course (it is added and removed with it), so it is not deleted here: to leave it out of the final score or hide it from the learners, edit it
                                $trashLinkVisible = false;

                                $scormItem = new ScormLms($info_report->getIdSource(), false, $info_report->getRequiredScore());

                                $results_activity[] = ['id' => $info_report->getSourceOf() . '_' . $scormItem->getIdSource(), 'name' => $name];

                                $passed = $scormItem->getPassed() > 0 ? $scormItem->getPassed() : '-';
                                $notPassed = $scormItem->getNotPassed() > 0 ? $scormItem->getNotPassed() : '-';
                                $notChecked = $scormItem->getNotChecked() > 0 ? $scormItem->getNotChecked() : '-';
                                $average = $scormItem->getAverage();
                                $varianza = $scormItem->getVarianza();
                                $maxScore = $scormItem->getMaxScore();
                                $minScore = $scormItem->getMinScore();

                            break;
                        case CoursereportLms::SOURCE_OF_ACTIVITY:
                                $id = $info_report->getIdReport();
                                $name = strip_tags($info_report->getTitle());
                                $type = $info_report->getSourceOf();

                                $results_activity[] = ['id' => $info_report->getSourceOf() . '_' . $info_report->getIdSource(), 'name' => $name];

                                if ($mod_perm) {
                                    //$chartLink = 'index.php?modname=coursereport&op=testQuestion&type_filter=' . $type_filter . '&id_test=' . $info_report->getIdSource();
                                    //$chartLink = 'index.php?r=lms/coursereport/testQuestion&type_filter=' . $type_filter . '&id_test=' . $info_report->getIdSource();
                                    $chartLinkVisible = false;
                                    $editLink = 'index.php?r=lms/coursereport/modactivityscore&type_filter=' . $type_filter . '&id_report=' . $info_report->getIdReport();
                                    $trashLink = 'index.php?r=lms/coursereport/delactivity&type_filter=' . $type_filter . '&id_report=' . $info_report->getIdReport();
                                }

                                $passed = ((isset($report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_PASSED]) && $report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_PASSED] > 0) ? round($report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_PASSED], 2) : '-');
                                $notPassed = ((isset($report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_NOT_PASSED]) && $report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_NOT_PASSED] > 0) ? round($report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_NOT_PASSED], 2) : '-');
                                $notChecked = ((isset($report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_NOT_CHECKED]) && $report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_NOT_CHECKED] > 0) ? round($report_details[$info_report->getIdReport()][CoursereportLms::TEST_STATUS_NOT_CHECKED], 2) : '-');
                                $average = (isset($report_details[$info_report->getIdReport()]['average']) ? round($report_details[$info_report->getIdReport()]['average'], 2) : '-');
                                $maxScore = (isset($report_details[$info_report->getIdReport()]['max_score']) ? round($report_details[$info_report->getIdReport()]['max_score'], 2) : '-');
                                $minScore = (isset($report_details[$info_report->getIdReport()]['min_score']) ? round($report_details[$info_report->getIdReport()]['min_score'], 2) : '-');

                            break;
                        default:
                    }

                    $test = [
                        'id' => $id,
                        'idReport' => $info_report->getIdReport(),
                        'name' => $name,
                        'typeString' => $type === CoursereportLms::SOURCE_OF_SCOITEM ? 'SCORM' : ucfirst($type),
                        'type' => $type,
                        'max' => $info_report->getMaxScore(),
                        'required' => $info_report->getRequiredScore(),
                        'weight' => $info_report->getWeight(),
                        'show' => $info_report->isShowToUser(),
                        'final' => $info_report->isUseForFinal(),
                        'showInDetail' => $info_report->isShowInDetail(),
                        'passed' => [
                            'value' => $passed,
                            'link' => $passedLink,
                            'visible' => true,
                            'active' => $passedLinkActive,
                        ],
                        'not_passed' => [
                            'value' => $notPassed,
                            'link' => $notPassedLink,
                            'visible' => true,
                            'active' => $notPassedLinkActive,
                        ],
                        'not_checked' => [
                            'value' => $notChecked,
                            'link' => $notCheckedLink,
                            'visible' => true,
                            'active' => $notCheckedLinkActive,
                        ],
                        'average' => $average,
                        'max_score' => $maxScore,
                        'min_score' => $minScore,
                        'varianza' => $varianza,
                        'actions' => [
                            [
                                'icon' => 'chart-bar',
                                'link' => $chartLink,
                                'visible' => $chartLinkVisible,
                            ],
                            [
                                'icon' => 'pencil',
                                'link' => $editLink,
                                'visible' => $editLinkVisible,
                            ],
                            [
                                'icon' => 'trash-2',
                                'link' => $trashLink,
                                'visible' => $trashLinkVisible,
                            ],
                        ],
                    ];

                    $tests[] = $test;
                }
            }

            $ajaxResponse = [
                'overview' => [
                    'tests' => $tests,
                ],
            ];
        }

        $ajaxResponse['details'] = [
            'activities' => $results_activity,
        ];

        // versioned by its modification time, so browsers pick up a changed file
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/appLms/views/coursereport/js/coursereport.js?v=' . (int) @filemtime(_lms_ . '/views/coursereport/js/coursereport.js'), true, true);
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/appLms/views/coursereport/css/coursereport.css', true, true);

        $this->render('coursereport', $ajaxResponse);
    }

    /**
     * What one SCORM item adds to the final score of a learner, read from the tracking of the learner: the score the package wrote, brought to the
     * scale of the row of the grade book (the package may score from 0 to 10 while the row says 100), times the weight. An item with no score yet adds 0
     * and still counts in the highest possible final score, as a test the learner did not take does.
     * An item saved with a maximum of 0 (the way "Add SCORM results" used to save it) has no maximum of its own: the maximum the package reports is used
     * for the learner instead, as it always was.
     *
     * @return array [score, extra_max] extra_max is only used for an item whose row has no maximum
     */
    protected function scormShareOfFinal($info_report, $idUser): array
    {
        $weight = $info_report->getWeight();
        $rowMax = (float) $info_report->getMaxScore();
        $query = sql_query('SELECT score_raw, score_max FROM %lms_scorm_tracking WHERE idscorm_item = ' . (int) $info_report->getIdSource() . ' AND idUser = ' . (int) $idUser);
        $row = $query ? sql_fetch_object($query) : null;
        $raw = ($row && $row->score_raw !== null && $row->score_raw !== '') ? (float) $row->score_raw : null;
        $trackMax = $row ? (float) $row->score_max : 0.0;

        if ($rowMax > 0) {
            $score = $raw === null ? 0.0 : (($trackMax > 0 ? $raw / $trackMax * $rowMax : $raw) * $weight);

            return [$score, 0.0];
        }

        return [$raw === null ? 0.0 : $raw * $weight, $trackMax * $weight];
    }

    public function getDetailCourseReport() //ajax json
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.field.php');


        $redo_final = Tangerine365\lib\Get::pReq('redo_final', DOTY_MIXED, false);
        $round_report = Tangerine365\lib\Get::pReq('round_report', DOTY_MIXED, false);
        $round_test = Tangerine365\lib\Get::pReq('round_test', DOTY_MIXED, false);

        $currentPage = Tangerine365\lib\Get::pReq('pagination', DOTY_INT, 0);
        /**
         * Set default students limit pagination at 50.
         **/
        $paginationLimit = Tangerine365\lib\Get::pReq('limit', DOTY_INT, 50);

        if ($paginationLimit == 0) {
            $currentPage = 0;
        }

        if ($redo_final && !$round_report && !$round_test) {
            $this->redofinal();
        }

        if ($round_report && !$redo_final && !$round_test) {
            $this->roundreport($round_report);
        }

        if ($round_test && !$redo_final && !$round_report) {
            $this->roundtest($round_test);
        }

        $this->model = new CoursereportLms($this->idCourse);

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $test_man = new GroupTestManagement();
        $report_man = new CourseReportManager();

        $view_all_perm = checkPerm('view_all', true, $this->_mvc_name);
        $type_filter = Tangerine365\lib\Get::pReq('type_filter', DOTY_MIXED, false);
        $edition_filter = Tangerine365\lib\Get::pReq('edition_filter', DOTY_MIXED, false);
        $user_filter = Tangerine365\lib\Get::pReq('user_filter', DOTY_MIXED, '');

        $org_tests = $report_man->getTest();
        $tests_info = $test_man->getTestInfo($org_tests);

        if ($type_filter == 'false') {
            $type_filter = false;
        }

        if ($edition_filter == 'false') {
            $edition_filter = false;
        }

        $reportsArray = $this->model->getCourseReportsVisibleInDetail();


        $students = getSubscribedInfo((int) $this->idCourse, false, $type_filter, true, false, false, true, $user_filter, false, false, $edition_filter);

        if (!$view_all_perm) {
            //filter users
            require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.preference.php');
            $ctrlManager = new ControllerPreference();
            $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            foreach ($students as $idst => $user_course_info) {
                if (!in_array($idst, $ctrl_users)) {
                    // Elimino gli studenti non amministrati
                    unset($students[$idst]);
                }
            }
        }

        $pagesCount = ceil(count($students) / $paginationLimit);
        $nextPage = false;
        if ($currentPage + 1 < $pagesCount) {
            $nextPage = $currentPage + 1;
        }

        if ($paginationLimit > 0) {
            $offset = $currentPage * $paginationLimit;
            $length = $paginationLimit;

            $students = array_slice($students, $offset, $length, true);
        }

        $id_students = array_keys($students);
        $students_info = $acl_man->getUsers($id_students);

        $reportsArrayTest = $this->model->getReportsFilteredBySourceOf(CoursereportLms::SOURCE_OF_TEST);

        foreach ($reportsArrayTest as $reportLms) {
            $idSource = $reportLms->getIdSource();
            $idReport = $reportLms->getIdSource();
            $included_test[$idSource] = $idSource;
            $included_test_report_id[$idReport] = $idReport;
        }

        $tests_score = $test_man->getTestsScores($included_test, $id_students);

        $test_details = [];

        if (is_array($included_test)) {
            foreach ($tests_score as $id_test => $users_result) {
                foreach ($users_result as $id_user => $single_test) {
                    if ($single_test['score_status'] == 'valid') {
                        // max
                        if (!isset($test_details[$id_test]['max_score'])) {
                            $test_details[$id_test]['max_score'] = $single_test['score'];
                        } elseif ($single_test['score'] > $test_details[$id_test]['max_score']) {
                            $test_details[$id_test]['max_score'] = $single_test['score'];
                        }

                        // min
                        if (!isset($test_details[$id_test]['min_score'])) {
                            $test_details[$id_test]['min_score'] = $single_test['score'];
                        } elseif ($single_test['score'] < $test_details[$id_test]['min_score']) {
                            $test_details[$id_test]['min_score'] = $single_test['score'];
                        }

                        //number of valid score
                        if (!isset($test_details[$id_test]['num_result'])) {
                            $test_details[$id_test]['num_result'] = 1;
                        } else {
                            ++$test_details[$id_test]['num_result'];
                        }

                        // average
                        if (!isset($test_details[$id_test]['average'])) {
                            $test_details[$id_test]['average'] = $single_test['score'];
                        } else {
                            $test_details[$id_test]['average'] += $single_test['score'];
                        }
                    }
                }
            }
            foreach ($test_details as $id_test => $single_detail) {
                if (isset($single_detail['num_result'])) {
                    $test_details[$id_test]['average'] /= $test_details[$id_test]['num_result'];
                }
            }
            reset($test_details);
        }

        foreach ($reportsArray as $info_report) {
            $reports_id[] = $info_report->getIdReport();
        }
        $reports_score = $report_man->getReportsScores((isset($included_test_report_id) && is_array($included_test_report_id) ? array_diff($reports_id, $included_test_report_id) : $reports_id), $id_students);

        $results_names = [];
        $results_activity = [];
        $results_scorm_test = [];
        $students_array = [];

        if (!empty($students_info)) {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.test.php');

            foreach ($students_info as $idst_user => $user_info) {
                $user_name = ($user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
                    ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
                    : $acl_man->relativeId($user_info[ACL_INFO_USERID]));

                $student = [];
                $student['name'] = $user_name;

                $student['data'] = $tests_score;

                $fman = new FieldList();

                foreach ($this->completeFieldListArray as $key => $translate) {
                    switch ($key) {
                        case 'id':
                            $studendVal = $user_info[ACL_INFO_IDST];
                            break;
                        case 'userid':
                            $studendVal = str_replace('/', '', $user_info[ACL_INFO_USERID]);
                            break;
                        case 'firstname':
                            $studendVal = $user_info[ACL_INFO_FIRSTNAME];
                            break;
                        case 'lastname':
                            $studendVal = $user_info[ACL_INFO_LASTNAME];
                            break;
                        case 'email':
                            $studendVal = $user_info[ACL_INFO_EMAIL];
                            break;
                        case 'register_date':
                            $studendVal = $user_info[ACL_INFO_REGISTER_DATE];
                            break;
                        case 'lastenter':
                            $studendVal = isset($user_info[ACL_INFO_LASTENTER]) ? $user_info[ACL_INFO_LASTENTER] : null;
                            break;
                        default:
                            $fieldEntries = $fman->getUsersFieldEntryData($user_info[ACL_INFO_IDST], $key, true);

                            $studendVal = $fieldEntries[$user_info[0]][$key];
                            break;
                    }

                    $student[$key] = $studendVal;
                }

                $student['activities_results'] = [];
                $student['total_result'] = '-';
                $testObj=null;
                $event = [
                    'object_test' => $testObj,
                    'info_report' => $info_report,
                    'idst_user' => $idst_user,
                    'test_score' => $tests_score,
                    'values' => [],
                ];

                foreach ($reportsArray as $info_report) {
                    if ($info_report->getSourceOf() != CoursereportLms::SOURCE_OF_FINAL_VOTE) {
                        $testObj = Learning_Test::load($info_report->getIdSource());

                        $courseReportDetailValues = [];

                        switch ($info_report->getSourceOf()) {
                            case CoursereportLms::SOURCE_OF_TEST:
                                    $key = sprintf('%s_%s_%s', $info_report->getSourceOf(), $info_report->getIdSource(), $testObj->getTitle());

                                    if (!in_array($key, $results_names)) {
                                        $results_names[$key] = $testObj->getTitle();
                                    }

                                    if (isset($tests_score[$info_report->getIdSource()][$idst_user])) {
                                        switch ($tests_score[$info_report->getIdSource()][$idst_user]['score_status']) {
                                            case CoursereportLms::TEST_STATUS_NOT_COMPLETED:
                                            case CoursereportLms::TEST_STATUS_NOT_CHECKED:
                                            case CoursereportLms::TEST_STATUS_NOT_PASSED:
                                            case CoursereportLms::TEST_STATUS_PASSED:
                                                    $value = [
                                                        'icon' => '',
                                                        'showIcon' => false,
                                                        'value' => '-',
                                                        'link' => 'javascript:void(0)',
                                                        'active' => false,
                                                    ];


                                                    $courseReportDetailValues[] = $value;

                                                break;
                                            case CoursereportLms::TEST_STATUS_DOING:
                                            case CoursereportLms::TEST_STATUS_VALID:
                                                    $score = $tests_score[$info_report->getIdSource()][$idst_user]['score'];

                                                    if ($score >= $info_report->getRequiredScore()) {
                                                        if ($score == $test_details[$info_report->getIdSource()]['max_score']) {
                                                            $value = [
                                                                'icon' => 'cr_max_score',
                                                                'showIcon' => false,
                                                                'value' => $score,
                                                                'link' => 'javascript:void(0)',
                                                                'active' => false,
                                                            ];

                                                            $courseReportDetailValues[] = $value;

                                                            $value = [
                                                                'icon' => 'cr_max_score',
                                                                'showIcon' => false,
                                                                'value' => '(' . $tests_score[$info_report->getIdSource()][$idst_user]['times'] . ')',
                                                                'link' => 'index.php?r=lms/coursereport/testreport&idTest=' . $tests_score[$info_report->getIdSource()][$idst_user]['idTest'] . '&idTrack=' . $tests_score[$info_report->getIdSource()][$idst_user]['idTrack'] . '&testName=' . $testObj->getTitle() . '&studentName=' . $acl_man->relativeId($user_info[ACL_INFO_USERID]),
                                                                'active' => true,
                                                            ];

                                                            $courseReportDetailValues[] = $value;
                                                        } else {
                                                            $value = [
                                                                'icon' => 'cr_max_score',
                                                                'showIcon' => false,
                                                                'value' => $score,
                                                                'link' => 'javascript:void(0)',
                                                                'active' => false,
                                                            ];


                                                            $courseReportDetailValues[] = $value;

                                                            $value = [
                                                                'icon' => '',
                                                                'showIcon' => false,
                                                                'value' => '(' . $tests_score[$info_report->getIdSource()][$idst_user]['times'] . ')',
                                                                'link' => 'index.php?r=lms/coursereport/testreport&idTest=' . $tests_score[$info_report->getIdSource()][$idst_user]['idTest'] . '&idTrack=' . $tests_score[$info_report->getIdSource()][$idst_user]['idTrack'] . '&testName=' . $testObj->getTitle() . '&studentName=' . $acl_man->relativeId($user_info[ACL_INFO_USERID]),
                                                                'active' => true,
                                                            ];


                                                            $courseReportDetailValues[] = $value;
                                                        }
                                                    } else {
                                                        if ($score == $test_details[$id_test]['max_score']) {
                                                            $value = [
                                                                'icon' => 'cr_max_score cr_not_passed',
                                                                'showIcon' => false,
                                                                'value' => $score,
                                                                'link' => 'javascript:void(0)',
                                                                'active' => false,
                                                            ];


                                                            $courseReportDetailValues[] = $value;

                                                            $value = [
                                                                'icon' => 'cr_max_score cr_not_passed',
                                                                'showIcon' => false,
                                                                'value' => '(' . $tests_score[$info_report->getIdSource()][$idst_user]['times'] . ')',
                                                                'link' => 'index.php?r=lms/coursereport/testreport&idTest=' . $tests_score[$info_report->getIdSource()][$idst_user]['idTest'] . '&idTrack=' . $tests_score[$info_report->getIdSource()][$idst_user]['idTrack'] . '&testName=' . $testObj->getTitle() . '&studentName=' . $acl_man->relativeId($user_info[ACL_INFO_USERID]),
                                                                'active' => true,
                                                            ];


                                                            $courseReportDetailValues[] = $value;
                                                        } else {
                                                            $value = [
                                                                'icon' => 'cr_not_passed',
                                                                'showIcon' => false,
                                                                'value' => $score,
                                                                'link' => 'javascript:void(0)',
                                                                'active' => false,
                                                            ];


                                                            $courseReportDetailValues[] = $value;

                                                            $value = [
                                                                'icon' => 'cr_not_passed',
                                                                'showIcon' => false,
                                                                'value' => '(' . $tests_score[$info_report->getIdSource()][$idst_user]['times'] . ')',
                                                                'link' => 'index.php?r=lms/coursereport/testreport&idTest=' . $tests_score[$info_report->getIdSource()][$idst_user]['idTest'] . '&idTrack=' . $tests_score[$info_report->getIdSource()][$idst_user]['idTrack'] . '&testName=' . $testObj->getTitle() . '&studentName=' . $acl_man->relativeId($user_info[ACL_INFO_USERID]),
                                                                'active' => true,
                                                            ];


                                                            $courseReportDetailValues[] = $value;
                                                        }
                                                    }

                                                break;
                                            default:
                                                $value = [
                                                    'icon' => '',
                                                    'showIcon' => false,
                                                    'value' => '-',
                                                    'link' => 'javascript:void(0)',
                                                    'active' => false,
                                                ];


                                                $courseReportDetailValues[] = $value;
                                        }
                                    } else {
                                        $value = [
                                            'icon' => '',
                                            'showIcon' => false,
                                            'value' => '-',
                                            'link' => 'javascript:void(0)',
                                            'active' => false,
                                        ];


                                        $courseReportDetailValues[] = $value;
                                    }
                                    // plugins add their own per-attempt actions (e.g. a proctoring review link) to this cell
                                    $testCellEvent = Events::trigger('lms.coursereport.test.cell', [
                                        'id_test' => (int) $info_report->getIdSource(),
                                        'id_user' => (int) $idst_user,
                                        'id_track' => (int) ($tests_score[$info_report->getIdSource()][$idst_user]['idTrack'] ?? 0),
                                        'html' => '',
                                    ]);
                                    $value = [
                                        'icon' => 'proctoring-button',
                                        'showIcon' => false,
                                        'value' => $testCellEvent['html'] ?? '', // empty unless a plugin adds an action
                                        'link' => 'javascript:void(0)',
                                        'active' => false,
                                    ];
                                    $courseReportDetailValues[] = $value;

                                    $student['activities_results'][] = $courseReportDetailValues;

                                break;
                            case CoursereportLms::SOURCE_OF_SCOITEM:
                                    $scormItem = new ScormLms($info_report->getIdSource(), $idst_user);

                                    $key = sprintf('%s_%s_%s', $info_report->getSourceOf(), $info_report->getIdSource(), $info_report->getTitle());

                                    if (!in_array($key, $results_names)) {
                                        $results_names[$key] = $info_report->getTitle();
                                    }

                                    // no tracking yet (the learner has not opened the package): "-" like a test not taken, not "null"
                                    $scoreRaw = $scormItem->getScoreRaw();
                                    $value = [
                                        'icon' => 'cr_not_check',
                                        'showIcon' => false,
                                        'value' => ($scoreRaw === null || $scoreRaw === '') ? '-' : $scoreRaw,
                                        'link' => 'javascript:void(0)',
                                        'active' => false,
                                    ];


                                    $courseReportDetailValues[] = $value;

                                    $history = $scormItem->getHistory();

                                    if ($history > 0) {
                                        $value = [
                                            'icon' => 'cr_not_check',
                                            'showIcon' => false,
                                            'value' => '(' . $history . ')',
                                            'link' => 'index.php?r=lms/coursereport/scormreport&idTest=' . $scormItem->getIdTrack(),
                                            'active' => true,
                                        ];


                                        $courseReportDetailValues[] = $value;
                                    }
                                    Events::trigger('lms.coursereport.detail', $event);

                                    if(count($event['values'])) {
                                        $courseReportDetailValues = array_merge($event['values'], $courseReportDetailValues);
                                    }
                                    $student['activities_results'][] = $courseReportDetailValues;

                                break;
                            case CoursereportLms::SOURCE_OF_ACTIVITY:
                                    $key = sprintf('%s_%s_%s', $info_report->getSourceOf(), $info_report->getIdReport(), $info_report->getTitle());

                                    if (!in_array($key, $results_names)) {
                                        $results_names[$key] = $info_report->getTitle();
                                    }

                                    if (isset($reports_score[$info_report->getIdReport()][$idst_user])) {
                                        switch ($reports_score[$info_report->getIdReport()][$idst_user]['score_status']) {
                                            case CoursereportLms::TEST_STATUS_NOT_COMPLETED:
                                                    $value = [
                                                        'icon' => '',
                                                        'showIcon' => false,
                                                        'value' => '-',
                                                        'link' => 'javascript:void(0)',
                                                        'active' => false,
                                                    ];


                                                    $courseReportDetailValues[] = $value;

                                                break;
                                            case CoursereportLms::TEST_STATUS_VALID:
                                                    $score = $reports_score[$info_report->getIdReport()][$idst_user]['score'];
                                                    if ($score >= $info_report->getRequiredScore()) {
                                                        if ($score == $info_report->getMaxScore()) {
                                                            $value = [
                                                                'icon' => 'cr_max_score',
                                                                'showIcon' => false,
                                                                'value' => $score,
                                                                'link' => 'javascript:void(0)',
                                                                'active' => false,
                                                            ];


                                                            $courseReportDetailValues[] = $value;
                                                        } else {
                                                            $value = [
                                                                'icon' => '',
                                                                'showIcon' => false,
                                                                'value' => $score,
                                                                'link' => 'javascript:void(0)',
                                                                'active' => false,
                                                            ];


                                                            $courseReportDetailValues[] = $value;
                                                        }
                                                    } else {
                                                        $value = [
                                                            'icon' => 'cr_not_passed',
                                                            'showIcon' => false,
                                                            'value' => $score,
                                                            'link' => 'javascript:void(0)',
                                                            'active' => false,
                                                        ];


                                                        $courseReportDetailValues[] = $value;
                                                    }

                                                break;
                                            default:
                                                $value = [
                                                    'icon' => '',
                                                    'showIcon' => false,
                                                    'value' => '-',
                                                    'link' => 'javascript:void(0)',
                                                    'active' => false,
                                                ];


                                                $courseReportDetailValues[] = $value;
                                        }
                                    } else {
                                        $value = [
                                            'icon' => 'cr_not_passed',
                                            'showIcon' => false,
                                            'value' => '-',
                                            'link' => 'javascript:void(0)',
                                            'active' => false,
                                        ];


                                        $courseReportDetailValues[] = $value;
                                    }
                                    Events::trigger('lms.coursereport.detail', $event);

                                    if(count($event['values'])) {
                                        $courseReportDetailValues = array_merge($event['values'], $courseReportDetailValues);
                                    }
                                    $student['activities_results'][] = $courseReportDetailValues;

                                break;
                            default:
                        }
                    }
                }

                $students_array[] = $student;
            }
        }
        $info_final = $this->model->getReportsFilteredBySourceOf(CoursereportLms::SOURCE_OF_FINAL_VOTE);

        $reports = $this->model->getReportsForFinal();

        $sum_max_score = 0;
        $included_test = [];
        $other_source = [];
        $scorm_source = [];

        foreach ($reports as $info_report) {
            $sum_max_score += $info_report->getMaxScore() * $info_report->getWeight();

            switch ($info_report->getSourceOf()) {
                case CoursereportLms::SOURCE_OF_ACTIVITY:
                    $other_source[$info_report->getIdReport()] = $info_report->getIdReport();
                    break;
                case CoursereportLms::SOURCE_OF_TEST:
                    $included_test[$info_report->getIdSource()] = $info_report->getIdSource();
                    break;
                case CoursereportLms::SOURCE_OF_SCOITEM:
                    $scorm_source[$info_report->getIdSource()] = $info_report->getIdSource();
                    break;
            }
        }
        // XXX: Retrive Test score
        if (!empty($included_test)) {
            $tests_score = &$test_man->getTestsScores($included_test, $id_students);
        }

        // XXX: Retrive other score
        if (!empty($other_source)) {
            $other_score = &$report_man->getReportsScores($other_source);
        }

        $final_score = [];

        foreach ($id_students as $id_user) {
            $user_score = 0;
            $sum_max_score_scorm = 0;

            foreach ($reports as $info_report) {
                switch ($info_report->getSourceOf()) {
                    case CoursereportLms::SOURCE_OF_ACTIVITY:
                            if (isset($other_score[$info_report->getIdReport()][$id_user]) && ($other_score[$info_report->getIdReport()][$id_user]['score_status'] === CoursereportLms::TEST_STATUS_VALID)) {
                                $user_score += ($other_score[$info_report->getIdReport()][$id_user]['score'] * $info_report->getWeight());
                            }

                        break;
                    case CoursereportLms::SOURCE_OF_TEST:
                            if (isset($tests_score[$info_report->getIdSource()][$id_user]) && ($tests_score[$info_report->getIdSource()][$id_user]['score_status'] === CoursereportLms::TEST_STATUS_VALID)) {
                                $user_score += ($tests_score[$info_report->getIdSource()][$id_user]['score'] * $info_report->getWeight());
                            }

                        break;
                    case CoursereportLms::SOURCE_OF_SCOITEM:
                            [$scormScore, $scormExtraMax] = $this->scormShareOfFinal($info_report, $id_user);
                            $user_score += $scormScore;
                            $sum_max_score_scorm += $scormExtraMax;

                        break;
                }
            }

            // user final score
            if (($sum_max_score + $sum_max_score_scorm) > 0) {
                $final_score[$id_user] = round(($user_score / ($sum_max_score + $sum_max_score_scorm)) * $info_final[0]->getMaxScore(), 2);
                $sql = "
					SELECT score FROM %lms_coursereport_score
					WHERE id_user = $id_user
					AND id_report = " . $info_final[0]->getIdReport() . '
					ORDER BY date_attempt DESC LIMIT 1
				';
                $q = sql_query($sql);

                list($score) = sql_fetch_array($q);

                if (Tangerine365\lib\Get::req('round_report') || Tangerine365\lib\Get::req('redo_final') || !$score) {
                    $c = new CourseReportManager();
                    $users_scores = [$id_user => $final_score[$id_user]];
                    $c->saveReportScore($info_final[0]->getIdReport(), $users_scores, [$id_user => date('d-m-Y H:i:s')], '');
                } elseif ($score && $final_score[$id_user] != $score) {
                    $final_score[$id_user] .= ' (' . (float) $score . ')';
                }
            } else {
                $final_score[$id_user] = 0;
            }
        }

        foreach ($students_array as $k => $student) {
            if ($final_score[$student['id']] && $final_score[$student['id']] > 0) {
                $student['total_result'] = $final_score[$student['id']];

                $students_array[$k] = $student;
            }
        }

        //retrieve edition
        $query = 'SELECT * FROM %lms_course_date WHERE id_course = ' . (int) $this->idCourse;
        $res = sql_query($query);
        $arr_editions=[];

        //is there more any edition ?
        if (sql_num_rows($res) > 0) {
            $lang = Tangerine365Language::createInstance('stats', 'lms');
            $arr_editions[] = $lang->def('_FILTEREDITIONSELECTONEOPTION');

            //list of editions for the dropdown, in the format: "[code] name (date_begin - date_end)"
            while ($einfo = sql_fetch_object($res)) {
                $_label = '';
                if ($einfo->code != '') {
                    $_label .= '[' . $einfo->code . '] ';
                }
                if ($einfo->name != '') {
                    $_label .= $einfo->name;
                }
                if (($einfo->sub_start_date != '' || $einfo->sub_start_date) && ($einfo->sub_end_date != '' || $einfo->sub_end_date)) {
                    $_label .= ' (' . Format::date($einfo->sub_start_date, 'date')
                        . ' - ' . Format::date($einfo->sub_end_date, 'date') . ')';
                }
                if ($_label == '') {
                    //...
                }
                $arr_editions[$einfo->id_date] = $_label;
            }
        }

        $resposeArray = [
            'names' => $results_names,
            'details' => [
                'editions' => $arr_editions,
                'students' => $students_array,
                'redo-final' => ['idReport' => $info_final[0]->getIdReport()],
                'round-report' => ['idReport' => $info_final[0]->getIdReport()],
                'edit-final' => ['idReport' => $info_final[0]->getIdReport(), 'link' => 'index.php?r=lms/coursereport/finalvote&type_filter=&id_report=' . $info_final[0]->getIdReport()],
            ],
            'pagination' => [
                'currentPage' => $currentPage,
                'nextPage' => $nextPage,
                'currentPaginationLimit' => $paginationLimit,
                'countPages' => $pagesCount,
            ],
        ];

        echo $this->json->encode($resposeArray);
    }

    /**
     * Restituisce i campi utente.
     */
    public function getUserFieldsSelector() //array associativo
    {
        echo $this->json->encode($this->completeFieldListArray);
    }

    public function setVisibleInDetail()
    {
        $idReport = Tangerine365\lib\Get::pReq('idReport');
        $show_in_detail = Tangerine365\lib\Get::pReq('showInDetail', DOTY_INT, 0);

        $report = new ReportLms($idReport);
        $report->setShowInDetail(($show_in_detail === 1 ? true : false));

        $result = $report->updateShowInDetail();

        if (!$result) {
            $response = [
                'status' => 500,
                'error' => sql_error(),
            ];
        } else {
            $response = [
                'status' => 200,
            ];
        }

        echo $this->json->encode($response);
    }

    /**
     * The order of the lines of the grade book, as the teacher dragged them: the places (sequence) the lines had are given again in the new order, so
     * the lines that are not in the list (the final score) keep theirs.
     */
    public function saveOrder()
    {
        checkPerm('mod', true, $this->_mvc_name);
        $ids = [];
        foreach ((array) ($_POST['order'] ?? []) as $id) {
            if (is_scalar($id) && ctype_digit((string) $id)) {
                $ids[(int) $id] = (int) $id;
            }
        }
        $ids = array_values($ids);
        $ok = false;
        if ($ids) {
            $places = [];
            $result = sql_query('SELECT id_report, sequence FROM %lms_coursereport WHERE id_course = ' . (int) $this->idCourse . ' AND id_report IN (' . implode(',', $ids) . ')');
            while ($result && ($row = sql_fetch_assoc($result))) {
                $places[(int) $row['id_report']] = (int) $row['sequence'];
            }
            if (count($places) === count($ids)) {
                $sequences = array_values($places);
                sort($sequences);
                $ok = true;
                foreach ($ids as $i => $id) {
                    $ok = sql_query('UPDATE %lms_coursereport SET sequence = ' . $sequences[$i] . ' WHERE id_report = ' . $id . ' AND id_course = ' . (int) $this->idCourse) && $ok;
                }
            }
        }
        $this->_auditGradebook('Gradebook Column Moved', $ok ? 'Gradebook lines reordered' : 'Gradebook lines reorder failed', 'gradebook.reordered', [
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'context' => ['Lines' => count($ids)],
        ]);
        echo $this->json->encode(['status' => $ok ? 200 : 500]);
    }

    /**
     * Per-session token authorising a test-track deletion link (HMAC, so it cannot be computed from the visible ids).
     */
    private function deleteTrackToken($idTest, $idUser, $numberTime): string
    {
        return hash_hmac('sha256', $idTest . '_' . $idUser . '_' . $numberTime, session_id());
    }

    /** Delete button for one attempt: asks in the app's dialog, then POSTs to testdelete (see attemptDeleteScript). */
    private function attemptDeleteButton($idTest, $idUser, $numberTime, $idTrack, string $label, bool $iconOnly): string
    {
        $text = ucfirst(Lang::t('_DELETE', 'standard'));

        return '<button type="button" class="' . ($iconOnly ? 'ico-only subs_del gb-del' : 'btn btn-default gb-del') . ' js-gb-del-attempt"'
            . ' data-token="' . $this->deleteTrackToken($idTest, $idUser, $numberTime) . '" data-test="' . (int) $idTest . '" data-user="' . (int) $idUser . '"'
            . ' data-number="' . (int) $numberTime . '" data-track="' . (int) $idTrack . '" data-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '" title="' . $text . '">'
            . '<i data-lucide="trash-2" aria-hidden="true"></i><span class="' . ($iconOnly ? 'ico-label' : '') . '">' . $text . '</span></button>';
    }

    private function attemptDeleteScript(): string
    {
        return '<script>(function () {'
            . 'var token = ' . json_encode((string) Util::getSignature()) . ';'
            . 'document.addEventListener("click", function (e) {'
            . '  var b = e.target.closest(".js-gb-del-attempt"); if (!b) { return; } e.preventDefault();'
            . '  var d = b.dataset, post = function () { var f = document.createElement("form"); f.method = "post"; f.action = "index.php?r=lms/coursereport/testdelete";'
            . '    [["authentic_request", token], ["delete_track", d.token], ["id_test", d.test], ["id_user", d.user], ["number_time", d.number], ["idTrack", d.track]].forEach(function (p) {'
            . '      var i = document.createElement("input"); i.type = "hidden"; i.name = p[0]; i.value = p[1]; f.appendChild(i); });'
            . '    document.body.appendChild(f); f.submit(); };'
            . '  var text = "The attempt of " + d.label + " is deleted with its answers. This cannot be undone.";'
            . '  if (typeof window.confirmAction === "function") {'
            . '    window.confirmAction({ title: "Delete this attempt?", message: text, isDelete: true, confirmText: "Delete", onConfirm: post });'
            . '  } else if (window.confirm(text)) { post(); }'
            . '});'
            . '})();</script>';
    }

    public function testreport()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');

        checkPerm('view', false, $this->_mvc_name);
        $idTrack = (int) Tangerine365\lib\Get::gReq('idTrack', DOTY_INT, 0);
        $idTest = (int) Tangerine365\lib\Get::gReq('idTest', DOTY_INT, 0);

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');
        $query_testreport = "SELECT " . sql_get_date_format('tt.date_attempt', 'dd/MM/yyyy HH:mm') . " , tt.score, tt.idTest, t.idUser, tt.number_time
        FROM %lms_testtrack_times AS tt
        LEFT JOIN %lms_testtrack AS t ON tt.idTrack=t.idTrack
        WHERE tt.idTrack = '" . $idTrack . "' AND tt.idTest = '" . $idTest . "' ORDER BY tt.date_attempt";
        $re_testreport = sql_query($query_testreport);

        $test_man = new GroupTestManagement();
        $test_info = current($test_man->getTestInfo([$idTest]));
        $retainAnswersHistory = (bool) $test_info['retain_answers_history'];

        // names come from the database, not from the link
        $testName = trim(strip_tags((string) ($test_info['title'] ?? '')));
        $trackUser = (int) sql_fetch_row(sql_query('SELECT idUser FROM %lms_testtrack WHERE idTrack = ' . $idTrack))[0];
        $studentName = ltrim((string) \Tangerine365\lib\Tangerine365::getAclManager()->getUserName($trackUser), '/');
        $og = useNewUi();
        $back = 'index.php?r=lms/coursereport/coursereport';

        if ($og) {
            Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/appLms/views/coursereport/css/coursereport.css?v=' . (int) @filemtime(_lms_ . '/views/coursereport/css/coursereport.css'), true, true);
            $out->add(
                getContentHeader($studentName, [], 'Attempts on “' . $testName . '”.' . ($retainAnswersHistory ? ' Open one to see the answers, or delete it.' : ''),
                    [['label' => $lang->def('_COURSEREPORT', 'menu_course'), 'class' => 'btn btn-default', 'url' => $back, 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
                . (Tangerine365\lib\Get::gReq('deleted', DOTY_INT, 0) ? '<div class="alert alert-success" role="status">The attempt was deleted.</div>' : '')
                . '<div class="std_block gb-edit"><section class="og-panel gb-edit__card"><div class="table-responsive">'
            );
        } else {
            $page_title = [
                'index.php?r=coursereport/coursereport' => $lang->def('_TH_TEST_REPORT'),
                $testName,
            ];
            $out->add(
                getTitleArea($page_title, 'coursereport')
                . '<div class="std_block">'
                . getBackUi($back, Lang::t('_BACK', 'standard'))
            );
        }

        $tb = new Table(0, htmlspecialchars($testName . ' : ' . $studentName, ENT_QUOTES, 'UTF-8'));

        $tableHeaderArray = array_values(array_filter([
            'N.',
            $lang->def('_DATE'),
            $lang->def('_SCORE'),
            $retainAnswersHistory ? $lang->def('_STATISTICS') : null,
            ucfirst(Lang::t('_DELETE', 'standard')),
        ]));

        $tb->addHead($tableHeaderArray, ['min-cell', '', '']);

        $i = 1;
        while (list($date_attempt, $score, $idTest, $idUser, $number_time) = sql_fetch_row($re_testreport)) {
            $tableBodyArray = array_values(array_filter([
                $i++,
                $date_attempt,
                $score,
                $retainAnswersHistory ? '<a class="ico-only subs_chart" href="index.php?r=lms/coursereport/testreview&id_test=' . $idTest . '&id_user=' . $idUser . '&number_time=' . $number_time . '&idTrack=' . $idTrack . '"><i data-lucide="chart-column" aria-hidden="true"></i><span class="ico-label">' . $lang->def('_STATISTICS') . '</span></a>' : null,
                $this->attemptDeleteButton($idTest, $idUser, $number_time, $idTrack, $studentName . ' (attempt ' . ($i - 1) . ', ' . $date_attempt . ', score ' . $score . ')', true),
            ], function ($v) { return $v !== null; }));

            $tb->addBody($tableBodyArray);
        }

        $out->add(
            $tb->getTable()
            . ($og ? '</div></section>' : '')
            . '</div>'
            . $this->attemptDeleteScript(),
            'content'
        );
    }

    public function scormreport()
    {
        $idTest = Tangerine365\lib\Get::gReq('idTest');
        checkPerm('view', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = &$GLOBALS['page'];
        $out->setWorkingZone('content');
        $query_testreport = "SELECT " . sql_get_date_format('date_action', 'dd/MM/yyyy HH:mm') . " , score_raw
        FROM %lms_scorm_tracking_history
        WHERE idscorm_tracking = " . $idTest . ' ORDER BY date_action';
        $re_testreport = sql_query($query_testreport);

        $test_man = new GroupTestManagement();
        $test_info = &current($test_man->getTestInfo([$idTest]));
        $retainAnswersHistory = (bool) $test_info['retain_answers_history'];

        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_TH_TEST_REPORT'),
            strip_tags($testName),
        ];
        $out->add(getTitleArea($page_title, 'coursereport') . '<div class="std_block">' . getBackUi('index.php?r=lms/coursereport/coursereport', Lang::t('_BACK', 'standard')));
        $tb = new Table(0, $testName . ' : ' . $studentName);
        $tb->addHead([
            'N.',
            $lang->def('_DATE'),
            $lang->def('_SCORE'),
        ], ['min-cell', '', '']);

        $i = 1;
        while (list($date_attempt, $score) = sql_fetch_row($re_testreport)) {
            $tb->addBody([$i++, $date_attempt, $score]);
        }
        $out->add($tb->getTable() . '</div>', 'content');
    }

    public function saveTestUpdate($id_test, &$test_man)
    {
        $id_test = sanitizeInt($id_test);
        $id_course = sanitizeInt($this->idCourse);

        $weight = sanitizeInt($_POST['weight']);
        $show_to_user = sanitizeData($_POST['show_to_user']);
        $use_for_final = sanitizeData($_POST['use_for_final']);

        $max_score = null;
        if (isset($_POST['max_score']) && $_POST['max_score'] > 0) {
            $max_score = (float) sanitizeData($_POST['max_score']);
        }

        $auditOldScores = [];
        if (isset($_POST['user_score'])) {
            $auditScores = &$test_man->getTestsScores([$id_test]);
            $auditOldScores = $auditScores[$id_test] ?? [];
            unset($auditScores);
        }

        // Save report modification
        if (isset($_POST['user_score'])) {
            $query_upd_report = "
			UPDATE %lms_coursereport SET weight = '" . $weight . "',
				show_to_user = '" . $show_to_user . "',
				use_for_final = '" . $use_for_final . "'"
                . ($max_score !== null ? ", max_score = '" . $max_score . "'" : '')
                . " WHERE  id_course = '" . $id_course . "' AND id_source = '" . $id_test . "' AND source_of = '" . CoursereportLms::SOURCE_OF_TEST . "'";
            $re = sql_query($query_upd_report);

            // save user score modification
            $re = $re && $test_man->saveTestUsersScores($id_test, $_POST['user_score'], $_POST['date_attempt'], $_POST['comment']);
        } else {
            $query_upd_report = "
			UPDATE %lms_coursereport
			SET weight = '" . $weight . "',
				show_to_user = '" . $show_to_user . "',
				use_for_final = '" . $use_for_final . "'"
                . ($max_score !== null ? ", max_score = '" . $max_score . "'" : '')
                . " WHERE  id_course = '" . $id_course . "' AND id_source = '" . $id_test . "' AND source_of = '" . CoursereportLms::SOURCE_OF_TEST . "'";
            $re = sql_query($query_upd_report);
        }

        $auditChanges = [];
        if (isset($_POST['user_score']) && is_array($_POST['user_score'])) {
            $auditAcl = \Tangerine365\lib\Tangerine365::getAclManager();
            foreach ($_POST['user_score'] as $auditUser => $auditScore) {
                $auditBefore = isset($auditOldScores[$auditUser]['score']) ? $auditOldScores[$auditUser]['score'] : null;
                if (count($auditChanges) < \Tangerine365\lib\Audit\AuditLog::MAX_CHANGES && ($auditBefore === null || (float) $auditBefore != (float) $auditScore)) {
                    $auditChanges['score_' . (int) $auditUser] = [
                        'label' => 'Score of ' . ltrim((string) $auditAcl->getUserName((int) $auditUser), '/'),
                        'old' => $auditBefore === null ? '' : (string) $auditBefore,
                        'new' => (string) $auditScore,
                    ];
                }
            }
        }
        $this->_auditGradebook('Gradebook Test Update', $re ? ($auditChanges ? 'Test scores overridden in gradebook' : 'Test gradebook settings updated') : 'Test gradebook update failed', $auditChanges ? 'gradebook.score_changed' : 'gradebook.updated', [
            'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'changes' => $auditChanges,
            'context' => ['Test ID' => $id_test, 'Weight' => $weight, 'Show to user' => $show_to_user, 'Use for final score' => $use_for_final, 'Max score' => $max_score],
        ]);

        return $re;
    }

    public function testvote()
    {
        if (isset($_POST['view_answer'])) {
            $this->testreview();

            return;
        }
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        $undo = Tangerine365\lib\Get::pReq('undo', DOTY_MIXED, false);

        if ($undo) {
            Util::jump_to('index.php?r=coursereport/coursereport');
        }
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.json.php');

        // XXX: Initializaing
        $id_test = importVar('id_test', true, 0);
        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = &$GLOBALS['page'];
        $out->setWorkingZone('content');

        // XXX: Instance management
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $test_man = new GroupTestManagement();
        $report_man = new CourseReportManager();

        // XXX: Find students
        $type_filter = false;
        if (isset($_GET['type_filter']) && $_GET['type_filter'] != null) {
            $type_filter = $_GET['type_filter'];
        }

        $lev = $type_filter;
        $students = getSubscribed((int) $this->idCourse, false, $lev, true, false, false, true);
        $id_students = array_keys($students);
        $students_info = &$acl_man->getUsers($id_students);

        // XXX: Find test
        $test_info = $test_man->getTestInfo([$id_test]);

        // XXX: Write in output
        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            strip_tags($test_info[$id_test]['title']),
        ];
        $og = useNewUi();
        if ($og) {
            Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/appLms/views/coursereport/css/coursereport.css?v=' . (int) @filemtime(_lms_ . '/views/coursereport/css/coursereport.css'), true, true);
        }
        $GLOBALS['page']->add(
            ($og
                ? getContentHeader(strip_tags($test_info[$id_test]['title']), [], 'The settings of this test in the grade book, and the score of each learner.',
                    [['label' => $lang->def('_COURSEREPORT', 'menu_course'), 'class' => 'btn btn-default', 'url' => 'index.php?r=lms/coursereport/coursereport', 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
                    . '<div class="std_block gb-edit">'
                : getTitleArea($page_title, 'coursereport') . '<div class="std_block">'),
            'content'
        );
        //==========================================================================================
        // XXX: Reset track of user
        if (isset($_POST['reset_track'])) {
            $re = $this->saveTestUpdate($id_test, $test_man);
            //$id_user = reset($_POST['reset_track']);
            $resetTrack = $_POST['reset_track'] ?? [];

            $id_user = is_array($resetTrack)
                ? (int) array_key_first($resetTrack)
                : 0;

            $user_info = $acl_man->getUser($id_user, false);

            $GLOBALS['page']->add(
                Form::openForm('test_vote', 'index.php?r=lms/coursereport/testvote')
                . Form::getHidden('id_test', 'id_test', $id_test)
                . Form::getHidden('id_user', 'id_user', $id_user)
                . getDeleteUi(
                    $lang->def('_AREYOUSURE'),
                    '<span>' . $lang->def('_RESET') . ' : </span>' . strip_tags($test_info[$id_test]['title']) . '<br />'
                    . '<span>' . $lang->def('_OF_USER') . ' : </span>' . ($user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
                        ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
                        : $acl_man->relativeId($user_info[ACL_INFO_USERID])),
                    false,
                    'confirm_reset',
                    'undo_reset'
                )
                . Form::closeForm()
                . '</div>',
                'content'
            );

            return;
        }
        if (isset($_POST['confirm_reset'])) {
            $id_user = importVar('id_user', true, 0);
            $auditReset = $test_man->deleteTestTrack($id_test, $id_user);
            $this->_auditGradebook('Test Attempt Reset', $auditReset ? 'Test attempt of a learner reset' : 'Test attempt of a learner could not be reset', 'gradebook.test_reset', [
                'result' => $auditReset ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'related' => [\Tangerine365\lib\Audit\AuditLog::user($id_user)],
                'related_label' => 'User',
                'context' => ['Test ID' => $id_test, 'Test' => isset($test_info[$id_test]['title']) ? strip_tags($test_info[$id_test]['title']) : ''],
            ]);
            if ($auditReset) {
                $GLOBALS['page']->add(getResultUi($lang->def('_OPERATION_SUCCESSFUL')), 'content');
            } //($lang->def('_RESET_TRACK_SUCCESS')), 'content');
            else {
                $GLOBALS['page']->add(getErrorUi($lang->def('_OPERATION_FAILURE')), 'content');
            }
        }

        //==========================================================================================

        if (isset($_POST['save'])) {
            $re = $this->saveTestUpdate($id_test, $test_man);
            Util::jump_to('index.php?r=coursereport/coursereport&resul=' . ($re ? 'ok' : 'err'));
        }

        // retirive activity info
        $query_report = "
	SELECT id_report, title, max_score, required_score, weight, show_to_user, use_for_final, source_of, id_source
	FROM %lms_coursereport
	WHERE id_course = '" . $this->idCourse . "'
	AND source_of = '" . CoursereportLms::SOURCE_OF_TEST . "' AND id_source = '" . $id_test . "'";

        $info_report = sql_fetch_assoc(sql_query($query_report));

        $query = 'SELECT question_random_number'
            . ' FROM %lms_test'
            . " WHERE idTest = '" . $id_test . "'";

        list($question_random_number) = sql_fetch_row(sql_query($query));
        /* XXX: scores */
        $tb = new Table(0, $lang->def('_STUDENTS_VOTE'), $lang->def('_STUDENTS_VOTE'));

        $type_h = ['', 'align-center', 'align-center', 'align-center', '', 'image'];
        $cont_h = [
            $lang->def('_STUDENTS'),
            $lang->def('_SCORE'),
            $lang->def('_SHOW_ANSWER'),
            $lang->def('_DATE'),
            $lang->def('_COMMENTS'),
            $og ? '<span class="sr-only">' . $lang->def('_RESET') . '</span>' : '<img src="' . getPathImage('lms') . 'standard/delete.png" alt="' . $lang->def('_RESET') . '" title="' . $lang->def('_RESET') . '" />',
        ];
        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);

        $out->add(
            Form::openForm('test_vote', 'index.php?r=lms/coursereport/testvote')
            . Form::getHidden('id_test', 'id_test', $id_test)
        );

        $out->add(
        // main form
            ($og ? '<section class="og-panel gb-edit__card"><header class="og-panel__head"><div><h2 class="og-panel__title">Test in the grade book</h2>'
                . '<p class="og-panel__sub">How much it counts and who sees it. The scores come from the test.</p></div></header><div class="gb-edit__fields">'
                : Form::openElementSpace() . Form::getOpenFieldSet($lang->def('_TEST_INFO')))

            . Form::getLinebox(
                $lang->def('_TITLE_ACT'),
                strip_tags($test_info[$id_test]['title'])
            )
            . ($question_random_number ? Form::getTextfield($lang->def('_MAX_SCORE'), 'max_score', 'max_score', '11', $info_report['max_score']) : Form::getLinebox($lang->def('_MAX_SCORE'), $info_report['max_score']))
            . Form::getLinebox(
                $lang->def('_REQUIRED_SCORE'),
                $info_report['required_score']
            )

            . Form::getTextfield(
                $lang->def('_WEIGHT'),
                'weight',
                'weight',
                '11',
                $info_report['weight']
            )
            . Form::getDropdown(
                $lang->def('_SHOW_TO_USER'),
                'show_to_user',
                'show_to_user',
                ['true' => $lang->def('_YES'), 'false' => $lang->def('_NO')],
                $info_report['show_to_user']
            )
            . Form::getDropdown(
                $lang->def('_USE_FOR_FINAL'),
                'use_for_final',
                'use_for_final',
                ['true' => $lang->def('_YES'), 'false' => $lang->def('_NO')],
                $info_report['use_for_final']
            )
            . ($og ? '</div></section>' : Form::getCloseFieldSet() . Form::closeElementSpace())
        );

        // XXX: retrive scores
        $tests_score = &$test_man->getTestsScores([$id_test], $id_students);

        // XXX: Display user scores
        $i = 0;
        foreach ($students_info as $idst_user => $user_info){
            $user_name = ($user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
                ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
                : $acl_man->relativeId($user_info[ACL_INFO_USERID]));

            $cont = [Form::getLabel('user_score_' . $idst_user, $user_name)];

            $id_test = $info_report['id_source'];
            if (isset($tests_score[$id_test][$idst_user])) {
                switch ($tests_score[$id_test][$idst_user]['score_status']) {
                    case CoursereportLms::TEST_STATUS_NOT_COMPLETED:
                            $cont[] = '-';

                        break;
                    case CoursereportLms::TEST_STATUS_NOT_CHECKED:
                            $cont[] = '<span class="cr_not_check">' . $lang->def('_NOT_CHECKED') . '</span><br />'
                                . Form::getInputTextfield(
                                    'textfield_nowh',
                                    'user_score_' . $idst_user,
                                    'user_score[' . $idst_user . ']',
                                    $tests_score[$id_test][$idst_user]['score'],
                                    strip_tags($lang->def('_SCORE')),
                                    '8',
                                    ' tabindex="' . $i++ . '" '
                                );

                        break;
                    case CoursereportLms::TEST_STATUS_NOT_PASSED:
                    case CoursereportLms::TEST_STATUS_PASSED:
                            /*
                        $cont[] = Form::getInputDropdown(	'dropdown',
                                                                'user_score',
                                                                'user_score',
                                                                array('passed' => $lang->def('_PASSED'), 'not_passed' => $lang->def('_NOT_PASSED')),
                                                                $tests_score[$id_test][$idst_user]['score_status'],
                                                                '');
                                                                */
                            $cont[] = Form::getInputTextfield(
                                'textfield_nowh',
                                'user_score_' . $idst_user,
                                'user_score[' . $idst_user . ']',
                                $tests_score[$id_test][$idst_user]['score'],
                                strip_tags($lang->def('_SCORE')),
                                '8',
                                ' tabindex="' . $i++ . '" '
                            );

                        break;
                    case CoursereportLms::TEST_STATUS_VALID:
                            $cont[] = Form::getInputTextfield(
                                'textfield_nowh',
                                'user_score_' . $idst_user,
                                'user_score[' . $idst_user . ']',
                                $tests_score[$id_test][$idst_user]['score'],
                                strip_tags($lang->def('_SCORE')),
                                '8',
                                ' tabindex="' . $i++ . '" '
                            );

                        break;
                    default:
                        $cont[] = '-';
                }
                if ($tests_score[$id_test][$idst_user]['score_status'] != 'not_comlete') {
                    $cont[] = $og
                        ? '<button type="submit" class="btn btn-default btn-sm gb-edit__answers" id="view_anser_' . $idst_user . '" name="view_answer[' . $idst_user . ']" value="1"><i data-lucide="eye" aria-hidden="true"></i> ' . $lang->def('_SHOW_ANSWER') . '</button>'
                        : Form::getButton('view_anser_' . $idst_user, 'view_answer[' . $idst_user . ']', $lang->def('_SHOW_ANSWER'), 'button_nowh');

                    if ($chart_options->use_charts) {
                        $img = '<img src="' . getPathImage('lms') . 'standard/stats22.gif" alt="' . $lang->def('_SHOW_CHART') . '" title="' . $lang->def('_SHOW_CHART_TITLE') . '" />';
                        $url = 'index.php?r=lms/coursereport/showchart&id_test=' . (int) $id_test . '&id_user=' . (int) $idst_user . '&chart_type=' . $chart_options->selected_chart;
                        $cont[] = '<a href="' . $url . '">' . $img . '</a>';
                    }

                    $cont[] = Form::getInputDatefield(
                        'textfield_nowh',
                        'date_attempt_' . $idst_user,
                        'date_attempt[' . $idst_user . ']',
                        Format::date($tests_score[$id_test][$idst_user]['date_attempt'])
                    );

                    $cont[] = Form::getInputTextarea(
                        'comment_' . $idst_user,
                        'comment[' . $idst_user . ']',
                        $tests_score[$id_test][$idst_user]['comment'],
                        'textarea_wh_full',
                        2
                    );

                    // new UI: the reset asks in the app's dialog (script below) and posts confirm_reset itself
                    $cont[] = $og
                        ? '<button type="button" class="btn btn-default btn-sm gb-edit__reset js-gb-reset" data-user="' . (int) $idst_user . '" data-name="' . htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8') . '" title="' . $lang->def('_RESET') . '">'
                            . '<i data-lucide="rotate-ccw" aria-hidden="true"></i> ' . $lang->def('_RESET') . '</button>'
                        : '<input 	class="reset_track"
									type="image"
									src="' . getPathImage('lms') . 'standard/delete.png"
									alt="' . $lang->def('_RESET') . '"
									id="reset_track_' . $idst_user . '"
									name="reset_track[' . $idst_user . ']"
									title="' . $lang->def('_RESET') . '" />';
                }
            } else {
                $cont[] = '-'; //...
                $cont[] = '-';
                $cont[] = '-';
                $cont[] = '-';
                $cont[] = '-';
                // $cont[] = '-';
            }
            $tb->addBody($cont);
        }

        if ($og) {
            $testTitle = trim(strip_tags($test_info[$id_test]['title']));
            $out->add(
                '<section class="og-panel gb-edit__card"><header class="og-panel__head"><div><h2 class="og-panel__title">Learners\' scores</h2>'
                . '<p class="og-panel__sub">Change a score, the date or a comment, then save. Reset deletes all of a learner\'s attempts.</p></div></header>'
                . '<div class="table-responsive">' . $tb->getTable() . '</div></section>'
                . '<div class="gb-edit__actions">'
                . '<button type="submit" class="btn btn-primary" id="save" name="save" value="1">' . $lang->def('_SAVE') . '</button>'
                . '<button type="submit" class="btn btn-default" id="undo" name="undo" value="1" formnovalidate>' . $lang->def('_UNDO') . '</button>'
                . '</div>'
                . Form::closeForm()
                . '</div>'
                . '<script>(function () {'
                . 'var token = ' . json_encode((string) Util::getSignature()) . ', test = ' . (int) $id_test . ', title = ' . json_encode($testTitle, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
                . 'document.addEventListener("click", function (e) {'
                . '  var b = e.target.closest(".js-gb-reset"); if (!b) { return; } e.preventDefault();'
                . '  var post = function () { var f = document.createElement("form"); f.method = "post"; f.action = "index.php?r=lms/coursereport/testvote&id_test=" + test;'
                . '    [["authentic_request", token], ["id_test", test], ["id_user", b.dataset.user], ["confirm_reset", "1"]].forEach(function (p) {'
                . '      var i = document.createElement("input"); i.type = "hidden"; i.name = p[0]; i.value = p[1]; f.appendChild(i); });'
                . '    document.body.appendChild(f); f.submit(); };'
                . '  var text = "All the attempts of " + b.dataset.name + " on \u201c" + title + "\u201d are deleted, and the learner can take the test again. This cannot be undone.";'
                . '  if (typeof window.confirmAction === "function") {'
                . '    window.confirmAction({ title: "Reset this learner\u2019s test?", message: text, isDelete: true, confirmText: "Reset", onConfirm: post });'
                . '  } else if (window.confirm(text)) { post(); }'
                . '});'
                . '})();</script>'
            );

            return;
        }
        $out->add(
            Form::openButtonSpace()
            . Form::getButton('save_top', 'save', $lang->def('_SAVE'))
            . Form::getButton('undo_top', 'undo', $lang->def('_UNDO'))
            . Form::closeButtonSpace()

            . $tb->getTable()
            . Form::openButtonSpace()
            . Form::getButton('save', 'save', $lang->def('_SAVE'))
            . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>'
        );
    }

    public function testDetail()
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');

        $out = &$GLOBALS['page'];
        $out->setWorkingZone('content');

        $id_test = importVar('id_test', true, 0);

        $test_man = new GroupTestManagement();
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $quests = [];
        $answers = [];
        $tracks = [];

        $test_info = &$test_man->getTestInfo([$id_test]);

        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            'index.php?r=lms/coursereport/testdetail&amp;id_test=' . $id_test => $test_info[$id_test]['title'],
        ];

        $out->add(
            getTitleArea($page_title, 'coursereport')
            . '<div class="std_block">'
        );

        $query_test = 'SELECT title'
            . ' FROM %lms_test'
            . " WHERE idTest = '" . $id_test . "'";

        list($titolo_test) = sql_fetch_row(sql_query($query_test));

        $query_quest = 'SELECT idQuest, type_quest, title_quest'
            . ' FROM %lms_testquest'
            . " WHERE idTest = '" . $id_test . "'"
            . ' ORDER BY sequence';

        $result_quest = sql_query($query_quest);

        while (list($id_quest, $type_quest, $title_quest) = sql_fetch_row($result_quest)) {
            $quests[$id_quest]['idQuest'] = $id_quest;
            $quests[$id_quest]['type_quest'] = $type_quest;
            $quests[$id_quest]['title_quest'] = $title_quest;

            $query_answer = 'SELECT idAnswer, is_correct, answer'
                . ' FROM %lms_testquestanswer'
                . " WHERE idQuest = '" . $id_quest . "'"
                . ' ORDER BY sequence';

            $result_answer = sql_query($query_answer);

            while (list($id_answer, $is_correct, $answer) = sql_fetch_row($result_answer)) {
                $answers[$id_quest][$id_answer]['idAnswer'] = $id_answer;
                $answers[$id_quest][$id_answer]['is_correct'] = $is_correct;
                $answers[$id_quest][$id_answer]['answer'] = $answer;
            }
        }

        $query_track = 'SELECT idTrack'
            . ' FROM %lms_testtrack'
            . " WHERE idTest = '" . $id_test . "'";

        $result_track = sql_query($query_track);

        while (list($id_track) = sql_fetch_row($result_track)) {
            $query_track_answer = 'SELECT idQuest, idAnswer'
                . ' FROM %lms_testtrack_answer'
                . " WHERE idTrack = '" . $id_track . "'";

            $result_track_answer = sql_query($query_track_answer);

            while (list($id_quest, $id_answer) = sql_fetch_row($result_track_answer)) {
                $tracks[$id_track][$id_quest] = $id_answer;
            }
        }
    }

    public function testreview()
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        $undo = Tangerine365\lib\Get::pReq('undo_testreview', DOTY_MIXED, false);
        $id_test = importVar('id_test', true, 0);
        if ($undo) {
            Util::jump_to('index.php?r=coursereport/testvote&id_test=' . $id_test);
        }
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');

        // XXX: Initializaing
        $id_track = importVar('idTrack', true, 0);
        $number_time = importVar('number_time', true, null);

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = &$GLOBALS['page'];
        $out->setWorkingZone('content');

        // XXX: Instance management
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $test_man = new GroupTestManagement();
        $report_man = new CourseReportManager();

        // XXX: Save input if needed
        if (isset($_POST['view_answer'])) {
            $re = $this->saveTestUpdate($id_test, $test_man);
            $id_user = array_key_first($_POST['view_answer']);
        } else {
            $id_user = importVar('id_user', true, 0);
        }

        if (isset($_POST['save_new_scores'])) {
            $re = $test_man->saveReview($id_test, $id_user);
            Util::jump_to('index.php?r=lms/coursereport/testvote&amp;id_test=' . $id_test . '&result=' . ($re ? 'ok' : 'err'));
        }

        $user_name = $acl_man->getUserName($id_user);

        // XXX: Find test
        $test_info = &$test_man->getTestInfo([$id_test]);

        // XXX: Write in output
        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            'index.php?r=lms/coursereport/testvote&amp;id_test=' . $id_test => $test_info[$id_test]['title'],
            $user_name,
        ];
        if (isset($_POST['view_answer']) && useNewUi()) {
            Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/appLms/views/coursereport/css/coursereport.css?v=' . (int) @filemtime(_lms_ . '/views/coursereport/css/coursereport.css'), true, true);
            $editUrl = 'index.php?r=lms/coursereport/testvote&id_test=' . (int) $id_test;
            $out->add(
                getContentHeader(ltrim((string) $user_name, '/'), [], 'Answers on “' . trim(strip_tags($test_info[$id_test]['title'])) . '”. You can give a new score to a question or a bonus, then save.',
                    [['label' => trim(strip_tags($test_info[$id_test]['title'])), 'class' => 'btn btn-default', 'url' => $editUrl, 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
                . '<div class="std_block gb-edit">'
                . Form::openForm('test_vote', 'index.php?r=lms/coursereport/testreview')
                . Form::getHidden('id_test', 'id_test', $id_test)
                . Form::getHidden('id_user', 'id_user', $id_user)
                . '<section class="og-panel gb-edit__card gb-review">'
            );
            $test_man->editReview($id_test, $id_user, $number_time);
            $out->add(
                '</section><div class="gb-edit__actions">'
                . '<button type="submit" class="btn btn-primary" name="save_new_scores" value="1">' . $lang->def('_SAVE') . '</button>'
                . '<a class="btn btn-default" href="' . $editUrl . '">' . $lang->def('_UNDO') . '</a>'
                . '</div>'
                . Form::closeForm()
                . '</div>'
            );
        } elseif (isset($_POST['view_answer'])) {
            $out->add(
                getTitleArea($page_title, 'coursereport')
                . '<div class="std_block">'
                . Form::openForm('test_vote', 'index.php?r=lms/coursereport/testreview')
                . Form::getHidden('id_test', 'id_test', $id_test)
                . Form::getHidden('id_user', 'id_user', $id_user)
            );
            $test_man->editReview($id_test, $id_user, $number_time);
            $out->add(
                Form::openButtonSpace()
                . Form::getButton('save_new_scores', 'save_new_scores', $lang->def('_SAVE'))
                . Form::getButton('undo_testreview', 'undo_testreview', $lang->def('_UNDO'))
                . Form::closeButtonSpace()
                . Form::closeForm()
                . '</div>'
            );
        } else {
            $attemptsUrl = 'index.php?r=lms/coursereport/testreport&idTest=' . (int) $id_test . '&idTrack=' . (int) $id_track;
            if (useNewUi()) {
                Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/appLms/views/coursereport/css/coursereport.css?v=' . (int) @filemtime(_lms_ . '/views/coursereport/css/coursereport.css'), true, true);
                $out->add(
                    getContentHeader(ltrim((string) $user_name, '/'), [], 'Answers given in this attempt on “' . trim(strip_tags($test_info[$id_test]['title'])) . '”.',
                        [['label' => 'Attempts', 'class' => 'btn btn-default', 'url' => $attemptsUrl, 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
                    . '<div class="std_block gb-edit"><section class="og-panel gb-edit__card gb-review">'
                );
                $test_man->editReview($id_test, $id_user, $number_time, false);
                $out->add('</section><div class="gb-edit__actions">'
                    . $this->attemptDeleteButton($id_test, $id_user, $number_time, $id_track, ltrim((string) $user_name, '/'), false)
                    . '<a class="btn btn-default" href="' . $attemptsUrl . '">' . Lang::t('_BACK', 'standard') . '</a>'
                    . '</div></div>' . $this->attemptDeleteScript());

                return;
            }
            $out->add(
                getTitleArea($page_title, 'coursereport')
                . '<div class="std_block">'
                . Form::openForm('test_vote', $attemptsUrl)
            );
            $test_man->editReview($id_test, $id_user, $number_time, false);
            $out->add(
                Form::openButtonSpace()
                . Form::getButton('go_back', 'go_back', $lang->def('_UNDO'))
                . $this->attemptDeleteButton($id_test, $id_user, $number_time, $id_track, ltrim((string) $user_name, '/'), false)
                . Form::closeButtonSpace()
                . Form::closeForm()
                . '</div>'
                . $this->attemptDeleteScript()
            );
        }
    }

    /**
     * Mostra la view di riepilogo del test con il pulsante per l'eliminazione del test.
     */
    public function testdelete()
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');

        // XXX: Initializaing
        $id_test = importVar('id_test', true, 0);
        $id_track = importVar('idTrack', true, 0);
        $number_time = importVar('number_time', true, null);
        $delete = importVar('delete_track', false, null);
        $id_user = importVar('id_user', true, 0);

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = &$GLOBALS['page'];
        $out->setWorkingZone('content');

        $expected = $this->deleteTrackToken($id_test, $id_user, $number_time);

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_string($delete) && hash_equals($expected, $delete)) {
            $test_man = new GroupTestManagement();

            $test_man->deleteReview($id_test, $id_user, $id_track, $number_time);
            $this->_auditGradebook('Test Attempt Deletion', 'Test attempt of a learner deleted', 'gradebook.test_attempt_deleted', [
                'related' => [\Tangerine365\lib\Audit\AuditLog::user($id_user)],
                'related_label' => 'User',
                'context' => ['Test ID' => $id_test, 'Track ID' => $id_track, 'Attempt number' => $number_time],
            ]);

            Util::jump_to('index.php?r=lms/coursereport/testreport&idTest=' . $id_test . '&idTrack=' . $id_track . '&deleted=1');
        } else {
            accessDenied();
        }
    }

    public function finalvote()
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

        // XXX: Initializaing
        $id_report = sanitizeInt(importVar('id_report', true, 0));
        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = &$GLOBALS['page'];
        $out->setWorkingZone('content');

        // XXX: Instance management
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $report_man = new CourseReportManager();

        // XXX: Find students
        $type_filter = false;
        if (isset($_GET['type_filter']) && $_GET['type_filter'] != null) {
            $type_filter = $_GET['type_filter'];
        }

        $lev = $type_filter;
        $students = getSubscribed((int) $this->idCourse, false, $lev, true, false, false, true);
        $id_students = array_keys($students);
        $students_info = &$acl_man->getUsers($id_students);

        // XXX: Write in output
        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            strip_tags($lang->def('_FINAL_SCORE')),
        ];
        $out->add(
            getTitleArea($page_title, 'coursereport')
            . '<div class="std_block">'
            . Form::openForm('finalvote', 'index.php?r=lms/coursereport/finalvote&amp;type_filter=' . $type_filter)
            . Form::getHidden('id_report', 'id_report', $id_report)
        );

        // XXX: Save input if needed
        $max_score = sanitizeInt($_POST['max_score']);
        $required_score = sanitizeInt($_POST['required_score']);
        $show_to_user = sanitizeInt($_POST['show_to_user']);

        $id_course = $this->idCourse;

        if (isset($_POST['save'])) {
            // Save report modification
            $query_upd_report = "
		UPDATE %lms_coursereport
		SET max_score = '" . $max_score . "',
			required_score = '" . $required_score . "',
			show_to_user = '" . $show_to_user . "'
		WHERE  id_course = '" . $id_course . "' AND id_report = '" . $id_report . "'
			AND source_of = 'final_vote' AND id_source = '0'";
            sql_query($query_upd_report);
            // save user score modification

            $re = $report_man->saveReportScore($id_report, $_POST['user_score'], $_POST['date_attempt'], $_POST['comment']);
            Events::trigger('core.logger.activitylog', [
                'action' => "Grade Book Update",
                'details' => "Grade Book Updated: Score Assignment<br>" .
                "Course ID:  $this->idCourse<br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'other_info' => ''
            ]);
            Util::jump_to('index.php?r=coursereport/coursereport&result=' . ($re ? 'ok' : 'err'));
        }

        if (isset($_POST['save'])) {
            // retirive activity info
            //__construct($id_report, $title, $max_score, $required_score, $weight, $show_to_user, $use_for_final, $source_of, $id_source)
            $info_report = new ReportLms(null, null, importVar('max_score', true), importVar('required_score', true), importVar('weight', true), importVar('show_to_user', false, 'true'), null, 'final_vote', importVar('max_score', true));
        } else {
            // retirive activity info

            $info_report = CoursereportLms::getReportFinalScore($this->idCourse);
        }

        $out->add(
        // main form
            Form::openElementSpace()
            . Form::getOpenFieldSet($lang->def('_TEST_INFO'))

            . Form::getLinebox(
                $lang->def('_TITLE_ACT'),
                $lang->def('_FINAL_SCORE')
            )
            . Form::getTextfield(
                $lang->def('_MAX_SCORE'),
                'max_score',
                'max_score',
                '11',
                $info_report->getMaxScore()
            )
            . Form::getTextfield(
                $lang->def('_REQUIRED_SCORE'),
                'required_score',
                'required_score',
                '11',
                $info_report->getRequiredScore()
            )
            . Form::getDropdown(
                $lang->def('_SHOW_TO_USER'),
                'show_to_user',
                'show_to_user',
                ['true' => $lang->def('_YES'), 'false' => $lang->def('_NO')],
                $info_report->isShowToUserToString()
            )
            . Form::getCloseFieldSet()
            . Form::closeElementSpace()
        );

        /* XXX: scores */
        $tb = new Table(0, $lang->def('_STUDENTS_VOTE'), $lang->def('_STUDENTS_VOTE'));
        $type_h = ['', 'align-center', 'align-center', 'align-center', ''];
        $cont_h = [
            $lang->def('_STUDENTS'),
            $lang->def('_SCORE'),
            $lang->def('_DATE'),
            $lang->def('_COMMENTS'),
        ];
        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);

        // XXX: retrive scores
        $report_score = &$report_man->getReportsScores([$id_report]);

        // XXX: Display user scores
        $i = 0;
        foreach ($students_info as $idst_user => $user_info){
            $user_name = ($user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
                ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
                : $acl_man->relativeId($user_info[ACL_INFO_USERID]));
            $cont = [Form::getLabel('user_score_' . $idst_user, $user_name)];

            $cont[] = Form::getInputTextfield(
                'textfield_nowh',
                'user_score_' . $idst_user,
                'user_score[' . $idst_user . ']',
                (isset($report_score[$id_report][$idst_user]['score'])
                    ? $report_score[$id_report][$idst_user]['score'] : ''),
                strip_tags($lang->def('_SCORE')),
                '8',
                ' tabindex="' . $i++ . '" '
            );
            $cont[] = Form::getInputDatefield(
                'textfield_nowh',
                'date_attempt_' . $idst_user,
                'date_attempt[' . $idst_user . ']',
                Format::date(
                    (isset($report_score[$id_report][$idst_user]['date_attempt'])
                        ? $report_score[$id_report][$idst_user]['date_attempt'] : ''),
                    'date'
                )
            );
            $cont[] = Form::getInputTextarea(
                'comment_' . $idst_user,
                'comment[' . $idst_user . ']',
                (isset($report_score[$id_report][$idst_user]['comment'])
                    ? $report_score[$id_report][$idst_user]['comment'] : ''),
                'textarea_wh_full',
                2
            );

            $tb->addBody($cont);
        }

        $out->add(
            Form::openButtonSpace()
            . Form::getButton('save', 'save', $lang->def('_SAVE'))
            . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
            . Form::closeButtonSpace()

            . $tb->getTable()
            . Form::openButtonSpace()
            . Form::getButton('save', 'save', $lang->def('_SAVE'))
            . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>'
        );
    }

    public function roundtest($id_test)
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

        // XXX: Initializaing
        //$id_test = importVar('id_test', true, 0);
        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        // XXX: Instance management
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $test_man = new GroupTestManagement();
        $report_man = new CourseReportManager();

        // XXX: Find test from organization
        $re = $test_man->roundTestScore($id_test);
        $this->_auditGradebook('Gradebook Scores Rounded', $re ? 'Test scores rounded' : 'Test scores rounding failed', 'gradebook.scores_rounded', [
            'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'context' => ['Test ID' => $id_test],
        ]);

        //Util::jump_to('index.php?r=coursereport/coursereport&amp;result=' . ($re ? 'ok' : 'err'));
    }

    public function roundreport($idReport)
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

        // XXX: Instance management
        $report_man = new CourseReportManager();

        // XXX: Find test from organization
        $re = $report_man->roundReportScore($idReport);
        $this->_auditGradebook('Gradebook Scores Rounded', $re ? 'Report scores rounded' : 'Report scores rounding failed', 'gradebook.scores_rounded', [
            'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'context' => ['Report ID' => $idReport],
        ]);

        //Util::jump_to('index.php?r=coursereport/coursereport&amp;result=' . ($re ? 'ok' : 'err'));
    }

    /**
     *    final_score =.
     *
     *    sum( (score[n] * weight[n]) / total_weigth )
     *    ----------------------------------------------------  * final_max_score
     *    sum( (max_score[n] * weight[n]) / total_weigth )
     *
     * equal to :
     *    sum( score[n] * weight[n] )
     *    --------------------------------  * final_max_score
     *    sum( max_score[n] * weight[n] )
     */
    public function redofinal()
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

        // XXX: Initializaing
        $lang = Tangerine365Language::createInstance('coursereport', 'lms');

        // XXX: Instance management
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $test_man = new GroupTestManagement();
        $report_man = new CourseReportManager();

        // XXX: Find students
        $id_students = &$report_man->getStudentId();

        // XXX: retrive info about the final score

        $courseReportLms = new CoursereportLms($this->idCourse);

        $info_final = $courseReportLms->getReportsFilteredBySourceOf(CoursereportLms::SOURCE_OF_FINAL_VOTE);

        // XXX: Retrive all reports (test and so), and set it

        $reports = $courseReportLms->getReportsForFinal();

        $sum_max_score = 0;
        $included_test = [];
        $other_source = [];

        foreach ($reports as $info_report) {
            $sum_max_score += $info_report->getMaxScore() * $info_report->getWeight();

            switch ($info_report->getSourceOf()) {
                case CoursereportLms::SOURCE_OF_ACTIVITY:
                    $other_source[$info_report->getIdReport()] = $info_report->getIdReport();
                    break;
                case CoursereportLms::SOURCE_OF_TEST:
                    $included_test[$info_report->getIdSource()] = $info_report->getIdSource();
                    break;
                default:
                    break;
            }
        }
        // XXX: Retrive Test score
        if (!empty($included_test)) {
            $tests_score = &$test_man->getTestsScores($included_test, $id_students);
        }

        // XXX: Retrive other score
        if (!empty($other_source)) {
            $other_score = &$report_man->getReportsScores($other_source);
        }

        $final_score = [];
        foreach ($id_students as $id_user) {
            $user_score = 0;
            $sum_max_score_scorm = 0;
            foreach ($reports as $info_report) {
                switch ($info_report->getSourceOf()) {
                    case CoursereportLms::SOURCE_OF_ACTIVITY:
                            if (isset($other_score[$info_report->getIdReport()][$id_user]) && ($other_score[$info_report->getIdReport()][$id_user]['score_status'] == 'valid')) {
                                $user_score += ($other_score[$info_report->getIdReport()][$id_user]['score'] * $info_report->getWeight());
                            } else {
                                $user_score += 0;
                            }

                        break;
                    case CoursereportLms::SOURCE_OF_TEST:
                            if (isset($tests_score[$info_report->getIdSource()][$id_user]) && ($tests_score[$info_report->getIdSource()][$id_user]['score_status'] == 'valid')) {
                                $user_score += ($tests_score[$info_report->getIdSource()][$id_user]['score'] * $info_report->getWeight());
                            } else {
                                $user_score += 0;
                            }

                        break;
                    case CoursereportLms::SOURCE_OF_SCOITEM:
                            [$scormScore, $scormExtraMax] = $this->scormShareOfFinal($info_report, $id_user);
                            $user_score += $scormScore;
                            $sum_max_score_scorm += $scormExtraMax;

                        break;
                    default:
                        break;
                }
            }

            // user final score
            if (($sum_max_score + $sum_max_score_scorm) != 0) {
                $final_score[$id_user] = round(($user_score / ($sum_max_score + $sum_max_score_scorm)) * $info_final[0]->getMaxScore(), 2);
            } else {
                $final_score[$id_user] = 0;
            }
        }
        // Save final scores
        $exists_final = [];
        $query_final_score = "SELECT id_user
	                          FROM %lms_coursereport_score
	                          WHERE id_report = '" . $info_final['id_report'] . "'";

        $re_final = sql_query($query_final_score);
        foreach ($re_final as $item) {
            $exists_final[$item['id_user']] = $item['id_user'];
        }

        $re = true;
        foreach ($final_score as $user => $score) {
            if (isset($exists_final[$user])) {
                $query_scores = "
                    UPDATE %lms_coursereport_score
                    SET score = '" . $score . "',
                        date_attempt = '" . date('Y-m-d H:i:s') . "'
                    WHERE id_report = '" . $info_final['id_report'] . "' AND id_user = '" . $user . "'";
                $re = $re && sql_query($query_scores);
            } else {
                $query_scores = "
                INSERT INTO  %lms_coursereport_score
                ( id_report, id_user, score, date_attempt ) VALUES (
                    '" . $info_final['id_report'] . "',
                    '" . $user . "',
                    '" . $score . "',
                    '" . date('Y-m-d H:i:s') . "' )";
                $re = $re && sql_query($query_scores);
            }
        }

        $this->_auditGradebook('Gradebook Final Score Recalculation', $re ? 'Final scores recalculated' : 'Final scores recalculation failed', 'gradebook.final_recalculated', [
            'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'context' => ['Users' => count($final_score)],
        ]);
    }

    public function addscorm()
    {
        $this->modscorm();
    }

    public function modscorm()
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

        // XXX: Initializaing
        $id_report = Tangerine365\lib\Get::req('id_report', DOTY_INT, 0);
        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        // XXX: undo
        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=coursereport/coursereport');
        }

        // XXX: Retrive all colums (test and so), and set it
        if ($id_report == 0) {
            $info_report = new ReportLms(importVar('id_report', true, null), importVar('title'), importVar('max_score', true), importVar('required_score', true), importVar('weight', true), importVar('show_to_user', true, true), importVar('use_for_final', true, true), '', 0);
        } elseif (!isset($_POST['save'])) {
            $this->model = new CoursereportLms($this->idCourse, $id_report, 'activity', '0');

            $info_report = $this->model->getCourseReports()[0];
        }

        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            strip_tags($lang->def('_ADD_ACTIVITY')),
        ];
        $out->add(
            getTitleArea($page_title, 'coursereport')
            . '<div class="std_block">'

            . getBackUi('index.php?r=coursereport/coursereport', $lang->def('_BACK'))
        );
        // XXX: Save input if needed
        if (isset($_POST['save']) && is_numeric($_POST['id_source'])) {
            $report_man = new CourseReportManager();
            // check input
            if ($_POST['titolo'] == '') {
                $_POST['titolo'] = $lang->def('_NOTITLE');
            }
            //MODIFICHE NUOVISSIMISSIME
            $id_source = isset($_POST['id_source']) ? sanitizeInt($_POST['id_source']) : 0;

            $query_report = "
            SELECT *
            FROM %lms_scorm_items
            WHERE idscorm_item = '" . $id_source . "'
            ";


            //echo $query_report;
            $risultato = sql_query($query_report);
            $titolo2 = sql_fetch_assoc($risultato);
            $titolo = sanitizeData($_POST['titolo']);

            // if module title is equals to main title don't append it
            if ($titolo2 && $titolo2['title'] != $titolo) {
                $titolo .= ' - ' . sanitizeData($titolo2['title']);
            }

            $_POST['title'] = $titolo;
            $re_check = $report_man->checkActivityData($_POST);

            if (!$re_check['error']) {
                $weight         = sanitizeInt($_POST['weight']);
                $show_to_user   = sanitizeInt($_POST['show_to_user']);
                $use_for_final  = sanitizeInt($_POST['use_for_final']);
                $source_of      = sanitizeInt($_POST['source_of']);
                $id_course      = sanitizeInt($this->idCourse);

                if ($id_report == 0) {
                    $numero = $report_man->getNextSequence();
                    $query_ins_report = "
				INSERT INTO %lms_coursereport
				( id_course, title, max_score, required_score, weight, show_to_user, use_for_final, source_of, id_source, sequence ) VALUES (
					'" . $id_course . "',
					'" . $titolo . "',
					'0',
					'0',
					'" . $weight . "',
					'" . $show_to_user . "',
					'" . $use_for_final . "',
					'" . $source_of . "',
					'" . $id_source . "',
					'" . $numero . "'
				)";
                    Events::trigger('core.logger.activitylog', [
                        'action' => "Grade Book Creation",
                        'details' => "Grade Book Created: Add Scorm Result<br>" .
                            "Course ID:  $id_course<br>".
                            "Scorm Item: ".$titolo." <br>",
                        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                        'other_info' => ''
                    ]);
                    $re = sql_query($query_ins_report);
                } else {
                    $query_upd_report = "
				UPDATE %lms_coursereport
				SET title = '" . $titolo . "',
					weight = '" . $weight . "',
					max_score = '0',
					required_score = '0',
					use_for_final = '" . $use_for_final . "',
					show_to_user = '" . $show_to_user . "'
				WHERE id_course = '" . $id_course . "' AND id_report = '" . $id_report . "'";
                    $re = sql_query($query_upd_report);
                    Events::trigger('core.logger.activitylog', [
                        'action' => "Grade Book Update",
                        'details' => "Grade Book Updated: Update Scorm Result <br>" .
                            "Course ID:  ".$id_course."<br>".
                            "Scorm Item: ".$titolo." <br>",
                        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                        'other_info' => ''
                    ]);
                }
                Util::jump_to('index.php?r=coursereport/coursereport&result=' . ($re ? 'ok' : 'err'));
            } else {
                $out->add(getErrorUi($re_check['message']));
            }
        }

        if (isset($_POST['filtra'])) {
            if ($_POST['source_of'] === 'scoitem' && is_numeric($_POST['title'])) {
                $id_org = sanitizeInt($_POST['title']);
                //richiesto lo scorm item
                $query_report = "SELECT  title FROM %lms_organization
								WHERE objectType='scormorg' AND idResource=" . $id_org;

                $risultato = sql_query($query_report);
                $row = sql_fetch_assoc($risultato);
                $titolo = $row ? sanitizeData($row['title']) : '';

                $array_scorm = [];

                $query_report = "
                    SELECT  *
                    FROM %lms_scorm_items
                    WHERE idscorm_organization= $id_org
                    ORDER BY idscorm_item
                ";
                //echo $query_report;
                $risultato = sql_query($query_report);
                while ($scorm = sql_fetch_assoc($risultato)) {
                    $array_scorm[$scorm['idscorm_item']] = $scorm['title'];
                }

                $out->add(
                    Form::openForm('addscorm', 'index.php?r=lms/coursereport/addscorm')
                    . Form::openElementSpace()
                    . Form::getHidden('id_report', 'id_report', $id_report)
                    . Form::getDropdown(
                        $lang->def('_SCORM_ITEM'),
                        'id_source',
                        'id_source',
                        $array_scorm,
                        $info_report->getIdSource()
                    )

                    . Form::getTextfield(
                        $lang->def('_WEIGHT'),
                        'weight',
                        'weight',
                        '11',
                        $info_report->getWeight()
                    )
                    . Form::getDropdown(
                        $lang->def('_SHOW_TO_USER'),
                        'show_to_user',
                        'show_to_user',
                        ['true' => $lang->def('_YES'), 'false' => $lang->def('_NO')],
                        $info_report->isShowToUserToString()
                    )
                    . Form::getDropdown(
                        $lang->def('_USE_FOR_FINAL'),
                        'use_for_final',
                        'use_for_final',
                        ['true' => $lang->def('_YES'), 'false' => $lang->def('_NO')],
                        $info_report->isUseForFinalToString()
                    )
                    . Form::getHidden('title', 'title', $_POST['title'])
                    . Form::getHidden('source_of', 'source_of', $_POST['source_of'])
                    . Form::getHidden('titolo', 'titolo', $titolo)
                    . Form::closeElementSpace()
                    . Form::openButtonSpace()
                    . Form::getButton('save', 'save', $lang->def('_SAVE'))
                    . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
                    . Form::closeButtonSpace()
                    . Form::closeForm()
                    . '</div>'
                );
            }
        }
        // XXX: Write in output
        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            strip_tags($lang->def('_ADD_ACTIVITY')),
        ];

        if (!isset($_POST['filtra'])) {
            $query_report = 'SELECT  idResource,title FROM ' . $GLOBALS['prefix_lms'] . "_organization
			WHERE objectType='scormorg' AND idCourse=" . $this->idCourse;

            $risultato = sql_query($query_report);
            while ($scorm = sql_fetch_assoc($risultato)) {
                $array_scorm[$scorm['idResource']] = $scorm['title'];
            }

            $out->add(
                Form::openForm('addscorm', 'index.php?r=lms/coursereport/addscorm')
                . Form::openElementSpace()
                . Form::getHidden('id_report', 'id_report', $id_report)
                . Form::getDropdown(
                    $lang->def('_TITLE'),
                    'title',
                    'title',
                    $array_scorm,
                    $info_report->getTitle()
                )

                . Form::getRadioSet(
                    $lang->def('_SCORE'),
                    'source_of',
                    'source_of',
                    ['Scorm Item' => 'scoitem'], //,  "Somma" => 'scormorg_sum', "Media"  =>'scormorg_avg'),
                    'scoitem'
                )

                . Form::closeElementSpace()
                . Form::openButtonSpace()
                . Form::getButton('filtra', 'filtra', $lang->def('_SAVE'))
                . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
                . Form::closeButtonSpace()
                . Form::closeForm()
                . '</div>'
            );
        }
    }

    public function addactivity()
    {
        $this->modactivity();
    }

    public function modactivity()
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        $undo = Tangerine365\lib\Get::pReq('undo', DOTY_MIXED, false);

        if ($undo) {
            Util::jump_to('index.php?r=coursereport/coursereport');
        }
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

        // XXX: Initializaing
        $id_report = importVar('id_report', true, 0);
        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        // XXX: undo
        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=coursereport/coursereport');
        }

        // XXX: Retrive all colums (test and so), and set it

        if ($id_report == 0) {
            $info_report = new ReportLms(importVar('id_report', true, null), importVar('title'), importVar('max_score', true), importVar('required_score', true), importVar('weight', true), importVar('show_to_user', true, true), importVar('use_for_final', true, true), '', 0);
        } elseif (!isset($_POST['save'])) {
            $this->model = new CoursereportLms($this->idCourse, $id_report, 'activity', '0');

            $info_report = $this->model->getCourseReports()[0];
        }

        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            strip_tags($lang->def('_ADD_ACTIVITY')),
        ];
        $out->add(
            getTitleArea($page_title, 'coursereport')
            . '<div class="std_block">'
            . getBackUi('index.php?r=coursereport/coursereport', $lang->def('_BACK'))
        );
        // XXX: Save input if needed
        if (isset($_POST['save'])) {
            $report_man = new CourseReportManager();
            // check input
            if ($_POST['title'] == '') {
                $_POST['title'] = $lang->def('_NOTITLE');
            }

            $re_check = $report_man->checkActivityData($_POST);
            if (!$re_check['error']) {
                if ($id_report == 0) {
                    $re = $report_man->addActivity($this->idCourse, $_POST);
                } else {
                    $re = $report_man->updateActivity($id_report, $this->idCourse, $_POST);
                }
                Events::trigger('core.logger.activitylog', [
                    'action' => "Grade Book Creation",
                    'details' => "Grade Book Created: Add New Activity <br>" .
                        "Course ID:  $this->idCourse<br>".
                        "Activity Name: ".$_POST['title']." <br>",
                    'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                    'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                    'other_info' => ''
                ]);
                Util::jump_to('index.php?r=coursereport/coursereport&result=' . ($re ? 'ok' : 'err'));
            } else {
                $out->add(getErrorUi($re_check['message']));
            }
        }

        // XXX: Write in output
        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            strip_tags($lang->def('_ADD_ACTIVITY')),
        ];
        $out->add(
            Form::openForm('addactivity', 'index.php?r=lms/coursereport/addactivity')
            . Form::openElementSpace()
            . Form::getHidden('id_report', 'id_report', $id_report)
            . Form::getTextfield(
                $lang->def('_TITLE_ACT'),
                'title',
                'title',
                '255',
                $info_report->getTitle()
            )
            . Form::getTextfield(
                $lang->def('_MAX_SCORE'),
                'max_score',
                'max_score',
                '11',
                $info_report->getMaxScore()
            )
            . Form::getTextfield(
                $lang->def('_REQUIRED_SCORE'),
                'required_score',
                'required_score',
                '11',
                $info_report->getRequiredScore()
            )
            . Form::getTextfield(
                $lang->def('_WEIGHT'),
                'weight',
                'weight',
                '11',
                $info_report->getWeight()
            )
            . Form::getDropdown(
                $lang->def('_SHOW_TO_USER'),
                'show_to_user',
                'show_to_user',
                ['true' => $lang->def('_YES'), 'false' => $lang->def('_NO')],
                $info_report->isShowToUserToString()
            )
            . Form::getDropdown(
                $lang->def('_USE_FOR_FINAL'),
                'use_for_final',
                'use_for_final',
                ['true' => $lang->def('_YES'), 'false' => $lang->def('_NO')],
                $info_report->isUseForFinalToString()
            )
            . Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('save', 'save', $lang->def('_SAVE'))
            . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>'
        );
    }

    public function modactivityscore()
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        $undo = Tangerine365\lib\Get::pReq('undo', DOTY_MIXED, false);

        if ($undo) {
            Util::jump_to('index.php?r=coursereport/coursereport');
        }
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

        // XXX: Initializaing
        $id_report = importVar('id_report', true, 0);
        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        // XXX: Instance management
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $report_man = new CourseReportManager();

        // XXX: Find users
        $type_filter = false;
        if (isset($_GET['type_filter']) && $_GET['type_filter'] != null) {
            $type_filter = $_GET['type_filter'];
        }

        $lev = $type_filter;
        $students = getSubscribed((int) $this->idCourse, false, $lev, true, false, false, true);
        $id_students = array_keys($students);
        $students_info = &$acl_man->getUsers($id_students);

        if (isset($_POST['save'])) {
            $info_report = new ReportLms(importVar('id_report', true, null), importVar('title'), importVar('max_score', true), importVar('required_score', true), importVar('weight', true), importVar('show_to_user', true, true), importVar('use_for_final', true, true), '', 0);
        } else {
            $this->model = new CoursereportLms($this->idCourse, $id_report, ['activity', 'scoitem']);

            $info_report = $this->model->getCourseReports()[0];

            $report_score = &$report_man->getReportsScores($info_report->getIdReport());
        }

        // XXX: Write in output
        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            strip_tags($info_report->getTitle()),
        ];
        $out->add(
            getTitleArea($page_title, 'coursereport')
            . '<div class="std_block">'
            . Form::openForm('activity', 'index.php?r=lms/coursereport/modactivityscore')
        );

        // XXX: Save input if needed
        if (isset($_POST['save'])) {
            if ($_POST['title'] == '') {
                $_POST['title'] = $lang->def('_NOTITLE');
            }
            $re_check = $report_man->checkActivityData($_POST);
            if (!$re_check['error']) {
                if (!$report_man->updateActivity($id_report, $this->idCourse, $info_report)) {
                    $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                } else {
                    // save user score modification
                    $query_upd_report = "
				UPDATE %lms_coursereport
				SET weight = '" . $info_report->getWeight() . "',
					use_for_final = '" . $info_report->isUseForFinalToString() . "',
					show_to_user = '" . $info_report->isShowToUserToString() . "'
				WHERE id_course = '" . $this->idCourse . "' AND id_report = '" . $id_report . "'";
                    $re = sql_query($query_upd_report);

                    $response = $report_man->saveReportScore($id_report, $_POST['user_score'], $_POST['date_attempt'], $_POST['comment']);
                    Events::trigger('core.logger.activitylog', [
                        'action' => "Grade Book Update",
                        'details' => "Grade Book Updated: Update Activity<br>" .
                            "Course ID:  " . sanitizeInt($this->idCourse) . "<br>".
                            "Activity Name: " . sanitizeData($_POST['title']) . " <br>",
                        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                        'other_info' => ''
                    ]);
                    Util::jump_to('index.php?r=coursereport/coursereport&result=' . ($response ? 'ok' : 'err'));
                }

            } else {
                $out->add(getErrorUi($re_check['message']));
            }
        }

        // main form
        $out->add(
            Form::openElementSpace()
            . Form::getOpenFieldSet($lang->def('_ACTIVITY_INFO'))
            . Form::getHidden('id_report', 'id_report', $id_report)
            . Form::getHidden('id_source', 'id_source', $info_report->getIdSource())
            . Form::getHidden('source_of', 'source_of', $info_report->getSourceOf())
        );
        // for scorm object changing title, maxScore and requiredScore is not allowed
        switch ($info_report->getSourceOf()) {
            case 'scoitem':
                $out->add(
                    Form::getLinebox(
                        $lang->def('_TITLE_ACT'),
                        strip_tags($info_report->getTitle())
                    )
                    . Form::getLinebox(
                        $lang->def('_MAX_SCORE'),
                        strip_tags($info_report->getMaxScore())
                    )
                    . Form::getLinebox(
                        $lang->def('_REQUIRED_SCORE'),
                        strip_tags($info_report->getRequiredScore())
                    )
                );
                break;
            case 'activity':
                $out->add(
                    Form::getTextfield(
                        $lang->def('_TITLE_ACT'),
                        'title',
                        'title',
                        '255',
                        $info_report->getTitle()
                    )
                    . Form::getTextfield(
                        $lang->def('_MAX_SCORE'),
                        'max_score',
                        'max_score',
                        '11',
                        $info_report->getMaxScore()
                    )
                    . Form::getTextfield(
                        $lang->def('_REQUIRED_SCORE'),
                        'required_score',
                        'required_score',
                        '11',
                        $info_report->getRequiredScore()
                    )
                );
                break;
        }
        $out->add(
            Form::getTextfield(
                $lang->def('_WEIGHT'),
                'weight',
                'weight',
                '11',
                $info_report->getWeight()
            )
            . Form::getDropdown(
                $lang->def('_SHOW_TO_USER'),
                'show_to_user',
                'show_to_user',
                ['true' => $lang->def('_YES'), 'false' => $lang->def('_NO')],
                $info_report->isShowToUser()
            )
            . Form::getDropdown(
                $lang->def('_USE_FOR_FINAL'),
                'use_for_final',
                'use_for_final',
                ['true' => $lang->def('_YES'), 'false' => $lang->def('_NO')],
                $info_report->isUseForFinal()
            )
            . Form::getCloseFieldSet()
            . Form::closeElementSpace()
        );

        if ($info_report->getSourceOf() != 'scoitem') {
            /* XXX: scores */
            $tb = new Table(0, $lang->def('_STUDENTS_VOTE'), $lang->def('_STUDENTS_VOTE'));
            $type_h = ['', 'align-center', 'align-center', ''];
            $tb->setColsStyle($type_h);
            $cont_h = [
                $lang->def('_STUDENTS'),
                $lang->def('_SCORE'),
                $lang->def('_DATE'),
                $lang->def('_COMMENTS'),
            ];
            $tb->addHead($cont_h);

            // XXX: Display user scores
            $i = 0;
            foreach ($students_info as $idst_user => $user_info ) {
                $user_name = ($user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
                    ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
                    : $acl_man->relativeId($user_info[ACL_INFO_USERID]));
                $cont = [Form::getLabel('user_score_' . $idst_user, $user_name)];

                $cont[] = Form::getInputTextfield(
                    'textfield_nowh',
                    'user_score_' . $idst_user,
                    'user_score[' . $idst_user . ']',
                    (isset($report_score[$id_report][$idst_user]['score'])
                        ? $report_score[$id_report][$idst_user]['score']
                        : (isset($_POST['user_score'][$idst_user]) ? $_POST['user_score'][$idst_user] : '')),
                    strip_tags($lang->def('_SCORE')),
                    '8',
                    ' tabindex="' . $i++ . '" '
                );
                $cont[] = Form::getInputDatefield(
                    'textfield_nowh',
                    'date_attempt_' . $idst_user,
                    'date_attempt[' . $idst_user . ']',
                    Format::date(
                        (isset($report_score[$id_report][$idst_user]['date_attempt'])
                            ? $report_score[$id_report][$idst_user]['date_attempt']
                            : (isset($_POST['date_attempt'][$idst_user]) ? $_POST['date_attempt'][$idst_user] : '')),
                        'date'
                    )
                );
                $cont[] = Form::getInputTextarea(
                    'comment_' . $idst_user,
                    'comment[' . $idst_user . ']',
                    (isset($report_score[$id_report][$idst_user]['comment'])
                        ? $report_score[$id_report][$idst_user]['comment']
                        : (isset($_POST['comment'][$idst_user]) ? stripslashes($_POST['comment'][$idst_user]) : '')),
                    'textarea_wh_full',
                    2
                );

                $tb->addBody($cont);
            }
        }

        $out->add(
            Form::openButtonSpace()
            . Form::getButton('save', 'save', $lang->def('_SAVE'))
            . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
            . Form::closeButtonSpace()
        );
        if ($info_report->getSourceOf() != 'scoitem') {
            $out->add(
                $tb->getTable()
                . Form::openButtonSpace()
                . Form::getButton('save', 'save', $lang->def('_SAVE'))
                . Form::getButton('undo', 'undo', $lang->def('_UNDO'))
                . Form::closeButtonSpace()
            );
        }
        $out->add(
            Form::closeForm()
            . '</div>'
        );
    }

    public function delactivity()
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        $undo = Tangerine365\lib\Get::pReq('undo', DOTY_MIXED, false);

        if ($undo) {
            Util::jump_to('index.php?r=coursereport/coursereport');
        }
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

        // XXX: Initializaing
        $id_report = Tangerine365\lib\Get::gReq('id_report', DOTY_MIXED, 0);

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        // XXX: Instance management
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $report_man = new CourseReportManager();

        if (isset($_POST['confirm'])) {
            $id_report = Tangerine365\lib\Get::pReq('id_report', DOTY_MIXED, 0);

            if (!$report_man->deleteReportScore($id_report)) {
                Util::jump_to('index.php?r=coursereport/coursereport&amp;result=err');
            }

            $re = $report_man->deleteReport($id_report);
            Events::trigger('core.logger.activitylog', [
                    'action' => "Grade Book Deletion",
                    'details' => "Grade Book Deleted: Delete Activity<br>" .
                        "Course ID:  $id_report <br>",
                    'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                    'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                    'other_info' => ''
                ]);
            Util::jump_to('index.php?r=coursereport/coursereport&amp;result=' . ($re ? 'ok' : 'err'));
        }

        // retirive activity info
        $query_report = "
	SELECT id_report, title, max_score, required_score, weight, show_to_user, use_for_final
	FROM %lms_coursereport
	WHERE id_course = '" . $this->idCourse . "' AND id_report = '" . $id_report . "'
			AND source_of = 'activity' AND id_source = '0'";
        $info_report = sql_fetch_assoc(sql_query($query_report));

        // XXX: Write in output
        $page_title = [
            'index.php?r=coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            $lang->def('_DEL') . ' : ' . strip_tags($info_report['title']),
        ];
        $out->add(
            getTitleArea($page_title, 'coursereport')
            . '<div class="std_block">'
            . Form::openForm('delactivity', 'index.php?r=lms/coursereport/delactivity')
            . Form::getHidden('id_report', 'id_report', $id_report)
            . getDeleteUi(
                $lang->def('_AREYOUSURE'),
                $lang->def('_TITLE_ACT') . ' : ' . $info_report['title'],
                false,
                'confirm',
                'undo'
            )
            . Form::closeForm()
            . '</div>'
        );
    }

    public function movereport($direction)
    {
        checkPerm('mod', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');

        // XXX: Initializaing
        $id_report = importVar('id_report', true, 0);
        $lang = Tangerine365Language::createInstance('coursereport', 'lms');

        // XXX: Instance management
        $report_man = new CourseReportManager();

        list($seq) = sql_fetch_row(sql_query("
	SELECT sequence
	FROM %lms_coursereport
	WHERE id_course = '" . $this->idCourse . "' AND id_report = '" . $id_report . "'"));

        if ($direction == 'left') {
            $re = sql_query("
		UPDATE %lms_coursereport
		SET sequence = '" . $seq . "'
		WHERE id_course = '" . $this->idCourse . "' AND sequence = '" . ($seq - 1) . "'");
            $re = $re && sql_query("
		UPDATE %lms_coursereport
		SET sequence = sequence - 1
		WHERE id_course = '" . $this->idCourse . "' AND id_report = '" . $id_report . "'");
        }
        if ($direction == 'right') {
            $re = sql_query("
		UPDATE %lms_coursereport
		SET sequence = '$seq'
		WHERE id_course = '" . $this->idCourse . "' AND sequence = '" . ($seq + 1) . "'");
            $re = $re && sql_query("
		UPDATE %lms_coursereport
		SET sequence = sequence + 1
		WHERE id_course = '" . $this->idCourse . "' AND id_report = '" . $id_report . "'");
        }

        $this->_auditGradebook('Gradebook Column Moved', $re ? 'Gradebook column reordered' : 'Gradebook column reorder failed', 'gradebook.reordered', [
            'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'context' => ['Report ID' => $id_report, 'Direction' => $direction],
        ]);

        Util::jump_to('index.php?r=coursereport/coursereport&amp;result=' . ($re ? 'ok' : 'err'));
    }

    public function export()
    {
        checkPerm('view', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursereport.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');
        $included_test = [];
        $included_test_report_id = [];
        $reports = [];
        $reports_id = [];
        $mod_perm = checkPerm('mod', true);
        $view_all_perm = checkPerm('view_all', true, $this->_mvc_name);
        $csv = 'sep=;' . "\n";
        $appendCsvRow = function (array $row) use (&$csv) {
            $stream = fopen('php://temp', 'r+');
            fputcsv($stream, $row, ';', '"', '\\');
            rewind($stream);
            $csv .= stream_get_contents($stream);
            fclose($stream);
        };

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $test_man = new GroupTestManagement();
        $report_man = new CourseReportManager();

        $org_tests = &$report_man->getTest();
        $tests_info = $test_man->getTestInfo($org_tests);

        $id_students = &$report_man->getStudentId();
        $students_info = &$acl_man->getUsers($id_students);

        if (isset($_POST['type_filter'])) {
            $type_filter = sanitizeData($_POST['type_filter']);
        } else {
            $type_filter = false;
        }

        if ($type_filter == 'false') {
            $type_filter = false;
        }

        $lev = $type_filter;

        $students = getSubscribedInfo((int) $this->idCourse, false, $lev, true, false, false, true);

        //apply sub admin filters, if needed
        if (!$view_all_perm) {
            //filter users
            require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.preference.php');
            $ctrlManager = new ControllerPreference();
            $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            foreach ($students as $idst => $user_course_info) {
                if (!in_array($idst, $ctrl_users)) {
                    // Elimino gli studenti non amministrati
                    unset($students[$idst]);
                }
            }
        }

        $i = 0;
        $students_info = [];
        foreach ($students as $idst => $user_course_info) {
            $idst = sanitizeInt($idst);
            $students_info[$idst] = &$acl_man->getUser($idst, false);
        }

        $query_tot_report = "SELECT COUNT(*) FROM %lms_coursereport WHERE id_course = '" . $this->idCourse . "'";
        list($tot_report) = sql_fetch_row(sql_query($query_tot_report));

        $query_tests = "SELECT id_report, id_source FROM %lms_coursereport WHERE id_course = '" . $this->idCourse . "' AND source_of = '" . CoursereportLms::SOURCE_OF_TEST . "'";

        $re_tests = sql_query($query_tests);
        while (list($id_r, $id_t) = sql_fetch_row($re_tests)) {
            $included_test[$id_t] = $id_t;
            $included_test_report_id[$id_r] = $id_r;
        }

        if ((int) $tot_report === 0) {
            $report_man->initializeCourseReport($org_tests);
        } else {
            if (is_array($included_test)) {
                $test_to_add = array_diff($org_tests, $included_test);
            } else {
                $test_to_add = $org_tests;
            }
            if (is_array($included_test)) {
                $test_to_del = array_diff($included_test, $org_tests);
            } else {
                $test_to_del = $org_tests;
            }

            if (!empty($test_to_add) || !empty($test_to_del)) {
                $report_man->addTestToReport($test_to_add, 1);
                $report_man->delTestToReport($test_to_del);

                $included_test = $org_tests;
            }
        }
        $report_man->updateTestReport($org_tests);

        $img_mod = '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" />';

        $cont_h = [$lang->def('_DETAILS')];

        $a_line_1 = [''];
        $a_line_2 = [''];
        $colums['max_score'] = [$lang->def('_MAX_SCORE')];
        $colums['required_score'] = [$lang->def('_REQUIRED_SCORE')];
        $colums['weight'] = [$lang->def('_WEIGHT')];
        $colums['show_to_user'] = [$lang->def('_SHOW_TO_USER')];
        $colums['use_for_final'] = [$lang->def('_USE_FOR_FINAL')];

        $this->model = new CoursereportLms($this->idCourse);

        $total_weight = 0;
        $i = 1;
        foreach ($this->model->getCourseReports() as $info_report) {
            $id = $info_report->getIdSource();
            $reports[$info_report->getIdReport()] = $info_report;
            $reports_id[] = $info_report->getIdReport();

            // XXX: set action colums

            switch ($info_report->getSourceOf()) {
                case CoursereportLms::SOURCE_OF_TEST:
                        $title = strip_tags($tests_info[$info_report->getIdSource()]['title']);

                    break;
                case CoursereportLms::SOURCE_OF_SCOITEM:
                case CoursereportLms::SOURCE_OF_ACTIVITY:
                        $title = strip_tags($info_report->getTitle());

                    break;
                case CoursereportLms::SOURCE_OF_FINAL_VOTE:
                        $title = strip_tags($lang->def('_FINAL_SCORE'));

                    break;
            }

            $top = $title;

            $cont_h[] = $top;

            //set info colums
            $colums['max_score'][] = $info_report->getMaxScore();
            $colums['required_score'][] = $info_report->getRequiredScore();
            $colums['weight'][] = $info_report->getWeight();
            $colums['show_to_user'][] = ($info_report->isShowToUser() == 'true' ? $lang->def('_YES') : $lang->def('_NO'));
            $colums['use_for_final'][] = ($info_report->isUseForFinal() == 'true' ? $lang->def('_YES') : $lang->def('_NO'));

            if ($info_report->isUseForFinal() == 'true') {
                $total_weight += $info_report->getWeight();
            }
        }

        $appendCsvRow($cont_h);
        $appendCsvRow($colums['max_score']);
        $appendCsvRow($colums['required_score']);
        $appendCsvRow($colums['weight']);
        $appendCsvRow($colums['show_to_user']);
        $appendCsvRow($colums['use_for_final']);

        $csv .= "\n\n";
        $appendCsvRow($cont_h);

        $tests_score = &$test_man->getTestsScores($included_test, array_keys($students));

        $test_details = [];
        if (is_array($included_test)) {
            foreach ($tests_score as $id_test => $users_result) {
                foreach ($users_result as $id_user => $single_test) {
                    if ($single_test['score_status'] == 'valid') {
                        if (!isset($test_details[$id_test]['max_score'])) {
                            $test_details[$id_test]['max_score'] = $single_test['score'];
                        } elseif ($single_test['score'] > $test_details[$id_test]['max_score']) {
                            $test_details[$id_test]['max_score'] = $single_test['score'];
                        }

                        if (!isset($test_details[$id_test]['min_score'])) {
                            $test_details[$id_test]['min_score'] = $single_test['score'];
                        } elseif ($single_test['score'] < $test_details[$id_test]['min_score']) {
                            $test_details[$id_test]['min_score'] = $single_test['score'];
                        }

                        if (!isset($test_details[$id_test]['num_result'])) {
                            $test_details[$id_test]['num_result'] = 1;
                        } else {
                            ++$test_details[$id_test]['num_result'];
                        }

                        if (!isset($test_details[$id_test]['average'])) {
                            $test_details[$id_test]['average'] = $single_test['score'];
                        } else {
                            $test_details[$id_test]['average'] += $single_test['score'];
                        }
                    }
                }
            }
            foreach ($test_details as $id_test => $single_detail) {
                if (isset($single_detail['num_result'])) {
                    $test_details[$id_test]['average'] /= $test_details[$id_test]['num_result'];
                }
            }
            reset($test_details);
        }
        $reports_score = &$report_man->getReportsScores(
            (isset($included_test_report_id) && is_array($included_test_report_id) ? array_diff($reports_id, $included_test_report_id) : $reports_id)
        );

        $report_details = [];
        foreach ($reports_score as $id_report => $users_result) {
            foreach ($users_result as $id_user => $single_report) {
                if ($single_report['score_status'] == 'valid') {
                    if (!isset($report_details[$id_report]['max_score'])) {
                        $report_details[$id_report]['max_score'] = $single_report['score'];
                    } elseif ($single_report['score'] > $report_details[$id_report]['max_score']) {
                        $report_details[$id_report]['max_score'] = $single_report['score'];
                    }

                    if (!isset($report_details[$id_report]['min_score'])) {
                        $report_details[$id_report]['min_score'] = $single_report['score'];
                    } elseif ($single_report['score'] < $report_details[$id_report]['min_score']) {
                        $report_details[$id_report]['min_score'] = $single_report['score'];
                    }

                    if (!isset($report_details[$id_report]['num_result'])) {
                        $report_details[$id_report]['num_result'] = 1;
                    } else {
                        ++$report_details[$id_report]['num_result'];
                    }

                    if (!isset($report_details[$id_report]['average'])) {
                        $report_details[$id_report]['average'] = $single_report['score'];
                    } else {
                        $report_details[$id_report]['average'] += $single_report['score'];
                    }
                }
            }
        }
        foreach ($report_details as $id_report => $single_detail ){
            if (isset($single_detail['num_result'])) {
                $report_details[$id_report]['average'] /= $report_details[$id_report]['num_result'];
            }
        }
        reset($report_details);

        if (!empty($students_info)) {
            foreach ($students_info as $idst_user => $user_info) {
                $idst_user = sanitizeInt($idst_user);

                $user_name = ($user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
                    ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
                    : $acl_man->relativeId($user_info[ACL_INFO_USERID]));
                $row = [$user_name];

                foreach ($this->model->getCourseReports() as $info_report) {
                    switch ($info_report->getSourceOf()) {
                        case CoursereportLms::SOURCE_OF_TEST:
                                $id_test = $info_report->getIdSource();
                                if (isset($tests_score[$id_test][$idst_user])) {
                                    switch ($tests_score[$id_test][$idst_user]['score_status']) {
                                        case CoursereportLms::TEST_STATUS_NOT_COMPLETED:
                                            $row[] = '-';
                                            break;
                                        case CoursereportLms::TEST_STATUS_NOT_CHECKED:
                                                $row[] = $lang->def('_NOT_CHECKED');

                                                if (!isset($test_details[$id_test]['not_checked'])) {
                                                    $test_details[$id_test]['not_checked'] = 1;
                                                } else {
                                                    ++$test_details[$id_test]['not_checked'];
                                                }

                                            break;
                                        case CoursereportLms::TEST_STATUS_PASSED:
                                                $row[] = $lang->def('_PASSED');
                                                if (!isset($test_details[$id_test]['passed'])) {
                                                    $test_details[$id_test]['passed'] = 1;
                                                } else {
                                                    ++$test_details[$id_test]['passed'];
                                                }

                                            break;
                                        case CoursereportLms::TEST_STATUS_NOT_PASSED:
                                                $row[] = $lang->def('_NOT_PASSED');
                                                if (!isset($test_details[$id_test]['not_passed'])) {
                                                    $test_details[$id_test]['not_passed'] = 1;
                                                } else {
                                                    ++$test_details[$id_test]['not_passed'];
                                                }

                                            break;
                                        case CoursereportLms::TEST_STATUS_VALID:
                                                $score = $tests_score[$id_test][$idst_user]['score'];

                                                if ($score >= $info_report->getRequiredScore()) {
                                                    $row[] = $score;

                                                    if (!isset($test_details[$id_test]['passed'])) {
                                                        $test_details[$id_test]['passed'] = 1;
                                                    } else {
                                                        ++$test_details[$id_test]['passed'];
                                                    }
                                                } else {
                                                    $row[] = $score;

                                                    if (!isset($test_details[$id_test]['not_passed'])) {
                                                        $test_details[$id_test]['not_passed'] = 1;
                                                    } else {
                                                        ++$test_details[$id_test]['not_passed'];
                                                    }
                                                }
                                                if (isset($test_details[$id_test]['varianza']) && isset($test_details[$id_test]['average'])) {
                                                    $test_details[$id_test]['varianza'] += pow(($tests_score[$id_test][$idst_user]['score'] - $test_details[$id_test]['average']), 2);
                                                } else {
                                                    $test_details[$id_test]['varianza'] = pow(($tests_score[$id_test][$idst_user]['score'] - $test_details[$id_test]['average']), 2);
                                                }

                                            break;
                                        default:
                                            $row[] = '-';
                                    }
                                } else {
                                    $row[] = '-';
                                }

                            break;
                        case CoursereportLms::SOURCE_OF_SCOITEM:
                            $idSource = sanitizeInt($info_report->getIdSource());
                            $idUser   = sanitizeInt($idst_user);
                                $query_report = "
						SELECT *
						FROM %lms_scorm_tracking
						WHERE idscorm_item = '" . $idSource . "' AND idUser = '" . $idUser . "'
						";
                                $report = sql_fetch_assoc(sql_query($query_report));
                                if ($report['score_raw'] == null) {
                                    $report['score_raw'] = '-';
                                }

                                $id_track = (isset($report['idscorm_tracking']) ? sanitizeInt($report['idscorm_tracking']) : 0);
                                $query_report = "
						SELECT *
						FROM %lms_scorm_tracking_history
						WHERE idscorm_tracking = '" . $id_track . "'
						";

                                $query = sql_query($query_report);
                                $num = sql_num_rows($query);
                                $row[] = $report['score_raw'];

                            break;
                        case CoursereportLms::SOURCE_OF_ACTIVITY:
                        case CoursereportLms::SOURCE_OF_FINAL_VOTE:
                                if (isset($reports_score[$info_report->getIdReport()][$idst_user])) {
                                    switch ($reports_score[$info_report->getIdReport()][$idst_user]['score_status']) {
                                        case CoursereportLms::TEST_STATUS_NOT_COMPLETED:
                                            $row[] = '-';
                                            break;
                                        case CoursereportLms::TEST_STATUS_VALID:
                                                if ($reports_score[$info_report->getIdReport()][$idst_user]['score'] >= $info_report->getRequiredScore()) {
                                                    $row[] = $reports_score[$info_report->getIdReport()][$idst_user]['score'];

                                                    // Count passed
                                                    if (!isset($report_details[$info_report->getIdReport()]['passed'])) {
                                                        $report_details[$info_report->getIdReport()]['passed'] = 1;
                                                    } else {
                                                        ++$report_details[$info_report->getIdReport()]['passed'];
                                                    }
                                                } else {
                                                    $row[] = $reports_score[$info_report->getIdReport()][$idst_user]['score'];

                                                    // Count not passed
                                                    if (!isset($report_details[$info_report->getIdReport()]['not_passed'])) {
                                                        $report_details[$info_report->getIdReport()]['not_passed'] = 1;
                                                    } else {
                                                        ++$report_details[$info_report->getIdReport()]['not_passed'];
                                                    }
                                                }
                                                if (isset($report_details[$info_report->getIdReport()]['varianza']) && isset($report_details[$info_report->getIdReport()]['average'])) {
                                                    $report_details[$info_report->getIdReport()]['varianza'] += round(pow(($reports_score[$info_report->getIdReport()][$idst_user]['score'] - $report_details[$info_report->getIdReport()]['average']), 2), 2);
                                                } else {
                                                    $report_details[$info_report->getIdReport()]['varianza'] = round(pow(($reports_score[$info_report->getIdReport()][$idst_user]['score'] - $report_details[$info_report->getIdReport()]['average']), 2), 2);
                                                }

                                            break;
                                        default:
                                            $row[] = '-';
                                    }
                                } else {
                                    $row[] = '-';
                                }

                            break;
                    }
                }
                $appendCsvRow($row);
            }
        }

        $file_name = date('YmdHis') . '_report_export.csv';

        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.download.php');
        sendStrAsFile($csv, $file_name);
    }

    public function testQuestion()
    {
        checkPerm('view', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        $responseValue = [];
        $undo = Tangerine365\lib\Get::pReq('undo', DOTY_MIXED, false);

        if ($undo) {
            Util::jump_to('index.php?r=coursereport/coursereport');
        }

        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/class.question.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.test.php');

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/appLms/views/coursereport/js/testquestion.js', true, true);
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/appLms/views/coursereport/css/testquestion.css', true, true);
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/appLms/views/coursereport/css/coursereport.css', true, true);

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');

        $idTest = importVar('id_test', true, 0);

        $test_man = new GroupTestManagement();

        $lev = false;
        $type_filter = Tangerine365\lib\Get::gReq('type_filter', DOTY_MIXED, false);

        if (isset($type_filter) && $type_filter != null) {
            $lev = $type_filter;
        }

        $students = getSubscribed((int) $this->idCourse, false, $lev, true, false, false, true);
        $id_students = array_keys($students);

        $test_info = $test_man->getTestInfo([$idTest]);

        $responseValue['title'] = array_key_exists($idTest, $test_info) ? $test_info[$idTest]['title'] : '';

        $answersNew = [];
        $tracks = [];
        $quests = Question::getTestQuestsFromTest($idTest);

        foreach ($quests as $quest) {
            $resAnswers = Question::getTestQuestAnswerFromQuestAndStudents($quest['idQuest'], $id_students);

            foreach ($resAnswers as $k => $resAnswer) {
                $answersNew[$k] = $resAnswer;
            }

            if ($quest['type_quest'] == 'choice_multiple' || $quest['type_quest'] == 'choice' || $quest['type_quest'] == 'inline_choice') {
                $answersNew[$quest['idQuest']][0]['idAnswer'] = 0;
                $answersNew[$quest['idQuest']][0]['is_correct'] = 0;
                $answersNew[$quest['idQuest']][0]['answer'] = $lang->def('_NO_ANSWER');
            }
        }

        $validIdTracks = Track_Test::getValidTestTrackFromTestAndUsers($idTest, $id_students);
        foreach ($validIdTracks as $validIdTrack) {
            $trackAnswers = Track_Test::getTestTrackAnswersFromTrack($validIdTrack);

            foreach ($trackAnswers as $trackAnswer) {
                $tracks[$validIdTrack][$trackAnswer['idQuest']][$trackAnswer['idAnswer']]['more_info'] = $trackAnswer['more_info'];
            }
        }

        $total_play = Track_Test::getValidTotalPlaysTestTrackFromTestAndUsers($idTest, $id_students);

        foreach ($quests as $quest) {
            $question = [];
            $answersArray = [];

            switch ($quest['type_quest']) {
                case 'inline_choice':
                case 'choice_multiple':
                case 'choice':
                        $question['title'] = str_replace('[title]', $quest['title_quest'], $lang->def('_TABLE_QUEST'));

                        foreach ($answersNew[$quest['idQuest']] as $answer) {
                            $answerObj = [];
                            $cont = [];

                            if ($answer['is_correct']) {
                                $answerObj['showIcon'] = true;
                            } else {
                                $answerObj['showIcon'] = false;
                            }

                            $answerObj['title'] = $answer['answer'];

                            $answer_given = 0;
                            reset($tracks);
                            $i = 0;

                            foreach ($tracks as $track) {
                                ++$i;
                                if (isset($track[$quest['idQuest']][$answer['idAnswer']])) {
                                    ++$answer_given;
                                } elseif (!isset($track[$quest['idQuest']]) && $answer['idAnswer'] == 0) {
                                    ++$answer_given;
                                }
                            }
                            if ($answer['idAnswer'] == 0 && $i < $total_play) {
                                //			if ($i < $total_play) {
                                $answer_given += ($total_play - $i);
                            }

                            $percentage = $total_play ? ($answer_given / $total_play) * 100 : 0;

                            $percentage = number_format($percentage, 2);

                            $answerObj['percent'] = number_format($percentage, 2);

                            $answersArray[] = $answerObj;
                        }

                        $question['answers'] = $answersArray;

                    break;
                case 'upload':
                case 'extended_text':
                        $question['title'] = str_replace('[title]', $quest['title_quest'], $lang->def('_TABLE_QUEST_LIST'));
                        $question['idQuest'] = $quest['idQuest'];
                        $question['idTest'] = $idTest;

                    break;

                case 'text_entry':
                        $question['title'] = str_replace('[title]', $quest['title_quest'], $lang->def('_TABLE_QUEST_CORRECT_TXT'));

                        foreach ($answersNew[$quest['idQuest']] as $answer) {
                            $answerObj = [];

                            $answer_correct = 0;

                            foreach ($tracks as $track) {
                                if ($track[$quest['idQuest']][$answer['idAnswer']]['more_info'] === $answer['answer']) {
                                    ++$answer_correct;
                                }
                            }

                            $percentage = $total_play ? ($answer_correct / $total_play) * 100 : 0;

                            $percentage = number_format($percentage, 2);

                            $answerObj['percent'] = number_format($percentage, 2);

                            $answersArray[] = $answerObj;
                        }

                        $question['answers'] = $answersArray;

                    break;

                case 'associate':
                        $question['title'] = str_replace('[title]', $quest['title_quest'], $lang->def('_TABLE_QUEST_CORRECT_ASS'));

                        foreach ($answersNew[$quest['idQuest']] as $answer) {
                            $answerObj = [];

                            $answerObj['title'] = $answer['answer'];

                            $answer_correct = 0;

                            foreach ($tracks as $track) {
                                if ($track[$quest['idQuest']][$answer['idAnswer']]['more_info'] === $answer['is_correct']) {
                                    ++$answer_correct;
                                }
                            }

                            $percentage = $total_play ? ($answer_correct / $total_play) * 100 : 0;
                            //echo "risp corrette: " . $answer_correct . " totale: " . $total_play;

                            $percentage = number_format($percentage, 2);

                            $answerObj['percent'] = $percentage;

                            $answersArray[] = $answerObj;
                        }

                        $question['answers'] = $answersArray;

                    break;
                default:
                   break;
            }

            $question['type'] = $quest['type_quest'];
            $responseValue['questions'][] = $question;
        }

        //echo json_encode($responseValue);
        $this->render('testquestion', ['data' => $responseValue]);
    }

    public function extendedQuestDetails()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.test.php');
        $idTest = Tangerine365\lib\Get::pReq('id_test', DOTY_MIXED, 0);
        $idQuest = Tangerine365\lib\Get::pReq('id_quest', DOTY_MIXED, 0);

        $result = ['id_quest' => $idQuest];

        $idTracks = Track_Test::getIdTracksFromTest($idTest);

        foreach ($idTracks as $idTrack) {
            $textEntries = TextEntry_Question::getTextEntryFromIdTrackAndIdQuest($idTrack, $idQuest);
            foreach ($textEntries as $textEntry) {
                $result['answers'][] = ['answer' => $textEntry];
            }
        }

        echo $this->json->encode($result);
    }

    public function fileUploadQuestDetails()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.test.php');
        $idTest = Tangerine365\lib\Get::pReq('id_test', DOTY_MIXED, 0);
        $idQuest = Tangerine365\lib\Get::pReq('id_quest', DOTY_MIXED, 0);

        $result = ['id_quest' => $idQuest];

        $idTracks = Track_Test::getIdTracksFromTest($idTest);

        foreach ($idTracks as $idTrack) {
            $textEntries = TextEntry_Question::getTextEntryFromIdTrackAndIdQuest($idTrack, $idQuest);
            foreach ($textEntries as $textEntry) {
                $result['answers'][] = ['answer' => $textEntry, 'filePath' => 'index.php?modname=question&amp;op=quest_download&type_quest=upload&id_quest=' . $idQuest . '&id_track=' . $idTrack];
            }
        }

        echo $this->json->encode($result);
    }

    public function testQuestionOld()
    {
        $responseValue = [];

        checkPerm('view', false, $this->_mvc_name); // enforced: with true the result was returned and ignored
        YuiLib::load(['animation' => 'my_animation.js']);
        addJs($GLOBALS['where_lms_relative'] . '/modules/coursereport/', 'ajax.coursereport.js');

        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.test.php');

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');

        $out = &$GLOBALS['page'];
        $out->setWorkingZone('content');

        $out->add('<script type="text/javascript">'
            // 			.' setup_coursereport(\''.$GLOBALS['where_lms_relative'].'/modules/coursereport/ajax.coursereport.php\'); '
            // // 			.' setup_coursereport(\''.$GLOBALS['where_lms_relative'].'/ajax.server.php?id_quest=3&id_test=3\'); '
            . ' setup_coursereport(\'' . $GLOBALS['where_lms_relative'] . '/ajax.server.php?plf=lms&mn=coursereport&\'); '
            . '</script>', 'page_head');

        $id_test = importVar('id_test', true, 0);

        $test_man = new GroupTestManagement();

        $lev = false;
        $type_filter = Tangerine365\lib\Get::gReq('type_filter', DOTY_MIXED, false);

        if (isset($type_filter) && $type_filter != null) {
            $lev = $type_filter;
        }

        $students = getSubscribed((int) $this->idCourse, false, $lev, true, false, false, true);
        $id_students = array_keys($students);

        $quests = [];
        $answers = [];
        $tracks = [];

        $test_info = $test_man->getTestInfo([$id_test]);

        $page_title = [
            'index.php?r=lms/coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            $test_info[$id_test]['title'],
        ];

        $out->add(
            getTitleArea($page_title, 'coursereport')
            . '<div class="std_block">'
        );

        $query_test = 'SELECT title'
            . ' FROM %lms_test'
            . " WHERE idTest = '" . $id_test . "'";

        list($titolo_test) = sql_fetch_row(sql_query($query_test));

        $query_quest = 'SELECT idQuest, type_quest, title_quest'
            . ' FROM %lms_testquest'
            . " WHERE idTest = '" . $id_test . "'"
            . ' ORDER BY sequence';

        $result_quest = sql_query($query_quest);

        while (list($id_quest, $type_quest, $title_quest) = sql_fetch_row($result_quest)) {
            $quests[$id_quest]['idQuest'] = $id_quest;
            $quests[$id_quest]['type_quest'] = $type_quest;
            $quests[$id_quest]['title_quest'] = $title_quest;

            //		$query_answer =	"SELECT idAnswer, is_correct, answer"
            //						." FROM ".$GLOBALS['prefix_lms']."_testquestanswer"
            //						." WHERE idQuest = '".$id_quest."'"
            //						." ORDER BY sequence";

            $query_answer = 'SELECT tqa.idAnswer, tqa.is_correct, tqa.answer'
                . ' FROM %lms_testquestanswer AS tqa'
                . ' LEFT JOIN'
                . ' %lms_testtrack_answer tta ON tqa.idAnswer = tta.idAnswer'
                . ' LEFT JOIN'
                . ' %lms_testtrack tt ON tt.idTrack = tta.idTrack'
                . " WHERE tqa.idQuest = '" . $id_quest . "'";
            $query_answer .= ' and tt.idUser in (' . implode(',', $id_students) . ')';
            $query_answer .= ' ORDER BY tqa.sequence';

            $result_answer = sql_query($query_answer);

            while (list($id_answer, $is_correct, $answer) = sql_fetch_row($result_answer)) {
                $answers[$id_quest][$id_answer]['idAnswer'] = $id_answer;
                $answers[$id_quest][$id_answer]['is_correct'] = $is_correct;
                $answers[$id_quest][$id_answer]['answer'] = $answer;
            }
            if ($type_quest == 'choice_multiple' || $type_quest == 'choice' || $type_quest == 'inline_choice') {
                $answers[$id_quest][0]['idAnswer'] = 0;
                $answers[$id_quest][0]['is_correct'] = 0;
                $answers[$id_quest][0]['answer'] = $lang->def('_NO_ANSWER');
            }
        }

        $query_track = 'SELECT idTrack'
            . ' FROM %lms_testtrack'
            . " WHERE idTest = '" . $id_test . "'"
            . " AND score_status = 'valid'"
            . ' AND idUser in (' . implode(',', $id_students) . ')';

        $result_track = sql_query($query_track);

        while (list($id_track) = sql_fetch_row($result_track)) {
            $query_track_answer = 'SELECT idQuest, idAnswer, more_info'
                . ' FROM %lms_testtrack_answer'
                . " WHERE idTrack = '" . $id_track . "'";
            // COMMENTATO MA NON E' CHIARO COME MAI C'E'????
            //." AND user_answer = 1";
            //print_r($query_track_answer.'<br />');
            $result_track_answer = sql_query($query_track_answer);

            //echo $query_track_answer."<br>";
            while (list($id_quest, $id_answer, $more_info) = sql_fetch_row($result_track_answer)) {
                $tracks[$id_track][$id_quest][$id_answer]['more_info'] = $more_info;
                //echo " -> ".$id_quest." - ".$id_answer." - ".$more_info."<br>";
            }
        }

        $query_total_play = 'SELECT COUNT(*)'
            . ' FROM %lms_testtrack'
            . " WHERE idTest = '" . $id_test . "'"
            . " AND score_status = 'valid'"
            . ' AND idUser in (' . implode(',', $id_students) . ')';

        list($total_play) = sql_fetch_row(sql_query($query_total_play));

        /*if ($total_play == 0) {
                    $query_total_play =     "SELECT COUNT(*)"
                                                    ." FROM ".$GLOBALS['prefix_lms']."_testtrack"
                                                    ." WHERE idTest = '".$id_test."' AND score_status = 'not_checked'";
                    list($total_play2) = sql_fetch_row(sql_query($query_total_play));
    $total_play += $total_play2;

            }*/
        //print_r($tracks);
        foreach ($quests as $quest) {
            switch ($quest['type_quest']) {
                case 'inline_choice':
                case 'choice_multiple':
                case 'choice':
                    $cont_h = [
                        $lang->def('_ANSWER'),
                        $lang->def('_PERCENTAGE'),
                    ];
                    $type_h = [
                        '', 'image nowrap',
                    ];

                    $tb = new Table(0, str_replace('[title]', $quest['title_quest'], $lang->def('_TABLE_QUEST')));
                    $tb->setColsStyle($type_h);
                    $tb->addHead($cont_h);

                    foreach ($answers[$quest['idQuest']] as $answer) {
                        $cont = [];

                        if ($answer['is_correct']) {
                            $txt = '<img src="' . getPathImage('lms') . 'standard/publish.png" alt="' . $lang->def('_ANSWER_CORRECT') . '" title="' . $lang->def('_ANSWER_CORRECT') . '" align="left" /> ';
                        } else {
                            $txt = '';
                        }

                        $cont[] = '<p>' . $txt . ' ' . $answer['answer'] . '</p>';

                        $answer_given = 0;
                        reset($tracks);
                        $i = 0;
                        foreach ($tracks as $track) {
                            ++$i;
                            if (isset($track[$quest['idQuest']][$answer['idAnswer']])) {
                                ++$answer_given;
                            } elseif (!isset($track[$quest['idQuest']]) && $answer['idAnswer'] == 0) {
                                ++$answer_given;
                            }
                        }
                        if ($answer['idAnswer'] == 0 && $i < $total_play) {
                            //			if ($i < $total_play) {
                            $answer_given += ($total_play - $i);
                        }
                        if ($total_play > 0) {
                            $percentage = ($answer_given / $total_play) * 100;
                        } else {
                            $percentage = 0;
                        }

                        $percentage = number_format($percentage, 2);

                        $cont[] = Util::draw_progress_bar($percentage, true, false, false, false, false);

                        $tb->addBody($cont);
                    }

                    $out->add($tb->getTable() . '<br/>');
                    break;

                case 'upload':
                case 'extended_text':
                    $out->add('<div>');
                    $out->add('<p><a href="#" onclick="getQuestDetail(' . $quest['idQuest'] . ', ' . $id_test . ', \'' . $quest['type_quest'] . '\'); return false;" id="more_quest_' . $quest['idQuest'] . '"><img src="' . getPathImage('fw') . 'standard/more.gif" alt="' . $lang->def('_MORE_INFO') . '" />' . str_replace('[title]', $quest['title_quest'], $lang->def('_TABLE_QUEST_LIST')) . '</a></p>');
                    $out->add('<p><a href="#" onclick="closeQuestDetail(' . $quest['idQuest'] . '); return false;" id="less_quest_' . $quest['idQuest'] . '" style="display:none"><img src="' . getPathImage('fw') . 'standard/less.gif" alt="' . $lang->def('_CLOSE') . '" />' . str_replace('[title]', $quest['title_quest'], $lang->def('_TABLE_QUEST_LIST')) . '</a></p>');
                    $out->add('</div>');
                    $out->add('<div id="quest_' . $quest['idQuest'] . '">');
                    $out->add('</div>');
                    break;

                case 'text_entry':
                    $cont_h = [
                        $lang->def('_PERCENTAGE_CORRECT'),
                    ];
                    $type_h = ['align-center'];

                    $tb = new Table(0, str_replace('[title]', $quest['title_quest'], $lang->def('_TABLE_QUEST_CORRECT_TXT')));
                    $tb->setColsStyle($type_h);
                    $tb->addHead($cont_h);

                    foreach ($answers[$quest['idQuest']] as $answer) {
                        $cont = [];

                        $answer_correct = 0;

                        foreach ($tracks as $track) {
                            if ($track[$quest['idQuest']][$answer['idAnswer']]['more_info'] === $answer['answer']) {
                                ++$answer_correct;
                            }
                        }

                        $percentage = ($answer_correct / $total_play) * 100;

                        $percentage = number_format($percentage, 2);

                        $cont[] = Util::draw_progress_bar($percentage, true, false, false, false, false);

                        $tb->addBody($cont);
                    }

                    $out->add($tb->getTable() . '<br/>');
                    break;

                case 'associate':
                    $cont_h = [
                        $lang->def('_ANSWER'),
                        $lang->def('_PERCENTAGE_CORRECT'),
                    ];
                    $type_h = ['', 'align-center'];

                    $tb = new Table(0, str_replace('[title]', $quest['title_quest'], $lang->def('_TABLE_QUEST_CORRECT_ASS')));
                    $tb->setColsStyle($type_h);
                    $tb->addHead($cont_h);

                    foreach ($answers[$quest['idQuest']] as $answer) {
                        $cont = [];

                        $cont[] = $answer['answer'];

                        $answer_correct = 0;

                        foreach ($tracks as $track) {
                            if ($track[$quest['idQuest']][$answer['idAnswer']]['more_info'] === $answer['is_correct']) {
                                ++$answer_correct;
                            }
                        }

                        $percentage = ($answer_correct / $total_play) * 100;
                        echo 'risp corrette: ' . $answer_correct . ' totale: ' . $total_play;

                        $percentage = number_format($percentage, 2);

                        $cont[] = Util::draw_progress_bar($percentage, true, false, false, false, false);

                        $tb->addBody($cont);
                    }

                    $out->add($tb->getTable() . '<br/>');
                    break;
            }

            reset($answers);
            reset($tracks);
        }

        $out->add('</div>');
    }

    public function showchart()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/test/charts.test.php');

        $idTest = Tangerine365\lib\Get::req('id_test', DOTY_INT, -1);
        $idUser = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        $chartType = Tangerine365\lib\Get::req('chart_type', DOTY_STRING, 'column');

        $lang = Tangerine365Language::createInstance('coursereport', 'lms');
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $user_info = $acl_man->getUser($idUser, false);
        list($title) = sql_fetch_row(sql_query('SELECT title FROM %lms_test WHERE idTest=' . (int) $idTest));
        $backUrl = 'index.php?r=lms/coursereport/testvote&id_test=' . (int) $idTest;
        $backUi = getBackUi($backUrl, $lang->def('_BACK'));

        $page_title = [
            'index.php?r=lms/coursereport/coursereport' => $lang->def('_COURSEREPORT', 'menu_course'),
            $backUrl => strip_tags($title),
            $acl_man->relativeId($user_info[ACL_INFO_USERID]),
        ];
        cout(getTitleArea($page_title, 'coursereport', $lang->def('_TH_ALT')));
        cout('<div class="stdblock">');
        cout($backUi);

        cout('<div><h2>' . $lang->def('_USER_DETAILS') . '</h2>');
        cout('<div class="form_line_l"><p><label class="floating">' . $lang->def('_USERNAME') . ':&nbsp;</label></p>' . $acl_man->relativeId($user_info[ACL_INFO_USERID]) . '</div>');
        cout('<div class="form_line_l"><p><label class="floating">' . $lang->def('_LASTNAME') . ':&nbsp;</label></p>' . $user_info[ACL_INFO_LASTNAME] . '</div>');
        cout('<div class="form_line_l"><p><label class="floating">' . $lang->def('_FIRSTNAME') . ':&nbsp;</label></p>' . $user_info[ACL_INFO_FIRSTNAME] . '</div>');
        cout('<div class="no_float"></div>');

        $charts = new Test_Charts($idTest, $idUser);
        $charts->render($chartType, true);

        cout($backUi);
        cout('</div>');
    }
}
