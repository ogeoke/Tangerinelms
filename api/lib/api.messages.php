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

require_once _base_ . '/api/lib/lib.api.php';
require_once _adm_ . '/lib/lib.message.php';

/**
 * Private messages API for mobile applications.
 */
class Messages_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
    }

    /**
     * List the authenticated user's inbox, or load one inbox message.
     * Routes: GET /api/messages and GET /api/messages/{messageId}.
     */
    public function index($params)
    {
        try {
            $idUser = $this->tokenUserId();
            $idMessage = (int)($params['messageId'] ?? ($params['messageId'] ?? 0));
            if ($idMessage > 0) {
                return $this->messageDetail($idUser, $idMessage);
            }

            return $this->messageList($idUser, $params);
        } catch (\Throwable $e) {
            logError('[Messages API] Unable to load inbox: ' . $e->getMessage(), $e);
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /** Route: GET|POST /api/messages/getMessage (param: messageId). */
    public function getMessage($params)
    {
        if (!in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'POST'], true)) {
            http_response_code(405);
            return ['success' => false, 'message' => 'Method not allowed'];
        }

        try {
            $idMessage = (int)($params['messageId'] ?? 0);
            if ($idMessage <= 0) {
                http_response_code(422);
                return ['success' => false, 'message' => 'Missing message reference'];
            }

            return $this->messageDetail($this->tokenUserId(), $idMessage);
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /** Route: GET /api/messages/inbox. */
    public function inbox($params)
    {
        return $this->messageList($this->tokenUserId(), $params);
    }

    /** Route: GET /api/messages/sent. */
    public function sent($params)
    {
        try {
            return $this->sentList($this->tokenUserId(), $params);
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /** Route: POST /api/messages/read (form field: messageId). */
    public function read($params)
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            return ['success' => false, 'message' => 'Method not allowed'];
        }
        $idUser = $this->tokenUserId();
        $idMessage = (int)($params['messageId'] ?? 0);
        $readCol = isMssql() ? '[read]' : '`read`';
        $check = sql_query('SELECT idMessage FROM %adm_message_user WHERE idMessage = ' . $idMessage
            . ' AND idUser = ' . $idUser . ' AND (deleted = 0 OR deleted IS NULL)');
        if ($idMessage <= 0 || !$check || !sql_num_rows($check)) {
            http_response_code(404);
            return ['success' => false, 'message' => 'Message not found'];
        }
        sql_query("UPDATE %adm_message_user SET $readCol = 1 WHERE idMessage = $idMessage AND idUser = $idUser");
        return ['success' => true, 'message' => 'Message marked as read', 'data' => [
            'id' => $idMessage, 'isUnread' => false, 'unreadCount' => $this->countUnread($idUser),
        ]];
    }

    /** Route: POST /api/messages/reply (form fields: messageId, content). */
    public function reply($params)
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            return ['success' => false, 'message' => 'Method not allowed'];
        }
        try {
            $idUser = $this->tokenUserId();
            $idMessage = (int)($params['messageId'] ?? 0);
            $content = trim((string)($params['content'] ?? ($params['message'] ?? '')));
            if ($idMessage <= 0 || trim(strip_tags($content)) === '') {
                http_response_code(422);
                return ['success' => false, 'message' => 'A message and non-empty reply are required'];
            }

            $query = 'SELECT m.title, m.idCourse FROM %adm_message m JOIN %adm_message_user mu ON m.idMessage=mu.idMessage'
                . ' WHERE m.idMessage=' . $idMessage . ' AND mu.idUser=' . $idUser
                . ' AND (mu.deleted=0 OR mu.deleted IS NULL)';
            $res = sql_query($query);
            if (!$res || !($original = sql_fetch_assoc($res))) {
                http_response_code(404);
                return ['success' => false, 'message' => 'Message not found'];
            }

            $recipientRes = sql_query('SELECT idUser FROM %adm_message_user WHERE idMessage=' . $idMessage
                . ' AND idUser<>' . $idUser . ' AND (deleted=0 OR deleted IS NULL)');
            $recipients = [];
            while ($recipientRes && ($recipient = sql_fetch_assoc($recipientRes))) {
                $recipients[] = (int)$recipient['idUser'];
            }
            if (!$recipients) {
                http_response_code(422);
                return ['success' => false, 'message' => 'This message has no available recipient'];
            }

            $title = (string)$original['title'];
            if (stripos($title, 'Re:') !== 0) {
                $title = 'Re: ' . $title;
            }
            $safeTitle = sql_escape_string($title);
            $safeContent = sql_escape_string($content);
            $posted = date('Y-m-d H:i:s');
            $idCourse = (int)$original['idCourse'];
            $insert = "INSERT INTO %adm_message (idCourse,sender,posted,title,textof,attach,priority) VALUES "
                . "($idCourse,$idUser,'$posted','$safeTitle','$safeContent','',3)";
            $this->db->start_transaction();
            if (!sql_query($insert)) {
                throw new \RuntimeException('insert failed');
            }
            $newId = (int)sql_insert_id();
            foreach (array_unique(array_merge($recipients, [$idUser])) as $recipientId) {
                $recipientQuery = getQuery('MessageModule', 'quickSendMessage', [
                    'id_message' => $newId, 'id_recipient' => $recipientId, 'logged_user' => $idUser,
                ]);
                if (!sql_query($recipientQuery)) {
                    throw new \RuntimeException('recipient insert failed');
                }
            }
            $this->db->commit();

            \Tangerine365\lib\Audit\AuditLog::record('Message Sent', [
                'summary' => 'Message reply sent (REST API)',
                'event_type' => 'message.sent',
                'category' => 'message',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('message', $newId, stripslashes($title), ['label' => 'Message']),
                'related' => \Tangerine365\lib\Audit\AuditLog::users($recipients),
                'related_total' => count($recipients),
                'related_label' => 'Recipients',
                'context' => ['Source' => 'REST API', 'In reply to message ID' => $idMessage, 'Course ID' => $idCourse],
            ]);

            http_response_code(201);
            return ['success' => true, 'message' => 'Message sent successfully', 'data' => [
                'id' => $newId, 'threadId' => $idMessage, 'timestamp' => date(DATE_ATOM, strtotime($posted)), 'status' => 'sent',
            ]];
        } catch (\Throwable $e) {
            try {
                $this->db->rollback();
            } catch (\Throwable $ignored) {
            }
            http_response_code(500);
            return ['success' => false, 'message' => 'The message could not be sent.'];
        }
    }

    private function messageList($idst, $params)
    {
        $page = max(1, (int)($params['page'] ?? 1));
        $limit = (int)($params['limit'] ?? 15);
        $limit = max(1, min(50, $limit));
        $offset = ($page - 1) * $limit;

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

        $query = getQuery('MessageModule', 'inbox', [
            'id_user' => (int)$idst,
            'idCourse' => null,
            '_filter' => 0,
            'ord' => '',
            'ini' => $offset,
            'limit' => $limit,
        ]);

        $list = [];
        $res = sql_query($query);
        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $list[] = $this->normalizeMessage($row);
            }
        }

        return [
            'success' => true,
            'message' => 'Messages fetched successfully',
            'data' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'total_pages' => $limit > 0 ? (int)ceil($total / $limit) : 0,
                'unread_count' => $this->countUnread($idst),
                'messages' => $list,
            ],
        ];
    }

    private function tokenUserId()
    {
        $idUser = (int)$this->getAuthenticatedUserId();
        if ($idUser <= 0) {
            throw new \RuntimeException('Authenticated token has no valid user.');
        }

        return $idUser;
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

    private function sentList($idst, $params)
    {
        $page = max(1, (int)($params['page'] ?? 1));
        $limit = max(1, min(50, (int)($params['limit'] ?? 15)));
        $offset = ($page - 1) * $limit;
        $countRes = sql_query('SELECT COUNT(*) total FROM %adm_message m JOIN %adm_message_user mu ON m.idMessage=mu.idMessage'
            . ' WHERE m.sender=' . (int)$idst . ' AND mu.idUser=' . (int)$idst . ' AND (mu.deleted=0 OR mu.deleted IS NULL)');
        $countRow = $countRes ? sql_fetch_assoc($countRes) : [];
        $total = (int)($countRow['total'] ?? 0);
        $readCol = isMssql() ? '[read]' : '`read`';
        $query = 'SELECT m.idMessage,m.idCourse,m.sender,m.posted,m.attach,m.title,m.priority,m.textof,'
            . " mu.$readCol is_read,s.firstname sender_firstname,s.lastname sender_lastname"
            . ' FROM %adm_message m JOIN %adm_message_user mu ON m.idMessage=mu.idMessage'
            . ' LEFT JOIN %adm_user s ON m.sender=s.idst WHERE m.sender=' . (int)$idst
            . ' AND mu.idUser=' . (int)$idst . ' AND (mu.deleted=0 OR mu.deleted IS NULL) ORDER BY m.posted DESC '
            . sql_get_limit($limit, $offset, true);
        $messages = [];
        $res = sql_query($query);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $messages[] = $this->normalizeMessage($row);
        }
        return ['success' => true, 'message' => 'Sent messages fetched successfully', 'data' => [
            'total' => $total, 'page' => $page, 'limit' => $limit,
            'total_pages' => (int)ceil($total / $limit), 'messages' => $messages, 'messages' => $messages,
        ]];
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
            'id' => (int)$row['idMessage'],
            'threadId' => (int)$row['idMessage'],
            'id_message' => (int)$row['idMessage'],
            'id_course' => $row['idCourse'] !== null ? (int)$row['idCourse'] : null,
            'sender' => [
                'idst' => (int)$row['sender'],
                'firstname' => $row['sender_firstname'] ?? '',
                'lastname' => $row['sender_lastname'] ?? '',
                'fullname' => trim(($row['sender_firstname'] ?? '') . ' ' . ($row['sender_lastname'] ?? '')),
            ],
            'title' => $row['title'] ?? '',
            'subject' => $row['title'] ?? '',
            'preview' => mb_substr(trim(strip_tags((string)($row['textof'] ?? ''))), 0, 160),
            'body' => $row['textof'] ?? '',
            'timestamp' => !empty($row['posted']) ? date(DATE_ATOM, strtotime($row['posted'])) : null,
            'isUnread' => (int)($row['is_read'] ?? 0) === 0,
            'text' => $row['textof'] ?? '',
            'priority' => (int)($row['priority'] ?? 0),
            'posted' => $row['posted'] ?? null,
            'read' => (int)($row['is_read'] ?? 0),
            'attachment' => [
                'name' => $attach,
                // Files are never exposed as filesystem paths. A dedicated,
                // participant-authorized download action can be added later.
                'url' => null,
            ],
        ];
    }

    private function attachmentUrl($filename)
    {
        return null;
    }
}
