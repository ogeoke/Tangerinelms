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

class MessageLms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function deleteAttachment($attachment)
    {
        require_once _base_ . '/lib/lib.upload.php';
        $path = _PATH_MESSAGE;
        sl_open_fileoperations();
        $re = sl_unlink($path . $attachment);
        sl_close_fileoperations();

        return $re;
    }

    public function saveAttachment($attach)
    {
        require_once _base_ . '/lib/lib.upload.php';
        $path = _PATH_MESSAGE;
        $file = '';
        sl_open_fileoperations();
        if (isset($attach['tmp_name']['attach']) && $attach['tmp_name']['attach'] != '') {
            $file = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . '_' . mt_rand(0, 100) . '_' . time() . '_' . $attach['name']['attach'];
            if (!sl_upload($attach['tmp_name']['attach'], $path . $file)) {
                $error = 1;
                $file = '';
            }
        }
        sl_close_fileoperations();
        if (!$error) {
            return $file;
        }

        return false;
    }

    public function deleteMessage($id)
    {
        require_once _adm_ . '/lib/lib.message.php';

        $del_query = "UPDATE %adm_message_user SET deleted = '" . _OPERATION_SUCCESSFUL . "' WHERE idUser='" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "' AND idMessage = '" . (int) $id . "'";
        if (!sql_query($del_query)) {
            return false;
        }

        // Deleting removes only this user's copy. The message and its attachment go once nobody,
        // sender (their Sent copy is a row too) or recipient, still keeps one.
        $query = "SELECT COUNT(*) FROM %adm_message_user WHERE idMessage = '" . (int) $id . "'"
            . " AND (deleted = '" . _MESSAGE_VALID . "' OR deleted IS NULL)";
        $res = sql_query($query);
        list($kept) = $res ? $this->db->fetch_row($res) : [1];
        if ((int) $kept === 0) {
            $query = "SELECT attach FROM %adm_message WHERE idMessage = '" . (int) $id . "'";
            $res = sql_query($query);
            list($attach) = $this->db->fetch_row($res);
            if ($attach != '') {
                // a file that is already gone must not keep the message rows alive
                $this->deleteAttachment($attach);
            }

            if (!sql_query("DELETE FROM %adm_message_user WHERE idMessage = '" . (int) $id . "'")) {
                return false;
            }
            if (!sql_query("DELETE FROM %adm_message WHERE idMessage = '" . (int) $id . "'")) {
                return false;
            }
        }

        \Tangerine365\lib\Audit\AuditLog::record('Message Deletion', [
            'summary' => 'Message deleted by user',
            'event_type' => 'message.deleted',
            'category' => 'message',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('message', (int) $id, null, ['label' => 'Message']),
        ]);

        return true;
    }
}
