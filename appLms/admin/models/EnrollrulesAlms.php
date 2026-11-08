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

use Tangerine365\lib\Interfaces\Accessible;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/EnrollrulesApprovalAlms.php';

class EnrollrulesAlms extends Model implements Accessible
{
    protected $sortable = ['title', 'lang_code', 'creation_date'];

    protected $db = false;
    protected $json = false;

    public function __construct()
    {
        parent::__construct();
        $this->json = new Services_JSON();
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getPerm()
    {
        return ['view' => 'standard/view.png'];
    }

    /**
     * Return the list of rule types with the translations.
     *
     * @return array (keys -> type code, value -> code translation)
     */
    public function ruleTypes()
    {
        $types = [
            'base' => Lang::t('_BASE', 'enrollrules'),
            'group' => Lang::t('_GROUPS', 'enrollrules'),
            'orgchart' => Lang::t('_ORGCHART', 'enrollrules'),
            'fncrole' => Lang::t('_FUNCTIONAL_ROLE', 'enrollrules'),
        ];

        return $types;
    }

    /**
     * Return a list of rules.
     *
     * @param int    $start_index start from this record
     * @param int    $results     return only this number of result
     * @param string $sort        sort order
     * @param string $dir         sort direction
     *
     * @return array array of rule object
     */
    public function getRules($start_index, $results, $sort, $dir)
    {
        if (!isset($this->sortable[$sort])) {
            $sort = 'title';
        }
        $tenant_query = getTenantQuery("%adm_rules");
        $query = 'SELECT id_rule, title, lang_code, rule_type, creation_date, rule_active'
            . ' FROM %adm_rules'
            . " WHERE (rule_type <> 'base' OR (rule_type = 'base' AND lang_code = 'all' )) "
            . $tenant_query
            . ' ORDER BY ' . $sort . ' ' . $dir
            . ' LIMIT ' . $start_index . ', ' . $results;
        $result = sql_query($query);

        $res = [];
        while ($rule = $this->db->fetch_obj($result)) {
            if ($rule->lang_code == 'all') {
                $rule->lang_code = Lang::t('_ALL', 'enrollrules');
            }
            if ($rule->id_rule == 0) {
                $rule->title = Lang::t('_NEW_USER', 'enrollrules');
                $rule->creation_date = '';
                $rule->lang_code = '';
            }
            $res[] = $rule;
        }

        return $res;
    }

    public function getTotalRulesCount()
    {
        $tenant_query = getTenantQuery("%adm_rules");
        $query = 'SELECT COUNT(*)'
            . ' FROM %adm_rules'
            . " WHERE (rule_type <> 'base' OR (rule_type = 'base' AND lang_code = 'all' )) $tenant_query";
        $result = sql_query($query);
        list($tot_rule) = $this->db->fetch_row($result);

        return $tot_rule;
    }

    public function getRule($id_rule)
    {
        $query = 'SELECT id_rule, title, lang_code, rule_type, creation_date, rule_active, course_list'
            . ' FROM %adm_rules'
            . ' WHERE id_rule = ' . (int) $id_rule;
        $result = sql_query($query);

        return $this->db->fetch_obj($result);
    }

    public function changeActivationState($id_rule)
    {
        $rule = $this->getRule($id_rule);
        $query = ' UPDATE %adm_rules'
            . ' SET rule_active = ' . ($rule->rule_active ? 0 : 1) . ' '
            . ' WHERE id_rule = ' . (int) $id_rule;

        return sql_query($query);
    }

    public function createRule($data)
    {
        $languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
        array_unshift($languages, 'all');

        $query = 'INSERT INTO %adm_rules ( title, lang_code, rule_type, creation_date, rule_active )'
            . ' VALUES '
            . " ( '" . $data['title'] . "', '" . $languages[$data['lang_code']] . "', '" . $data['rule_type'] . "', '" . date('Y-m-d H:i:s') . "', 1 ) ";
        $res =  sql_query($query);
        if($res){
            updateTenantIdAfterInsert("%adm_rules", null, "id_rule");
        }
        return $res;
    }

    public function updateRule($data)
    {
        $languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
        array_unshift($languages, 'all');

        $query = 'UPDATE %adm_rules SET '
            . " title = '" . $data['title'] . "', "
            . " lang_code = '" . $languages[$data['lang_code']] . "' "
            . ' WHERE id_rule = ' . (int) $data['id_rule'];

        return sql_query($query);
    }

    public function updateRuleCourseSelection($id_rule, $data_selection)
    {
        $jselection = sanitizeData($this->json->encode($data_selection));
        $query = 'UPDATE %adm_rules SET '
            . " course_list = '" . $jselection . "' "
            . ' WHERE id_rule = ' . (int) $id_rule;
        $re = sql_query($query);
        // we also need to remove the removed course from the rules
        $entityr = $this->getEntityRule($id_rule);
        foreach ($entityr as $id_e => $ent) {
            $surplus = array_diff($ent->course_list, $data_selection);
            if (!empty($surplus)) {
                $to_save = array_diff($ent->course_list, $surplus);
                $this->saveEntityRule($id_rule, $ent->id_entity, $to_save);
            }
        }

        return $re;
    }

    public function deleteRule($id_rule)
    {
        $query = 'DELETE FROM %adm_rules WHERE id_rule = ' . (int) $id_rule;
        $re = sql_query($query);
        if ($re && (int) $id_rule > 0) {
            // the groups, departments and roles of the rule go with it (the base rule, number 0, is never deleted)
            sql_query('DELETE FROM %adm_rules_entity WHERE id_rule = ' . (int) $id_rule);
        }

        return $re;
    }

    public function getEntityRule($id_rule, $id_entities = false)
    {
        $query = 'SELECT id_rule, id_entity, course_list '
            . 'FROM %adm_rules_entity '
            . 'WHERE id_rule = ' . (int) $id_rule . '';
        if ($id_entities != false) {
            $query .= " AND id_entity IN ( '" . implode("','", $id_entities) . "' ) ";
        }
        $result = sql_query($query);

        $res = [];
        while ($entity = $this->db->fetch_obj($result)) {
            $entity->course_list = $this->json->decode($entity->course_list);
            $res[$entity->id_entity] = $entity;
        }

        return $res;
    }

    public function getBaseEntityRule($id_rule, $id_entities = false, $only_existing = false)
    {
        $entities = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
        array_unshift($entities, 'all');

        $entities_name = [];
        foreach ($entities as $i => $en) {
            $ename = new stdClass();
            $ename->id_entity = $en;
            $ename->title = $en;
            $ename->course_list = [];

            $entities_name[$ename->id_entity] = $ename;
        }
        if ($only_existing) {
            $entities_name = [];
        }

        $query = 'SELECT id_rule, id_entity, course_list '
            . 'FROM %adm_rules_entity '
            . 'WHERE id_rule = ' . (int) $id_rule . '';
        if ($id_entities != false) {
            $query .= " AND id_entity IN ( '" . implode("','", $id_entities) . "' ) ";
        }
        $result = sql_query($query);

        while ($entity = $this->db->fetch_obj($result)) {
            //$entity->course_list = $this->json->decode($entity->course_list);
            if (!isset($entities_name[$entity->id_entity])) {
                // "only existing" starts with nothing: the row is made here (assigning a property to a missing row stopped the save of a new-user rule with a fatal error)
                $row = new stdClass();
                $row->id_entity = $entity->id_entity;
                $row->title = $entity->id_entity;
                $entities_name[$entity->id_entity] = $row;
            }
            $entities_name[$entity->id_entity]->course_list = $this->json->decode($entity->course_list);
        }

        return $entities_name;
    }

    public function convertEntity($id_entities, $rule_type)
    {
        $entities_name = [];
        if (empty($id_entities) && $rule_type != 'base') {
            return $entities_name;
        }

        switch ($rule_type) {
            case 'base':
                foreach ($id_entities as $i => $ename) {
                    if (isset($ename->id_entity)) {
                        $entities_name[$ename->id_entity] = $ename->title;
                    }
                }
             break;
            case 'orgchart':
                $us_man = new UsermanagementAdm();
                $folders = $us_man->getInfoFolders($id_entities);
                $entities_name = $folders['idst'];
             break;
            case 'group':
                $aclman = \Tangerine365\lib\Tangerine365::getAclManager();
                $names = $aclman->getGroups($id_entities);
                if ($names) {
                    foreach ($names as $group) {
                        $entities_name[$group[ACL_INFO_IDST]] = $aclman->relativeId($group[ACL_INFO_GROUPID]);
                    }
                }
             break;
            case 'fncrole':
                $fmodel = new FunctionalrolesAdm();
                $entities_name = $fmodel->getFunctionalRolesNames($id_entities);
             break;
        }

        return $entities_name;
    }

    public function getCourseRuleElaborated($id_rule)
    {
        $query = 'SELECT id_rule, id_entity, course_list '
            . 'FROM %adm_rules_entity '
            . 'WHERE id_rule = ' . (int) $id_rule . '';
        $result = sql_query($query);
        $res = [
            'entities' => [],
            'entitity_rule' => [],
        ];
        while ($entity = $this->db->fetch_obj($result)) {
            $entity->course_list = $this->json->decode($entity->course_list);
            $res['entities'][] = $entity->id_entity;
            $res['entitity_rule'][] = $entity;
        }

        return $res;
    }

    public function insertEntityRule($id_rule, $id_entity, $course_list)
    {
        $json_list = sanitizeData($this->json->encode($course_list));

        $query = 'INSERT INTO %adm_rules_entity ( id_rule, id_entity, course_list ) '
            . ' VALUES ( ' . (int) $id_rule . ", '" . $id_entity . "', '" . $json_list . "' )";

        return sql_query($query);
    }

    public function saveEntityRule($id_rule, $id_entity, $course_list)
    {
        $json_list = sanitizeData($this->json->encode($course_list));

        $query = 'UPDATE %adm_rules_entity '
            . "SET course_list = '" . $json_list . "' "
            . 'WHERE id_rule = ' . (int) $id_rule . " AND id_entity = '" . $id_entity . "' ";

        return sql_query($query);
    }

    public function deleteEntityRule($id_rule, $id_entity)
    {
        $query = 'DELETE FROM %adm_rules_entity '
            . 'WHERE id_rule = ' . (int) $id_rule . " AND id_entity = '" . $id_entity . "' ";

        return sql_query($query);
    }

    /**
     * Return the list of courses applicable for an entity.
     *
     * @param array $id_entities
     *
     * @return array all the id_course applicable for this entity
     */
    public function getApplicableRuleForEntity($id_entities, $language = false)
    {
        $rules = [];
        $course_list = [];
        if (!$language) {
            $language = Lang::get();
        }
        $approval = [];
        $query = 'SELECT re.id_rule, re.course_list, r.lang_code' . $this->approvalColumns() . ' '
            . 'FROM %adm_rules AS r JOIN %adm_rules_entity AS re '
            . ' ON (r.id_rule = re.id_rule) '
            . "WHERE r.rule_type <> 'base' "
            . " AND ( r.lang_code = 'all' OR r.lang_code = '" . $language . "' )"
            . " AND id_entity IN ( '" . implode("','", $id_entities) . "' ) AND r.rule_active = 1";
        $result = sql_query($query);
        while ($entity = $this->db->fetch_obj($result)) {
            $entity_course_list = $this->json->decode($entity->course_list);
            if (!empty($entity->need_approval)) {
                // a rule that asks for approval enrols nobody now: the people wait in a request
                $approval[] = ['id_rule' => (int) $entity->id_rule, 'approvers' => (string) $entity->approver_ids, 'lang' => (string) $entity->lang_code, 'courses' => (array) $entity_course_list];
                continue;
            }
            $rules[] = $entity->id_rule;
            $course_list = array_merge($course_list, $entity_course_list);
        }

        return [
            'rules' => $rules,
            'course_list' => $course_list,
            'approval' => $approval,
        ];
    }

    public function getApplicableRuleForEntityMultiLang($id_entities, $only_rule = false)
    {
        $rules = [];
        $course_list = [];
        // only the rules that are switched on (this query used to ignore the switch), and, when asked, only the one rule
        $approval = [];
        $query = 'SELECT re.id_rule, re.id_entity, r.lang_code, re.course_list' . $this->approvalColumns() . ' '
            . 'FROM %adm_rules AS r JOIN %adm_rules_entity AS re '
            . ' ON (r.id_rule = re.id_rule) '
            . "WHERE r.rule_type <> 'base' AND r.rule_active = 1 "
            . ($only_rule ? ' AND r.id_rule = ' . (int) $only_rule : '')
            . " AND id_entity IN ( '" . implode("','", array_map('strval', $id_entities)) . "' ) ";
        $result = sql_query($query);
        while ($entity = $this->db->fetch_obj($result)) {
            $entity_course_list = $this->json->decode($entity->course_list);
            if (!empty($entity->need_approval)) {
                // a rule that asks for approval enrols nobody now: the people wait in a request
                $approval[] = ['id_rule' => (int) $entity->id_rule, 'approvers' => (string) $entity->approver_ids, 'lang' => (string) $entity->lang_code, 'courses' => (array) $entity_course_list];
                continue;
            }
            $rules[] = $entity->id_rule . '_' . $entity->id_entity;
            if (!isset($course_list[$entity->lang_code])) {
                $course_list[$entity->lang_code] = [];
            }
            $course_list[$entity->lang_code] = array_merge($course_list[$entity->lang_code], $entity_course_list);
        }

        return [
            'rules' => $rules,
            'course_list' => $course_list,
            'approval' => $approval,
        ];
    }

    /**
     * Return the list of courses applicable for a new user.
     *
     * @param array $id_entities
     *
     * @return array all the id_course applicable for this entity
     */
    public function getApplicableRuleForNewUser($language = false)
    {
        $rules = [];
        $course_list = [];
        if (!$language) {
            $language = Lang::get();
        }
        $approval = [];
        $query = 'SELECT re.id_rule, re.id_entity, re.course_list' . $this->approvalColumns() . ' '
            . 'FROM %adm_rules AS r JOIN %adm_rules_entity AS re '
            . ' ON (r.id_rule = re.id_rule) '
            . "WHERE r.rule_type = 'base' AND r.rule_active = 1 "
            . getTenantQuery('%adm_rules', 'r')   // the base rule of this company only, not the one of another company
            . " AND ( re.id_entity = 'all' OR re.id_entity = '" . sql_escape_string($language) . "' ) ";
        $result = sql_query($query);
        while ($entity = $this->db->fetch_obj($result)) {
            $entity_course_list = $this->json->decode($entity->course_list);
            if (!empty($entity->need_approval)) {
                $approval[] = ['id_rule' => (int) $entity->id_rule, 'approvers' => (string) $entity->approver_ids, 'lang' => 'all', 'courses' => (array) $entity_course_list];
                continue;
            }
            $rules[] = $entity->id_rule . '_' . $entity->id_entity;
            $course_list = array_merge($course_list, $entity_course_list);
        }

        return [
            'rules' => $rules,
            'course_list' => $course_list,
            'approval' => $approval,
        ];
    }

    /**
     * Resolve the rules application for a new user.
     *
     * @param string $log_action a brief description about the action that have snap the rules
     * @param array  $arr_users  a list of idst to use
     * @param int    $id_org     an idOrg of the org chart, it will be resolved for ancestor
     * @param array  $entities   an array of entities that must be checked in order to find more triggerable rules
     *
     * @return bool
     */
    public function newRules($log_action, $arr_user, $language = false, $id_org = false, $entities = false)
    {
        $re = true;
        $ent = [];

        $applicable = $this->getApplicableRuleForNewUser($language);

        return $this->applyRules($log_action, $arr_user, $language, $id_org, $entities, $applicable);
    }

    /**
     * Resolve the rules application for a list of users.
     *
     * @param string $log_action      a brief description about the action that have snap the rules
     * @param array  $arr_users       a list of idst to use
     * @param int    $id_org          an idOrg of the org chart, it will be resolved for ancestor
     * @param array  $entities        an array of entities that must be checked in order to find more triggerable rules
     * @param array  $more_applicable an array of course that must be used and rules alredy triggered
     *
     * @return bool
     */
    public function applyRules($log_action, $arr_user, $language = false, $id_org = false, $entities = false, $more_applicable = false)
    {
        $re = true;
        $ent = [];

        if ($id_org != 0) {
            $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();
            $oc_sn = $acl_manager->getGroupST('oc_' . $id_org);

            $um_adm = new UsermanagementAdm();
            $ancestor = $um_adm->getAncestorInfoFolders($id_org);

            $ancestor['idst_ocd'][] = $oc_sn;
            $ent = $ancestor['idst_ocd'];
        }
        if ($entities != false) {
            $ent = array_merge($ent, (array) $entities);   // not "+": that dropped entities whose position was already taken
        }

        $course_list = $more_applicable['course_list'] ?? [];
        $rules = $more_applicable['rules'] ?? [];
        $approval = $more_applicable['approval'] ?? [];
        if (!empty($ent)) {
            $applicable = $this->getApplicableRuleForEntity($ent, $language);
            if (!empty($applicable['approval'])) {
                $approval = array_merge($approval, $applicable['approval']);
            }
            if (!empty($applicable['course_list'])) {
                $course_list = array_merge($course_list, $applicable['course_list']);
            }
            if (!empty($applicable['rules'])) {
                $rules = array_merge($rules, $applicable['rules']);
            }
        }
        // the rules that ask for approval: the people wait in a request instead of being enrolled
        foreach ($approval as $request) {
            $this->approval()->queue($request['id_rule'], $request['approvers'], $log_action, (array) $arr_user, $this->onlyExistingCourses($request['courses']));
        }

        // do the subscription
        $course_list = $this->onlyExistingCourses($course_list);
        if (empty($course_list)) {
            return $re;
        }

        require_once _lms_ . '/lib/lib.subscribe.php';
        $cs = new CourseSubscribe_Management();
        $course_list = array_unique($course_list);

        $this->db->start_transaction();

        // create a entry log
        $id_log = $this->addLogEntry($log_action, $rules);

        if (!$id_log) {
            $this->db->rollback();

            return false;
        }

        $re = $cs->multipleSubscribe($arr_user, $course_list, 3, $id_log);
        $this->db->commit();
        $this->auditRuleApplication($log_action, $id_log, $rules, $arr_user, $course_list, (bool) $re);

        return $re;
    }

    /**
     * Resolve the rules application for a list of users.
     *
     * @param string $log_action a brief description about the action that have snap the rules
     * @param array  $arr_users  a list of idst to use
     * @param int    $id_org     an idOrg of the org chart, it will be resolved for ancestor
     * @param int    $id_entity  a generic entity, will not be resolved
     *
     * @return bool
     */
    // FORMA: Added param user_temp to use the user_temp table when the user is not confirmed (double optin)
    public function applyRulesMultiLang($log_action, $arr_users, $id_org, $id_entity = false, $user_temp = false, $only_rule = false)
    {
        $ent = [];
        if ($id_org != false) {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            $oc_sn = $acl_man->getGroupST('oc_' . $id_org);

            $um_adm = new UsermanagementAdm();
            $ancestor = $um_adm->getAncestorInfoFolders($id_org);

            $ancestor['idst_ocd'][] = $oc_sn;
            $ent = $ancestor['idst_ocd'];
        }
        if ($id_entity != false) {
            $ent[] = $id_entity;
        }
        if (empty($ent)) {
            return false;
        }

        // FORMA: if we have the user_temp param we have to use user_temp table
        $user_table = '%adm_user';
        if ($user_temp) {
            $user_table = '%adm_user_temp';
        }
        $re_query = false;
        $users_arr = implode(',', array_map('intval', (array) $arr_users));
        if (!empty($users_arr)) {
            // a person with no saved language is still a person: the language is only used to pick the rules of that language,
            // so the condition is in the join (it used to be in the where, which silently dropped everybody without a language setting)
            $query = 'SELECT DISTINCT u.idst, us.value '
            . ' FROM ' . $user_table . ' AS u '
            . ' LEFT JOIN %adm_setting_user AS us '
            . " ON u.idst = us.id_user AND us.path_name = 'ui.language'"
            . ' WHERE u.idst IN ( ' . $users_arr . ' )';
            // END FORMA

            $re_query = sql_query($query);
        }

        if (!$re_query) {
            return empty($users_arr);   // nobody to enrol is not a failure
        }

        $arr_users = [];
        $langs = [];
        $default_lang = Lang::getDefault();
        while (list($idst_user, $value) = $this->db->fetch_row($re_query)) {
            if ($value == '') {
                $value = $default_lang;
            }
            $langs[$value] = $value;
            $arr_users[$value][] = $idst_user;
        }

        // find rules for evry language in the array
        require_once _lms_ . '/lib/lib.subscribe.php';
        $cs = new CourseSubscribe_Management();
        $applicable = $this->getApplicableRuleForEntityMultiLang($ent, $only_rule);
        $course_list = $applicable['course_list'];
        if (!isset($course_list['all'])) {
            $course_list['all'] = [];
        }

        // the rules that ask for approval: the people of the right language wait in a request instead of being enrolled
        foreach ($applicable['approval'] ?? [] as $request) {
            $targets = [];
            foreach ($arr_users as $lang_code => $users) {
                if ($request['lang'] === 'all' || $request['lang'] === $lang_code) {
                    $targets = array_merge($targets, $users);
                }
            }
            $this->approval()->queue($request['id_rule'], $request['approvers'], $log_action, $targets, $this->onlyExistingCourses($request['courses']));
            $this->sentForApproval = true;
        }

        // what has to be done, per language; courses that do not exist any more are left out
        $plan = [];
        foreach ($langs as $lang_code) {
            if (!empty($course_list[$lang_code])) {
                $courses = array_unique(array_merge($course_list['all'], $course_list[$lang_code]));
            } else {
                $courses = array_unique($course_list['all']);
            }
            $courses = $this->onlyExistingCourses($courses);
            if (!empty($arr_users[$lang_code]) && !empty($courses)) {
                $plan[$lang_code] = $courses;
            }
        }
        if (empty($plan)) {
            return true;   // nothing to enrol: no empty entry in the log
        }

        $this->db->start_transaction();
        // create a entry log
        $id_log = $this->addLogEntry($log_action, $applicable['rules']);
        if (!$id_log) {
            $this->db->rollback();

            return false;
        }

        $re = true;
        $audit_users = [];
        $audit_courses = [];
        $audit_ok = true;
        foreach ($plan as $lang_code => $courses) {
            $re = $cs->multipleSubscribe($arr_users[$lang_code], $courses, 3, $id_log);
            $audit_ok = $audit_ok && $re;
            $audit_users = array_merge($audit_users, $arr_users[$lang_code]);
            $audit_courses = array_merge($audit_courses, $courses);
        }
        $this->db->commit();
        $this->auditRuleApplication($log_action, $id_log, $applicable['rules'], $audit_users, array_unique($audit_courses), (bool) $audit_ok);

        return $audit_ok;
    }

    /**
     * Apply the new-user (base) rule to the people who already exist: every active user of this company gets the courses of the rule
     * for "all" languages and for their own language (a person with no language setting counts as the default language).
     * A rule that is switched off enrols nobody. People already in a course are left as they are.
     *
     * @param int $id_rule the base rule
     *
     * @return array ['applied' => bool, 'reason' => '' | 'inactive' | 'unknown', 'users' => int, 'courses' => int]
     */
    public function applyBaseRuleToExisting($id_rule)
    {
        $result = ['applied' => false, 'reason' => '', 'users' => 0, 'courses' => 0];

        $query = 'SELECT r.rule_active' . $this->approvalColumns() . ' FROM %adm_rules AS r WHERE r.id_rule = ' . (int) $id_rule . " AND r.rule_type = 'base'" . getTenantQuery('%adm_rules', 'r');
        $row = $this->db->fetch_row(sql_query($query));
        if (empty($row)) {
            $result['reason'] = 'unknown';

            return $result;
        }
        if ((int) $row[0] !== 1) {
            $result['reason'] = 'inactive';

            return $result;
        }

        // the courses of the rule, per language ("all" is for everybody)
        $course_list = [];
        foreach ($this->getEntityRule($id_rule) as $entity) {
            $course_list[(string) $entity->id_entity] = array_map('intval', (array) $entity->course_list);
        }

        // the people, grouped by their language
        $default_lang = Lang::getDefault();
        $users_by_lang = [];
        $result_users = sql_query(
            'SELECT u.idst, us.value FROM %adm_user AS u LEFT JOIN %adm_setting_user AS us'
            . " ON u.idst = us.id_user AND us.path_name = 'ui.language'"
            . ' WHERE u.valid = 1' . getTenantQuery('%adm_user', 'u')
        );
        while (list($idst, $value) = $this->db->fetch_row($result_users)) {
            $lang = $value == '' ? $default_lang : $value;
            $users_by_lang[$lang][] = (int) $idst;
        }

        $plan = [];
        foreach ($users_by_lang as $lang => $users) {
            $courses = $this->onlyExistingCourses(array_merge($course_list['all'] ?? [], $course_list[$lang] ?? []));
            if (!empty($courses)) {
                $plan[$lang] = $courses;
            }
        }
        if (empty($plan)) {
            return ['applied' => true] + $result;
        }

        // a rule that asks for approval enrols nobody now: the people wait in a request for the approver
        if ((int) $row[1] === 1) {
            $waiting = 0;
            $waiting_users = [];
            foreach ($plan as $lang => $courses) {
                $waiting += $this->approval()->queue($id_rule, (string) $row[2], '_NEW_USER', $users_by_lang[$lang], $courses);
                $waiting_users = array_merge($waiting_users, $users_by_lang[$lang]);
            }

            return ['applied' => true, 'reason' => 'approval', 'users' => count(array_unique($waiting_users)), 'courses' => $waiting];
        }

        require_once _lms_ . '/lib/lib.subscribe.php';
        $cs = new CourseSubscribe_Management();
        $this->db->start_transaction();
        $id_log = $this->addLogEntry('_NEW_USER', [$id_rule . '_all']);
        if (!$id_log) {
            $this->db->rollback();

            return $result;
        }
        $ok = true;
        $audit_users = [];
        $audit_courses = [];
        foreach ($plan as $lang => $courses) {
            $ok = $cs->multipleSubscribe($users_by_lang[$lang], $courses, 3, $id_log) && $ok;
            $audit_users = array_merge($audit_users, $users_by_lang[$lang]);
            $audit_courses = array_merge($audit_courses, $courses);
        }
        $this->db->commit();
        $this->auditRuleApplication('_NEW_USER', $id_log, [$id_rule], $audit_users, array_unique($audit_courses), $ok);

        return ['applied' => $ok, 'reason' => '', 'users' => count(array_unique($audit_users)), 'courses' => count(array_unique($audit_courses))];
    }

    /** the extra columns of a rule that the approval step needs (none where the migration has not run) */
    protected function approvalColumns()
    {
        return EnrollrulesApprovalAlms::ready() ? ', r.need_approval, r.approver_ids' : ", 0 AS need_approval, '' AS approver_ids";
    }

    /** @var bool true once applyRulesMultiLang has put people in a request instead of enrolling them */
    public $sentForApproval = false;

    /** @var EnrollrulesApprovalAlms|null */
    private $approvalModel = null;

    /** the approval step of the rules */
    public function approval()
    {
        if ($this->approvalModel === null) {
            require_once __DIR__ . '/EnrollrulesApprovalAlms.php';
            $this->approvalModel = new EnrollrulesApprovalAlms($this);
        }

        return $this->approvalModel;
    }

    /**
     * Keep only the courses that exist. A rule keeps the id of a course that was deleted afterwards; enrolling in it would leave a
     * ghost enrolment behind.
     *
     * @param array $ids course ids
     *
     * @return array the ids that are in the course table
     */
    public function onlyExistingCourses($ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
        if (empty($ids)) {
            return [];
        }
        $found = [];
        $result = sql_query('SELECT idCourse FROM %lms_course WHERE idCourse IN (' . implode(',', $ids) . ')' . getTenantQuery('%lms_course'));
        while (list($id_course) = $this->db->fetch_row($result)) {
            $found[] = (int) $id_course;
        }

        return $found;
    }

    /**
     * Audit event for users enrolled in courses by the enrollment rules.
     */
    protected function auditRuleApplication($log_action, $id_log, $rules, $users, $courses, $ok)
    {
        $users = array_values(array_unique((array) $users));
        $courses = array_values(array_unique((array) $courses));
        $related = [];
        foreach (array_slice($courses, 0, 20) as $id_course) {
            $related[] = \Tangerine365\lib\Audit\AuditLog::course((int) $id_course);
        }
        \Tangerine365\lib\Audit\AuditLog::record('Enrollment Rules Applied', [
            'summary' => $ok ? 'Enrollment rules applied' : 'Enrollment rules applied (some enrollments failed)',
            'event_type' => 'enrollment_rule.applied',
            'category' => 'enrollment',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('enrollment_rule_log', $id_log),
            'related' => $related,
            'related_total' => count($courses),
            'related_label' => 'Courses',
            'context' => [
                'Trigger' => $log_action,
                'Rule IDs' => implode(', ', array_map('intval', (array) $rules)),
                'Users' => count($users),
            ],
        ]);
    }

    public function getLogs($start_index, $results, $sort, $dir)
    {
        $sort = $this->clean_sort($sort, ['log_time']);
        $dir = $this->clean_dir($dir);
        $tenant_query = getTenantQuery("%adm_rules_log");
        $query = 'SELECT id_log, log_action, log_time, applied '
            . 'FROM %adm_rules_log '
            . 'WHERE 1 '
            . $tenant_query
            . 'ORDER BY ' . $sort . ' ' . $dir . ' '
            . 'LIMIT ' . $start_index . ', ' . $results;
        $result = sql_query($query);

        $res = [];
        while ($log = $this->db->fetch_obj($result)) {
            $res[] = $log;
        }

        return $res;
    }

    public function getTotalLogs()
    {
        $tenant_query = getTenantQuery("%adm_rules_log");
        $query = 'SELECT COUNT(*) '
            . ' FROM %adm_rules_log '
            . ' WHERE 1'
            . $tenant_query;
        $result = sql_query($query);
        list($tot_logs) = $this->db->fetch_row($result);

        return $tot_logs;
    }

    /**
     * Create a new log entry.
     *
     * @param string $log_action the key of the action that have triggered the actions
     * @param array  $rules      a list of id_rules
     *
     * @return int the id of the log entry created
     */
    public function addLogEntry($log_action, $rules)
    {
        $actions = sanitizeData($this->json->encode($rules));
        $query = 'INSERT INTO %adm_rules_log (log_action, log_time, applied) VALUES ('
            . "'" . $log_action . "', "
            . "'" . date('Y-m-d H:i:s') . "', "
            . "'" . $actions . "' "
            . ')';

        if (!sql_query($query)) {
            return false;
        }
        $id_log = $this->db->insert_id();   // read first: the tenant update below runs other queries, after which this returns 0
        updateTenantIdAfterInsert('%adm_rules_log', $id_log, 'id_log');

        return $id_log;
    }

    public function logInfo($id_log)
    {
        require_once _lms_ . '/lib/lib.subscribe.php';
        $cs = new CourseSubscribe_Management();

        // remove all the subscription
        return $cs->retriveLogSubscriptionInfo($id_log);
    }

    public function rollbackLog($id_log)
    {
        require_once _lms_ . '/lib/lib.subscribe.php';
        $cs = new CourseSubscribe_Management();

        // remove all the subscription
        $cs->removeRuleLogSubscription($id_log);

        // remove the log
        $query = "DELETE FROM %adm_rules_log WHERE id_log = '" . $id_log . "'";
        if (!sql_query($query)) {
            return false;
        }

        return true;
    }

    public function getTab(string $ruleType) : string
    {
        $result = $ruleType;

        if('orgchart' === $ruleType) {
            $result = 'org';
        }
        else if('fc_roles' === $ruleType || 'fncrole' === $ruleType) {
            $result = 'role';
        }

        return $result;
    }

    public function getAccessList($resourceId) : array {

        return array_keys($this->getEntityRule($resourceId));
    }

    public function setAccessList($resourceId, array $selection) : bool {

        $oldSelection = array_keys($this->getEntityRule($resourceId));

        $toAdds = array_diff($selection, $oldSelection);
        $toDeletes = array_diff($oldSelection, $selection);

        foreach ($toAdds as $id_entity) {
            $result = $this->insertEntityRule($resourceId, $id_entity, []);
        }
        foreach ($toDeletes as $id_entity) {
            $result = $this->deleteEntityRule($resourceId, $id_entity);
        }

        return (bool) $result;

    }
}
