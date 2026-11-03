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
 * Audits a custom field operation. The field classes finish every operation with a redirect
 * (Util::jump_to exits), so the event is recorded from a shutdown function once the response
 * redirect to the "result=success" url is known.
 */
/**
 * Name of a user custom field in the user language, any language as fallback (picked in PHP: portable SQL).
 */
function field_audit_name($id_common)
{
    $name = null;
    $rs = sql_query('SELECT lang_code, translation FROM ' . $GLOBALS['prefix_fw'] . "_field WHERE id_common = '" . (int) $id_common . "'" . getTenantQuery($GLOBALS['prefix_fw'] . '_field'));
    while ($rs && ($row = sql_fetch_assoc($rs))) {
        if ($row['translation'] !== '' && ($name === null || $row['lang_code'] === Lang::get())) {
            $name = $row['translation'];
        }
    }

    return $name;
}

function field_audit_register($action, $summary, $eventType, $type_field, $id_common, $name = null)
{
    register_shutdown_function(function () use ($action, $summary, $eventType, $type_field, $id_common, $name) {
        try {
            $succeeded = false;
            foreach (headers_list() as $header) {
                if (stripos($header, 'Location:') === 0 && strpos($header, 'result=success') !== false) {
                    $succeeded = true;
                }
            }
            if (!$succeeded) {
                return;
            }
            $idField = (int) $id_common;
            if ($idField <= 0) {
                // field just created: it is the most recent one of this site (the table is shared by all tenants)
                $rs = sql_query('SELECT MAX(id_common) FROM ' . $GLOBALS['prefix_fw'] . '_field WHERE 1=1' . getTenantQuery($GLOBALS['prefix_fw'] . '_field'));
                if ($rs && ($row = sql_fetch_row($rs))) {
                    $idField = (int) $row[0];
                    $name = field_audit_name($idField);
                }
            } elseif ($name === null) {
                $name = field_audit_name($idField);
            }
            \Tangerine365\lib\Audit\AuditLog::record($action, [
                'summary' => $summary,
                'event_type' => $eventType,
                'category' => 'user',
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
    $re_quest = sql_query('
	SELECT type_file, type_class 
	FROM ' . $GLOBALS['prefix_fw'] . "_field_type 
	WHERE type_field = '" . $type_field . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::inc($GLOBALS['where_framework'] . '/modules/field/' . $type_file);

    if (!empty($_POST)) {
        field_audit_register('Custom Field Creation', 'Custom user field created', 'custom_field.created', $type_field, 0);
    }
    $quest_obj = new $type_class(0);
    $quest_obj->setUrl('index.php?modname=field&amp;op=manage&amp;fo=create');
    $quest_obj->create($back);
}

// XXX: field edit
function field_edit($type_field, $id_common, $back)
{
    checkPerm('mod', false, 'field_manager');
    $re_quest = sql_query('
	SELECT type_file, type_class 
	FROM ' . $GLOBALS['prefix_fw'] . "_field_type 
	WHERE type_field = '" . $type_field . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::inc($GLOBALS['where_framework'] . '/modules/field/' . $type_file);

    if (!empty($_POST)) {
        field_audit_register('Custom Field Edit', 'Custom user field updated', 'custom_field.updated', $type_field, $id_common);
    }
    $quest_obj = new $type_class($id_common);
    $quest_obj->setUrl('index.php?modname=field&amp;op=manage&amp;fo=edit');
    $quest_obj->edit($back);
}

// XXX: field del
function field_del($type_field, $id_common, $back)
{
    checkPerm('del', false, 'field_manager');

    $re_quest = sql_query('
	SELECT type_file, type_class 
	FROM ' . $GLOBALS['prefix_fw'] . "_field_type 
	WHERE type_field = '" . $type_field . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::inc($GLOBALS['where_framework'] . '/modules/field/' . $type_file);

    $auditName = field_audit_name($id_common);
    field_audit_register('Custom Field Deletion', 'Custom user field deleted', 'custom_field.deleted', $type_field, $id_common, $auditName);
    $quest_obj = new $type_class($id_common);
    $quest_obj->setUrl('index.php?modname=field&amp;op=manage&amp;fo=del');
    $quest_obj->del($back);
}

function field_specialop($type_field, $id_common, $back)
{
    $re_quest = sql_query('
	SELECT type_file, type_class 
	FROM ' . $GLOBALS['prefix_fw'] . "_field_type 
	WHERE type_field = '" . $type_field . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::inc($GLOBALS['where_framework'] . '/modules/field/' . $type_file);

    // only audited when the operation ends with a successful redirect
    field_audit_register('Custom Field Options Update', 'Custom user field options changed', 'custom_field.updated', $type_field, $id_common);
    $quest_obj = new $type_class($id_common);
    $quest_obj->setUrl('index.php?modname=field&amp;op=manage&amp;fo=special');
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
        $id_common = importVar('id_common', true, 0);
        $type_field = importVar('type_field');

        field_edit($type_field, $id_common, $back);
     break;
    case 'del':
        $back = urldecode(importVar('back'));
        $id_common = importVar('id_common', true, 0);
        $type_field = importVar('type_field');

        field_del($type_field, $id_common, $back);
     break;
    case 'special':
        $back = urldecode(importVar('back'));
        $id_common = importVar('id_common', true, 0);
        $type_field = importVar('type_field');

        field_specialop($type_field, $id_common, $back);
     break;
}
