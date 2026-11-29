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

class EnrollrulesAlmsController extends AlmsController
{
    public $name = 'classroom';

    protected $json;
    protected $acl_man;

    protected $data;
    public EnrollrulesAlms $model;

    public function __construct($mvc_name)
    {
        parent::__construct($mvc_name);

        require_once _base_ . '/lib/lib.json.php';

        $this->json = new Services_JSON();
        $this->model = new EnrollrulesAlms();
    }

    protected function show()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        if (isset($_GET['result'])) {
            if ($_GET['result'] == 'true') {
                UIFeedback::notice(Lang::t('_OPERATION_SUCCESSFUL', 'enrollrules'));
            } else {
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'enrollrules'));
            }
        }
        $this->render('show', ['model' => $this->model]);
    }

    /**
     * ajax for the main table with rules listing.
     */
    protected function get()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'title');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');
        if ($dir != 'asc' && $dir != 'desc') {
            $dir = 'asc';
        }
        $rules = $this->model->getRules($start_index, $results, $sort, $dir);
        $total_rules = $this->model->getTotalRulesCount();
        $types = $this->model->ruleTypes();

        $i = 0;
        foreach ($rules as $id => $rule) {
            if ($i >= $start_index && $i < $start_index + $results) {
                $rule->rule_type_text = $types[$rule->rule_type];
                if ($rule->id_rule != 0) {
                    $rule->mod_elem = '<a href="index.php?r=alms/enrollrules/modelem&amp;id_rule=' . $rule->id_rule . '" title="' . Lang::t('_MANAGE', 'enrollrules') . '"><i data-lucide="settings"></i></a>';
                    $rule->mod = '<a id="mod_rules_' . $rule->id_rule . '" href="ajax.adm_server.php?r=alms/enrollrules/mod&amp;id_rule=' . $rule->id_rule . '" title="' . Lang::t('_MOD', 'enrollrules') . '"><i data-lucide="pencil"></i></a>';
                    $rule->del = 'ajax.adm_server.php?r=alms/enrollrules/del&amp;id_rule=' . $rule->id_rule . '';
                } else {
                    $rule->mod_elem = '<a href="index.php?r=alms/enrollrules/modbaseelem&amp;id_rule=' . $rule->id_rule . '" title="' . Lang::t('_MANAGE', 'enrollrules') . '"><i data-lucide="settings"></i></a>';
                    $rule->mod = '';
                    $rule->del = '';
                }
            }
            ++$i;
        }

        $result = [
            'totalRecords' => $i,
            'startIndex' => $start_index,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => $results,
            'results' => $i,
            'records' => array_values($rules),
        ];

        echo $this->json->encode($result);
    }

    /**
     * Switch activation status for a rule.
     */
    protected function activate()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $old_rule = $this->model->getRule($id_rule);
        $ok = $this->model->changeActivationState($id_rule);
        $this->auditEnrollRule('Enrollment Rule Status Change', $old_rule && $old_rule->rule_active ? 'Enrollment rule deactivated' : 'Enrollment rule activated', 'enrollment_rule.status_changed', $id_rule, $old_rule->title ?? '', (bool) $ok, ['Status' => $old_rule && $old_rule->rule_active ? 'Inactive' : 'Active']);
        $result = [
            'success' => ($ok ? 'true' : 'false'),
        ];
        echo $this->json->encode($result);
    }

    /**
     * Show the logs interface.
     */
    protected function showlog()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        $this->render('showlog');
    }

    /**
     * Return the logs data for the DataTable.
     */
    protected function getlog()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        //read input data
        $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'log_time');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');
        if ($dir != 'asc' && $dir != 'desc') {
            $dir = 'asc';
        }

        $filter_text = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');

        $logs = $this->model->getLogs($start_index, $results, $sort, $dir);
        $total_logs = $this->model->getTotalLogs();

        $i = 0;
        foreach ($logs as $key => $log) {
            if ($i >= $start_index && $i < $start_index + $results) {
                $log->log_action = $log->log_action === '_RULE_APPROVED' ? Lang::t('_RULE_APPROVED', 'enrollrules', [], false, 'Approval accepted') : Lang::t($log->log_action, 'enrollrules');
                $log->log_detail = 'index.php?r=alms/enrollrules/logdetails&amp;id_log=' . $log->id_log;
                $log->rollback = 'ajax.adm_server.php?r=alms/enrollrules/logrollback&amp;id_log=' . $log->id_log;
                $logs[$key] = $log;
            }
            ++$i;
        }

        //produce output for datatable
        $output = [
            'totalRecords' => $i,
            'startIndex' => $start_index,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => (int) $results,
            'results' => $i,
            'records' => array_values($logs),
        ];

        echo $this->json->encode($output);
    }

    protected function logdetails()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $id_log = Tangerine365\lib\Get::req('id_log', DOTY_INT, 0);

        $data = $this->model->logInfo($id_log);

        $this->render('logdetail', [
            'data' => $data,
        ]);
    }

    protected function logrollback()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $id_log = Tangerine365\lib\Get::req('id_log', DOTY_INT, 0);
        $ok = $this->model->rollbackLog($id_log);
        \Tangerine365\lib\Audit\AuditLog::record('Enrollment Rule Rollback', [
            'summary' => $ok ? 'Enrollments created by enrollment rules rolled back' : 'Enrollment rules rollback failed',
            'event_type' => 'enrollment_rule.rolled_back',
            'category' => 'enrollment',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('enrollment_rule_log', $id_log),
        ]);
        $result = [
            'success' => ($ok ? 'true' : 'false'),
        ];
        echo $this->json->encode($result);
    }

    /**
     * Create a new rule.
     */
    protected function add()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
        array_unshift($languages, Lang::t('_ALL', 'enrollrules'));
        $types = $this->model->ruleTypes();
        unset($types['base']);
        $this->render('add', [
            'model' => $this->model,
            'languages' => $languages,
            'types' => $types,
        ]);
    }

    /**
     * Save a rule.
     */
    protected function insert()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $data = [
            'title' => Tangerine365\lib\Get::req('title', DOTY_MIXED, ''),
            'lang_code' => Tangerine365\lib\Get::req('lang_code', DOTY_MIXED, ''),
            'rule_type' => Tangerine365\lib\Get::req('rule_type', DOTY_MIXED, ''),
        ];
        $ok = $this->model->createRule($data);
        $this->auditEnrollRule('Enrollment Rule Creation', 'Enrollment rule created', 'enrollment_rule.created', null, $data['title'], (bool) $ok, ['Rule Type' => $data['rule_type']]);
        $result = [
            'success' => ($ok ? 'true' : 'false'),
        ];
        echo $this->json->encode($result);
    }

    /**
     * Audit event for an enrollment rule change.
     */
    private function auditEnrollRule($action, $summary, $eventType, $id_rule, $title, $ok, array $context = [], array $changes = [])
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'enrollment',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('enrollment_rule', $id_rule, $title),
            'changes' => $changes,
            'context' => array_filter($context),
        ]);
    }

    /**
     * Modify a rule.
     */
    protected function mod()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $rule = $this->model->getRule($id_rule);
        $languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
        array_unshift($languages, Lang::t('_ALL', 'enrollrules'));
        $this->render('mod', [
            'model' => $this->model,
            'languages' => $languages,
            'rule' => $rule,
        ]);
    }

    /**
     * Update an rule.
     */
    protected function update()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $data = [
            'id_rule' => Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0),
            'title' => Tangerine365\lib\Get::req('title', DOTY_MIXED, ''),
            'lang_code' => Tangerine365\lib\Get::req('lang_code', DOTY_MIXED, ''),
        ];
        $old_rule = $this->model->getRule($data['id_rule']);
        $languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
        array_unshift($languages, 'all');
        $ok = $this->model->updateRule($data);
        $this->auditEnrollRule('Enrollment Rule Edit', 'Enrollment rule updated', 'enrollment_rule.updated', $data['id_rule'], $data['title'], (bool) $ok, [], $old_rule ? \Tangerine365\lib\Audit\AuditLog::diff(
            ['title' => $old_rule->title, 'lang_code' => $old_rule->lang_code],
            ['title' => $data['title'], 'lang_code' => $languages[$data['lang_code']] ?? $data['lang_code']]
        ) : []);
        $result = [
            'success' => ($ok ? 'true' : 'false'),
        ];
        echo $this->json->encode($result);
    }

    /**
     * completly delete a rule.
     */
    protected function del()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $old_rule = $this->model->getRule($id_rule); // read before it is deleted
        $ok = $this->model->deleteRule($id_rule);
        $this->auditEnrollRule('Enrollment Rule Deletion', 'Enrollment rule deleted', 'enrollment_rule.deleted', $id_rule, $old_rule->title ?? '', (bool) $ok);
        $result = [
            'success' => ($ok ? 'true' : 'false'),
        ];
        echo $this->json->encode($result);
    }

    /**
     * Modify a standard rule.
     */
    protected function modelem()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);

        $rule = $this->model->getRule($id_rule);
        $types = $this->model->ruleTypes();
        $tab = $this->model->getTab($rule->rule_type);
        $rule->rule_type_text = $types[$rule->rule_type];

        $course_selection = $this->json->decode($rule->course_list);

        $courselist = [];
        $coursepath = [];

        require_once _lms_ . '/lib/lib.course.php';
        $man_c = new Man_Course();
        if (isset($course_selection)) {
            $courselist = $man_c->arrCourseName($course_selection);
        }

        $columns = [
            ['key' => 'entity', 'label' => $rule->rule_type_text],
        ];
        $keys = ['id_entity', 'entity'];

        foreach ($courselist as $id_course => $coursename) {
            $keys[] = 'course_' . $id_course;
            $columns[] = ['key' => 'course_' . $id_course, 'label' => $coursename, 'formatter' => 'coursecheckbox'];
        }
        // one row per group, department or role, with the courses of the rule it gets (the screen shows them as tags)
        $entities = $this->model->getEntityRule($id_rule);
        $entities_name = $this->model->convertEntity(array_keys($entities), $rule->rule_type);
        $rows = [];
        foreach ($entities as $entity) {
            $selected = [];
            foreach ((array) $entity->course_list as $idc) {
                if (isset($courselist[(int) $idc])) {
                    $selected[] = (int) $idc;
                }
            }
            $rows[] = [
                'id' => (string) $entity->id_entity,
                'name' => isset($entities_name[$entity->id_entity]) ? (string) $entities_name[$entity->id_entity] : (string) $entity->id_entity,
                'courses' => $selected,
            ];
        }
        usort($rows, static function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });

        $this->render('rule', [
            'id_rule' => $id_rule,
            'keys' => $keys,
            'columns' => $columns,
            'rule' => $rule,
            'tab' => $tab,
            'rows' => $rows,
            'approvalBox' => $this->approvalBox($rule),
            'courses' => $courselist,
        ]);
    }

    /**
     * Return the entities and course matrix for standard rule.
     */
    protected function getrule()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = (int) Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'title');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

        $rule = $this->model->getRule($id_rule);
        $course_selection = $this->json->decode($rule->course_list);

      
        $courselist = [];
        if (isset($course_selection)) {
            foreach ($course_selection as $i => $idc) {
                $courselist['course_' . $idc] = 0;
            }
        }

        $i = 0;
        $rules = [];
        $entities = $this->model->getEntityRule($id_rule);
        $id_entities = array_keys($entities);
        $entities_name = $this->model->convertEntity($id_entities, $rule->rule_type);
     
        foreach ($entities as $entity) {
            if ($i >= $start_index && $i < $start_index + $results) {
                $rules[$i] = [
                        'id_entity' => $entity->id_entity,
                        'entity' => (isset($entities_name[$entity->id_entity]) ? $entities_name[$entity->id_entity] : ''),
                    ] + $courselist;

                if (is_array($entity->course_list)) {
                    foreach ($entity->course_list as $j => $idc) {
                        $rules[$i]['course_' . $idc] = 1;
                    }
                }
            }
            ++$i;
        }

        $result = [
            'totalRecords' => $i,
            'startIndex' => $start_index,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => (int) $results,
            'results' => $i,
            'records' => array_values($rules),
        ];

        echo $this->json->encode($result);
    }

    protected function saverule()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=alms/enrollrules/show');
        }

        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $prev_entities = $this->model->getEntityRule($id_rule);

        $re = true;
        // "entity_present" lists every row that was on the screen, so a row whose last course was taken away is saved as empty
        // (before, a row with nothing ticked posted nothing and kept its old courses)
        $posted = isset($_POST['entity_course']) && is_array($_POST['entity_course']) ? $_POST['entity_course'] : [];
        $present = isset($_POST['entity_present']) && is_array($_POST['entity_present']) ? $_POST['entity_present'] : [];
        $entity_ids = array_unique(array_merge(array_keys($posted), array_keys($present)));
        foreach ($entity_ids as $id_entity) {
            $id_entity = (int) $id_entity;   // a group, department or role is a number; the value goes into a query
            $courses = isset($posted[$id_entity]) && is_array($posted[$id_entity]) ? $posted[$id_entity] : [];
            $course_list = [];
            foreach ($courses as $id_c => $v) {
                $course_list[] = (int) str_replace('course_', '', $id_c);
            }

            if (isset($prev_entities[$id_entity])) {
                $re = $this->model->saveEntityRule($id_rule, $id_entity, $course_list) && $re;
            } elseif (isset($posted[$id_entity])) {
                $re = $this->model->insertEntityRule($id_rule, $id_entity, $course_list) && $re;
            }
        }
        $rule = $this->model->getRule($id_rule);
        $this->auditEnrollRule('Enrollment Rule Edit', 'Enrollment rule courses per entity updated', 'enrollment_rule.updated', $id_rule, $rule->title ?? '', (bool) $re, ['Entities updated' => count($entity_ids)]);
        Util::jump_to('index.php?r=alms/enrollrules/show&amp;result=' . ($re ? 'true' : 'false'));
    }

    protected function addcourses()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        require_once _lms_ . '/lib/lib.course_managment.php';
        $course_selector = new Course_Manager();
        $course_selector->show_coursepath_selector = false;
        $course_selector->show_catalogue_selector = false;

        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $rule = $this->model->getRule($id_rule);

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=alms/enrollrules/' . ($rule->rule_type == 'base' ? 'modbaseelem' : 'modelem') . '&amp;id_rule=' . $id_rule);
        }
        if (isset($_POST['save'])) {
            // Save the new course in the list
            $course_list = $course_selector->getCourseSelection($_POST);

            $course_selection = array_keys($course_list);

            $re = $this->model->updateRuleCourseSelection($id_rule, $course_selection);
            $this->auditEnrollRule('Enrollment Rule Edit', 'Enrollment rule course selection updated', 'enrollment_rule.updated', $id_rule, $rule->title ?? '', (bool) $re, ['Courses selected' => count($course_selection)]);
            Util::jump_to('index.php?r=alms/enrollrules/' . ($rule->rule_type == 'base' ? 'modbaseelem' : 'modelem') . '&amp;id_rule=' . $id_rule . '&amp;result=' . ($re ? 'true' : 'false'));
        }
        if (isset($_GET['load'])) {
            // Load old data
            $course_selection = $this->json->decode($rule->course_list);
            if (isset($course_selection) && is_array($course_selection)) {
                $course_selector->resetCourseSelection(array_flip($course_selection));
            }
        }

        $this->render('addcourses', [
            'rule' => $rule,
            'course_selector' => $course_selector,
        ]);
    }

    protected function addentity()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        require_once _adm_ . '/class.module/class.directory.php';
        $user_selector = new UserSelector();

        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $rule = $this->model->getRule($id_rule);

        $types = $this->model->ruleTypes();
        $rule->rule_type_text = $types[$rule->rule_type];

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=alms/enrollrules/modelem&amp;id_rule=' . $id_rule);
        }
        if (isset($_POST['save'])) {
            // Save the new course in the list
            $selection = Tangerine365\lib\Get::req('userselector_input', DOTY_MIXED, []);
            $newsel = explode(',', $selection['entity_selection']);
            $oldsel = array_keys($this->model->getEntityRule($id_rule));

            $to_add = array_diff($newsel, $oldsel);
            $to_del = array_diff($oldsel, $newsel);

            $re = true;
            foreach ($to_add as $i => $id_entity) {
                $re = $this->model->insertEntityRule($id_rule, $id_entity, []);
            }
            foreach ($to_del as $i => $id_entity) {
                $re = $this->model->deleteEntityRule($id_rule, $id_entity);
            }
            $this->auditEnrollRule('Enrollment Rule Edit', 'Enrollment rule entities updated', 'enrollment_rule.updated', $id_rule, $rule->title ?? '', (bool) $re, ['Entities added' => count($to_add), 'Entities removed' => count($to_del)]);
            Util::jump_to('index.php?r=alms/enrollrules/modelem&amp;id_rule=' . $id_rule . '&amp;result=' . ($re ? 'true' : 'false'));
        }
        //if(isset($_GET['load'])) {

        $entities = $this->model->getEntityRule($id_rule);
        $selection = array_keys($entities);

        $this->render('addentity', [
            'rule' => $rule,
            'user_selector' => $user_selector,
            'group' => ($rule->rule_type == 'group' ? true : false),
            'orgchart' => ($rule->rule_type == 'orgchart' ? true : false),
            'fncrole' => ($rule->rule_type == 'fncrole' ? true : false),
            'init_selection' => $selection,
        ]);
    }

    protected function modbaseelem()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);

        $rule = $this->model->getRule($id_rule);
        $types = $this->model->ruleTypes();
        $rule->rule_type_text = $types[$rule->rule_type];

        $course_selection = $this->json->decode($rule->course_list);

        $courselist = [];
        $coursepath = [];

        require_once _lms_ . '/lib/lib.course.php';
        $man_c = new Man_Course();
        if (isset($course_selection)) {
            $courselist = $man_c->arrCourseName($course_selection);
        }

        $columns = [
            ['key' => 'entity', 'label' => Lang::t('_ENTITY', 'enrollrules')],
        ];
        $keys = ['id_entity', 'entity'];
        foreach ($courselist as $id_course => $coursename) {
            $keys[] = 'course_' . $id_course;
            $columns[] = ['key' => 'course_' . $id_course, 'label' => $coursename, 'formatter' => 'coursecheckbox'];
        }
        // one row for "all languages" and one for each language, with the courses of the rule it gets (shown as tags, like the other rule screens)
        $rows = [];
        foreach ($this->model->getBaseEntityRule($id_rule) as $entity) {
            $selected = [];
            foreach ((array) $entity->course_list as $idc) {
                if (isset($courselist[(int) $idc])) {
                    $selected[] = (int) $idc;
                }
            }
            $rows[] = [
                'id' => (string) $entity->id_entity,
                'name' => $entity->id_entity === 'all' ? Lang::t('_ALL', 'enrollrules') : ucfirst((string) $entity->id_entity),
                'courses' => $selected,
            ];
        }

        $this->render('baserule', [
            'id_rule' => $id_rule,
            'keys' => $keys,
            'columns' => $columns,
            'rule' => $rule,
            'rows' => $rows,
            'approvalBox' => $this->approvalBox($rule),
            'courses' => $courselist,
        ]);
    }

    /**
     * Return the entities and course matrix for standard rule.
     */
    protected function getbaserule()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'title');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

        $rule = $this->model->getRule($id_rule);
        $course_selection = $this->json->decode($rule->course_list);

        $courselist = [];
        if (isset($course_selection)) {
            foreach ($course_selection as $i => $idc) {
                $courselist['course_' . $idc] = 0;
            }
        }

        $i = 0;
        $rules = [];
        // convert entity from id to name
        $entities = $this->model->getBaseEntityRule($id_rule);
        $entities_name = $this->model->convertEntity($entities, $rule->rule_type);

        foreach ($entities as $entity) {
            if ($i >= $start_index && $i < $start_index + $results) {
                $rules[$i] = [
                        'id_entity' => (isset($entity->id_entity) ? $entity->id_entity : 0),
                        'entity' => (isset($entity->id_entity) ? $entities_name[$entity->id_entity] : ''),
                    ] + $courselist;

                foreach ($entity->course_list as $j => $idc) {
                    $rules[$i]['course_' . $idc] = 1;
                }
            }
            ++$i;
        }

        $result = [
            'totalRecords' => $i,
            'startIndex' => $start_index,
            'sort' => $sort,
            'dir' => $dir,
            'rowsPerPage' => (int) $results,
            'results' => $i,
            'records' => array_values($rules), ];

        echo $this->json->encode($result);
    }

    protected function savebaserule()
    {
        checkPerm('view', true, 'enrollrules', 'lms');

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=alms/enrollrules/show');
        }

        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $prev_entities = $this->model->getBaseEntityRule($id_rule, false, true);

        $re = true;
        $all_entities = $this->model->getBaseEntityRule($id_rule, false, false);

        foreach ($all_entities as $curr_entity) {
            $curr_entity = $curr_entity;
            $id_entity = $curr_entity->id_entity;

            $course_list = [];
            $courses = [];
            if (isset($_POST['entity_course'][$id_entity])) {
                $courses = $_POST['entity_course'][$id_entity];
            }
            foreach ($courses as $id_c => $v) {
                $course_list[] = (int) str_replace('course_', '', $id_c);
            }

            if (isset($prev_entities[$id_entity])) {
                $re = $this->model->saveEntityRule($id_rule, $id_entity, $course_list);
            } else {
                $re = $this->model->insertEntityRule($id_rule, $id_entity, $course_list);
            }
        }
        $rule = $this->model->getRule($id_rule);
        $this->auditEnrollRule('Enrollment Rule Edit', 'Base enrollment rule courses per entity updated', 'enrollment_rule.updated', $id_rule, $rule->title ?? '', (bool) $re, ['Entities checked' => count((array) $all_entities)]);
        Util::jump_to('index.php?r=alms/enrollrules/show&amp;result=' . ($re ? 'true' : 'false'));
    }

    /** what the approval box of a rule screen shows: whether the rule asks for approval, who approves, who can be chosen, how many requests wait */
    private function approvalBox($rule)
    {
        $approval = $this->model->approval();
        $box = ['ready' => EnrollrulesApprovalAlms::ready(), 'need' => false, 'approvers' => [], 'admins' => [], 'waiting' => 0];
        if ($box['ready']) {
            $settings = $approval->settings($rule->id_rule);
            $box['need'] = $settings['need'];
            $box['approvers'] = $settings['approvers'];
            $box['admins'] = $approval->administrators();
            $box['waiting'] = $approval->pendingCount((int) Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        }

        return $box;
    }

    /**
     * Save whether a rule asks for approval, and who approves.
     */
    protected function saveapproval()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Util::jump_to('index.php?r=alms/enrollrules/show');
        }
        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        $rule = $this->model->getRule($id_rule);
        if (!$rule) {
            Util::jump_to('index.php?r=alms/enrollrules/show');
        }
        $need = !empty($_POST['need_approval']);
        $approvers = isset($_POST['approvers']) && is_array($_POST['approvers']) ? array_map('intval', $_POST['approvers']) : [];
        $before = $this->model->approval()->settings($id_rule);
        $ok = $this->model->approval()->saveSettings($id_rule, $need, $approvers);
        $after = $this->model->approval()->settings($id_rule);
        $this->auditEnrollRule('Enrollment Rule Edit', 'Enrollment rule approval setting updated', 'enrollment_rule.approval_setting_changed', $id_rule, $rule->title ?? '', (bool) $ok,
            ['Approval required' => $after['need'] ? 'Yes' : 'No', 'Approvers' => count($after['approvers'])],
            \Tangerine365\lib\Audit\AuditLog::diff(['approval' => $before['need'] ? 'required' : 'not required', 'approvers' => implode(',', $before['approvers'])], ['approval' => $after['need'] ? 'required' : 'not required', 'approvers' => implode(',', $after['approvers'])]));
        Util::jump_to('index.php?r=alms/enrollrules/' . ($rule->rule_type == 'base' ? 'modbaseelem' : 'modelem') . '&id_rule=' . $id_rule . '&saved=' . ($ok ? '1' : '0'));
    }

    /**
     * The requests that wait for approval (and the ones decided lately). A person sees the requests that name them; a super administrator sees all.
     */
    protected function approvals()
    {
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
            exit('Access denied.');
        }
        $user = (int) Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $approval = $this->model->approval();
        $open = Tangerine365\lib\Get::req('open', DOTY_INT, 0);
        $this->render('approvals', [
            'ready' => EnrollrulesApprovalAlms::ready(),
            'pending' => $approval->requests('pending', $user),
            'done' => $approval->requests('done', $user, 50),
            'detail' => $open ? $approval->request($open, $user) : null,
            'msg' => (string) Tangerine365\lib\Get::req('msg', DOTY_ALPHANUM, ''),
        ]);
    }

    /**
     * An approver accepts or refuses a request.
     */
    protected function decideapproval()
    {
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            exit('Access denied.');
        }
        $user = (int) Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $decision = isset($_POST['reject']) ? 'rejected' : (isset($_POST['approve']) ? 'approved' : '');
        $comment = (string) Tangerine365\lib\Get::req('comment', DOTY_MIXED, '');
        $msg = 'unknown';
        if ($decision !== '') {
            $result = $this->model->approval()->decide($id, $decision, $comment, $user);
            $msg = $result['done'] ? $decision : $result['reason'];
        }
        Util::jump_to('index.php?r=alms/enrollrules/approvals&msg=' . $msg);
    }

    protected function applyrule()
    {
        checkPerm('view', true, 'enrollrules', 'lms');
        $id_rule = Tangerine365\lib\Get::req('id_rule', DOTY_INT, 0);
        // Get rule info
        $rule = $this->model->getRule($id_rule);
        $types = $this->model->ruleTypes();
        $rule->rule_type_text = $types[$rule->rule_type];

        // a rule that is switched off enrols nobody, whatever its type
        if (!$rule->rule_active) {
            echo $this->json->encode(['success' => false, 'reason' => 'inactive', 'users' => 0, 'courses' => 0, 'message' => $this->applyMessage(false, 'inactive')]);

            return;
        }

        $ok = true;
        // Get user for rule
        if ($rule->rule_type == 'base') {
            // the new-user rule is applied to the people who already exist (it was switched off); a rule that is switched off enrols nobody
            $base = $this->model->applyBaseRuleToExisting($id_rule);
            echo $this->json->encode([
                'success' => $base['applied'],
                'reason' => $base['reason'],
                'users' => $base['users'],
                'courses' => $base['courses'],
                'message' => $this->applyMessage($base['applied'], $base['reason'], $base['users'], $base['courses']),
            ]);

            return;
        } elseif ($rule->rule_type == 'group') {
            require_once _adm_ . '/models/GroupmanagementAdm.php';
            $groupmanagement = new GroupmanagementAdm();
            // Get list group for rule
            $entities = $this->model->getEntityRule($id_rule);
            $id_entities = array_keys($entities);
            $entities_name = $this->model->convertEntity($id_entities, $rule->rule_type);
            // For any group
            foreach ($entities as $entity) {
                $listUsers = [];
                $listUsersGroup = [];
                // Get users in group
                $listUsersGroup = $groupmanagement->getGroupUsersList($entity->id_entity,
                    ['startIndex' => 0, 'results' => 99999999999999999, 'sort' => 'userid', 'dir' => 'ASC'],
                    false);
                foreach ($listUsersGroup as $userGroup) {
                    $listUsers[] = $userGroup->idst;
                }
                // Apply enroll rule
                $ok = $this->model->applyRulesMultiLang('_LOG_USERS_TO_GROUP', $listUsers, false, $entity->id_entity, false, $id_rule) && $ok;
            }
        } elseif ($rule->rule_type == 'orgchart') {
            require_once _adm_ . '/models/UsermanagementAdm.php';
            $usermanagement = new UsermanagementAdm();
            // Get list orgchart for rule
            $entities = $this->model->getEntityRule($id_rule);
            $id_entities = array_keys($entities);
            // For any orgchart
            foreach ($entities as $entity) {
                $listUsers = [];
                $listUsersOrgchart = [];
                $descendants = false;
                $folders = $usermanagement->getInfoFolders([$entity->id_entity]);
                $idOrg = key($folders['id_org']);

                // Controllo se ho selezionato discendenti
                $aIndex = 0;
                foreach ($folders['idst'] as $kFolders => $vFolders) {
                    if ($aIndex == 1) {
                        if ($kFolders == $entity->id_entity) {
                            $descendants = true;
                        }
                    }
                    ++$aIndex;
                }

                // Get users in orgchart
                $listUsersOrgchart = $usermanagement->getUsersList($idOrg,
                    $descendants,
                    ['startIndex' => 0, 'results' => 9999999, 'sort' => 'u.userid', 'dir' => 'ASC']);
                $listUsers = array_keys($listUsersOrgchart);
                // Apply enroll rule
                $ok = $this->model->applyRulesMultiLang('_LOG_USERS_TO_ORGCHART', $listUsers, false, $entity->id_entity, false, $id_rule) && $ok;
            }
        } elseif ($rule->rule_type == 'fncrole') {
            require_once _adm_ . '/models/FunctionalrolesAdm.php';
            $functionalroles = new FunctionalrolesAdm();
            // Get list fncrole for rule
            $entities = $this->model->getEntityRule($id_rule);
            $id_entities = array_keys($entities);
            $entities_name = $this->model->convertEntity($id_entities, $rule->rule_type);
            // For any fncrole
            foreach ($entities as $entity) {
                $listUsers = [];
                $listUsersFncrole = [];
                // Get users in fncrole
                $listUsersFncrole = $functionalroles->getManageUsersList($entity->id_entity,
                    ['startIndex' => 0, 'results' => 99999999, 'sort' => 'userid', 'dir' => 'ASC'],
                    false);
                foreach ($listUsersFncrole as $userFncrole) {
                    $listUsers[] = $userFncrole->idst;
                }
                // Apply enroll rule
                $ok = $this->model->applyRulesMultiLang('_LOG_USERS_TO_FNCROLE', $listUsers, false, $entity->id_entity, false, $id_rule) && $ok;
            }
        }
        $reason = $this->model->sentForApproval ? 'approval' : '';
        echo $this->json->encode(['success' => $ok, 'reason' => $reason, 'message' => $this->applyMessage($ok, $reason)]);
    }

    /** what the screen says after Apply rule; $users is null where the number of people is not known */
    private function applyMessage(bool $ok, string $reason, ?int $users = null, int $courses = 0): string
    {
        $t = static function (string $key, string $english, array $vars = []): string {
            return Lang::t($key, 'enrollrules', $vars, false, $english);
        };
        if ($reason === 'inactive') {
            return $t('_ER_APPLY_INACTIVE', 'This rule is switched off, so nobody was enrolled.');
        }
        if (!$ok) {
            return $t('_ER_APPLY_FAILED', 'The rule could not be applied.');
        }
        if ($reason === 'approval') {
            return $t('_ER_APPLY_APPROVAL', 'Nobody is enrolled yet: the request is waiting for an approver (see Approvals).');
        }
        if ($users === null) {
            return $t('_ER_APPLY_DONE', 'The rule was applied.');
        }
        if ($users === 0) {
            return $t('_ER_APPLY_NOTHING', 'Nothing to enrol: this rule has no courses.');
        }

        return $t('_ER_APPLY_DONE_N', 'The rule was applied to {users} people and {courses} courses.', ['{users}' => $users, '{courses}' => $courses]);
    }
}
