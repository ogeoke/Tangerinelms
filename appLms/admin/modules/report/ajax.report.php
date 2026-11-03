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
    exit('You can\'t access');
}

function _encode(&$data)
{
    return serialize($data);
} //{ return urlencode(Util::serialize($data)); }
function _decode(&$data)
{
    return unserialize($data);
} //{ return Util::unserialize(urldecode($data)); }

$rep_cat = Tangerine365\lib\Get::req('rep_cat', DOTY_ALPHANUM, false);

switch ($rep_cat) {
    case 'competences':
        //include('ajax.report_competences.php');
     break;

    default:
$op = Tangerine365\lib\Get::req('op', DOTY_ALPHANUM, '');
switch ($op) {
    case 'save_filter_window':
        require_once _base_ . '/lib/lib.form.php';
        $lang = Tangerine365Language::createInstance('report', 'framework');

        $output = [];
        $output['title'] = $lang->def('_SAVE_REPORT_TITLE');

        $output['content'] = //'nome filtro:<input type="text" name="filter_name" value="" />';
            Form::getTextfield(
                'Nome del filtro: ', //$label_name,
                'filter_name', //$id,
                'filter_name', //$name,
                '200', '') . Form::getHidden('filter_op', 'op', 'save_filter');

        $output['button_ok'] = $lang->def('_SAVE');
        $output['button_undo'] = $lang->def('_UNDO');

        $json = new Services_JSON();
        aout($json->encode($output));
     break;

    case 'show_recipients_window':
        require_once _lms_ . '/lib/lib.report.php';
        $lang = Tangerine365Language::createInstance('report', 'framework');
        $output = [
            'success' => true,
            'header' => Lang::t('_RECIPIENTS', 'standard'),
            'body' => '',
        ];

        $id_sched = Tangerine365\lib\Get::req('idsched', DOTY_INT, false);

        if ($id_sched > 0) {
            $tables = [];
            $records = get_schedule_recipients($id_sched, true);

            foreach ($records as $type => $list) {
                switch ($type) {
                    case 'users':
                        if (!empty($list)) {
                            $tb = new Table();
                            $tb->addHead([Lang::t('_USERNAME', 'standard'), Lang::t('_FULLNAME', 'standard')], ['', '']);
                            foreach ($list as $key => $value) {
                                $tb->addBody([
                                    \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($value->name),
                                    trim($value->value1 . ' ' . $value->value2),
                                ]);
                            }
                            $tables[] = $tb->getTable();
                            unset($tb);
                        }
                    break;

                    case 'groups':
                        if (!empty($list)) {
                            $tb = new Table();
                            $tb->addHead([Lang::t('_GROUPUSER_groupid', 'organization_chart')], ['']);
                            foreach ($list as $key => $value) {
                                $tb->addBody([
                                    \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($value->name),
                                ]);
                            }
                            $tables[] = $tb->getTable();
                            unset($tb);
                        }
                    break;

                    case 'folders':
                        if (!empty($list)) {
                            $tb = new Table();
                            $tb->addHead([Lang::t('_ORGFOLDERNAME', 'storage')], ['']);
                            foreach ($list as $key => $value) {
                                $is_descendants = strpos($obj->value1, 'ocd') !== false;

                                $tb->addBody([
                                    $value->name . ($is_descendants ? ' (+ ' . Lang::t('_INHERIT', 'standard') . ')' : ''),
                                ]);
                            }
                            $tables[] = $tb->getTable();
                            unset($tb);
                        }
                    break;

                    case 'fncroles':
                        if (!empty($list)) {
                            $tb = new Table();
                            $tb->addHead([Lang::t('_FNCROLE', 'fncroles')], ['']);
                            foreach ($list as $key => $value) {
                                $tb->addBody([
                                    $value->name,
                                ]);
                            }
                            $tables[] = $tb->getTable();
                            unset($tb);
                        }
                    break;
                }
            }
        }

        if (!empty($tables)) {
            $output['body'] = implode('<br />', $tables);
        } else {
            $output['body'] = Lang::t('_NO_VALUE', 'user_managment');
        }

        //$output['button_close'] = $lang->def('_CLOSE');
        $json = new Services_JSON();
        aout($json->encode($output));
     break;

    case 'save_filter':
        $output = [];
        $filter_data = Tangerine365\lib\Get::req('filter_data', DOTY_ALPHANUM, ''); //warning: check urlencode-serialize etc.
        $data = urldecode($filter_data); //put serialized data in DB

        $name = Tangerine365\lib\Get::req('filter_name', DOTY_ALPHANUM, '');

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $report = $session->get('report');
        $query = 'INSERT INTO %lms_report_filter ' .
            '(id_report, author, creation_date, filter_data, filter_name) VALUES ' .
            '(' . $report['id_report'] . ', ' . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst() . ', NOW(), ' .
            " '" . addslashes(serialize($report)) . "', '$name')";

        if (!$output['success'] = sql_query($query)) {
            $output['error'] = sql_error();
        } else {
            //if query is ok, I got the inserted ID and I put in session, telling the system I'm using it
            $row = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
            require_once _lms_ . '/lib/lib.report.php';
            report_audit_event('Report Creation', 'Report created', 'report.created', 'report', $row[0], $name, true, ['Report Type ID' => $report['id_report'] ?? '']);
            $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
            $session->set('report_saved', $row[0]);
            $session->save();
        }
        $json = new Services_JSON();
        aout($json->encode($output));
     break;

    case 'delete_filter':
        $output = [];
        $filter_id = Tangerine365\lib\Get::req('filter_id', DOTY_ALPHANUM, '');
        require_once _lms_ . '/lib/lib.report.php';
        $old_filter = sql_fetch_assoc(sql_query('SELECT filter_name FROM %lms_report_filter WHERE id_filter=' . (int) $filter_id)) ?: [];
        if (sql_query("DELETE FROM %lms_report_filter WHERE id_filter=$filter_id")) {
            $output['success'] = true;
        } else {
            $output['success'] = false;
        }
        report_audit_event('Report Deletion', 'Report deleted', 'report.deleted', 'report', $filter_id, $old_filter['filter_name'] ?? null, $output['success']);
        $json = new Services_JSON();
        aout($json->encode($output));
     break;

    case 'sched_enable':
        $output = [];
        $success = false;
        $message = '';
        $id_sched = Tangerine365\lib\Get::req('id', DOTY_INT, false);
        $value = Tangerine365\lib\Get::req('val', DOTY_INT, -1);
        if ($value >= 0 && $id_sched !== false) {
            $query = "UPDATE %lms_report_schedule SET enabled=$value " .
                "WHERE id_report_schedule=$id_sched";
            $success = sql_query($query);
            require_once _lms_ . '/lib/lib.report.php';
            report_audit_event('Report Schedule Status Change', $value ? 'Report schedule enabled' : 'Report schedule disabled', 'report.schedule_status_changed', 'report_schedule', $id_sched, getScheduleNameById($id_sched), (bool) $success, ['Enabled' => $value ? 'Yes' : 'No']);
        }
        $output['success'] = $success;
        $json = new Services_JSON();
        aout($json->encode($output));
     break;

    case 'public_rep':
        $output = [];
        $success = false;
        $message = '';
        $id_rep = Tangerine365\lib\Get::req('id', DOTY_INT, false);
        $value = Tangerine365\lib\Get::req('val', DOTY_INT, -1);
        if ($value >= 0 && $id_rep !== false) {
            $query = "UPDATE %lms_report_filter SET is_public=$value " .
                "WHERE id_filter=$id_rep";
            $success = sql_query($query);
            require_once _lms_ . '/lib/lib.report.php';
            report_audit_event('Report Sharing Change', $value ? 'Report made public' : 'Report made private', 'report.sharing_changed', 'report', $id_rep, getReportNameById($id_rep), (bool) $success, ['Public' => $value ? 'Yes' : 'No']);
        }
                $output['success'] = $success;
        $json = new Services_JSON();
        aout($json->encode($output));
     break;
    default:
        break;
}

 break;
}
