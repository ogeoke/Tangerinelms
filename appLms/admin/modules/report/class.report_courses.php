<?php

use Tangerine365\lib\Helpers\MssqlHelper;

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

require_once \Tangerine365\lib\Tangerine365::include(_lms_ . '/lib/', 'lib.course.php');
require_once __DIR__ . '/class.report.php';
require_once \Tangerine365\lib\Tangerine365::include(_lms_ . '/lib/', 'lib.date.php');

define('_RCS_CATEGORY_USERS', 'users');
define('_RCS_CATEGORY_LO', 'LO');
define('_RCS_CATEGORY_DOC_VAL', 'doc_valutation');
define('_RCS_CATEGORY_COURSE_VAL', 'course_valutation');

define('_SUBSTEP_USERS', 0);
define('_SUBSTEP_COLUMNS', 1);

class Report_Courses extends Report
{
    public $status_u = [];
    public $status_c = [];

    public $page_title;

    public function __construct($id_report, $report_name = false)
    {
        $this->Report_Courses();
        parent::__construct($id_report, $report_name);
    }

    public function Report_Courses()
    {
        $this->lang = Tangerine365Language::createInstance('report', 'framework');

        $this->usestandardtitle_rows = true;
        //$this->usestandardtitle_cols = false;

        $lang = Tangerine365Language::CreateInstance('course', 'lms');

        $this->_set_columns_category(_RCS_CATEGORY_USERS, $this->lang->def('_RCS_CAT_USER'), 'get_user_filter', 'show_report_user', '_get_users_query', false);
        $this->_set_columns_category(_RCS_CATEGORY_DOC_VAL, $this->lang->def('_RCS_CAT_DOC_VAL'), 'get_doc_val_filter', 'show_report_doc_val', '_get_doc_val_query', false);
        $this->_set_columns_category(_RCS_CATEGORY_COURSE_VAL, $this->lang->def('_RCS_CAT_COURSE_VAL'), 'get_course_val_filter', 'show_report_course_val', '_get_course_val_query', false);

        $this->status_c = [
            CST_PREPARATION => $lang->def('_CST_PREPARATION'), //, 'course', 'lms'),
            CST_AVAILABLE => $lang->def('_CST_AVAILABLE'), //, 'course', 'lms'),
            CST_EFFECTIVE => $lang->def('_CST_CONFIRMED'), //, 'course', 'lms'),
            CST_CONCLUDED => $lang->def('_CST_CONCLUDED'), //, 'course', 'lms'),
            CST_CANCELLED => $lang->def('_CST_CANCELLED'), //, 'course', 'lms')
        ];

        $lang = Tangerine365Language::CreateInstance('course', 'lms');
        $this->status_u = [
            _CUS_CONFIRMED => $lang->def('_USER_STATUS_CONFIRMED'), //, 'subscribe', 'lms'),

            _CUS_SUBSCRIBED => $lang->def('_USER_STATUS_SUBS'), //, 'subscribe', 'lms'),
            _CUS_BEGIN => $lang->def('_USER_STATUS_BEGIN'), //, 'subscribe', 'lms'),
            _CUS_END => $lang->def('_USER_STATUS_END'), //, 'lms'),
            _CUS_SUSPEND => $lang->def('_USER_STATUS_SUSPEND'), //, 'subscribe', 'lms')
        ];
    }

    public function getDynamicFilter($data)
    {
        if ($data['columns_filter_category'] === 'doc_valutation' || $data['columns_filter_category'] === 'course_valutation') {
            return false;
        }

        return true;
    }

    public function get_rows_filter()
    {
        $back_url = $this->back_url;
        $jump_url = $this->jump_url;
        $next_url = $this->next_url;

        require_once _base_ . '/lib/lib.form.php';
        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.course_managment.php';

        $lang = Tangerine365Language::createInstance('report', 'framework');


        if (isset($_POST['undo_filter'])) {
            Util::jump_to($back_url);
        }

        $reportTempData = $this->session->get(_REPORT_SESSION);
        if (!isset($reportTempData['rows_filter'])) {
            $reportTempData['rows_filter'] = [
                'all_courses' => true,
                'selected_courses' => [],
            ];
        }

        $selector = new Selector_Course();

        if (isset($_POST['update_tempdata'])) {
            $selector->parseForState($_POST);
            $reportTempData['rows_filter']['all_courses'] = (Tangerine365\lib\Get::req('all_courses', DOTY_INT, 1) == 1 ? true : false);
            $this->session->set(_REPORT_SESSION, $reportTempData);
            $this->session->save();
        } else {
            $selector->resetSelection($reportTempData['rows_filter']['selected_courses']);
        }

        //filter setting done, go to next step
        if (isset($_POST['import_filter'])) {
            $reportTempData['rows_filter']['selected_courses'] = $selector->getSelection();
            $this->session->set(_REPORT_SESSION, $reportTempData);
            $this->session->save();
            Util::jump_to($next_url);
        }

        $temp = count($reportTempData['rows_filter']['selected_courses']);

        $box = new ReportBox('courses_selector');
        $box->title = $this->lang->def('_COURSES_SELECTION_TITLE');
        $box->description = false;

        $boxlang = Tangerine365Language::createInstance('report', 'framework');
        $box->body .= '<div class="fc_filter_line filter_corr">';
        $box->body .= '<input id="all_courses" name="all_courses" type="radio" value="1" ' . ($reportTempData['rows_filter']['all_courses'] ? 'checked="checked"' : '') . ' />';
        $box->body .= ' <label for="all_courses">' . $boxlang->def('_ALL_COURSES') . '</label>';
        $box->body .= ' <input id="sel_courses" name="all_courses" type="radio" value="0" ' . ($reportTempData['rows_filter']['all_courses'] ? '' : 'checked="checked"') . ' />';
        $box->body .= ' <label for="sel_courses">' . $boxlang->def('_SEL_COURSES') . '</label>';
        $box->body .= '</div>';
        $box->body .= '<div id="selector_container"' . ($reportTempData['rows_filter']['all_courses'] ? ' style="display:none"' : '') . '>';
        $box->body .= $selector->loadCourseSelector(true) . '</div>';

        $box->footer = $boxlang->def('_CURRENT_SELECTION') . ': <span id="csel_foot">' . ($reportTempData['rows_filter']['all_courses'] ? $boxlang->def('_ALL') : ($temp != '' ? $temp : '0')) . '</span>';

        YuiLib::load('datasource');
        Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/report/courses_filter.js', true, true);

        cout('<script type="text/javascript"> ' . "\n" .
            'var courses_count="' . ($temp != '' ? $temp : '0') . '";' . "\n" .
            'var courses_all="' . $boxlang->def('_ALL') . '";' . "\n" .
            'YAHOO.util.Event.addListener(window, "load", function(e){ courses_selector_init(); });' . "\n" .
            '</script>', 'page_head');

        cout(
            Form::openForm('first_step_user_filter', $jump_url, false, 'post') .
            $box->get() .
            Form::getHidden('update_tempdata', 'update_tempdata', 1) .
            Form::openButtonSpace() .
            //Form::getBreakRow().
            Form::getButton('ok_filter', 'import_filter', $lang->def('_NEXT'), 'rb-btn rb-btn-primary') .
            Form::getButton('undo_filter', 'undo_filter', $lang->def('_UNDO'), 'rb-btn') .
            Form::closeButtonSpace() .
            Form::closeForm(), 'content');
    }

    public function get_user_filter()
    {
        $back_url = $this->back_url;
        $jump_url = $this->jump_url;
        $next_url = $this->next_url;

        require_once _base_ . '/lib/lib.form.php';
        require_once _adm_ . '/lib/lib.directory.php';
        require_once _adm_ . '/class.module/class.directory.php';
        require_once _lms_ . '/lib/lib.course.php';

        //**** LRZ
        require_once _adm_ . '/lib/lib.customfield.php';
        $fman = new CustomFieldList();

        $fieldsCourse = $fman->getCustomFields('COURSE');
        $customCourse = [];
        foreach ($fieldsCourse as $keyCourse => $valCourse) {
            $customCourse[] = ['id' => $keyCourse, 'label' => $valCourse, 'selected' => false];
        }
        //****

        $lang = Tangerine365Language::createInstance('report', 'framework');
        $org_chart_subdivision = importVar('org_chart_subdivision', true, 0);

        //detect the step in which we are
        $substep = _SUBSTEP_USERS; //first substep
        switch (Tangerine365\lib\Get::req('substep', DOTY_STRING, 'no_step')) {
            case 'users_selection':
                $substep = _SUBSTEP_USERS;
                break;
            case 'columns_selection':
                $substep = _SUBSTEP_COLUMNS;
                break;
        }

        //draw page depending on the $substep variable
        $reportTempData = $this->session->get(_REPORT_SESSION);
        // the users may be chosen first, so a filter can hold only those: fill in whatever else is missing
        $reportTempData['columns_filter'] = array_merge([
            'time_belt' => ['time_range' => '', 'start_date' => '', 'end_date' => ''],
            'org_chart_subdivision' => 0,
            'show_classrooms_editions' => false,
            'showed_cols' => [],
            'show_percent' => true,
            'show_suspended' => false,
            'only_students' => false,
            'show_assessment' => false,
            'custom_fields_course' => [],
        ], (array) ($reportTempData['columns_filter'] ?? []));

        switch ($substep) {
            case _SUBSTEP_COLUMNS:
                //set session data
                if (Tangerine365\lib\Get::req('is_updating', DOTY_INT, 0) > 0) {
                    $reportTempData['columns_filter']['showed_cols'] = Tangerine365\lib\Get::req('cols', DOTY_MIXED, []);
                    $reportTempData['columns_filter']['show_percent'] = (Tangerine365\lib\Get::req('show_percent', DOTY_INT, 0) > 0 ? true : false);
                    $reportTempData['columns_filter']['time_belt'] = [
                        'time_range' => $_POST['time_belt'],
                        'start_date' => Format::pickerToDb($_POST['start_time'], 'date'),
                        'end_date' => Format::pickerToDb($_POST['end_time'], 'date'),
                    ];
                    $reportTempData['columns_filter']['org_chart_subdivision'] = (isset($_POST['org_chart_subdivision']) ? 1 : 0);
                    $reportTempData['columns_filter']['show_classrooms_editions'] = (isset($_POST['show_classrooms_editions']) ? true : false);
                    $reportTempData['columns_filter']['show_suspended'] = Tangerine365\lib\Get::req('show_suspended', DOTY_INT, 0) > 0;
                    $reportTempData['columns_filter']['only_students'] = Tangerine365\lib\Get::req('only_students', DOTY_INT, 0) > 0;
                    $reportTempData['columns_filter']['show_assessment'] = Tangerine365\lib\Get::req('show_assessment', DOTY_INT, 0) > 0;
                    $this->session->set(_REPORT_SESSION, $reportTempData);
                    $this->session->save();
                }

                //check action
                if (isset($_POST['cancelselector'])) {
                    Util::jump_to($jump_url . '&substep=users_selection');
                }

                if (isset($_POST['import_filter']) || isset($_POST['show_filter']) || isset($_POST['pre_filter'])) {
                    $temp_url = $next_url;
                    if (isset($_POST['pre_filter'])) {
                        $temp_url .= '&show=1&nosave=1';
                    }
                    if (isset($_POST['show_filter'])) {
                        $temp_url .= '&show=1';
                    }
                    Util::jump_to($temp_url);
                }

                cout($this->page_title, 'content');

                function is_showed($which, &$arr)
                {
                    if (isset($arr['showed_cols'])) {
                        return in_array($which, $arr['showed_cols']);
                    } else {
                        return false;
                    }
                }

                /*$go_to_second_step = (isset($_POST['go_to_second_step']) ? true : false);
            $we_are_in_second_step = Tangerine365\lib\Get::req('second_step', DOTY_INT, false);*/

                $time_belt = [
                    0 => $lang->def('_CUSTOM_BELT'),
                    7 => $lang->def('_LAST_WEEK'),
                    31 => $lang->def('_LAST_MONTH'),
                    93 => $lang->def('_LAST_THREE_MONTH'),
                    186 => $lang->def('_LAST_SIX_MONTH'),
                    365 => $lang->def('_LAST_YEAR'), ];

                cout(
                    Form::openForm('user_report_rows_courses', $jump_url) .
                    Form::getHidden('update_tempdata', 'update_tempdata', 1) .
                    Form::getHidden('is_updating', 'is_updating', 1) .
                    Form::getHidden('substep', 'substep', 'columns_selection'), 'content');

                //box for time belt
                $box = new ReportBox('timebelt_box');
                $box->title = $lang->def('_REPORT_USER_TITLE_TIMEBELT');
                $box->description = Lang::t('_TIME_PERIOD_FILTER', 'report');
                $box->body =
                    Form::getDropdown($lang->def('_TIME_BELT'), 'time_belt_' . $this->id_report, 'time_belt', $time_belt, (isset($reportTempData['columns_filter']['time_belt']['time_range']) ? $reportTempData['columns_filter']['time_belt']['time_range'] : ''), '', '',
                        ' onchange="report_disableCustom( \'time_belt_' . $this->id_report . '\', \'start_time_' . $this->id_report . '\', \'end_time_' . $this->id_report . '\' )"')
                    . Form::getOpenFieldset($lang->def('_CUSTOM_BELT'), 'fieldset_' . $this->id_report)
                    . Form::getLineDateLocalField($lang->def('_START_TIME'), 'start_time_' . $this->id_report, 'start_time', Format::dbToPicker($reportTempData['columns_filter']['time_belt']['start_date'], 'date'))
                    . Form::getLineDateLocalField($lang->def('_TO'), 'end_time_' . $this->id_report, 'end_time', Format::dbToPicker($reportTempData['columns_filter']['time_belt']['end_date'], 'date'))
                    . Form::getCloseFieldset();

                cout($box->get() . Form::getBreakRow(), 'content');

                $box = new ReportBox('other_options');
                $box->title = Lang::t('_OTHER_OPTION', 'course');
                $box->description = false;
                $box->body =
                    Form::getCheckbox($lang->def('ORG_CHART_SUBDIVISION'), 'org_chart_subdivision_' . $this->id_report, 'org_chart_subdivision', 1, ($reportTempData['columns_filter']['org_chart_subdivision'] == 1 ? true : false))
                    . Form::getCheckbox(Lang::t('_SHOW_SUSPENDED', 'organization_chart'), 'show_suspended', 'show_suspended', 1, (bool) $reportTempData['columns_filter']['show_suspended'])
                    . Form::getCheckbox(Lang::t('_SHOW_ONLY', 'subscribe') . ': ' . Lang::t('_STUDENTS', 'coursereport'), 'only_students', 'only_students', 1, (bool) $reportTempData['columns_filter']['only_students'])
                    . Form::getCheckbox(Lang::t('_SHOW', 'standard') . ': ' . Lang::t('_ASSESSMENT', 'standard'), 'show_assessment', 'show_assessment', 1, (bool) $reportTempData['columns_filter']['show_assessment']);

                // cout($box->get() . Form::getBreakRow(), 'content');

                $glang = Tangerine365Language::createInstance('course', 'lms');
                $show_classrooms_editions = $reportTempData['columns_filter']['show_classrooms_editions'];
                cout('<script type="text/javascript">
						function activateClassrooms() {
							var Y = YAHOO.util.Dom;
							var b1 = Y.get("not_classrooms"), b2 = Y.get("use_classrooms");
							var action = b1.style.display == "none" ? "hide" : "show";
							switch (action) {
								case "hide": {
									b1.style.display = "block";
									b2.style.display = "none";
								} break;
								case "show": {
									b1.style.display = "none";
									b2.style.display = "block";
								} break;
							}
						}
					</script>', 'page_head');

                $box = new ReportBox('columns_sel_box');
                $box->title = $lang->def('_SELECT_THE_DATA_COL_NEEDED');
                $box->description = false;
                $box->body = Form::getHidden('is_updating', 'is_updating', 2)
                    //$glang->def('_COURSE_NAME')
                    //.Form::openElementSpace()
                    . Form::getOpenFieldset($lang->def('_COURSE_FIELDS'), 'fieldset_course_fields')
                    . Form::getCheckBox($lang->def('_COURSE_CODE'), 'col_sel_coursecode', 'cols[]', '_CODE_COURSE', is_showed('_CODE_COURSE', $reportTempData['columns_filter']))
                    //.Form::getCheckBox('', 'col_sel_coursename', 'cols[]', '_NAME_COURSE', true, "style='display:none;'")
                    . Form::getCheckBox($glang->def('_CATEGORY'), 'col_sel_category', 'cols[]', '_COURSE_CATEGORY', is_showed('_COURSE_CATEGORY', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_STATUS'), 'col_sel_status', 'cols[]', '_COURSESTATUS', is_showed('_COURSESTATUS', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_CATALOGUE'), 'col_sel_catalogue', 'cols[]', '_COURSECATALOGUE', is_showed('_COURSECATALOGUE', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_CREATION_DATE'), 'col_sel_publication', 'cols[]', '_PUBLICATION_DATE', is_showed('_PUBLICATION_DATE', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_LABEL'), 'col_sel_label', 'cols[]', '_COURSELABEL', is_showed('_COURSELABEL', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_NUM_CLASSROOM', 'report'), 'col_sel_numclassroom', 'cols[]', '_NUM_CLASSROOM', is_showed('_NUM_CLASSROOM', $reportTempData['columns_filter']))
                    . Form::getCloseFieldset();

                // LRZ: manage custom fields for COURSE
                $box->body .= Form::getOpenFieldset($lang->def('_ADDITIONAL_FIELDS_COURSES', 'courses'), 'report');
                foreach ($customCourse as $keyCourse => $valCourse) {
                    $box->body .= Form::getCheckBox($glang->def($valCourse['label']), 'col_sel_' . $valCourse['label'], 'cols[]', '_' . $valCourse['label'], is_showed('_' . $valCourse['label'], $reportTempData['columns_filter']));
                }
                $box->body .= Form::getCloseFieldset();

                $box->body .= Form::getOpenFieldset(
                        Form::getInputCheckbox('show_classrooms_editions', 'show_classrooms_editions', 1, $show_classrooms_editions, 'onclick=activateClassrooms();')
                        . '&nbsp;&nbsp;' . Lang::t('_CLASSROOM_FIELDS', 'report'), 'fieldset_classroom_fields')
                    . '<div id="not_classrooms" style="display:' . ($show_classrooms_editions ? 'none' : 'block') . '">'
                    . Lang::t('_ACTIVATE_CLASSROOM_FIELDS', 'report')
                    . '</div>'
                    . '<div id="use_classrooms" style="display:' . ($show_classrooms_editions ? 'block' : 'none') . '">'
                    . Form::getCheckBox(Lang::t('_NAME', 'standard'), 'col_sel_classroomname', 'cols[]', '_TH_CLASSROOM_CODE', is_showed('_TH_CLASSROOM_CODE', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CODE', 'standard'), 'col_sel_classroomcode', 'cols[]', '_TH_CLASSROOM_NAME', is_showed('_TH_CLASSROOM_NAME', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_LOCATION', 'standard'), 'col_sel_classroomlocation', 'cols[]', '_TH_CLASSROOM_LOCATION', is_showed('_TH_CLASSROOM_LOCATION', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_DATE_BEGIN', 'standard'), 'col_sel_classroomdatebegin', 'cols[]', '_TH_CLASSROOM_MIN_DATE', is_showed('_TH_CLASSROOM_MIN_DATE', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_DATE_END', 'standard'), 'col_sel_classroomdateend', 'cols[]', '_TH_CLASSROOM_MAX_DATE', is_showed('_TH_CLASSROOM_MAX_DATE', $reportTempData['columns_filter']))
                    . '</div>'
                    . Form::getCloseFieldset()

                    . Form::getOpenFieldset($lang->def('_COURSE_FIELDS_INFO'), 'fieldset_course_fields')
                    . Form::getCheckBox($glang->def('_COURSE_LANG_METHOD'), 'col_course_lang_method', 'cols[]', '_LANGUAGE', is_showed('_LANGUAGE', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_DIFFICULTY'), 'col_course_difficult', 'cols[]', '_DIFFICULT', is_showed('_DIFFICULT', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_DATE_BEGIN'), 'col_date_begin', 'cols[]', '_DATE_BEGIN', is_showed('_DATE_BEGIN', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_DATE_END'), 'col_date_end', 'cols[]', '_DATE_END', is_showed('_DATE_END', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_HOUR_BEGIN'), 'col_time_begin', 'cols[]', '_TIME_BEGIN', is_showed('_TIME_BEGIN', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_HOUR_END'), 'col_time_end', 'cols[]', '_TIME_END', is_showed('_TIME_END', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_MAX_NUM_SUBSCRIBE'), 'col_max_num_subscribe', 'cols[]', '_MAX_NUM_SUBSCRIBED', is_showed('_MAX_NUM_SUBSCRIBED', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_MIN_NUM_SUBSCRIBE'), 'col_min_num_subscribe', 'cols[]', '_MIN_NUM_SUBSCRIBED', is_showed('_MIN_NUM_SUBSCRIBED', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CREDITS', 'standard'), 'col_credits', 'cols[]', '_CREDITS', is_showed('_CREDITS', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_COURSE_PRIZE'), 'col_course_price', 'cols[]', '_PRICE', is_showed('_PRICE', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_COURSE_ADVANCE'), 'col_course_advance', 'cols[]', '_ADVANCE', is_showed('_ADVANCE', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_COURSE_TYPE'), 'col_course_type', 'cols[]', '_COURSE_TYPE', is_showed('_COURSE_TYPE', $reportTempData['columns_filter']))
                    . Form::getCheckBox($glang->def('_COURSE_AUTOREGISTRATION_CODE'), 'col_autoregistration_code', 'cols[]', '_AUTOREGISTRATION_CODE', is_showed('_AUTOREGISTRATION_CODE', $reportTempData['columns_filter']))
                    . Form::getCloseFieldset()

                    . Form::getOpenFieldset($lang->def('_STATS_FIELDS_INFO'), 'fieldset_course_fields')

                    // ADD COL WAITING
                    . Form::getCheckBox($lang->def('_WAITING', 'standard'), 'col_waiting', 'cols[]', '_WAITING', is_showed('_WAITING', $reportTempData['columns_filter']))

                    . Form::getCheckBox($lang->def('_USER_STATUS_SUBS'), 'col_inscr', 'cols[]', '_INSCR', is_showed('_INSCR', $reportTempData['columns_filter']))
                    . Form::getCheckBox($lang->def('_MUSTBEGIN'), 'col_mustbegin', 'cols[]', '_MUSTBEGIN', is_showed('_MUSTBEGIN', $reportTempData['columns_filter']))
                    . Form::getCheckBox($lang->def('_USER_STATUS_BEGIN'), 'col_user_status_begin', 'cols[]', '_USER_STATUS_BEGIN', is_showed('_USER_STATUS_BEGIN', $reportTempData['columns_filter']))
                    . Form::getCheckBox($lang->def('_COMPLETED'), 'col_completecourse', 'cols[]', '_COMPLETECOURSE', is_showed('_COMPLETECOURSE', $reportTempData['columns_filter']))
                    . Form::getCheckBox($lang->def('_TOTAL_SESSION'), 'col_total_session', 'cols[]', '_TOTAL_SESSION', is_showed('_TOTAL_SESSION', $reportTempData['columns_filter']))
                    . Form::getBreakRow()
                    . Form::getCheckBox($lang->def('_PERCENTAGE'), 'show_percent', 'show_percent', '1', $reportTempData['columns_filter']['show_percent'])
                    . Form::getCloseFieldset()

                    . Form::getOpenFieldset(Lang::t('_REPORT_DUE_FIELDS', 'report', [], false, 'Due dates'), 'fieldset_course_compliance')
                    . Form::getCheckBox(Lang::t('_CM_OVERDUE', 'report', [], false, 'Overdue learners'), 'col_cm_overdue', 'cols[]', '_CM_OVERDUE', is_showed('_CM_OVERDUE', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_COMPLIANCE_RATE', 'report', [], false, 'Compliance rate (%)'), 'col_cm_compliance_rate', 'cols[]', '_CM_COMPLIANCE_RATE', is_showed('_CM_COMPLIANCE_RATE', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_STALLED', 'report', [], false, 'Stalled learners (30+ days inactive)'), 'col_cm_stalled', 'cols[]', '_CM_STALLED', is_showed('_CM_STALLED', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_NOT_STARTED', 'report', [], false, 'Not started after 14 days'), 'col_cm_not_started', 'cols[]', '_CM_NOT_STARTED', is_showed('_CM_NOT_STARTED', $reportTempData['columns_filter']))
                    . Form::getCloseFieldset()

                    . Form::getOpenFieldset(Lang::t('_REPORT_PERFORMANCE_FIELDS', 'report', [], false, 'Performance and activity'), 'fieldset_course_performance')
                    . Form::getCheckBox(Lang::t('_CM_AVG_DAYS', 'report', [], false, 'Average days to complete'), 'col_cm_avg_days', 'cols[]', '_CM_AVG_DAYS', is_showed('_CM_AVG_DAYS', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_AVG_SCORE', 'report', [], false, 'Average score'), 'col_cm_avg_score', 'cols[]', '_CM_AVG_SCORE', is_showed('_CM_AVG_SCORE', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_AVG_TIME', 'report', [], false, 'Average time per learner (min)'), 'col_cm_avg_time', 'cols[]', '_CM_AVG_TIME', is_showed('_CM_AVG_TIME', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_ACTIVE_30', 'report', [], false, 'Active learners (last 30 days)'), 'col_cm_active_30', 'cols[]', '_CM_ACTIVE_30', is_showed('_CM_ACTIVE_30', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_LAST_ACTIVITY', 'report', [], false, 'Last activity'), 'col_cm_last_activity', 'cols[]', '_CM_LAST_ACTIVITY', is_showed('_CM_LAST_ACTIVITY', $reportTempData['columns_filter']))
                    . Form::getCloseFieldset()

                    . Form::getOpenFieldset(Lang::t('_REPORT_CERT_TEST_FIELDS', 'report', [], false, 'Certificates and tests (certificate expiry follows the enrolment validity date)'), 'fieldset_course_cert_tests')
                    . Form::getCheckBox(Lang::t('_CM_CERT_ISSUED', 'report', [], false, 'Certificates issued'), 'col_cm_cert_issued', 'cols[]', '_CM_CERT_ISSUED', is_showed('_CM_CERT_ISSUED', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_CERT_EXPIRING', 'report', [], false, 'Certificates expiring (90 days)'), 'col_cm_cert_expiring', 'cols[]', '_CM_CERT_EXPIRING', is_showed('_CM_CERT_EXPIRING', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_CERT_EXPIRED', 'report', [], false, 'Certificates expired'), 'col_cm_cert_expired', 'cols[]', '_CM_CERT_EXPIRED', is_showed('_CM_CERT_EXPIRED', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_TEST_PASS_RATE', 'report', [], false, 'Test pass rate (%)'), 'col_cm_test_pass_rate', 'cols[]', '_CM_TEST_PASS_RATE', is_showed('_CM_TEST_PASS_RATE', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_TEST_AVG', 'report', [], false, 'Average test score'), 'col_cm_test_avg', 'cols[]', '_CM_TEST_AVG', is_showed('_CM_TEST_AVG', $reportTempData['columns_filter']))
                    . Form::getCheckBox(Lang::t('_CM_TEST_ATTEMPTS', 'report', [], false, 'Average test attempts per learner'), 'col_cm_test_attempts', 'cols[]', '_CM_TEST_ATTEMPTS', is_showed('_CM_TEST_ATTEMPTS', $reportTempData['columns_filter']))
                    . Form::getCloseFieldset();

                cout($box->get(), 'content');

                cout(Form::openButtonSpace()
                    . Form::getBreakRow()
                    //. Form::getButton('pre_filter', 'pre_filter', $lang->def('_SHOW_NOSAVE', 'report'))
                    . Form::getButton('undo_filter', 'undo_filter', $lang->def('_UNDO'), 'rb-btn')
                    . Form::getButton('ok_filter', 'import_filter', 'Save and generate report', 'rb-btn rb-btn-primary')
                    //. Form::getButton('show_filter', 'show_filter', $lang->def('_SAVE_SHOW'))
                    . Form::closeButtonSpace()
                    . Form::closeForm(), 'content');
                cout('</div>', 'content'); //stdblock div

                break;

            case _SUBSTEP_USERS:
                //$aclManager = new Tangerine365ACLManager();
                $user_select = new UserSelector();
                $user_select->use_suspended = true;

                if (Tangerine365\lib\Get::req('is_updating', DOTY_INT, 0) > 0) {
                    $reportTempData['columns_filter']['all_users'] = (Tangerine365\lib\Get::req('all_users', DOTY_INT, 0) > 0 ? true : false);
                    $this->session->set(_REPORT_SESSION, $reportTempData);
                    $this->session->save();
                } else { //maybe redoundant
                    if (!isset($reportTempData['columns_filter']['all_users'])) {
                        $reportTempData['columns_filter']['all_users'] = false;
                    }
                    if (!isset($reportTempData['columns_filter']['users'])) {
                        $reportTempData['columns_filter']['users'] = [];
                    }
                    $this->session->set(_REPORT_SESSION, $reportTempData);
                    $this->session->save();
                    $user_select->requested_tab = PEOPLEVIEW_TAB;
                    $user_select->resetSelection($reportTempData['columns_filter']['users']);
                    //$reportTempData['columns_filter']['users'] = array(); it should already have been set to void array, if non existent
                }

                if (isset($_POST['cancelselector'])) {
                    Util::jump_to($back_url);
                } elseif (isset($_POST['okselector'])) {
                    $elem_selected = $user_select->getSelection($_POST);
                    $reportTempData['columns_filter']['all_users'] = (Tangerine365\lib\Get::req('all_users', DOTY_INT, 0) > 0 ? true : false);
                    $reportTempData['columns_filter']['users'] = $elem_selected;
                    $this->session->set(_REPORT_SESSION, $reportTempData);
                    $this->session->save();
                    Util::jump_to($jump_url . '&substep=columns_selection');
                }

                //set page
                if ($org_chart_subdivision == 0) {
                    $user_select->show_user_selector = true;
                    $user_select->show_group_selector = true;
                } else {
                    $user_select->show_user_selector = false;
                    $user_select->show_group_selector = false;
                }
                $user_select->show_orgchart_selector = true;
                //$user_select->show_orgchart_simple_selector = FALSE;
                //$user_select->multi_choice = TRUE;

                if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN && !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
                    $user_select->addFormInfo(
                        Form::getCheckbox($lang->def('_REPORT_FOR_ALL'), 'all_users', 'all_users', 1, ($reportTempData['columns_filter']['all_users'] ? 1 : 0)) .
                        Form::getBreakRow() .
                        Form::getHidden('org_chart_subdivision', 'org_chart_subdivision', $org_chart_subdivision) .
                        Form::getHidden('is_updating', 'is_updating', 1) .
                        Form::getHidden('substep', 'substep', 'user_selection') .
                        Form::getHidden('second_step', 'second_step', 1)
                    );
                }

                cout($this->page_title, 'content');

                $user_select->loadSelector(Util::str_replace_once('&', '&amp;', $jump_url),
                    false,
                    $this->lang->def('_CHOOSE_USER_FOR_REPORT'),
                    true);

                break;
            default:
                break;
        }
    }

    //Valutazione docenti
    public function get_doc_val_filter()
    {
        $back_url = $this->back_url;
        $jump_url = $this->jump_url;
        $next_url = $this->next_url;

        require_once _base_ . '/lib/lib.form.php';
        require_once _adm_ . '/lib/lib.directory.php';
        require_once _adm_ . '/class.module/class.directory.php';
        require_once _lms_ . '/lib/lib.course.php';

        $lang = Tangerine365Language::createInstance('report', 'framework');
        $glang = Tangerine365Language::createInstance('admin_course_managment', 'lms');

        $reportTempData = $this->session->get(_REPORT_SESSION);
        if (!isset($reportTempData['columns_filter'])) {
            $reportTempData['columns_filter'] = [];
        }

        if (Tangerine365\lib\Get::req('is_updating', DOTY_INT, 0) > 0) {
            $reportTempData['columns_filter']['showed_cols'] = Tangerine365\lib\Get::req('cols', DOTY_MIXED, []);
        }
        $this->session->set(_REPORT_SESSION, $reportTempData);
        $this->session->save();

        function is_showed($which, &$arr)
        {
            if (isset($arr['showed_cols'])) {
                return in_array($which, $arr['showed_cols']);
            } else {
                return false;
            }
        }

        if (isset($_POST['import_filter']) || isset($_POST['show_filter']) || isset($_POST['pre_filter'])) {
            $temp_url = $next_url;
            if (isset($_POST['pre_filter'])) {
                $temp_url .= '&show=1&nosave=1';
            }
            if (isset($_POST['show_filter'])) {
                $temp_url .= '&show=1';
            }
            Util::jump_to($temp_url);
        }

        cout($this->page_title
            . Form::openForm('user_report_rows_courses', $jump_url)
            . Form::getHidden('update_tempdata', 'update_tempdata', 1)
            . Form::getHidden('is_updating', 'is_updating', 1)

            . Form::getOpenFieldset($lang->def('_COURSE_FIELDS'), 'fieldset_course_fields')
            . Form::getCheckBox($lang->def('_COURSE_CODE'), 'col_sel_coursecode', 'cols[]', '_CODE_COURSE', is_showed('_CODE_COURSE', $reportTempData['columns_filter']))
            //.Form::getCheckBox($glang->def('_COURSE_NAME'), 'col_sel_coursename', 'cols[]', '_NAME_COURSE', is_showed('_NAME_COURSE', $reportTempData['columns_filter']))
            . Form::getCheckBox($glang->def('_CATEGORY'), 'col_sel_category', 'cols[]', '_COURSE_CATEGORY', is_showed('_COURSE_CATEGORY', $reportTempData['columns_filter']))
            . Form::getCheckBox($glang->def('_STATUS'), 'col_sel_status', 'cols[]', '_COURSESTATUS', is_showed('_COURSESTATUS', $reportTempData['columns_filter']))
            . Form::getCheckBox($glang->def('_CREATION_DATE', 'report'), 'col_sel_publication', 'cols[]', '_PUBLICATION_DATE', is_showed('_PUBLICATION_DATE', $reportTempData['columns_filter']))
            . Form::getCheckBox($glang->def('_NUM_CLASSROOM', 'report'), 'col_sel_numclassroom', 'cols[]', '_NUM_CLASSROOM', is_showed('_NUM_CLASSROOM', $reportTempData['columns_filter']))
            . Form::getCloseFieldset()

            . Form::getOpenFieldset($lang->def('_LEVEL_6', 'levels'), 'fieldset_course_fields')
            . Form::getCheckBox($lang->def('_MAX_SCORE'), 'col_hight_vote', 'cols[]', '_HIGH_VOTE', is_showed('_HIGH_VOTE', $reportTempData['columns_filter']))
            . Form::getCheckBox($lang->def('_MIN_SCORE'), 'col_less_vote', 'cols[]', '_LESS_VOTE', is_showed('_LESS_VOTE', $reportTempData['columns_filter']))
            . Form::getCheckBox($lang->def('_SCORE'), 'show_medium_vote', 'cols[]', '_MEDIUM_VOTE', is_showed('_MEDIUM_VOTE', $reportTempData['columns_filter']))
            . Form::getCloseFieldset()
            . Form::openButtonSpace()
            . Form::getBreakRow()
            //. Form::getButton('pre_filter', 'pre_filter', $lang->def('_SHOW_NOSAVE', 'report'))
            . Form::getButton('ok_filter', 'import_filter', 'Save and Generate')
            //. Form::getButton('show_filter', 'show_filter', $lang->def('_SAVE_SHOW'))
            . Form::getButton('undo_filter', 'undo_filter', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>');
    }

    //Valutazione corsi
    public function get_course_val_filter()
    {
        $back_url = $this->back_url;
        $jump_url = $this->jump_url;
        $next_url = $this->next_url;

        require_once _base_ . '/lib/lib.form.php';
        require_once _adm_ . '/lib/lib.directory.php';
        require_once _adm_ . '/class.module/class.directory.php';
        require_once _lms_ . '/lib/lib.course.php';

        $lang = Tangerine365Language::createInstance('report', 'framework');
        $glang = Tangerine365Language::createInstance('admin_course_managment', 'lms');

        $reportTempData = $this->session->get(_REPORT_SESSION);

        if (!isset($reportTempData['columns_filter'])) {
            $reportTempData['columns_filter'] = [];
        }

        if (Tangerine365\lib\Get::req('is_updating', DOTY_INT, 0) > 0) {
            $reportTempData['columns_filter']['showed_cols'] = Tangerine365\lib\Get::req('cols', DOTY_MIXED, []);
        }
        $this->session->set(_REPORT_SESSION, $reportTempData);
        $this->session->save();

        function is_showed($which, &$arr)
        {
            if (isset($arr['showed_cols'])) {
                return in_array($which, $arr['showed_cols']);
            } else {
                return false;
            }
        }

        if (isset($_POST['import_filter']) || isset($_POST['show_filter']) || isset($_POST['pre_filter'])) {
            $temp_url = $next_url;
            if (isset($_POST['pre_filter'])) {
                $temp_url .= '&show=1&nosave=1';
            }
            if (isset($_POST['show_filter'])) {
                $temp_url .= '&show=1';
            }
            Util::jump_to($temp_url);
        }

        cout($this->page_title
            . Form::openForm('user_report_rows_courses', $jump_url)
            . Form::getHidden('update_tempdata', 'update_tempdata', 1)
            . Form::getHidden('is_updating', 'is_updating', 1)

            . Form::getOpenFieldset($lang->def('_COURSE_FIELDS'), 'fieldset_course_fields')
            . Form::getCheckBox($lang->def('_COURSE_CODE'), 'col_sel_coursecode', 'cols[]', '_CODE_COURSE', is_showed('_CODE_COURSE', $reportTempData['columns_filter']))
            //.Form::getCheckBox($glang->def('_COURSE_NAME'), 'col_sel_coursename', 'cols[]', '_NAME_COURSE', is_showed('_NAME_COURSE', $reportTempData['columns_filter']))
            . Form::getCheckBox($glang->def('_CATEGORY'), 'col_sel_category', 'cols[]', '_COURSE_CATEGORY', is_showed('_COURSE_CATEGORY', $reportTempData['columns_filter']))
            . Form::getCheckBox($glang->def('_STATUS'), 'col_sel_status', 'cols[]', '_COURSESTATUS', is_showed('_COURSESTATUS', $reportTempData['columns_filter']))
            . Form::getCheckBox($glang->def('_CREATION_DATE', 'report'), 'col_sel_publication', 'cols[]', '_PUBLICATION_DATE', is_showed('_PUBLICATION_DATE', $reportTempData['columns_filter']))
            . Form::getCheckBox($glang->def('_LABEL'), 'col_sel_label', 'cols[]', '_COURSELABEL', is_showed('_COURSELABEL', $reportTempData['columns_filter']))
            . Form::getCheckBox($glang->def('_NUM_CLASSROOM', 'report'), 'col_sel_numclassroom', 'cols[]', '_NUM_CLASSROOM', is_showed('_NUM_CLASSROOM', $reportTempData['columns_filter']))
            . Form::getCloseFieldset()

            . Form::getOpenFieldset($lang->def('_COURSE', 'levels'), 'fieldset_course_fields')
            . Form::getCheckBox($lang->def('_MAX_SCORE'), 'col_hight_vote', 'cols[]', '_HIGH_VOTE', is_showed('_HIGH_VOTE', $reportTempData['columns_filter']))
            . Form::getCheckBox($lang->def('_MIN_SCORE'), 'col_less_vote', 'cols[]', '_LESS_VOTE', is_showed('_LESS_VOTE', $reportTempData['columns_filter']))
            . Form::getCheckBox($lang->def('_SCORE'), 'show_medium_vote', 'cols[]', '_MEDIUM_VOTE', is_showed('_MEDIUM_VOTE', $reportTempData['columns_filter']))
            . Form::getCloseFieldset()
            . Form::openButtonSpace()
            . Form::getBreakRow()
            //. Form::getButton('pre_filter', 'pre_filter', $lang->def('_SHOW_NOSAVE', 'report'))
            . Form::getButton('ok_filter', 'import_filter', 'Save and Generate')
            //. Form::getButton('show_filter', 'show_filter', $lang->def('_SAVE_SHOW'))
            . Form::getButton('undo_filter', 'undo_filter', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>');
    }

    public function show_report_user($report_data = null, $other = '')
    {
        if ($report_data === null) {
            cout($this->_get_users_query());
        } else {
            cout($this->_get_users_query('html', $report_data, $other));
        }
    }

    //Doc valutation
    public function show_report_doc_val($report_data = null, $other = '')
    {
        if ($report_data === null) {
            cout($this->_get_doc_val_query());
        } else {
            cout($this->_get_doc_val_query('html', $report_data, $other));
        }
    }

    //Course valutation
    public function show_report_course_val($report_data = null, $other = '')
    {
        if ($report_data === null) {
            cout($this->_get_course_val_query());
        } else {
            cout($this->_get_course_val_query('html', $report_data, $other));
        }
    }

    //Doc valutation
    public function _get_doc_val_query($type = 'html', $report_data = null, $other = '')
    {
        checkPerm('view', false, 'report', 'lms');
        $view_all_perm = checkPerm('view_all', true, 'report', 'lms');

        $lang = Tangerine365Language::createInstance('report', 'framework');

        if ($report_data == null) {
            $reportTempData = $this->session->get(_REPORT_SESSION);
        } else {
            $reportTempData = $report_data;
        }
        $tenant_id = $reportTempData['tenant_id'] ?? null;

        $all_courses = $reportTempData['rows_filter']['all_courses'];
        $course_selected = $reportTempData['rows_filter']['selected_courses'];

        if (!$view_all_perm) {
            if ($all_courses == true) {
                // get all course
                $result = sql_query('SELECT idCourse FROM %lms_course WHERE 1 ' . report_tenant_condition($tenant_id, 'tenant_id'));
                $course_selected = [];
                foreach ($result as $row) {
                    $course_selected[] = $row['idCourse'];
                }
            }
            //filter courses
            $all_courses = false;
            $admin_allcourses = false;
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $course_selected = array_intersect($admin_courses['course'], $course_selected);

            $reportTempData['rows_filter']['selected_courses'] = $course_selected;
            $this->session->set(_REPORT_SESSION, $reportTempData);
            $this->session->save();
        }

        $query = 'SELECT c.idCourse, c.code, c.name, c.idCategory, c.status, c.create_date, p.id_quest, p.title_quest'
            . ' FROM %lms_course AS c'
            . ' JOIN %lms_organization AS o ON o.idCourse = c.idCourse'
            . ' JOIN %lms_pollquest AS p ON p.id_poll = o.idResource'
            . " WHERE o.objectType = 'poll'"
            . report_tenant_condition($tenant_id, 'c.tenant_id', 'AND')
            . " AND p.type_quest = 'doc_valutation'"
            . ($all_courses ? '' : ' AND c.idCourse IN (' . implode(',', $course_selected) . ')')
            . ' GROUP BY c.idCourse, p.id_quest'
            . ' ORDER BY c.idCourse, p.id_quest';

        $result = sql_query($query);

        //echo "query_course: ". $query;

        $course_doc = [];
        $question_id = [];
        $question_answer = [];

        foreach ($result as $row) {
            $course_doc[$row['idCourse'] . '_' . $row['id_quest']] = $row;
            $question_id[$row['id_quest']] = $row['id_quest'];
        }

        //apply sub admin filters, if needed
        if (!$view_all_perm) {
            //filter users
            require_once _base_ . '/lib/lib.preference.php';
            $ctrlManager = new ControllerPreference();
            $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        }

        if (empty($question_id)) {
            return $lang->def('_EMPTY_SELECTION');
        } else {
            if (!$view_all_perm) {
                $query = 'SELECT pta.id_quest, MIN(' . self::numericAnswer('pta.more_info') . ') AS min_answer, MAX(' . self::numericAnswer('pta.more_info') . ') AS max_answer, SUM(' . self::numericAnswer('pta.more_info') . ') AS sum_answer, COUNT(*) AS num_answer'
                    . ' FROM %lms_polltrack_answer AS pta, %lms_polltrack AS pt'
                    . ' WHERE pta.id_track = pt.id_track AND pt.id_user IN (' . implode(',', $ctrl_users) . ') AND pta.id_quest IN (' . implode(',', $question_id) . ')'
                    . ' GROUP BY pta.id_quest';
            } else {
                $query = 'SELECT id_quest, MIN(' . self::numericAnswer('more_info') . ') AS min_answer, MAX(' . self::numericAnswer('more_info') . ') AS max_answer, SUM(' . self::numericAnswer('more_info') . ') AS sum_answer, COUNT(*) AS num_answer'
                    . ' FROM %lms_polltrack_answer'
                    . ' WHERE id_quest IN (' . implode(',', $question_id) . ')'
                    . ' GROUP BY id_quest';
            }

            $result = sql_query($query);

            foreach ($result as $row) {
                $question_answer[$row['id_quest']]['min_value'] = (float) $row['min_answer'];
                $question_answer[$row['id_quest']]['max_value'] = (float) $row['max_answer'];
                $question_answer[$row['id_quest']]['everage_value'] = number_format(($row['sum_answer'] / $row['num_answer']), 2);
            }

            return $this->_printTable_doc($type, $course_doc, $question_answer, $reportTempData['columns_filter']['showed_cols']);
        }
    }

    //Course valutation
    public function _get_course_val_query($type = 'html', $report_data = null, $other = '')
    {
        checkPerm('view', false, 'report', 'lms');
        $view_all_perm = checkPerm('view_all', true, 'report', 'lms');

        $lang = Tangerine365Language::createInstance('report', 'framework');

        if ($report_data == null) {
            $reportTempData = $this->session->get(_REPORT_SESSION);
        } else {
            $reportTempData = $report_data;
        }
        $tenant_id = $reportTempData['tenant_id'] ?? null;

        $all_courses = $reportTempData['rows_filter']['all_courses'];
        $course_selected = $reportTempData['rows_filter']['selected_courses'];

        if (!$view_all_perm) {
            if ($all_courses == true) {
                // get all course
                $result = sql_query('SELECT idCourse FROM %lms_course WHERE 1 ' . report_tenant_condition($tenant_id, 'tenant_id'));
                $course_selected = [];
                foreach ($result as $row) {
                    $course_selected[] = $row['idCourse'];
                }
            }
            //filter courses
            $all_courses = false;
            $admin_allcourses = false;
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $course_selected = array_intersect($admin_courses['course'], $course_selected);
            $reportTempData['rows_filter']['selected_courses'] = $course_selected;
            $this->session->set(_REPORT_SESSION, $reportTempData);
            $this->session->save();
        }

        $query = 'SELECT c.idCourse, c.code, c.name, c.idCategory, c.status, c.create_date, p.id_quest, title_quest'
            . ' FROM %lms_course AS c'
            . ' JOIN %lms_organization AS o ON o.idCourse = c.idCourse'
            . ' JOIN %lms_pollquest AS p ON p.id_poll = o.idResource'
            . " WHERE o.objectType = 'poll'"
            . report_tenant_condition($tenant_id, 'c.tenant_id', 'AND')
            . " AND p.type_quest = 'course_valutation'"
            . ($all_courses ? '' : ' AND c.idCourse IN (' . implode(',', $course_selected) . ')');

        $result = sql_query($query);

        $course_doc = [];
        $question_id = [];
        $question_answer = [];

        foreach ($result as $row) {
            // TICKET: #19866 - overwrite sam index for quest in course_doc
            $course_doc[$row['id_quest']] = $row;
            $question_id[$row['id_quest']] = $row['id_quest'];
        }

        //apply sub admin filters, if needed
        if (!$view_all_perm) {
            //filter users
            require_once _base_ . '/lib/lib.preference.php';
            $ctrlManager = new ControllerPreference();
            $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        }

        if (empty($question_id)) {
            return $lang->def('_EMPTY_SELECTION');
        } else {
            if (!$view_all_perm) {
                $query = 'SELECT pta.id_quest, MIN(' . self::numericAnswer('pta.more_info') . ') AS min_answer, MAX(' . self::numericAnswer('pta.more_info') . ') AS max_answer, SUM(' . self::numericAnswer('pta.more_info') . ') AS sum_answer, COUNT(*) AS num_answer'
                    . ' FROM %lms_polltrack_answer AS pta, %lms_polltrack AS pt'
                    . ' WHERE pta.id_track = pt.id_track AND pt.id_user IN (' . implode(',', $ctrl_users) . ') AND pta.id_quest IN (' . implode(',', $question_id) . ')'
                    . ' GROUP BY pta.id_quest';
            } else {
                $query = 'SELECT id_quest, MIN(' . self::numericAnswer('more_info') . ') AS min_answer, MAX(' . self::numericAnswer('more_info') . ') AS max_answer, SUM(' . self::numericAnswer('more_info') . ') AS sum_answer, COUNT(*) AS num_answer'
                    . ' FROM %lms_polltrack_answer'
                    . ' WHERE id_quest IN (' . implode(',', $question_id) . ')'
                    . ' GROUP BY id_quest';
            }

            $result = sql_query($query);

            foreach ($result as $row) {
                $question_answer[$row['id_quest']]['min_value'] = (float) $row['min_answer'];
                $question_answer[$row['id_quest']]['max_value'] = (float) $row['max_answer'];
                $question_answer[$row['id_quest']]['everage_value'] = number_format(($row['sum_answer'] / $row['num_answer']), 2);
            }

            return $this->_printTable_course($type, $course_doc, $question_answer, $reportTempData['columns_filter']['showed_cols']);
        }
    }

    public function _get_users_query($type = 'html', $report_data = null, $other = '')
    {
        checkPerm('view', false, 'report', 'lms');
        $view_all_perm = checkPerm('view_all', true, 'report', 'lms');

        //$jump_url, $alluser, $org_chart_subdivision, $start_time, $end_time
        if ($report_data == null) {
            $reportTempData = $this->session->get(_REPORT_SESSION);
        } else {
            $reportTempData = $report_data;
        }
        $tenant_id = $reportTempData['tenant_id'] ?? null;
        $this->metrics_tenant = $tenant_id;
        $all_courses = $reportTempData['rows_filter']['all_courses'];
        $course_selected = $reportTempData['rows_filter']['selected_courses'];

        $time_range = $reportTempData['columns_filter']['time_belt']['time_range'];
        $start_time = $reportTempData['columns_filter']['time_belt']['start_date'];
        $end_time = $reportTempData['columns_filter']['time_belt']['end_date'];
        $org_chart_subdivision = $reportTempData['columns_filter']['org_chart_subdivision'];
        $filter_cols = $reportTempData['columns_filter']['showed_cols'];
        $show_percent = (isset($reportTempData['columns_filter']['show_percent']) ? (bool) $reportTempData['columns_filter']['show_percent'] : true);

        $show_suspended = (isset($reportTempData['columns_filter']['show_suspended']) ? (bool) $reportTempData['columns_filter']['show_suspended'] : false);
        $only_students = (isset($reportTempData['columns_filter']['only_students']) ? (bool) $reportTempData['columns_filter']['only_students'] : false);

        $show_classrooms_editions = (isset($reportTempData['columns_filter']['show_classrooms_editions']) ? (bool) $reportTempData['columns_filter']['show_classrooms_editions'] : false);


        if ((int) $time_range != 0) {
            $start_time = date('Y-m-d H:i:s', time() - $time_range * 24 * 3600);
            $end_time = date('Y-m-d H:i:s');
        } else {
            $start_time = $start_time;
            $end_time = $end_time;
        }
        $alluser = $reportTempData['columns_filter']['all_users'];

        $output = '';

        $lang = Tangerine365Language::createInstance('course', 'framework');

        require_once _adm_ . '/lib/lib.directory.php';
        require_once _base_ . '/lib/lib.userselector.php';

        $acl_man = new Tangerine365ACLManager();
        $acl_man->include_suspended = true;
        $course_man = new Man_Course();

        $user_level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();

        if ($alluser == 0) {
            $user_selected = $acl_man->getAllUsersFromSelection($reportTempData['columns_filter']['users']);
        } else {
            $user_selected = $acl_man->getAllUsersIdst();
        }

        //apply filters for sub-admins
        if (!$view_all_perm) {
            //filter users
            $alluser = 0;
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $admin_users = $adminManager->getAdminUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $admin_users = $acl_man->getAllUsersFromSelection($admin_users);
            $user_selected = array_intersect($user_selected, $admin_users);
            unset($admin_users);

            //filter courses
            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            if ($all_courses) {
                $all_courses = false;
                $rs = sql_query('SELECT idCourse FROM %lms_course');
                $course_selected = [];
                while (list($id_course) = sql_fetch_row($rs)) {
                    $course_selected[] = $id_course;
                }
            }

            if (isset($admin_courses['course'][0])) {
                //No filter
            } elseif (isset($admin_courses['course'][-1])) {
                require_once _lms_ . '/lib/lib.catalogue.php';
                $cat_man = new Catalogue_Manager();

                $user_catalogue = $cat_man->getUserAllCatalogueId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                if (count($user_catalogue) > 0) {
                    $courses = [0];

                    foreach ($user_catalogue as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);

                        $courses = array_merge($courses, $catalogue_course);
                    }

                    foreach ($courses as $id_course) {
                        if ($id_course != 0) {
                            $admin_courses['course'][$id_course] = $id_course;
                        }
                    }
                } elseif (Tangerine365\lib\Get::sett('on_catalogue_empty', 'off') == 'on') {
                    //No filter
                }

                if (!empty($admin_courses['course'])) {
                    $_clist = array_values($admin_courses['course']);
                    $course_selected = array_intersect($course_selected, $_clist);
                } else {
                    $course_selected = [];
                }
            } else {
                $array_courses = [];
                $array_courses = array_merge($array_courses, $admin_courses['course']);

                if (!empty($admin_courses['coursepath'])) {
                    require_once _lms_ . '/lib/lib.coursepath.php';
                    $path_man = new CoursePath_Manager();
                    $coursepath_course = &$path_man->getAllCourses($admin_courses['coursepath']);
                    $array_courses = array_merge($array_courses, $coursepath_course);
                }
                if (!empty($admin_courses['catalogue'])) {
                    require_once _lms_ . '/lib/lib.catalogue.php';
                    $cat_man = new Catalogue_Manager();
                    foreach ($admin_courses['catalogue'] as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);
                        $array_courses = array_merge($array_courses, $catalogue_course);
                    }
                }
                $admin_courses['course'] = array_merge($admin_courses['course'], $array_courses);

                if (!empty($admin_courses['course'])) {
                    $_clist = array_values($admin_courses['course']);
                    $course_selected = array_intersect($course_selected, $_clist);
                } else {
                    $course_selected = [];
                }
            }

            unset($admin_courses);
        }

        if ($org_chart_subdivision == 1) {
            require_once _adm_ . '/lib/lib.orgchart.php';
            $org_man = new OrgChartManager();
            if ($alluser == 1) {
                $user_level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();

                if ($user_level != ADMIN_GROUP_GODADMIN && !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
                    $elem_selected = $user_selected;
                } else {
                    $elem_selected = $org_man->getAllGroupIdFolder();
                }
            } else {
                $elem_selected = $user_selected;
            }
            $org_name = $org_man->getFolderFormIdst($elem_selected);

            if ($user_level != ADMIN_GROUP_GODADMIN && !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
                require_once _base_ . '/lib/lib.preference.php';
                $adminManager = new AdminPreference();
                $admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());

                $org_name_temp = $org_name;
                $org_name = [];
                foreach ($org_name_temp as $id => $value) {
                    if (isset($admin_tree[$id])) {
                        $org_name[$id] = $value;
                    }
                }
            }
        } else {
            $elem_selected = [];
        }

        if (empty($user_selected)) {
            //no users to display
            $GLOBALS['page']->add($lang->def('_NULL_SELECTION'), 'content');

            return;
        }

        // Retrieve all the course
        $id_courses = [];
        if (!$show_classrooms_editions) {
            $q_courses = 'SELECT c.idCourse, c.code, c.name, c.description, c.course_type '
                . ' FROM %lms_course As c '
                . report_tenant_condition($tenant_id, 'c.tenant_id', 'WHERE')
                . ' ORDER BY c.code, c.name';
            $r_courses = sql_query($q_courses);
            foreach ($r_courses as $courseData) {
                //while (list($id, $code, $name, $description, $course_type) = sql_fetch_row($r_courses)) {
                $id = $courseData['idCourse'];
                $code = $courseData['code'];
                $name = $courseData['name'];
                $description = $courseData['description'];
                $course_type = $courseData['course_type'];

                $id_courses[$id] = [
                    'id_course' => $id,
                    'code' => $code,
                    'name' => $name,
                    'description' => $description,
                    'course_type' => $course_type,
                ];
            }
        } else {
            $q_courses = 'SELECT c.idCourse, c.code, c.name, c.description, c.course_type, d.id_date '
                . ' FROM %lms_course As c LEFT JOIN %lms_course_date AS d ON (c.idCourse = d.id_course) '
                . report_tenant_condition($tenant_id, 'c.tenant_id', 'WHERE')
                . ' ORDER BY c.code, c.name, d.code, d.name';
            $r_courses = sql_query($q_courses);
            foreach ($r_courses as $courseData) {
                $id = $courseData['idCourse'];
                $code = $courseData['code'];
                $name = $courseData['name'];
                $description = $courseData['description'];
                $course_type = $courseData['course_type'];
                $id_date = $courseData['id_date'];

                $index = $course_type == 'classroom' ? $id . '_' . $id_date : $id;
                $id_courses[$index] = [
                    'id_course' => $id,
                    'code' => $code,
                    'name' => $name,
                    'description' => $description,
                    'course_type' => $course_type,
                ];
            }
        }
        if (empty($id_courses)) {
            //no courses on the platform
            cout($lang->def('_NULL_COURSE_SELECTION'), 'content');

            return;
        }
        $id_coursedates = [];

        $date_now = Format::date(date('Y-m-d H:i:s'));

        $classrooms_editions_info = [];
        if ($show_classrooms_editions) {
            //retrieve classrooms info
            $query = 'SELECT d.*, MIN(dd.date_begin) AS date_1, MAX(dd.date_end) AS date_2 '
                . ' FROM %lms_course_date AS d JOIN %lms_course_date_day AS dd ON (d.id_date = dd.id_date) ' . ' AND dd.deleted = 0 '
                . (!$all_courses ? ' AND d.id_course IN (' . implode(',', $course_selected) . ') ' : '')
                . report_tenant_condition($tenant_id, 'd.tenant_id', 'AND')
                . ' GROUP BY dd.id_date';
            $res = sql_query($query);
            while ($obj = sql_fetch_object($res)) {
                $classrooms_editions_info['classrooms'][$obj->id_date] = $obj;

                $dateManager = new DateManager();
                $dateLocation = $dateManager->getDateClassrooms($obj->id_date, true);

                $obj->date_location = $dateLocation;
            }

            //retrieve editions info
            //TO DO ...
        }

        if (!$show_classrooms_editions) {
            if ($org_chart_subdivision == 0) {
                $query_course_user = 'SELECT cu.idUser, cu.idCourse, cu.date_first_access, cu.date_complete, cu.status '
                    . ' FROM %lms_courseuser AS cu JOIN %adm_user AS u ON (cu.idUser = u.idst) '
                    . ' WHERE cu.idUser IN ( ' . implode(',', $user_selected) . ' ) '
                    . '' /* enrolments carry no tenant: the user's and the course's tenant scope them */
                    . report_tenant_condition($tenant_id, 'u.tenant_id', 'AND')
                    . ($all_courses ? '' : 'AND cu.idCourse IN (' . implode(',', $course_selected) . ') ')
                    . ($show_suspended ? '' : ' AND u.valid = 1 ')
                    . ($only_students ? ' AND cu.level = 3 ' : '');
                if ($start_time != '' && $start_time) {
                    $query_course_user .= " AND (
                        CASE
                            WHEN cu.date_complete IS NOT NULL AND (cu.date_complete >= cu.date_first_access OR cu.date_first_access IS NULL) AND (cu.date_complete >= cu.date_inscr OR cu.date_inscr IS NULL) THEN cu.date_complete
                            WHEN cu.date_first_access IS NOT NULL AND (cu.date_first_access >= cu.date_complete OR cu.date_complete IS NULL) AND (cu.date_first_access >= cu.date_inscr OR cu.date_inscr IS NULL) THEN cu.date_first_access
                            ELSE cu.date_inscr
                        END
                    ) >= '" . $start_time . "' ";
                }
                if ($end_time != '' && $end_time) {
                    $query_course_user .= " AND (
                        CASE
                            WHEN cu.date_complete IS NOT NULL AND (cu.date_complete >= cu.date_first_access OR cu.date_first_access IS NULL) AND (cu.date_complete >= cu.date_inscr OR cu.date_inscr IS NULL) THEN cu.date_complete
                            WHEN cu.date_first_access IS NOT NULL AND (cu.date_first_access >= cu.date_complete OR cu.date_complete IS NULL) AND (cu.date_first_access >= cu.date_inscr OR cu.date_inscr IS NULL) THEN cu.date_first_access
                            ELSE cu.date_inscr
                        END
                    ) <= '" . $end_time . "'";
                }

                $num_iscr = [];
                $num_nobegin = [];
                $num_itinere = [];
                $num_end = [];
                $time_in_course = [];
                $effective_user = [];

                $re_course_user = sql_query($query_course_user);
                while (list($id_u, $id_c, $fisrt_access, $date_complete, $status) = sql_fetch_row($re_course_user)) {
                    if (isset($num_iscr[$id_c])) {
                        ++$num_iscr[$id_c];
                    } else {
                        $num_iscr[$id_c] = 1;
                    }
                    switch ($status) {
                        case _CUS_CONFIRMED:
                            break;
                        case _CUS_SUSPEND:
                            break;
                        case _CUS_SUBSCRIBED:
                            if (isset($num_nobegin[$id_c])) {
                                ++$num_nobegin[$id_c];
                            } else {
                                $num_nobegin[$id_c] = 1;
                            }
                            break;
                        case _CUS_BEGIN:
                            if (isset($num_itinere[$id_c])) {
                                ++$num_itinere[$id_c];
                            } else {
                                $num_itinere[$id_c] = 1;
                            }
                            break;
                        case _CUS_END:
                            if (isset($num_end[$id_c])) {
                                ++$num_end[$id_c];
                            } else {
                                $num_end[$id_c] = 1;
                            }
                            break;
                    }

                    $effective_user[] = $id_u;
                }
                if (!empty($effective_user)) {
                    $users_id_array = array_unique($effective_user);
                    $courseStat = new CoursestatsLms();

                    $course_ids = array_column($id_courses,'id_course');
                    $time_in_course2 = $courseStat->getTotalCourseTime($users_id_array,$course_ids);

                    $query_time = '
						SELECT idCourse, SUM(UNIX_TIMESTAMP(lastTime) - UNIX_TIMESTAMP(enterTime))
						FROM %lms_tracksession
						WHERE  idUser IN ( ' . implode(',', $users_id_array) . ' )  ';
                    if ($start_time != '' && $start_time) {
                        $query_time .= " AND enterTime >= '" . $start_time . "' ";
                    }
                    if ($end_time != '' && $end_time) {
                        $query_time .= " AND enterTime <= '" . $end_time . "' ";
                    }
                    $query_time .= ' GROUP BY idCourse ';

                    $re_time = sql_query($query_time);

                    while (list($id_c, $time_num) = sql_fetch_row($re_time)) {
//                        $time_in_course[$id_c] = $time_num;
                        if (!empty($time_num) && $time_num != '0') {
                            $time_in_course[$id_c] = $time_num;
                        } else {
                            $time_in_course[$id_c] = $time_in_course2[$id_c] ?? 0;
                        }
                    }
                }

                $this->metrics_scope = $user_selected;
                $output .= $this->_printTable_users(
                    $type,
                    $acl_man,
                    $id_courses,
                    $num_iscr,
                    $num_nobegin,
                    $num_itinere,
                    $num_end,
                    $time_in_course,
                    $filter_cols,
                    $show_percent,
                    $show_classrooms_editions,
                    $classrooms_editions_info,
                    true,
                    ''
                );
            } else {
                $first = true;
                reset($org_name);
                foreach ($org_name as $idst_group => $folder_name) {
                    if ($first) {
                        //$first = FALSE;
                    } else {
                        $output .= '<br /><br /><br />';
                    }
                    $output .= '<div class="datasummary">'
                        . '<b>' . $lang->def('_FOLDER_NAME') . ' :</b> ' . $folder_name['name']
                        . ($folder_name['type_of_folder'] == ORG_CHART_WITH_DESCENDANTS ? ' (' . $lang->def('_WITH_DESCENDANTS') . ')' : '') . '<br />';
                    if (($start_time != '' && $start_time) || ($end_time != '' && $end_time)) {
                        $output .= '<b>' . $lang->def('_TIME_BELT_2') . ' :</b> '
                            . ($start_time != '' && $start_time
                                ? ' <b>' . $lang->def('_START_TIME') . ' </b>' . Format::date($start_time, 'date')
                                : '')
                            . ($end_time != '' && $end_time
                                ? ' <b>' . $lang->def('_TO') . ' </b>' . Format::date($end_time, 'date')
                                : '')
                            . '<br />';
                    }

                    $group_user = $acl_man->getGroupAllUser($idst_group);
                    $query_course_user = 'SELECT cu.idUser, cu.idCourse, cu.date_first_access, cu.date_complete, cu.status '
                        . ' FROM %lms_courseuser AS cu JOIN %adm_user AS u ON (cu.idUser = u.idst) '
                        . ' WHERE cu.idUser IN ( ' . implode(',', $group_user) . ' ) '
                        . '' /* enrolments carry no tenant: the user's and the course's tenant scope them */
                        . report_tenant_condition($tenant_id, 'u.tenant_id', 'AND')
                        . ($all_courses ? '' : 'AND cu.idCourse IN (' . implode(',', $course_selected) . ') ')
                        . ($show_suspended ? '' : ' AND u.valid = 1 ')
                        . ($only_students ? ' AND cu.level = 3 ' : '');
                    if ($start_time != '' && $start_time) {
                        $query_course_user .= " AND cu.date_complete >= '" . $start_time . "' ";
                    }
                    if ($end_time != '' && $end_time) {
                        $query_course_user .= " AND cu.date_complete <= '" . $end_time . "'  AND cu.level='3'";
                    }

                    $num_iscr = [];
                    $num_nobegin = [];
                    $num_itinere = [];
                    $num_end = [];
                    $time_in_course = [];
                    $effective_user = [];

                    $re_course_user = sql_query($query_course_user);
                    while (list($id_u, $id_c, $fisrt_access, $date_complete) = sql_fetch_row($re_course_user)) {
                        if (isset($num_iscr[$id_c])) {
                            ++$num_iscr[$id_c];
                        } else {
                            $num_iscr[$id_c] = 1;
                        }

                        if ($fisrt_access === null) {
                            //never enter
                            if (isset($num_nobegin[$id_c])) {
                                ++$num_nobegin[$id_c];
                            } else {
                                $num_nobegin[$id_c] = 1;
                            }
                        } elseif ($date_complete === null) {
                            //enter
                            if (isset($num_itinere[$id_c])) {
                                ++$num_itinere[$id_c];
                            } else {
                                $num_itinere[$id_c] = 1;
                            }
                        } else {
                            //complete
                            if (isset($num_end[$id_c])) {
                                ++$num_end[$id_c];
                            } else {
                                $num_end[$id_c] = 1;
                            }
                        }
                        $effective_user[] = $id_u;
                    }
                    if (!empty($group_user)) {
                        $query_time = '
						SELECT idCourse, SUM(UNIX_TIMESTAMP(lastTime) - UNIX_TIMESTAMP(enterTime))
						FROM %lms_tracksession
						WHERE  idUser IN ( ' . implode(',', $group_user) . ' )  ';
                        if ($start_time != '' && $start_time) {
                            $query_time .= " AND enterTime >= '" . $start_time . "' ";
                        }
                        if ($end_time != '' && $end_time) {
                            $query_time .= " AND enterTime <= '" . $end_time . "' ";
                        }
                        $query_time .= ' GROUP BY idCourse ';

                        $re_time = sql_query($query_time);
                        while (list($id_c, $time_num) = sql_fetch_row($re_time)) {
                            $time_in_course[$id_c] = $time_num;
                        }
                    }
                    reset($id_courses);

                    $this->metrics_scope = $group_user;
                    $output .= $this->_printTable_users(
                        $type,
                        $acl_man,
                        $id_courses,
                        $num_iscr,
                        $num_nobegin,
                        $num_itinere,
                        $num_end,
                        $time_in_course,
                        $filter_cols,
                        $show_percent,
                        $show_classrooms_editions,
                        $classrooms_editions_info,
                        $first,
                        $output
                    );

                    if ($first) {
                        $first = false;
                    }
                }
            }
        }
        else {
            //check classrooms and editions

            if ($org_chart_subdivision == 0) {
                $query_course_user = 'SELECT cu.idUser, cu.idCourse, cu.date_first_access, cu.date_complete, cu.status, c.course_type, d.id_date '
                    . ' FROM %lms_courseuser AS cu JOIN %lms_course AS c JOIN %adm_user AS u ON cu.idCourse = c.idCourse AND cu.idUser = u.idst '
                    . ' LEFT JOIN %lms_course_date AS d JOIN %lms_course_date_user AS du ON du.id_date=d.id_date '
                    . ' ON du.id_user = cu.idUser AND d.id_course = cu.idCourse '
                    . ' WHERE cu.idUser IN ( ' . implode(',', $user_selected) . ' ) '
                    . '' /* enrolments carry no tenant: the user's and the course's tenant scope them */
                    . report_tenant_condition($tenant_id, 'u.tenant_id', 'AND')
                    . ($all_courses ? '' : 'AND cu.idCourse IN (' . implode(',', $course_selected) . ')')
                    . ($show_suspended ? '' : ' AND u.valid = 1 ')
                    . ($only_students ? ' AND cu.level = 3 ' : '');
                if ($start_time != '' && $start_time) {
                    $query_course_user .= " AND cu.date_complete >= '" . $start_time . "' ";
                }
                if ($end_time != '' && $end_time) {
                    $query_course_user .= " AND cu.date_complete <= '" . $end_time . "'";
                }

                $num_iscr = [];
                $num_nobegin = [];
                $num_itinere = [];
                $num_end = [];
                $time_in_course = [];
                $effective_user = [];

                $re_course_user = sql_query($query_course_user);
                while (list($id_u, $id_c, $fisrt_access, $date_complete, $status, $course_type, $id_date) = sql_fetch_row($re_course_user)) {
                    $index = $course_type == 'classroom' ? $id_c . '_' . $id_date : $id_c;

                    if (isset($num_iscr[$index])) {
                        ++$num_iscr[$index];
                    } else {
                        $num_iscr[$index] = 1;
                    }
                    switch ($status) {
                        case _CUS_CONFIRMED:
                            break;
                        case _CUS_SUSPEND:
                            break;
                        case _CUS_SUBSCRIBED:
                            if (isset($num_nobegin[$index])) {
                                ++$num_nobegin[$index];
                            } else {
                                $num_nobegin[$index] = 1;
                            }
                            break;
                        case _CUS_BEGIN:
                            if (isset($num_itinere[$index])) {
                                ++$num_itinere[$index];
                            } else {
                                $num_itinere[$index] = 1;
                            }
                            break;
                        case _CUS_END:
                            if (isset($num_end[$index])) {
                                ++$num_end[$index];
                            } else {
                                $num_end[$index] = 1;
                            }
                            break;
                    }

                    if (!in_array($id_u, $effective_user)) {
                        $effective_user[] = $id_u;
                    }
                }

                if (!empty($effective_user)) {
                    $query_time = 'SELECT idCourse, SUM(UNIX_TIMESTAMP(lastTime) - UNIX_TIMESTAMP(enterTime)) '
                        . ' FROM %lms_tracksession WHERE  idUser IN ( ' . implode(',', $effective_user) . ' ) ';
                    if ($start_time != '' && $start_time) {
                        $query_time .= " AND enterTime >= '" . $start_time . "' ";
                    }
                    if ($end_time != '' && $end_time) {
                        $query_time .= " AND enterTime <= '" . $end_time . "' ";
                    }
                    $query_time .= ' GROUP BY idCourse ';
                    $re_time = sql_query($query_time);
                    while (list($id_c, $time_num) = sql_fetch_row($re_time)) {
                        $time_in_course[$id_c] = $time_num;
                    }
                }

                $this->metrics_scope = $user_selected;
                $output .= $this->_printTable_users(
                    $type,
                    $acl_man,
                    $id_courses,
                    $num_iscr,
                    $num_nobegin,
                    $num_itinere,
                    $num_end,
                    $time_in_course,
                    $filter_cols,
                    $show_percent,
                    $show_classrooms_editions,
                    $classrooms_editions_info,
                    true,
                    ''
                );
            }
            else {
                $first = true;
                reset($org_name);
                foreach ($org_name as $idst_group => $folder_name) {
                    if ($first) {
                        //$first = FALSE;
                    } else {
                        $output .= '<br /><br /><br />';
                    }
                    $output .= '<div class="datasummary">'
                        . '<b>' . $lang->def('_FOLDER_NAME') . ' :</b> ' . $folder_name['name']
                        . ($folder_name['type_of_folder'] == ORG_CHART_WITH_DESCENDANTS ? ' (' . $lang->def('_WITH_DESCENDANTS') . ')' : '') . '<br />';
                    if (($start_time != '' && $start_time) || ($end_time != '' && $end_time)) {
                        $output .= '<b>' . $lang->def('_TIME_BELT_2') . ' :</b> '
                            . ($start_time != '' && $start_time
                                ? ' <b>' . $lang->def('_START_TIME') . ' </b>' . Format::date($start_time, 'date')
                                : '')
                            . ($end_time != '' && $end_time
                                ? ' <b>' . $lang->def('_TO') . ' </b>' . Format::date($end_time, 'date')
                                : '')
                            . '<br />';
                    }

                    $group_user = $acl_man->getGroupAllUser($idst_group);

                    $query_course_user = 'SELECT cu.idUser, cu.idCourse, cu.date_first_access, cu.date_complete, cu.status, c.course_type, d.id_date '
                        . ' FROM %lms_courseuser AS cu JOIN %lms_course AS c JOIN %adm_user AS u ON cu.idCourse = c.idCourse AND cu.idUser = u.idst '
                        . ' LEFT JOIN (%lms_course_date AS d JOIN %lms_course_date_user AS du ON du.id_date=d.id_date '
                        . ' ON du.id_user = cu.idUser AND d.id_course = cu.idCourse '
                        . ' WHERE cu.idUser IN ( ' . implode(',', $group_user) . ' ) '
                        . '' /* enrolments carry no tenant: the user's and the course's tenant scope them */
                        . report_tenant_condition($tenant_id, 'u.tenant_id', 'AND')
                        . ($all_courses ? '' : 'AND cu.idCourse IN (' . implode(',', $course_selected) . ')')
                        . ($show_suspended ? '' : ' AND u.valid = 1 ')
                        . ($only_students ? ' AND cu.level = 3 ' : '');
                    if ($start_time != '' && $start_time) {
                        $query_course_user .= " AND cu.date_complete >= '" . $start_time . "' ";
                    }
                    if ($end_time != '' && $end_time) {
                        $query_course_user .= " AND cu.date_complete <= '" . $end_time . "'";
                    }

                    $num_iscr = [];
                    $num_nobegin = [];
                    $num_itinere = [];
                    $num_end = [];
                    $time_in_course = [];
                    $effective_user = [];

                    //$re_course_user = sql_query($query_course_user);
                    //while(list($id_u, $id_c, $fisrt_access, $date_complete) = sql_fetch_row($re_course_user)) {
                    $re_course_user = sql_query($query_course_user);
                    while (list($id_u, $id_c, $fisrt_access, $date_complete, $status, $course_type, $id_date) = sql_fetch_row($re_course_user)) {
                        $index = $course_type == 'classroom' ? $id_c . '_' . $id_date : $id_c;

                        if (isset($num_iscr[$index])) {
                            ++$num_iscr[$index];
                        } else {
                            $num_iscr[$index] = 1;
                        }
                        if ($fisrt_access === null) {
                            //never enter
                            if (isset($num_nobegin[$index])) {
                                ++$num_nobegin[$index];
                            } else {
                                $num_nobegin[$index] = 1;
                            }
                        } elseif ($date_complete === null) {
                            //enter
                            if (isset($num_itinere[$index])) {
                                ++$num_itinere[$index];
                            } else {
                                $num_itinere[$index] = 1;
                            }
                        } else {
                            //complete
                            if (isset($num_end[$index])) {
                                ++$num_end[$index];
                            } else {
                                $num_end[$index] = 1;
                            }
                        }

                        if (!in_array($id_u, $effective_user)) {
                            $effective_user[] = $id_u;
                        }
                    }

                    if (!empty($group_user)) {
                        $query_time = 'SELECT idCourse, SUM(UNIX_TIMESTAMP(lastTime) - UNIX_TIMESTAMP(enterTime)) '
                            . ' FROM %lms_tracksession WHERE  idUser IN ( ' . implode(',', $group_user) . ' ) ';
                        if ($start_time != '' && $start_time) {
                            $query_time .= " AND enterTime >= '" . $start_time . "' ";
                        }
                        if ($end_time != '' && $end_time) {
                            $query_time .= " AND enterTime <= '" . $end_time . "' ";
                        }
                        $query_time .= ' GROUP BY idCourse ';
                        $re_time = sql_query($query_time);
                        while (list($id_c, $time_num) = sql_fetch_row($re_time)) {
                            $time_in_course[$id_c] = $time_num;
                        }
                    }

                    reset($id_courses);

                    $this->metrics_scope = $group_user;
                    $output .= $this->_printTable_users(
                        $type,
                        $acl_man,
                        $id_courses,
                        $num_iscr,
                        $num_nobegin,
                        $num_itinere,
                        $num_end,
                        $time_in_course,
                        $filter_cols,
                        $show_percent,
                        $show_classrooms_editions,
                        $classrooms_editions_info,
                        $first,
                        $output
                    );

                    if ($first) {
                        //$first = FALSE;
                    }
                }
            }
        }

        return $output;
    }

    protected function _translateCourseType($ctype)
    {
        $output = '';
        switch ($ctype) {
            case 'elearning':
                $output = Lang::t('_ELEARNING', 'standard');
                break;
            case 'classroom':
                $output = Lang::t('_CLASSROOM', 'standard');
                break;
            case 'assessment':
                $output = Lang::t('_ASSESSMENT', 'standard');
                break;
        }

        return $output;
    }

    /** @var array|null user ids the compliance and performance columns look at, set before each table is printed */
    protected $metrics_scope = null;

    /** @var int|null tenant the report runs for (same filter as the Enrolled / Completed columns) */
    protected $metrics_tenant = null;

    /**
     * Compliance and performance columns of the statistics category: key => [label, default label].
     */
    public function _course_metric_columns()
    {
        return [
            '_CM_OVERDUE' => ['Overdue learners'],
            '_CM_COMPLIANCE_RATE' => ['Compliance rate (%)'],
            '_CM_STALLED' => ['Stalled learners (30+ days inactive)'],
            '_CM_NOT_STARTED' => ['Not started after 14 days'],
            '_CM_AVG_DAYS' => ['Average days to complete'],
            '_CM_AVG_SCORE' => ['Average score'],
            '_CM_AVG_TIME' => ['Average time per learner (min)'],
            '_CM_ACTIVE_30' => ['Active learners (last 30 days)'],
            '_CM_LAST_ACTIVITY' => ['Last activity'],
            '_CM_CERT_ISSUED' => ['Certificates issued'],
            '_CM_CERT_EXPIRING' => ['Certificates expiring (90 days)'],
            '_CM_CERT_EXPIRED' => ['Certificates expired'],
            '_CM_TEST_PASS_RATE' => ['Test pass rate (%)'],
            '_CM_TEST_AVG' => ['Average test score'],
            '_CM_TEST_ATTEMPTS' => ['Average test attempts per learner'],
        ];
    }

    protected function _course_metric_label($key)
    {
        $columns = $this->_course_metric_columns();

        return Lang::t($key, 'report', [], false, $columns[$key][0]);
    }

    /**
     * Compliance and performance figures per course, from two batch queries.
     *
     * They describe the current state of the learners (level student, active accounts) and ignore the time period
     * of the report. Overdue is worked out by ComplianceRules.
     *
     * @param array|null $users      user ids to look at, null = every learner
     * @param array      $course_ids
     * @param int|null   $tenant_id  only enrolments and accounts of this tenant, like the Enrolled / Completed columns
     *
     * @return array idCourse => [overdue, compliance_rate, stalled, not_started, avg_days, avg_score, avg_time, active_30, last_activity]
     */
    public function _load_course_metrics($users, array $course_ids, array $cols = [], $tenant_id = null)
    {
        require_once _lms_ . '/lib/lib.compliance.php';

        $course_ids = array_values(array_unique(array_filter(array_map('intval', $course_ids))));
        if (empty($course_ids)) {
            return [];
        }
        if ($users !== null && empty($users)) {
            return [];
        }
        $userCondition = $users === null ? '' : ' AND %USER% IN (' . implode(',', array_map('intval', $users)) . ')';
        $courseCondition = ' AND %COURSE% IN (' . implode(',', $course_ids) . ')';
        $scope = function ($user, $course) use ($userCondition, $courseCondition) {
            return str_replace(['%USER%', '%COURSE%'], [$user, $course], $userCondition . $courseCondition);
        };

        // last activity and time spent, per learner and course
        $activity = [];
        $query = 'SELECT idUser, idCourse, MAX(lastTime), SUM(UNIX_TIMESTAMP(lastTime) - UNIX_TIMESTAMP(enterTime))'
            . ' FROM %lms_tracksession WHERE 1 = 1' . $scope('idUser', 'idCourse') . ' GROUP BY idUser, idCourse';
        $res = sql_query($query);
        while ($res && (list($id_u, $id_c, $last, $seconds) = sql_fetch_row($res))) {
            $activity[$id_u . '_' . $id_c] = [$last, (int) $seconds];
        }

        $query = 'SELECT cu.idUser, cu.idCourse, cu.status, cu.date_inscr, cu.date_first_access, cu.date_complete,'
            . ' cu.date_expire_validity, cu.score_given, c.date_end, c.valid_time'
            . ' FROM %lms_courseuser cu JOIN %lms_course c ON c.idCourse = cu.idCourse JOIN %adm_user u ON u.idst = cu.idUser'
            . ' WHERE cu.level = 3 AND u.valid = 1'
            . ($tenant_id !== null ? ' AND cu.tenant_id = ' . (int) $tenant_id . ' AND u.tenant_id = ' . (int) $tenant_id . ' ' : '')
            . $scope('cu.idUser', 'cu.idCourse');

        $toTime = function ($value) {
            $value = trim((string) $value);
            if ($value === '' || strpos($value, '0000-00-00') === 0 || strpos($value, '1900-01-01') === 0) {
                return null;
            }
            $t = strtotime($value);

            return $t === false ? null : $t;
        };
        $today = strtotime('today');

        require_once _lms_ . '/lib/lib.reportstats.php';
        $certs = array_intersect(['_CM_CERT_ISSUED', '_CM_CERT_EXPIRING', '_CM_CERT_EXPIRED'], $cols) ? ReportStats::certificates($users, $course_ids) : [];
        $tests = array_intersect(['_CM_TEST_PASS_RATE', '_CM_TEST_AVG', '_CM_TEST_ATTEMPTS'], $cols) ? ReportStats::tests($users, $course_ids) : [];

        $sums = [];
        $res = sql_query($query);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $id_c = (int) $row['idCourse'];
            $s = &$sums[$id_c];
            if ($s === null) {
                $s = ['n' => 0, 'overdue' => 0, 'stalled' => 0, 'not_started' => 0, 'days_sum' => 0, 'days_n' => 0,
                    'score_sum' => 0.0, 'score_n' => 0, 'time_sum' => 0, 'time_n' => 0, 'active' => 0, 'last' => null,
                    'cert_issued' => 0, 'cert_expiring' => 0, 'cert_expired' => 0, 'test_scores' => [], 'test_passed' => 0, 'test_failed' => 0, 'test_attempts' => []];
            }
            ++$s['n'];

            $due = ComplianceRules::dueDate($row);
            $state = ComplianceRules::state((int) $row['status'], $due, $today);
            $enrolled = $toTime($row['date_inscr']);
            [$lastRaw, $seconds] = $activity[$row['idUser'] . '_' . $id_c] ?? [null, 0];
            $last = $toTime($lastRaw);

            if ($state === ComplianceRules::STATE_OVERDUE) {
                ++$s['overdue'];
            }
            if ($state === ComplianceRules::STATE_COMPLETED) {
                $completed = $toTime($row['date_complete']);
                if ($enrolled !== null && $completed !== null) {
                    $s['days_sum'] += max(0, ComplianceRules::daysBetween($enrolled, $completed));
                    ++$s['days_n'];
                }
                if ($row['score_given'] !== null && $row['score_given'] !== '') {
                    $s['score_sum'] += (float) $row['score_given'];
                    ++$s['score_n'];
                }
            } else {
                if ($last !== null && ComplianceRules::daysBetween($last, $today) >= 30) {
                    ++$s['stalled'];
                }
                if ($last === null && $enrolled !== null && ComplianceRules::daysBetween($enrolled, $today) >= 14) {
                    ++$s['not_started'];
                }
            }
            if ($last !== null) {
                if (ComplianceRules::daysBetween($last, $today) < 30) {
                    ++$s['active'];
                }
                $s['last'] = max($s['last'] ?? 0, $last);
            }
            if ($seconds > 0) {
                $s['time_sum'] += $seconds;
                ++$s['time_n'];
            }

            $pair = $row['idUser'] . '_' . $id_c;
            if (isset($certs[$pair])) {
                ++$s['cert_issued'];
                $certState = ReportStats::certificateStatus($certs[$pair], $toTime($row['date_expire_validity']), $today);
                if ($certState === ReportStats::CERT_EXPIRING) {
                    ++$s['cert_expiring'];
                } elseif ($certState === ReportStats::CERT_EXPIRED) {
                    ++$s['cert_expired'];
                }
            }
            if (isset($tests[$pair])) {
                $s['test_scores'] = array_merge($s['test_scores'], $tests[$pair]['scores']);
                $s['test_passed'] += $tests[$pair]['passed'];
                $s['test_failed'] += $tests[$pair]['failed'];
                $s['test_attempts'][] = $tests[$pair]['attempts'];
            }
            unset($s);
        }

        $metrics = [];
        foreach ($sums as $id_c => $s) {
            $metrics[$id_c] = [
                '_CM_OVERDUE' => $s['overdue'],
                '_CM_COMPLIANCE_RATE' => $s['n'] > 0 ? round(($s['n'] - $s['overdue']) / $s['n'] * 100, 1) : '',
                '_CM_STALLED' => $s['stalled'],
                '_CM_NOT_STARTED' => $s['not_started'],
                '_CM_AVG_DAYS' => $s['days_n'] > 0 ? round($s['days_sum'] / $s['days_n'], 1) : '',
                '_CM_AVG_SCORE' => $s['score_n'] > 0 ? round($s['score_sum'] / $s['score_n'], 1) : '',
                '_CM_AVG_TIME' => $s['time_n'] > 0 ? round($s['time_sum'] / $s['time_n'] / 60, 1) : '',
                '_CM_ACTIVE_30' => $s['active'],
                '_CM_LAST_ACTIVITY' => $s['last'] !== null ? date('Y-m-d H:i:s', $s['last']) : '',
                '_CM_CERT_ISSUED' => $s['cert_issued'],
                '_CM_CERT_EXPIRING' => $s['cert_expiring'],
                '_CM_CERT_EXPIRED' => $s['cert_expired'],
                '_CM_TEST_PASS_RATE' => ($s['test_passed'] + $s['test_failed']) > 0 ? round($s['test_passed'] / ($s['test_passed'] + $s['test_failed']) * 100, 1) : '',
                '_CM_TEST_AVG' => ReportStats::average($s['test_scores']),
                '_CM_TEST_ATTEMPTS' => ReportStats::average($s['test_attempts']),
            ];
        }

        return $metrics;
    }

    public function _printTable_users(
        $type,
        &$acl_man,
        &$id_courses,
        &$num_iscr,
        &$num_nobegin,
        &$num_itinere,
        &$num_end,
        &$time_in_course,
        $filter_cols,
        $show_percent,
        $show_classrooms_editions,
        &$classrooms_editions_info,
        $first = true,
        $output = '')
    {
        require_once _lms_ . '/admin/modules/report/report_tableprinter.php';
        $buffer = new ReportTablePrinter($type);

        if (!$first && $type == 'xls') {
            $buffer->buffer = '';
        }

        if ($first && $type == 'xls' && $buffer->buffer != '') {
            $buffer->buffer = $buffer->buffer . $output;
        }

        //**** LRZ
        require_once _adm_ . '/lib/lib.customfield.php';
        $fman = new CustomFieldList();

        $fieldsCourse = $fman->getCustomFields('COURSE');
        $customCourse = [];
        foreach ($fieldsCourse as $keyCourse => $valCourse) {
            $customCourse[] = ['id' => $keyCourse, 'label' => $valCourse];
        }
        //****

        require_once _lms_ . '/admin/models/LabelAlms.php';
        $label_model = new LabelAlms();

        $output = '';

        require_once _lms_ . '/lib/lib.course.php';

        $lang = Tangerine365Language::createInstance('course', 'lms');
        $course_lang = Tangerine365Language::createInstance('course', 'lms');
        $rg_lang = Tangerine365Language::createInstance('report', 'framework');

        $colspan_course = 0;
        if (in_array('_CODE_COURSE', $filter_cols)) {
            ++$colspan_course;
        }
        ++$colspan_course;
        if (in_array('_COURSE_CATEGORY', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_COURSESTATUS', $filter_cols)) {
            ++$colspan_course;
        }

        if (in_array('_COURSECATALOGUE', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_PUBLICATION_DATE', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_COURSELABEL', $filter_cols)) {
            ++$colspan_course;
        }

        if (in_array('_LANGUAGE', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_DIFFICULT', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_DATE_BEGIN', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_DATE_END', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_TIME_BEGIN', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_TIME_END', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_MAX_NUM_SUBSCRIBED', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_MIN_NUM_SUBSCRIBED', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_CREDITS', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_PRICE', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_ADVANCE', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_COURSE_TYPE', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_AUTOREGISTRATION_CODE', $filter_cols)) {
            ++$colspan_course;
        }

        // LRZ - custom course field
        foreach ($customCourse as $keyCourse => $valCourse) {
            if (in_array('_' . $valCourse['label'], $filter_cols)) {
                ++$colspan_course;
            }
        }

        $colspan_classrooms_editions = 0;
        if ($show_classrooms_editions) {
            if (in_array('_TH_CLASSROOM_CODE', $filter_cols)) {
                ++$colspan_classrooms_editions;
            }
            if (in_array('_TH_CLASSROOM_NAME', $filter_cols)) {
                ++$colspan_classrooms_editions;
            }
            if (in_array('_TH_CLASSROOM_LOCATION', $filter_cols)) {
                ++$colspan_classrooms_editions;
            }
            if (in_array('_TH_CLASSROOM_MIN_DATE', $filter_cols)) {
                ++$colspan_classrooms_editions;
            }
            if (in_array('_TH_CLASSROOM_MAX_DATE', $filter_cols)) {
                ++$colspan_classrooms_editions;
            }
        } else {
            if (!$show_classrooms_editions && in_array('_NUM_CLASSROOM', $filter_cols)) {
                ++$colspan_course;
            }
        }

        $colspan_stats = 0;
        if (in_array('_WAITING', $filter_cols)) {
            $colspan_stats += ($show_percent ? 2 : 1);
        }
        if (in_array('_INSCR', $filter_cols)) {
            $colspan_stats += ($show_percent ? 2 : 1);
        }
        if (in_array('_MUSTBEGIN', $filter_cols)) {
            $colspan_stats += ($show_percent ? 2 : 1);
        }
        if (in_array('_USER_STATUS_BEGIN', $filter_cols)) {
            $colspan_stats += ($show_percent ? 2 : 1);
        }
        if (in_array('_COMPLETECOURSE', $filter_cols)) {
            $colspan_stats += ($show_percent ? 2 : 1);
        }

        $buffer->openTable(/*$rg_lang->def('_STATISTICS'), $rg_lang->def('_RG_SUMMAMRY_MANAGMENT')*/);

        $th1 = [
            ['colspan' => ($colspan_course + $colspan_classrooms_editions), 'style' => 'align-center', 'value' => $lang->def('_COURSE')],
            ['colspan' => $colspan_stats, 'style' => 'align-center', 'value' => $rg_lang->def('_USERS')],
        ];

        $th2 = [];
        $th2[] = ['colspan' => $colspan_course, 'value' => ''];
        if ($show_classrooms_editions) {
            $th2[] = ['colspan' => $colspan_classrooms_editions, 'style' => 'align-center', 'value' => Lang::t('_CLASSROOM', 'classroom')];
        }

        if (in_array('_WAITING', $filter_cols)) {
            $th2[] = ['colspan' => ($show_percent ? 2 : 1), 'style' => 'align-center', 'value' => '<b>' . $rg_lang->def('_WAITING', 'standard') . '</b>'];
        }

        if (in_array('_INSCR', $filter_cols)) {
            $th2[] = ['colspan' => ($show_percent ? 2 : 1), 'style' => 'align-center', 'value' => '<b>' . $rg_lang->def('_USER_STATUS_SUBS') . '</b>'];
        }
        if (in_array('_MUSTBEGIN', $filter_cols)) {
            $th2[] = ['colspan' => ($show_percent ? 2 : 1), 'style' => 'align-center', 'value' => '<b>' . $rg_lang->def('_MUSTBEGIN') . '</b>'];
        }
        if (in_array('_USER_STATUS_BEGIN', $filter_cols)) {
            $th2[] = ['colspan' => ($show_percent ? 2 : 1), 'style' => 'align-center', 'value' => '<b>' . $rg_lang->def('_USER_STATUS_BEGIN') . '</b>'];
        }
        if (in_array('_COMPLETECOURSE', $filter_cols)) {
            $th2[] = ['colspan' => ($show_percent ? 2 : 1), 'style' => 'align-center', 'value' => '<b>' . $rg_lang->def('_COMPLETED') . '</b>'];
        }

        $th3 = [];

        if (in_array('_CODE_COURSE', $filter_cols)) {
            $th3[] = $lang->def('_COURSE_CODE');
        }
        $th3[] = $lang->def('_COURSE_NAME');
        if (in_array('_COURSE_CATEGORY', $filter_cols)) {
            $th3[] = $lang->def('_CATEGORY');
        }
        if (in_array('_COURSESTATUS', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_STATUS')];
        }

        if (in_array('_COURSECATALOGUE', $filter_cols)) {
            $th3[] = $lang->def('_CATALOGUE');
        }
        if (in_array('_PUBLICATION_DATE', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_CREATION_DATE')];
        }

        if (in_array('_COURSELABEL', $filter_cols)) {
            $th3[] = $lang->def('_LABEL');
        }

        if (!$show_classrooms_editions && in_array('_NUM_CLASSROOM', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_NUM_CLASSROOM', 'report')];
        }

        if (in_array('_LANGUAGE', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_COURSE_LANG_METHOD')];
        }
        if (in_array('_DIFFICULT', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_DIFFICULTY')];
        }
        if (in_array('_DATE_BEGIN', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_DATE_BEGIN')];
        }
        if (in_array('_DATE_END', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_DATE_END')];
        }
        if (in_array('_TIME_BEGIN', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_HOUR_BEGIN')];
        }
        if (in_array('_TIME_END', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_HOUR_END')];
        }

        if (in_array('_MIN_NUM_SUBSCRIBED', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_MIN_NUM_SUBSCRIBE')];
        }
        if (in_array('_MAX_NUM_SUBSCRIBED', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_MAX_NUM_SUBSCRIBE')];
        }

        if (in_array('_CREDITS', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => Lang::t('_CREDITS', 'standard')];
        }
        if (in_array('_PRICE', $filter_cols)) {
            $th3[] = $lang->def('_COURSE_PRIZE');
        }
        if (in_array('_ADVANCE', $filter_cols)) {
            $th3[] = $lang->def('_COURSE_ADVANCE');
        }
        if (in_array('_COURSE_TYPE', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $lang->def('_COURSE_TYPE')];
        }
        if (in_array('_AUTOREGISTRATION_CODE', $filter_cols)) {
            $th3[] = $lang->def('_AUTOREGISTRATION_CODE');
        }
        // LRZ - custom field for courses
        foreach ($customCourse as $keyCourse => $valCourse) {
            if (in_array('_' . $valCourse['label'], $filter_cols)) {
                $th3[] = $valCourse['label'];
            }
        }

        if ($show_classrooms_editions) {
            if (in_array('_TH_CLASSROOM_CODE', $filter_cols)) {
                $th3[] = Lang::t('_NAME', 'standard');
            }
            if (in_array('_TH_CLASSROOM_NAME', $filter_cols)) {
                $th3[] = Lang::t('_CODE', 'standard');
            }
            if (in_array('_TH_CLASSROOM_LOCATION', $filter_cols)) {
                $th3[] = Lang::t('_LOCATION', 'standard');
            }
            if (in_array('_TH_CLASSROOM_MIN_DATE', $filter_cols)) {
                $th3[] = ['style' => 'align-center', 'value' => Lang::t('_DATE_BEGIN', 'standard')];
            }
            if (in_array('_TH_CLASSROOM_MAX_DATE', $filter_cols)) {
                $th3[] = ['style' => 'align-center', 'value' => Lang::t('_DATE_END', 'standard')];
            }
        }

        if (in_array('_WAITING', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_NUM', 'report')];
            if ($show_percent) {
                $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_PERC')];
            }
        }

        if (in_array('_INSCR', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_NUM', 'report')];
            if ($show_percent) {
                $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_PERC')];
            }
        }

        if (in_array('_MUSTBEGIN', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_NUM', 'report')];
            if ($show_percent) {
                $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_PERC')];
            }
        }
        if (in_array('_USER_STATUS_BEGIN', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_NUM', 'report')];
            if ($show_percent) {
                $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_PERC')];
            }
        }
        if (in_array('_COMPLETECOURSE', $filter_cols)) {
            $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_NUM', 'report')];
            if ($show_percent) {
                $th3[] = ['style' => 'align-center', 'value' => $rg_lang->def('_PERC')];
            }
        }

        if (in_array('_TOTAL_SESSION', $filter_cols)) {
            $th1[] = ['style' => 'align-center', 'value' => $rg_lang->def('_TOTAL_SESSION')];
            $th2[] = '';
            $th3[] = '';
        }

        // compliance and performance
        $course_metric_cols = array_values(array_filter(array_keys($this->_course_metric_columns()), function ($key) use ($filter_cols) {
            return in_array($key, $filter_cols);
        }));
        $course_metrics = [];
        $metric_totals = array_fill_keys($course_metric_cols, 0);
        if (!empty($course_metric_cols)) {
            $course_metrics = $this->_load_course_metrics($this->metrics_scope, array_column($id_courses, 'id_course'), $filter_cols, $this->metrics_tenant);
            foreach ($course_metric_cols as $key) {
                $th1[] = ['style' => 'align-center', 'value' => $this->_course_metric_label($key)];
                $th2[] = '';
                $th3[] = '';
            }
        }

        $buffer->openHeader();
        $buffer->addHeader($th1);
        $buffer->addHeader($th2);
        $buffer->addHeader($th3);
        $buffer->closeHeader();

        $i = 0;
        $tot_waiting = $tot_iscr = $tot_itinere = $tot_nobegin = $tot_comple = 0;
        $tot_perc_itinere = $tot_perc_nobegin = $tot_perc_comple = 0;
        $total_time = 0;

        $array_status = [CST_PREPARATION => $lang->def('_CST_PREPARATION', 'course', 'lms'),
            CST_AVAILABLE => $lang->def('_CST_AVAILABLE', 'course', 'lms'),
            CST_EFFECTIVE => $lang->def('_CST_CONFIRMED', 'course', 'lms'),
            CST_CONCLUDED => $lang->def('_CST_CONCLUDED', 'course', 'lms'),
            CST_CANCELLED => $lang->def('_CST_CANCELLED', 'course', 'lms'), ];

        //extract course categories
        $query = 'SELECT idCategory, path'
            . ' FROM %lms_category';
        $result = sql_query($query);
        $array_category = [0 => $lang->def('_NONE')];
        while (list($id_cat, $name_cat) = sql_fetch_row($result)) {
            $array_category[$id_cat] = substr($name_cat, 5, (strlen($name_cat) - 5));
        }//strrpos($name_cat, '/') + 1 );

        //extract course catalogues and relations
        $query = 'SELECT idCatalogue, name'
            . ' FROM %lms_catalogue';
        $result = sql_query($query);
        $array_catalogue = [];
        while (list($id_cat, $name_cat) = sql_fetch_row($result)) {
            $array_catalogue[$id_cat] = $name_cat;
        }//strrpos($name_cat, '/') + 1 );

        $catalogue_entries = [];
        $query = 'SELECT * FROM %lms_catalogue_entry '; //where idst_member in (...)
        $result = sql_query($query);
        while (list($idcat, $entry, $type) = sql_fetch_row($result)) {
            switch ($type) {
                case 'course':
                    if (!isset($catalogue_entries[$entry])) {
                        $catalogue_entries[$entry] = [];
                    }
                    $catalogue_entries[$entry][] = $idcat;

                    break;

                case 'coursepath':
                    //...

                    break;
            } //end switch
        }

        $difficult_trans = [
            'veryeasy' => Lang::t('_DIFFICULT_VERYEASY', 'standard'),
            'easy' => Lang::t('_DIFFICULT_EASY', 'standard'),
            'medium' => Lang::t('_DIFFICULT_MEDIUM', 'standard'),
            'difficult' => Lang::t('_DIFFICULT_DIFFICULT', 'standard'),
            'verydifficult' => Lang::t('_DIFFICULT_VERYDIFFICULT', 'standard'),
        ];

        $course_man = new Man_Course();
        $buffer->openBody();
        foreach ($id_courses as $index => $course_info) {
            $idc = $id_date = 0;
            if ($show_classrooms_editions) {
                if (isset($course_info['course_type']) && $course_info['course_type'] == 'classroom') {
                    list($idc, $id_date) = explode('_', $index);
                } else {
                    $idc = $index;
                }
            } else {
                $idc = $index;
            }

            $info_course = $course_man->getCourseInfo($idc);

            $code_c = $course_info['code'];
            $name_c = $course_info['name'];

            $_date_create = $info_course['create_date'] && $info_course['create_date'] != ''
                ? Format::date($info_course['create_date'], 'datetime')
                : '';
            $_date_begin = $info_course['date_begin'] && $info_course['date_begin'] != ''
                ? Format::date($info_course['date_begin'], 'date')
                : '';
            $_date_end = $info_course['date_end'] && $info_course['date_end'] != ''
                ? Format::date($info_course['date_end'], 'date')
                : '';

            $trow = [];
            if (in_array('_CODE_COURSE', $filter_cols)) {
                $trow[] = sanitizeData($code_c);
            }
            $trow[] = sanitizeData($name_c);
            if (in_array('_COURSE_CATEGORY', $filter_cols)) {
                $trow[] = $array_category[$info_course['idCategory']];
            }
            if (in_array('_COURSESTATUS', $filter_cols)) {
                $trow[] = (isset($array_status[$info_course['status']]) ? $array_status[$info_course['status']] : '');
            }

            if (in_array('_COURSELABEL', $filter_cols)) {
                $course_label_id = $label_model->getCourseLabel($course_info['id_course']);
                if ($course_label_id > 0) {
                    $arr_course_label = $label_model->getLabelInfo($course_label_id);
                    $trow[] = $arr_course_label [Lang::get()][LABEL_TITLE];
                } else {
                    $trow[] = '';
                }
            }

            if (!$show_classrooms_editions && in_array('_NUM_CLASSROOM', $filter_cols)) {
                $groupByColumns = sql_get_table_column_list('learning_course_date','d');
                $query = 'SELECT d.*, MIN(dd.date_begin) AS date_1, MAX(dd.date_end) AS date_2 '
                    . ' FROM %lms_course_date AS d JOIN %lms_course_date_day AS dd ON (d.id_date = dd.id_date) ' . ' AND dd.deleted = 0 '
                    . ' AND d.id_course = ' . $course_info['id_course']
                    . ' GROUP BY dd.id_date' . (!empty($groupByColumns) ? ', '.$groupByColumns : '');

                $res = sql_query($query);
                $numClassrooms = sql_num_rows($res);

                $trow[] = $numClassrooms;
            }

            if (in_array('_COURSECATALOGUE', $filter_cols)) {
                $temp = [];
                if (isset($catalogue_entries[$info_course['idCourse']])) {
                    foreach ($catalogue_entries[$info_course['idCourse']] as $idcat) {
                        $temp[] = $array_catalogue[$idcat];
                    }
                }
                $trow[] = implode(', ', $temp);
            }
            if (in_array('_PUBLICATION_DATE', $filter_cols)) {
                $trow[] = ['style' => 'align-center', 'value' => $_date_create];
            }

            if (in_array('_LANGUAGE', $filter_cols)) {
                $trow[] = $info_course['lang_code'];
            }
            if (in_array('_DIFFICULT', $filter_cols)) {
                $trow[] = isset($difficult_trans[$info_course['difficult']]) ? $difficult_trans[$info_course['difficult']] : '';
            }
            if (in_array('_DATE_BEGIN', $filter_cols)) {
                $trow[] = ['style' => 'align-center', 'value' => $_date_begin];
            }
            if (in_array('_DATE_END', $filter_cols)) {
                $trow[] = ['style' => 'align-center', 'value' => $_date_end];
            }
            if (in_array('_TIME_BEGIN', $filter_cols)) {
                $trow[] = ($info_course['hour_begin'] < 0 ? '' : $info_course['hour_begin']);
            }
            if (in_array('_TIME_END', $filter_cols)) {
                $trow[] = ($info_course['hour_end'] < 0 ? '' : $info_course['hour_end']);
            }

            if (in_array('_MIN_NUM_SUBSCRIBED', $filter_cols)) {
                $trow[] = ($info_course['min_num_subscribe'] ? $info_course['min_num_subscribe'] : '');
            }
            if (in_array('_MAX_NUM_SUBSCRIBED', $filter_cols)) {
                $trow[] = ($info_course['max_num_subscribe'] ? $info_course['max_num_subscribe'] : '');
            }

            if (in_array('_CREDITS', $filter_cols)) {
                $trow[] = (isset($info_course['credits']) ? $info_course['credits'] : '');
            }
            if (in_array('_PRICE', $filter_cols)) {
                $trow[] = ($info_course['prize'] != '' ? $info_course['prize'] : '0');
            }
            if (in_array('_ADVANCE', $filter_cols)) {
                $trow[] = ($info_course['advance'] != '' ? $info_course['advance'] : '0');
            }
            if (in_array('_COURSE_TYPE', $filter_cols)) {
                $trow[] = ['style' => 'align-center', 'value' => $this->_translateCourseType($info_course['course_type'])];
            }
            if (in_array('_AUTOREGISTRATION_CODE', $filter_cols)) {
                $trow[] = $info_course['autoregistration_code'];
            }

            // LRZ
            foreach ($customCourse as $keyCourse => $valCourse) {
                if (in_array('_' . $valCourse['label'], $filter_cols)) {
                    $trow[] = '<i></i>' . $fman->getValueCustomCourse($info_course['idCourse'], $valCourse['id']);
                }
            }

            if ($show_classrooms_editions) {
                $e_code = $e_name = $date_1 = $date_2 = $e_location = '';
                if ($id_date > 0 && isset($classrooms_editions_info['classrooms'][$id_date])) {
                    $e_code = $classrooms_editions_info['classrooms'][$id_date]->code;
                    $e_name = $classrooms_editions_info['classrooms'][$id_date]->name;
                    $e_location = $classrooms_editions_info['classrooms'][$id_date]->date_location;
                    $date_1 = Format::date($classrooms_editions_info['classrooms'][$id_date]->date_1, 'datetime');
                    $date_2 = Format::date($classrooms_editions_info['classrooms'][$id_date]->date_2, 'datetime');
                }
                if (in_array('_TH_CLASSROOM_CODE', $filter_cols)) {
                    $trow[] = $e_code;
                }
                if (in_array('_TH_CLASSROOM_NAME', $filter_cols)) {
                    $trow[] = $e_name;
                }
                if (in_array('_TH_CLASSROOM_LOCATION', $filter_cols)) {
                    $trow[] = $e_location;
                }
                if (in_array('_TH_CLASSROOM_MIN_DATE', $filter_cols)) {
                    $trow[] = ['style' => 'align-center', 'value' => $date_1];
                }
                if (in_array('_TH_CLASSROOM_MAX_DATE', $filter_cols)) {
                    $trow[] = ['style' => 'align-center', 'value' => $date_2];
                }
            } else {
            }

            if (isset($num_iscr[$index])) {
                if (in_array('_WAITING', $filter_cols)) {
                    $in_waiting = $this->getInWaitingCourse($info_course['idCourse']);
                    $trow[] = ['style' => 'img-cell', 'value' => $in_waiting];
                    if ($show_percent) {
                        $perc = (($in_waiting / $num_iscr[$index]) * 100);
                        $trow[] = ['style' => 'img-cell', 'value' => number_format($perc, 2, '.', '') . '%'];
                    }
                    $tot_waiting = $tot_waiting + $in_waiting;
                }

                if (in_array('_INSCR', $filter_cols)) {
                    // enrolled
                    $iscr = $num_iscr[$index] - $in_waiting;

                    $trow[] = ['style' => 'img-cell', 'value' => $iscr];
                    if ($show_percent) {
                        $perc = (($iscr / $num_iscr[$index]) * 100);
                        $trow[] = ['style' => 'img-cell', 'value' => number_format($perc, 2, '.', '') . '%'];
                    }

                    $tot_iscr += $iscr;
                }

                //no begin course
                if (in_array('_MUSTBEGIN', $filter_cols)) {
                    if (isset($num_nobegin[$index])) {
                        $num_nobegin = $num_nobegin[$index] - $in_waiting;

                        $perc = (($num_nobegin / $num_iscr[$index]) * 100);
                        $tot_nobegin += $num_nobegin;
                        $tot_perc_nobegin += $perc;

                        $trow[] = ['style' => 'img-cell', 'value' => $num_nobegin];
                        if ($show_percent) {
                            $trow[] = ['style' => 'img-cell', 'value' => number_format($perc, 2, '.', '') . '%'];
                        }
                    } else {
                        $trow[] = '0';
                        if ($show_percent) {
                            $trow[] = '0.00%';
                        }
                    }
                }

                //begin
                if (in_array('_USER_STATUS_BEGIN', $filter_cols)) {
                    if (isset($num_itinere[$index])) {
                        $perc = (($num_itinere[$index] / $num_iscr[$index]) * 100);
                        $tot_itinere += $num_itinere[$index];
                        $tot_perc_itinere += $perc;

                        $trow[] = ['style' => 'img-cell', 'value' => $num_itinere[$index]];
                        if ($show_percent) {
                            $trow[] = ['style' => 'img-cell', 'value' => number_format($perc, 2, '.', '') . '%'];
                        }
                    } else {
                        $trow[] = ['style' => 'img-cell', 'value' => '0'];
                        if ($show_percent) {
                            $trow[] = ['style' => 'img-cell', 'value' => '0.00%'];
                        }
                    }
                }

                //end course
                if (in_array('_COMPLETECOURSE', $filter_cols)) {
                    if (isset($num_end[$index])) {
                        $perc = (($num_end[$index] / $num_iscr[$index]) * 100);
                        $tot_comple += $num_end[$index];
                        $tot_perc_comple += $perc;

                        $trow[] = ['style' => 'img-cell', 'value' => $num_end[$index]];
                        if ($show_percent) {
                            $trow[] = ['style' => 'img-cell', 'value' => number_format($perc, 2, '.', '') . '%'];
                        }
                    } else {
                        $trow[] = ['style' => 'img-cell', 'value' => '0'];
                        if ($show_percent) {
                            $trow[] = ['style' => 'img-cell', 'value' => '0.00%'];
                        }
                    }
                }

                // time in
                if (in_array('_TOTAL_SESSION', $filter_cols)) {
                    if (isset($time_in_course[$idc])) {
                        $total_time += $time_in_course[$idc];

                        $trow[] = ['style' => 'img-cell', 'value' => (((int) ($time_in_course[$idc] / 3600)) . 'h '
                            . substr('0' . ((int) (($time_in_course[$idc] % 3600) / 60)), -2) . 'm '
                            . substr('0' . ((int) ($time_in_course[$idc] % 60)), -2) . 's ')];
                    } else {
                        $trow[] = ['style' => 'img-cell', 'value' => ''];
                    }
                }
            } else {
                if (in_array('_WAITING', $filter_cols)) {
                    $trow[] = '';
                }

                if (in_array('_INSCR', $filter_cols)) {
                    $trow[] = '';
                }

                //no begin course
                if (in_array('_MUSTBEGIN', $filter_cols)) {
                    $trow[] = '';
                    if ($show_percent) {
                        $trow[] = '';
                    }
                }

                //begin
                if (in_array('_USER_STATUS_BEGIN', $filter_cols)) {
                    $trow[] = '';
                    if ($show_percent) {
                        $trow[] = '';
                    }
                }

                //end course
                if (in_array('_COMPLETECOURSE', $filter_cols)) {
                    $trow[] = '';
                    if ($show_percent) {
                        $trow[] = '';
                    }
                }

                // time in
                if (in_array('_TOTAL_SESSION', $filter_cols)) {
                    $trow[] = '';
                }
            }

            // compliance and performance
            $is_edition_row = $show_classrooms_editions && $id_date;
            foreach ($course_metric_cols as $key) {
                // course-level figures are not split by edition: leave them blank on edition rows
                $metric = $is_edition_row ? '' : ($course_metrics[$idc][$key] ?? '');
                if ($key === '_CM_LAST_ACTIVITY' && $metric !== '') {
                    $metric = Format::date($metric);
                }
                if (!$is_edition_row && !empty($num_iscr[$index]) && in_array($key, ['_CM_OVERDUE', '_CM_STALLED', '_CM_NOT_STARTED', '_CM_ACTIVE_30', '_CM_CERT_ISSUED', '_CM_CERT_EXPIRING', '_CM_CERT_EXPIRED'], true)) {
                    $metric_totals[$key] += (int) $metric;
                }
                $trow[] = ['style' => 'img-cell', 'value' => $metric];
            }

            //print row
            if (isset($num_iscr[$index]) && $num_iscr[$index]) {
                $buffer->addLine($trow);
            } else {
                --$i;
            }
        }

        $buffer->closeBody();

        $tfoot = [['colspan' => ($colspan_course + $colspan_classrooms_editions), 'value' => $lang->def('_TOTAL')]];

        if (in_array('_WAITING', $filter_cols)) {
            $tfoot[] = $tot_waiting;
            if ($show_percent) {
                $tfoot[] = ($tot_waiting? number_format((($tot_waiting / $tot_iscr) * 100), 2, '.', '') . '%' : 'n.d.');
            }
        }

        if (in_array('_INSCR', $filter_cols)) {
            $tfoot[] = $tot_iscr;
            if ($show_percent) {
                $tfoot[] = ($tot_iscr ? number_format((($tot_iscr / $tot_iscr) * 100), 2, '.', '') . '%' : 'n.d.');;
            }
        }

        if (in_array('_MUSTBEGIN', $filter_cols)) {
            $tfoot[] = $tot_nobegin;
            if ($show_percent) {
                $tfoot[] = ($tot_nobegin ? number_format((($tot_nobegin / $tot_iscr) * 100), 2, '.', '') . '%' : 'n.d.');
            }
        }
        if (in_array('_USER_STATUS_BEGIN', $filter_cols)) {
            $tfoot[] = $tot_itinere;
            if ($show_percent) {
                $tfoot[] = ($tot_itinere ? number_format(($tot_itinere / $tot_iscr) * 100, 2, '.', '') . '%' : 'n.d.');
            }
        }
        if (in_array('_COMPLETECOURSE', $filter_cols)) {
            $tfoot[] = $tot_comple;
            if ($show_percent) {
                $tfoot[] = ($tot_comple ? number_format(($tot_comple / $tot_iscr) * 100, 2, '.', '') . '%' : 'n.d.');
            }
        }
        if (in_array('_TOTAL_SESSION', $filter_cols)) {
            $tfoot[] = ((int) ($total_time / 3600)) . 'h ' . substr('0' . ((int) ($total_time / 60)), -2) . 'm ' . substr('0' . ((int) $total_time), -2) . 's ';
        }

        foreach ($course_metric_cols as $key) {
            $tfoot[] = in_array($key, ['_CM_OVERDUE', '_CM_STALLED', '_CM_NOT_STARTED', '_CM_ACTIVE_30', '_CM_CERT_ISSUED', '_CM_CERT_EXPIRING', '_CM_CERT_EXPIRED'], true) ? $metric_totals[$key] : '';
        }

        $buffer->setFoot($tfoot);
        $buffer->closeTable();

        //return $output;
        return $buffer->get();
    }

    public function getInWaitingCourse($idCourse)
    {
        $query = 'SELECT count(*) as c from learning_courseuser where idCourse=' . $idCourse . ' and waiting=1';

        $current_level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        // get users of admin
        if ($current_level == ADMIN_GROUP_ADMIN) {
            require_once _base_ . '/lib/lib.aclmanager.php';
            $acl_manager = $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;
            $idst_admin = $aclManager->getGroupST(ADMIN_GROUP_ADMIN);
            $users = $aclManager->getGroupUMembersNumber($idst_admin);
            $str_users = implode(',', $users);

            $query = $query . ' and idUser in (' . $str_users . ')';
        }

        $rs = sql_query($query);

        list($in_waiting) = sql_fetch_row(sql_query($query));
        if ($in_waiting == null) {
            $in_waiting = 0;
        }

        return $in_waiting;
    }

    //Doc valutation
    public function _printTable_doc($type, $course, $stats, $filter_cols)
    {
        require_once _lms_ . '/admin/modules/report/report_tableprinter.php';
        $buffer = new ReportTablePrinter($type);

        $output = '';

        $lang = Tangerine365Language::createInstance('report', 'framework');
        $glang = Tangerine365Language::createInstance('admin_course_managment', 'lms');

        $query = 'SELECT idCategory, path'
            . ' FROM %lms_category';

        $result = sql_query($query);

        $array_category = [0 => $lang->def('_NONE')];

        while (list($id_cat, $name_cat) = sql_fetch_row($result)) {
            $array_category[$id_cat] = substr($name_cat, 5, (strlen($name_cat) - 5));
        }

        $array_status = [
            CST_PREPARATION => $lang->def('_CST_PREPARATION', 'admin_course_managment', 'lms'),
            CST_AVAILABLE => $glang->def('_CST_AVAILABLE'),
            CST_EFFECTIVE => $glang->def('_CST_CONFIRMED'),
            CST_CONCLUDED => $glang->def('_CST_CONCLUDED'),
            CST_CANCELLED => $glang->def('_CST_CANCELLED'), ];

        $colspan_course = 1;
        if (in_array('_CODE_COURSE', $filter_cols)) {
            ++$colspan_course;
        }
        ++$colspan_course;
        if (in_array('_COURSE_CATEGORY', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_COURSESTATUS', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_PUBLICATION_DATE', $filter_cols)) {
            ++$colspan_course;
        }

        $colspan_stats = 0;
        if (in_array('_HIGH_VOTE', $filter_cols)) {
            ++$colspan_stats;
        }
        if (in_array('_LESS_VOTE', $filter_cols)) {
            ++$colspan_stats;
        }
        if (in_array('_MEDIUM_VOTE', $filter_cols)) {
            ++$colspan_stats;
        }

        $th1 = [
            ['colspan' => $colspan_course, 'value' => $lang->def('_COURSE')],
            ['colspan' => $colspan_stats, 'value' => $lang->def('_DOC_STATS')],
        ];

        $th2 = [];

        $th2[] = $glang->def('_QUEST_TEXT');
        if (in_array('_CODE_COURSE', $filter_cols)) {
            $th2[] = $glang->def('_COURSE_CODE');
        }
        $th2[] = $glang->def('_COURSE_NAME');
        if (in_array('_COURSE_CATEGORY', $filter_cols)) {
            $th2[] = $glang->def('_CATEGORY');
        }
        if (in_array('_COURSESTATUS', $filter_cols)) {
            $th2[] = $glang->def('_STATUS');
        }
        if (in_array('_PUBLICATION_DATE', $filter_cols)) {
            $th2[] = $glang->def('_CREATION_DATE');
        }

        if (in_array('_HIGH_VOTE', $filter_cols)) {
            $th2[] = $lang->def('_MAX_SCORE');
        }
        if (in_array('_LESS_VOTE', $filter_cols)) {
            $th2[] = $lang->def('_MIN_SCORE');
        }
        if (in_array('_MEDIUM_VOTE', $filter_cols)) {
            $th2[] = $lang->def('_SCORE');
        }

        $buffer->openTable($lang->def('_DOC_CAPTION'), $lang->def('_DOC_SUMMAMRY_MANAGMENT'));
        $buffer->openHeader();
        $buffer->addHeader($th1);
        $buffer->addHeader($th2);
        $buffer->closeHeader();
        $buffer->openBody();

        foreach ($course as $course_info) {
            $trow = [];

            $trow[] = sanitizeData($course_info['title_quest']);
            if (in_array('_CODE_COURSE', $filter_cols)) {
                $trow[] = sanitizeData($course_info['code']);
            }
            $trow[] = sanitizeData($course_info['name']);
            if (in_array('_COURSE_CATEGORY', $filter_cols)) {
                $trow[] = $array_category[$course_info['idCategory']];
            }
            if (in_array('_COURSESTATUS', $filter_cols)) {
                $trow[] = (isset($array_status[$course_info['status']]) ? $array_status[$course_info['status']] : '');
            }
            if (in_array('_PUBLICATION_DATE', $filter_cols)) {
                $trow[] = Format::date($course_info['create_date'], 'datetime');
            }

            if (in_array('_HIGH_VOTE', $filter_cols)) {
                $trow[] = (isset($stats[$course_info['id_quest']]) ? (string) $stats[$course_info['id_quest']]['max_value'] : '-');
            }
            if (in_array('_LESS_VOTE', $filter_cols)) {
                $trow[] = (isset($stats[$course_info['id_quest']]) ? (string) $stats[$course_info['id_quest']]['min_value'] : '-');
            }
            if (in_array('_MEDIUM_VOTE', $filter_cols)) {
                $trow[] = (isset($stats[$course_info['id_quest']]) ? (string) $stats[$course_info['id_quest']]['everage_value'] : '-');
            }

            $buffer->addLine($trow);
        }

        $buffer->closeTable();
        $buffer->closeBody();

        return $buffer->get();
    }

    //Course valutation
    public function _printTable_course($type, $course, $stats, $filter_cols)
    {
        require_once _lms_ . '/admin/modules/report/report_tableprinter.php';
        $buffer = new ReportTablePrinter($type);

        $output = '';

        $lang = Tangerine365Language::createInstance('report', 'framework');
        $glang = Tangerine365Language::createInstance('admin_course_managment', 'lms');

        $query = 'SELECT idCategory, path'
            . ' FROM %lms_category';

        $result = sql_query($query);

        $array_category = [0 => $lang->def('_NONE')];

        while (list($id_cat, $name_cat) = sql_fetch_row($result)) {
            $array_category[$id_cat] = substr($name_cat, 5, (strlen($name_cat) - 5));
        }

        $array_status = [
            CST_PREPARATION => $lang->def('_CST_PREPARATION', 'admin_course_managment', 'lms'),
            CST_AVAILABLE => $glang->def('_CST_AVAILABLE'),
            CST_EFFECTIVE => $glang->def('_CST_CONFIRMED'),
            CST_CONCLUDED => $glang->def('_CST_CONCLUDED'),
            CST_CANCELLED => $glang->def('_CST_CANCELLED'), ];

        $colspan_course = 1;

        if (in_array('_CODE_COURSE', $filter_cols)) {
            ++$colspan_course;
        }
        ++$colspan_course;
        if (in_array('_COURSE_CATEGORY', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_COURSESTATUS', $filter_cols)) {
            ++$colspan_course;
        }
        if (in_array('_PUBLICATION_DATE', $filter_cols)) {
            ++$colspan_course;
        }

        $colspan_stats = 0;
        if (in_array('_HIGH_VOTE', $filter_cols)) {
            ++$colspan_stats;
        }
        if (in_array('_LESS_VOTE', $filter_cols)) {
            ++$colspan_stats;
        }
        if (in_array('_MEDIUM_VOTE', $filter_cols)) {
            ++$colspan_stats;
        }

        $th1 = [
            ['colspan' => $colspan_course, 'value' => $lang->def('_COURSE')],
            ['colspan' => $colspan_stats, 'value' => $lang->def('_DOC_STATS')],
        ];

        $th2 = [];
        $th2[] = $glang->def('_QUEST_TEXT');
        if (in_array('_CODE_COURSE', $filter_cols)) {
            $th2[] = $glang->def('_COURSE_CODE');
        }
        $th2[] = $glang->def('_COURSE_NAME');
        if (in_array('_COURSE_CATEGORY', $filter_cols)) {
            $th2[] = $glang->def('_CATEGORY');
        }
        if (in_array('_COURSESTATUS', $filter_cols)) {
            $th2[] = $glang->def('_STATUS');
        }
        if (in_array('_PUBLICATION_DATE', $filter_cols)) {
            $th2[] = $glang->def('_CREATION_DATE');
        }

        if (in_array('_HIGH_VOTE', $filter_cols)) {
            $th2[] = $lang->def('_MAX_SCORE');
        }
        if (in_array('_LESS_VOTE', $filter_cols)) {
            $th2[] = $lang->def('_MIN_SCORE');
        }
        if (in_array('_MEDIUM_VOTE', $filter_cols)) {
            $th2[] = $lang->def('_SCORE');
        }

        $buffer->openTable($lang->def('_COURSE_CAPTION'), $lang->def('_COURSE_SUMMAMRY_MANAGMENT'));
        $buffer->openHeader();
        $buffer->addHeader($th1);
        $buffer->addHeader($th2);
        $buffer->closeHeader();
        $buffer->openBody();

        foreach ($course as $course_info) {
            $trow = [];

            $trow[] = sanitizeData($course_info['title_quest']);
            if (in_array('_CODE_COURSE', $filter_cols)) {
                $trow[] = sanitizeData($course_info['code']);
            }
            $trow[] = sanitizeData($course_info['name']);
            if (in_array('_COURSE_CATEGORY', $filter_cols)) {
                $trow[] = $array_category[$course_info['idCategory']];
            }
            if (in_array('_COURSESTATUS', $filter_cols)) {
                $trow[] = (isset($array_status[$course_info['status']]) ? $array_status[$course_info['status']] : '');
            }
            if (in_array('_PUBLICATION_DATE', $filter_cols)) {
                $trow[] = Format::date($course_info['create_date'], 'datetime');
            }

            if (in_array('_HIGH_VOTE', $filter_cols)) {
                $trow[] = (isset($stats[$course_info['id_quest']]) ? (string) $stats[$course_info['id_quest']]['max_value'] : '-');
            }
            if (in_array('_LESS_VOTE', $filter_cols)) {
                $trow[] = (isset($stats[$course_info['id_quest']]) ? (string) $stats[$course_info['id_quest']]['min_value'] : '-');
            }
            if (in_array('_MEDIUM_VOTE', $filter_cols)) {
                $trow[] = (isset($stats[$course_info['id_quest']]) ? (string) $stats[$course_info['id_quest']]['everage_value'] : '-');
            }

            $buffer->addLine($trow);
        }

        $buffer->closeTable();
        $buffer->closeBody();

        return $buffer->get();
    }

    //----------------------------------------------------------------------------

    /**
     * SQL expression reading a poll answer as a number.
     * MSSQL: DECIMAL precision is 38 at most, text columns must be converted first,
     * and TRY_CAST returns NULL instead of failing on a non numeric answer.
     */
    private static function numericAnswer($column)
    {
        return isMssql()
            ? 'TRY_CAST(CAST(' . $column . ' AS NVARCHAR(100)) AS DECIMAL(38,10))'
            : 'CAST(' . $column . ' AS DECIMAL(65,30))';
    }
}
