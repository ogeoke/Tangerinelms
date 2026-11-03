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
 * @version  $Id: field.php 977 2007-02-23 10:40:19Z fabio $
 *
 * @category Field
 *
 * @author   Fabio Pirovano <fabio@docebo.com>
 */

/**
 * Audits a custom field (course/other entity custom fields) operation. The field classes finish every
 * operation with a redirect (Util::jump_to exits), so the event is recorded from a shutdown function
 * once the redirect to the "result=success" url is known.
 */
/**
 * Name of a course custom field in the user language, any language as fallback (picked in PHP: portable SQL).
 */
function customfield_audit_name($id_field)
{
    $name = null;
    $rs = sql_query("SELECT lang_code, translation FROM %adm_customfield_lang WHERE id_field = '" . (int) $id_field . "'");
    while ($rs && ($row = sql_fetch_assoc($rs))) {
        if ($row['translation'] !== '' && ($name === null || $row['lang_code'] === Lang::get())) {
            $name = $row['translation'];
        }
    }

    return $name;
}

function customfield_audit_register($action, $summary, $eventType, $type_field, $id_field, $name = null, $successWithoutResult = false)
{
    register_shutdown_function(function () use ($action, $summary, $eventType, $type_field, $id_field, $name, $successWithoutResult) {
        try {
            $succeeded = false;
            foreach (headers_list() as $header) {
                if (stripos($header, 'Location:') === 0
                    && (strpos($header, 'result=success') !== false || ($successWithoutResult && strpos($header, 'result=') === false))) {
                    $succeeded = true;
                }
            }
            if (!$succeeded) {
                return;
            }
            $idField = (int) $id_field;
            if ($idField <= 0) {
                // field just created: it is the most recent one of this site (the table is shared by all tenants)
                $rs = sql_query('SELECT MAX(id_field) FROM %adm_customfield WHERE 1=1' . getTenantQuery('%adm_customfield'));
                if ($rs && ($row = sql_fetch_row($rs))) {
                    $idField = (int) $row[0];
                }
            }
            if ($idField > 0 && $name === null) {
                $name = customfield_audit_name($idField);
            }
            \Tangerine365\lib\Audit\AuditLog::record($action, [
                'summary' => $summary,
                'event_type' => $eventType,
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('custom_field', $idField > 0 ? $idField : null, $name, ['label' => 'Custom Field', 'field_type' => (string) $type_field]),
                'context' => ['Field Type' => (string) $type_field],
            ]);
        } catch (\Throwable $e) {
            // auditing must never break the operation
        }
    });
}

// XXX: field create
function field_create($type_field, $back)
{
    checkPerm('add', false, 'field_manager');
    $re_quest = sql_query("
	SELECT type_file, type_class 
	FROM %adm_customfield_type 
	WHERE type_field = '" . $type_field . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::include(_adm_ . '/modules/customfield/', $type_file);

    if (!empty($_POST)) {
        customfield_audit_register('Custom Field Creation', 'Custom field created', 'custom_field.created', $type_field, 0);
    }
    $quest_obj = new $type_class(0);
    $quest_obj->setUrl('index.php?modname=customfield&amp;op=manage&amp;fo=create');
    $quest_obj->create($back);
}

// XXX: field edit
function field_edit($type_field, $id_field, $back)
{
    checkPerm('mod', false, 'field_manager');
    $re_quest = sql_query("
	SELECT type_file, type_class 
	FROM %adm_customfield_type 
	WHERE type_field = '" . $type_field . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::include(_adm_ . '/modules/customfield/', $type_file);

    if (!empty($_POST) && !isset($_POST['undo'])) {
        customfield_audit_register('Custom Field Edit', 'Custom field updated', 'custom_field.updated', $type_field, $id_field, null, true);
    }
    $quest_obj = new $type_class($id_field);
    $quest_obj->setUrl('index.php?modname=customfield&amp;op=manage&amp;fo=edit');
    $quest_obj->edit($back);
}

// XXX: field del
function field_del($type_field, $id_field, $back)
{
    checkPerm('del', false, 'field_manager');

    $re_quest = sql_query("
	SELECT type_file, type_class 
	FROM %adm_customfield_type 
	WHERE type_field = '" . $type_field . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::include(_adm_ . '/modules/customfield/', $type_file);

    $auditName = customfield_audit_name($id_field);
    customfield_audit_register('Custom Field Deletion', 'Custom field deleted', 'custom_field.deleted', $type_field, $id_field, $auditName);
    $quest_obj = new $type_class($id_field);
    $quest_obj->setUrl('index.php?modname=customfield&amp;op=manage&amp;fo=del');
    $quest_obj->del($back);
}

function field_specialop($type_field, $id_field, $back)
{
    $re_quest = sql_query("
	SELECT type_file, type_class 
	FROM %adm_customfield_type 
	WHERE type_field = '" . $type_field . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::include(_adm_ . '/modules/customfield/', $type_file);

    // only audited when the operation ends with a successful redirect
    customfield_audit_register('Custom Field Options Update', 'Custom field options changed', 'custom_field.updated', $type_field, $id_field);
    $quest_obj = new $type_class($id_field);
    $quest_obj->setUrl('index.php?modname=customfield&amp;op=manage&amp;fo=special');
    $quest_obj->specialop($back);
}

// XXX: switch
$fo = importVar('fo');
switch ($fo) {
    case 'create':
        $back = urldecode(importVar('back'));
        $type_field = importVar('type_field');

        field_create($type_field, $back);
     break;
    case 'edit':
        $back = urldecode(importVar('back'));
        $id_field = importVar('id_field', true, 0);
        $type_field = importVar('type_field');

        field_edit($type_field, $id_field, $back);
     break;
    case 'del':
        $back = urldecode(importVar('back'));
        $id_field = importVar('id_field', true, 0);
        $type_field = importVar('type_field');

        field_del($type_field, $id_field, $back);
     break;
    case 'special':
        $back = urldecode(importVar('back'));
        $id_field = importVar('id_field', true, 0);
        $type_field = importVar('type_field');

        field_specialop($type_field, $id_field, $back);
     break;
}
