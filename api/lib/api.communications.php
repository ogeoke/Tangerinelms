<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

use FormaLms\lib\FormaUser;
use FormaLms\lib\Get;

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Communications (messages) API for mobile applications.
 */
class Communications_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
    }

    /**
     * List the inbox of the authenticated user, or show a single message
     * detail when a message id is provided as a route subparameter.
     *
     * Route: GET /api/communications
     * Route: GET /api/communications/{idMessage}
     *
     * @param array $params Request parameters
     * @return array Communications data
     */
    public function index($params)
    {
        try {
            $currentUser = FormaUser::getCurrentUser();
            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return ['success' => false, 'message' => 'User is not authenticated'];
            }

            $idst = $currentUser->getIdSt();
            $idMessage = isset($params[0]) ? (int)$params[0] : 0;

            if ($idMessage > 0) {
                return $this->messageDetail($idst, $idMessage);
            }

            return $this->messageList($idst, $params);
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred: ' . $e->getMessage()];
        }
    }

    private function messageList($idst, $params)
    {
        $page = max(1, (int)($params['page'] ?? 1));
        $limit = (int)($params['limit'] ?? 15);
        $limit = max(1, min(50, $limit));
        $offset = ($page - 1) * $limit;

        $readCol = isMssql() ? '[read]' : '`read`';

        $countQuery = "SELECT COUNT(*) AS total FROM %adm_message AS m "
            . "JOIN %adm_message_user AS mu ON m.idMessage = mu.idMessage "
            . "WHERE mu.idUser = " . (int)$idst . " "
            . "AND m.sender <> " . (int)$idst . " "
            . "AND (mu.deleted = 0 OR mu.deleted IS NULL)";
        $countRes = sql_query($countQuery);
        $total = 0;
        if ($countRes && $row = sql_fetch_assoc($countRes)) {
            $total = (int)$row['total'];
        }

        $query = "SELECT m.idMessage, m.idCourse, m.sender, m.posted, m.attach, m.title, m.priority, m.textof, "
            . "mu.$readCol AS is_read, "
            . "s.firstname AS sender_firstname, s.lastname AS sender_lastname "
            . "FROM %adm_message AS m "
            . "JOIN %adm_message_user AS mu ON m.idMessage = mu.idMessage "
            . "LEFT JOIN %adm_user AS s ON m.sender = s.idst "
            . "WHERE mu.idUser = " . (int)$idst . " "
            . "AND m.sender <> " . (int)$idst . " "
            . "AND (mu.deleted = 0 OR mu.deleted IS NULL) "
            . "ORDER BY m.priority DESC, m.posted DESC "
            . sql_get_limit($limit, $offset, true);

        $list = [];
        $res = sql_query($query);
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $list[] = $this->normalizeMessage($row);
            }
        }

        return [
            'success' => true,
            'message' => 'Communications fetched successfully',
            'data' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'total_pages' => $limit > 0 ? (int)ceil($total / $limit) : 0,
                'unread_count' => $this->countUnread($idst),
                'communications' => $list,
            ],
        ];
    }

    private function messageDetail($idst, $idMessage)
    {
        $readCol = isMssql() ? '[read]' : '`read`';

        $query = "SELECT m.idMessage, m.idCourse, m.sender, m.posted, m.attach, m.title, m.priority, m.textof, "
            . "mu.$readCol AS is_read, "
            . "s.firstname AS sender_firstname, s.lastname AS sender_lastname "
            . "FROM %adm_message AS m "
            . "JOIN %adm_message_user AS mu ON m.idMessage = mu.idMessage "
            . "LEFT JOIN %adm_user AS s ON m.sender = s.idst "
            . "WHERE mu.idMessage = " . (int)$idMessage . " "
            . "AND mu.idUser = " . (int)$idst . " "
            . "AND (mu.deleted = 0 OR mu.deleted IS NULL)";

        $res = sql_query($query);
        if (!$res || !($row = sql_fetch_assoc($res))) {
            http_response_code(404);
            return ['success' => false, 'message' => 'Message not found'];
        }

        // Mark the message as read for the current user
        if ((int)$row['is_read'] !== 1) {
            $update = "UPDATE %adm_message_user SET $readCol = 1 "
                . "WHERE idMessage = " . (int)$idMessage . " AND idUser = " . (int)$idst . " AND $readCol = 0";
            sql_query($update);
            $row['is_read'] = 1;
        }

        return [
            'success' => true,
            'message' => 'Message fetched successfully',
            'data' => $this->normalizeMessage($row),
        ];
    }

    private function countUnread($idst)
    {
        $readCol = isMssql() ? '[read]' : '`read`';
        $query = "SELECT COUNT(*) AS total FROM %adm_message_user AS mu "
            . "WHERE mu.idUser = " . (int)$idst . " AND mu.$readCol = 0 "
            . "AND (mu.deleted = 0 OR mu.deleted IS NULL)";
        $res = sql_query($query);
        if ($res && $row = sql_fetch_assoc($res)) {
            return (int)$row['total'];
        }

        return 0;
    }

    private function normalizeMessage($row)
    {
        $attach = !empty($row['attach']) ? $row['attach'] : '';

        return [
            'id_message' => (int)$row['idMessage'],
            'id_course' => $row['idCourse'] !== null ? (int)$row['idCourse'] : null,
            'sender' => [
                'idst' => (int)$row['sender'],
                'firstname' => $row['sender_firstname'] ?? '',
                'lastname' => $row['sender_lastname'] ?? '',
                'fullname' => trim(($row['sender_firstname'] ?? '') . ' ' . ($row['sender_lastname'] ?? '')),
            ],
            'title' => $row['title'] ?? '',
            'text' => $row['textof'] ?? '',
            'priority' => (int)($row['priority'] ?? 0),
            'posted' => $row['posted'] ?? null,
            'read' => (int)($row['is_read'] ?? 0),
            'attachment' => [
                'name' => $attach,
                'url' => $attach !== '' ? $this->attachmentUrl($attach) : null,
            ],
        ];
    }

    private function attachmentUrl($filename)
    {
        $path = '/appLms/' . Get::sett('pathmessage');

        return rtrim((string)Get::cfg('fsfilepath'), '/') . $path . $filename;
    }
}
