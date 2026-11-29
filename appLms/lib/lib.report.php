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

/**
 * Audit event for a report (saved filter), schedule, export or generation.
 */
function report_audit_event($action, $summary, $eventType, $type, $id, $name, $ok = true, array $context = [], array $changes = [], array $related = [], $result = null, $actor = null)
{
    $event = [
        'summary' => $ok ? $summary : $summary . ' (operation failed)',
        'event_type' => $eventType,
        'category' => 'report',
        'result' => $result !== null ? $result : ($ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED),
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource($type, $id, $name !== null ? stripslashes((string) $name) : null),
        'changes' => $changes,
        'context' => array_filter($context, static function ($value) {
            return $value !== '' && $value !== null;
        }),
    ];
    if ($related) {
        $event['related'] = $related;
    }
    if ($actor !== null) {
        // a job that no one started (the scheduler of the server): there is no signed-in user, so the log says who ran it
        $event['userid'] = (string) $actor;
    }
    \Tangerine365\lib\Audit\AuditLog::record($action, $event);
}

function load_categories()
{
    $res = sql_query('SELECT * FROM %lms_report WHERE enabled=1');
    $GLOBALS['report_categories'] = [];
    while ($row = sql_fetch_assoc($res)) {
        $GLOBALS['report_categories'][$row['id_report']] = $row['report_name'];
    }
}

/**
 * Escapes a value for a quoted SQL string literal, on MSSQL (double the quote) and on MySQL.
 */
function report_sql_escape($value)
{
    $value = (string) $value;
    if (isMssql()) {
        return str_replace("'", "''", $value);
    }

    return sql_escape_string($value);
}

/**
 * The Data Aggregated report and the delay, communications and games user reports: special users, super admins and
 * the scheduled run only.
 */
function report_can_use_restricted_reports(): bool
{
    return (isset($_SESSION['iscron']) && $_SESSION['iscron'] === true) || isSpecialUser() || isSuperAdmin();
}

/** the CSRF token for a link that changes data (a GET request carries no form token) */
function report_action_token(): string
{
    return 'authentic_request=' . urlencode(Util::getSignature());
}

/** stops a changing GET request that does not carry report_action_token() */
function report_check_action_token(): void
{
    $sent = (string) \Tangerine365\lib\Get::req('authentic_request', DOTY_STRING, '');
    if ($sent === '' || !hash_equals((string) Util::getSignature(), $sent)) {
        Util::jump_to('index.php?modname=report&op=reportlist');
    }
}

function report_save($report_id, $filter_name, &$filter_data, $is_public = false)
{
    $report_id = (int) $report_id;
    $data = report_sql_escape(serialize($filter_data));
    $name = report_sql_escape($filter_name);
    $query = 'INSERT INTO %lms_report_filter ' .
        '(id_report, author, creation_date, filter_data, filter_name, is_public) VALUES ' .
        "($report_id, " . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst() . ", NOW(), '$data', '$name', " . ($is_public ? '1' : '0') . ')';

    if (!sql_query($query)) {
        return false;
    } else {
        $row = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
        // the tenant of the site, also when a platform admin makes it there (updateTenantIdAfterInsert skips them)
        report_set_tenant($row[0]);
        report_audit_event('Report Creation', 'Report created', 'report.created', 'report', $row[0], $filter_name, true, ['Report Type ID' => $report_id, 'Public' => $is_public ? 'Yes' : '']);

        return $row[0];
    }
}

function report_update($report_id, $filter_name, &$filter_data, $is_public = false)
{
    //if $is_public is false, than do not change it in the update query
    $public_value = ($is_public !== false
        ? (int) $is_public > 0 ? '1' : '0'
        : false);
    $report_id = (int) $report_id;
    $data = report_sql_escape(serialize($filter_data));
    $name = report_sql_escape($filter_name);
    $query = 'UPDATE %lms_report_filter SET ' .
        "creation_date=NOW(), filter_data='$data', filter_name='$name'" .
        ($public_value !== false ? ', is_public=' . $public_value : '') . ' ' .
        "WHERE id_filter=$report_id";

    $old_filter = sql_fetch_assoc(sql_query('SELECT filter_name, is_public FROM %lms_report_filter WHERE id_filter=' . (int) $report_id)) ?: [];
    $output = sql_query($query);
    $new_values = ['filter_name' => (string) $filter_name];
    if ($public_value !== false) {
        $new_values['is_public'] = $public_value;
    }
    report_audit_event('Report Edit', 'Report updated', 'report.updated', 'report', $report_id, $filter_name, (bool) $output, ['Report criteria' => 'Saved'], \Tangerine365\lib\Audit\AuditLog::diff($old_filter, $new_values, ['labels' => ['filter_name' => 'Name', 'is_public' => 'Public'], 'values' => ['is_public' => ['0' => 'No', '1' => 'Yes']]]));

    return $output;
}

function report_save_schedulation($id_rep, $name, $period, $time, &$recipients)
{
    $id_rep = (int) $id_rep;
    $recipients = array_map('intval', (array) $recipients);
    $query = 'INSERT INTO %lms_report_schedule ' .
        '(id_report_filter, id_creator, name, period, time, creation_date) VALUES ' .
        "($id_rep, " . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst() . ",'" . report_sql_escape(trim($name)) . "', '" . report_sql_escape($period) . "', '" . report_sql_escape($time) . "', NOW())";

    if (!sql_query($query)) {
        return false;
    } else {
        $row = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
        $id_sched = $row[0];
    }

    $temp = [];
    foreach ($recipients as $value) {
        $temp[] = '(' . $id_sched . ', ' . $value . ')';
    }

    //TO DO : handle void recipients case
    $query = 'INSERT INTO %lms_report_schedule_recipient ' .
        '(id_report_schedule, id_user) VALUES ' . implode(',', $temp);

    $recipients_ok = sql_query($query);
    report_audit_event('Report Schedule Creation', 'Report schedule created', 'report.schedule_created', 'report_schedule', $id_sched, $name, (bool) $recipients_ok, ['Report ID' => $id_rep, 'Period' => $period, 'Time' => $time, 'Recipients' => count($recipients)]);
    if (!$recipients_ok) {
        return false;
    } else {
        return $id_sched;
    }
}

function getReportNameById($id)
{
    $qry = "SELECT filter_name, author FROM %lms_report_filter WHERE id_filter=$id";
    $row = sql_fetch_row(sql_query($qry));

    if ($row[1]) {
        return $row[0];
    } else {
        $lang = Tangerine365Language::createInstance('report', 'framework');

        return $lang->def($row[0]);
    }
}

function getScheduleNameById($id)
{
    $qry = "SELECT name FROM %lms_report_schedule WHERE id_report_schedule=$id";
    $row = sql_fetch_row(sql_query($qry));

    return $row[0];
}

function report_delete_filter($id_filter)
{
    $old_filter = sql_fetch_assoc(sql_query('SELECT filter_name FROM %lms_report_filter WHERE id_filter=' . (int) $id_filter)) ?: [];
    $qry = "DELETE FROM %lms_report_filter WHERE id_filter=$id_filter";
    $output = sql_query($qry);
    if ($output) {
        report_delete_queue($id_filter);

        //delete schedulations connected to this filter
        $qry = "SELECT * FROM %lms_report_schedule WHERE id_report_filter=$id_filter";
        $res = sql_query($qry);
        while ($row = sql_fetch_assoc($res)) {
            $output = report_delete_schedulation($row['id_report_schedule'], false);
        }
    }
    report_audit_event('Report Deletion', 'Report deleted', 'report.deleted', 'report', $id_filter, $old_filter['filter_name'] ?? null, (bool) $output);

    return $output;
}

function report_delete_queue($id_filter){
    $qry = "DELETE FROM %lms_report_queue WHERE report_id = $id_filter";
    sql_query($qry);
}

function report_delete_schedulation($id_sched, $audit = true)
{
    //delete row from report_schedule table and recipients row
    $output = false;
    $old_schedule = $audit ? (sql_fetch_assoc(sql_query('SELECT name, id_report_filter FROM %lms_report_schedule WHERE id_report_schedule=' . (int) $id_sched)) ?: []) : [];
    $qry = "DELETE FROM %lms_report_schedule WHERE id_report_schedule=$id_sched";
    if ($output = sql_query($qry)) {
        $qry2 = "DELETE FROM %lms_report_schedule_recipient WHERE id_report_schedule=$id_sched";
        $output = sql_query($qry2);
    }
    if ($audit) {
        report_audit_event('Report Schedule Deletion', 'Report schedule deleted', 'report.schedule_deleted', 'report_schedule', $id_sched, $old_schedule['name'] ?? null, (bool) $output, ['Report ID' => $old_schedule['id_report_filter'] ?? '']);
    }

    return $output;
}

function report_update_schedulation($id_sched, $name, $period, $time, &$recipients)
{
    $output = report_update_schedulation_rows($id_sched, $name, $period, $time, $recipients);
    report_audit_event('Report Schedule Edit', 'Report schedule updated', 'report.schedule_updated', 'report_schedule', $id_sched, $name, (bool) $output, ['Period' => $period, 'Time' => $time, 'Recipients' => count($recipients)]);

    return $output;
}

function report_update_schedulation_rows($id_sched, $name, $period, $time, &$recipients)
{
    $id_sched = (int) $id_sched;
    $recipients = array_map('intval', (array) $recipients);
    $qry = 'UPDATE %lms_report_schedule ' .
        "SET name='" . report_sql_escape(trim($name)) . "', period='" . report_sql_escape($period) . "', time='" . report_sql_escape($time) . "', last_execution=null " .
        "WHERE id_report_schedule=$id_sched";
    $output = sql_query($qry);

    if ($output) {
        $qry2 = "DELETE FROM %lms_report_schedule_recipient WHERE id_report_schedule=$id_sched";
        $output = sql_query($qry2);
        if ($output) {
            //delete old recipients and replace with new ones
            $temp = [];
            foreach ($recipients as $value) {
                $temp[] = '(' . $id_sched . ', ' . $value . ')';
            }
            $qry3 = 'INSERT INTO %lms_report_schedule_recipient ' .
                '(id_report_schedule, id_user) VALUES ' . implode(',', $temp);
            $output = $output && sql_query($qry3);
        } else {
            return false;
        }
    } else {
        return false;
    }

    return $output;
}

function get_schedule_recipients($id_sched, $more_info = false)
{
    $output = false;

    $query = "(SELECT t2.idst, t2.userid AS name, t2.firstname AS value1, t2.lastname AS value2, 'user' AS type "
        . ' FROM %lms_report_schedule_recipient as t1 '
        . ' JOIN %adm_user AS t2 '
        . ' ON (t2.idst = t1.id_user) '
        . ' WHERE t1.id_report_schedule = ' . (int) $id_sched . ') '

        . ' UNION '

        . " (SELECT t2.idst, t2.groupid AS name, '' AS value1, '' AS value2, 'group' AS type "
        . ' FROM %lms_report_schedule_recipient as t1 '
        . ' JOIN %adm_group AS t2 '
        . ' ON (t2.idst = t1.id_user) '
        . ' WHERE t1.id_report_schedule = ' . (int) $id_sched . ' '
        . " AND t2.hidden = 'false') "

        . ' UNION '

        . " (SELECT t2.idst, t4.translation AS name, t2.groupid AS value1, '' AS value2, 'folder' AS type "
        . ' FROM %lms_report_schedule_recipient as t1 '
        . ' JOIN %adm_group AS t2 '
        . ' JOIN %adm_org_chart_tree AS t3 '
        . ' JOIN %adm_org_chart AS t4 '
        . " ON (t2.idst = t1.id_user AND t3.idst_oc = t2.idst AND t4.id_dir = t3.idOrg AND t4.lang_code = '" . Lang::get() . "') "
        . ' WHERE t1.id_report_schedule = ' . (int) $id_sched . ' '
        . " AND t2.groupid LIKE '/oc\_%' "
        . " AND t2.hidden = 'true') "

        . ' UNION '

        . " (SELECT t2.idst, t4.translation AS name, t2.groupid AS value1, '+descendants' AS value2, 'folder' AS type "
        . ' FROM %lms_report_schedule_recipient as t1 '
        . ' JOIN %adm_group AS t2 '
        . ' JOIN %adm_org_chart_tree AS t3 '
        . ' JOIN %adm_org_chart AS t4 '
        . " ON (t2.idst = t1.id_user AND t3.idst_ocd = t2.idst AND t4.id_dir = t3.idOrg AND t4.lang_code = '" . Lang::get() . "') "
        . ' WHERE t1.id_report_schedule = ' . (int) $id_sched . ' '
        . " AND t2.groupid LIKE '/ocd\_%' "
        . " AND t2.hidden = 'true') "

        . ' UNION '

        . " (SELECT t2.idst, t4.name AS name, t2.groupid AS value1, t4.description AS value2, 'fncrole' AS type "
        . ' FROM %lms_report_schedule_recipient as t1 '
        . ' JOIN %adm_group AS t2 '
        . ' JOIN %adm_fncrole AS t3 '
        . ' JOIN %adm_fncrole_lang AS t4 '
        . " ON (t2.idst = t1.id_user AND t3.id_fncrole = t2.idst AND t4.id_fncrole = t3.id_fncrole AND t4.lang_code = '" . Lang::get() . "') "
        . ' WHERE t1.id_report_schedule = ' . (int) $id_sched . ' '
        . " AND t2.groupid LIKE '/fncroles/%' "
        . " AND t2.hidden = 'true') "

        . ' ORDER BY type, name';

    $res = sql_query($query);

    if ($res) {
        $output = [
            'users' => [],
            'groups' => [],
            'folders' => [],
            'fncroles' => [],
        ];

        while ($obj = sql_fetch_object($res)) {
            switch ($obj->type) {
                case 'user':
                    if ($more_info) {
                        $output['users'][$obj->idst] = $obj;
                    } else {
                        $output['users'][] = $obj->idst;
                    }
                 break;

                case 'group':
                    if ($more_info) {
                        $output['groups'][$obj->idst] = $obj;
                    } else {
                        $output['groups'][] = $obj->idst;
                    }
                 break;

                case 'folder':
                    if ($more_info) {
                        $output['folders'][$obj->idst] = $obj;
                    } else {
                        $output['folders'][] = $obj->idst;
                    }
                 break;

                case 'fncrole':
                    if ($more_info) {
                        $output['fncroles'][$obj->idst] = $obj;
                    } else {
                        $output['fncroles'][] = $obj->idst;
                    }
                 break;
            }
        }
    }

    return $output;
}

//------------------------------------------------------------------------------

/*
 * This returns an array $objectType => {translation}
 */
function _getLOtranslations()
{
    $output = [];
    $query = 'SELECT objectType FROM %lms_lo_types';
    $db = \Tangerine365\db\DbConn::getInstance();
    $res = $db->query($query);
    while (list($objectType) = $db->fetch_row($res)) {
        switch ($objectType) {
            case 'scormorg': $text = Lang::t('_SCORMSECTIONNAME', 'scorm'); break;
            case 'item': $text = Lang::t('_FILE', 'standard'); break;
            default: $text = Lang::t('_LONAME_' . $objectType, 'storage'); break;
        }
        $output[$objectType] = $text;
    }

    return $output;
}

function getCommunicationsTable($selected = false)
{
    require_once _base_ . '/lib/lib.table.php';
    $table = new Table();

    $lang_type = [
            'none' => Lang::t('_NONE', 'communication'),
            'file' => Lang::t('_LONAME_item', 'storage'),
            'scorm' => Lang::t('_LONAME_scormorg', 'storage'),
        ];

    $col_type = ['image', '', '', 'align_center', 'align_center', 'align_center'];
    $col_content = [
            Lang::t(''),
            Lang::t('_TITLE'),
            Lang::t('_DESCRIPTION'),
            Lang::t('_DATE'),
            Lang::t('_TYPE'),
            //Lang::t('_COUNT_ACCESSIBILITY')
        ];

    $table->setColsStyle($col_type);
    $table->addHead($col_content);

    if (!is_array($selected)) {
        $selected = [];
    }
    $query = 'SELECT c.id_comm, c.title, c.description, c.publish_date, c.type_of, id_resource, COUNT(ca.id_comm) as access_entity '
            . ' FROM %lms_communication AS c '
            . ' LEFT JOIN %lms_communication_access AS ca ON (c.id_comm = ca.id_comm)'
            . ' WHERE 1 ' . getTenantQuery('%lms_communication', 'c') // this site's communications only
            . ' GROUP BY c.id_comm'
            . ' ORDER BY c.publish_date DESC, c.title ASC';
    $db = \Tangerine365\db\DbConn::getInstance();
    $res = $db->query($query);
    while ($obj = $db->fetch_obj($res)) {
        $line = [];

        $line[] = Form::getInputCheckbox(
                'comm_selection_' . $obj->id_comm,    //id
                'comm_selection[]',                 //name
                $obj->id_comm,                      //value
                in_array($obj->id_comm, $selected), //is_checked
                ''                                  //other param
            );
        $line[] = $obj->title;
        $line[] = $obj->description;
        $line[] = Format::date($obj->publish_date, 'date');
        $line[] = isset($lang_type[$obj->type_of]) ? $lang_type[$obj->type_of] : '';
        //$line[] = $obj->access_entity;

        $table->addBody($line);
    }

    return $table->getTable();
}

function getGamesTable($selected = false)
{
    require_once _base_ . '/lib/lib.table.php';
    $table = new Table();

    $lang_type = _getLOtranslations();

    $col_type = ['image', '', '', '', 'align_center', 'align_center'];
    $col_content = [
            Lang::t(''),
            Lang::t('_TITLE'),
            Lang::t('_DESCRIPTION'),
            Lang::t('_FROM'),
            Lang::t('_TO'),
            Lang::t('_TYPE'),
            //Lang::t('_COUNT_ACCESSIBILITY')
        ];

    $table->setColsStyle($col_type);
    $table->addHead($col_content);

    if (!is_array($selected)) {
        $selected = [];
    }
    $query = 'SELECT c.id_game, c.title, c.description, c.start_date, c.end_date, '
            . ' c.type_of, id_resource, COUNT(ca.id_game) as access_entity '
            . ' FROM %lms_games AS c '
            . ' LEFT JOIN %lms_games_access AS ca ON (c.id_game = ca.id_game)'
            . ' WHERE 1 ' . getTenantQuery('%lms_games', 'c') // this site's contests only
            . ' GROUP BY c.id_game'
            . ' ORDER BY c.title';
    $db = \Tangerine365\db\DbConn::getInstance();
    $res = $db->query($query);
    while ($obj = $db->fetch_obj($res)) {
        $line = [];

        $line[] = Form::getInputCheckbox(
                'comp_selection_' . $obj->id_game,    //id
                'comp_selection[]',                 //name
                $obj->id_game,                      //value
                in_array($obj->id_game, $selected), //is_checked
                ''                                  //other param
            );
        $line[] = $obj->title;
        $line[] = $obj->description;
        $line[] = Format::date($obj->start_date, 'date');
        $line[] = Format::date($obj->end_date, 'date');
        $line[] = isset($lang_type[$obj->type_of]) ? $lang_type[$obj->type_of] : '';
        //$line[] = $obj->access_entity;

        $table->addBody($line);
    }

    return $table->getTable();
}

/**
 * Stops the request unless the current user may use this saved report:
 * - it belongs to the current tenant (a tenant sees only its own reports; the main site only those of no tenant),
 * - it is the user's own or shared (super admins see every report of their scope),
 * - with $edit (edit, delete, share, schedule): the user may also change reports.
 * Every page and call that takes a report id goes through here.
 */
function checkReport($id_filter, $edit = false)
{
    $id = (int) $id_filter;
    $row = $id > 0 ? sql_fetch_assoc(sql_query(
        'SELECT rf.author, rf.is_public FROM %lms_report_filter rf JOIN %lms_report r ON rf.id_report = r.id_report'
        . ' WHERE rf.id_filter = ' . $id . getTenantQuery('%lms_report_filter', 'rf')
    )) : null;

    if (empty($row)) {
        // missing, or another tenant's: the same answer, so ids of other tenants cannot be probed
        if (!defined('IS_AJAX') && empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            Util::jump_to('index.php?modname=report&op=reportlist&err=plugin');
        }
        accessDenied();
    }

    if (!report_user_can($row, $edit)) {
        accessDenied();
    }

    return true;
}

/** a schedule is reached through its report: the same rules as checkReport() */
function checkSchedule($id_sched, $edit = false)
{
    $row = sql_fetch_row(sql_query('SELECT id_report_filter FROM %lms_report_schedule WHERE id_report_schedule = ' . (int) $id_sched));
    checkReport($row ? (int) $row[0] : 0, $edit);

    return true;
}

/** whether the current user may see ($edit: change) a report row holding author and is_public */
function report_user_can(array $row, $edit = false): bool
{
    $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
    $me = (int) $user->getIdst();
    $god = $user->getUserLevelId($me) == ADMIN_GROUP_GODADMIN;
    $canMod = checkPerm('mod', true, 'report', 'lms');

    if ($edit) {
        return $god || $canMod;
    }

    return $god || (int) $row['author'] === $me || (int) $row['is_public'] === 1;
}

/** the tenant a new report belongs to: the tenant of the site it is made on (none on the main site) */
function report_set_tenant($id_filter): void
{
    if (function_exists('isCloudInstance') && isCloudInstance() && isTenantInstance() && ($tenantId = getCurrentTenantId())) {
        sql_query('UPDATE %lms_report_filter SET tenant_id = ' . (int) $tenantId . ' WHERE id_filter = ' . (int) $id_filter);
    }
}

function report_delete_filters($id_filters) {
    if (!is_array($id_filters) || empty($id_filters)) {
        return false;
    }

    $id_filters = array_map('intval', $id_filters);
    $id_list = implode(',', $id_filters);

    $names = [];
    $res_names = sql_query("SELECT id_filter, filter_name FROM %lms_report_filter WHERE id_filter IN ($id_list)");
    while ($row = sql_fetch_assoc($res_names)) {
        $names[$row['id_filter']] = $row['filter_name'];
    }

    $qry = "DELETE FROM %lms_report_filter WHERE id_filter IN ($id_list)";
    $output = sql_query($qry);

    if ($output) {
        $qry = "SELECT * FROM %lms_report_schedule WHERE id_report_filter IN ($id_list)";
        $res = sql_query($qry);
        while ($row = sql_fetch_assoc($res)) {
            $output = report_delete_schedulation($row['id_report_schedule'], false);
        }
    }
    foreach ($id_filters as $id_filter) {
        report_audit_event('Report Deletion', 'Report deleted', 'report.deleted', 'report', $id_filter, $names[$id_filter] ?? null, (bool) $output);
    }

    return $output;
}
