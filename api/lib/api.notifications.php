<?php

use Tangerine365\lib\Tangerine365User;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

class Notifications_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
    }

    public function counts($params)
    {
        try {
            $idUser = (int)Tangerine365User::getCurrentUser()->getIdSt();
            $readCol = isMssql() ? '[read]' : '`read`';
            $res = sql_query("SELECT COUNT(*) total FROM %adm_message_user WHERE idUser=$idUser AND $readCol=0 AND (deleted=0 OR deleted IS NULL)");
            $row = $res ? sql_fetch_assoc($res) : [];
            $messages = (int)($row['total'] ?? 0);

            require_once _base_ . '/api/lib/api.announcements.php';
            $announcements = (new Announcements_API())->unreadCount();
            require_once _base_ . '/api/lib/api.communications.php';
            $communications = (new Communications_API())->countUnread();
            return ['success' => true, 'message' => 'Notification counts fetched successfully', 'data' => [
                'messages' => $messages,
                'communications' => $communications,
                'announcements' => $announcements,
                'total' => $messages + $communications + $announcements,
            ]];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }
}
