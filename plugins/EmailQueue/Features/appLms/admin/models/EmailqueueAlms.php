<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class EmailqueueAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getAllQueuedEmails($recipient = null, $subject = null, $status = null, $startdate = null, $enddate = null, $page = 1, $limit = 20)
    {
        $output = [];

        $query = "SELECT * FROM core_email_queue WHERE 1=1 ";
        $filterQuery = "";

        if (!empty($recipient)) {
            $filterQuery .= " AND recipient = '$recipient' ";
        }

        if (!empty($subject)) {
            $filterQuery .= " AND subject LIKE '%" . $subject . "%'";
        }

        if (!empty($status)) {
            $filterQuery .= " AND status = '$status' ";
        }

        if (!empty($startdate)) {
            $startdate = date('Y-m-d', strtotime($startdate));
            $filterQuery .= " AND created_at >= '$startdate 00:00:00' ";
        }

        if (!empty($enddate)) {
            $enddate = date('Y-m-d', strtotime($enddate));
            $filterQuery .= " AND created_at <= '$enddate 23:59:59' ";
        }

        //Calculate pagination OFFSET and LIMIT
        $limit = max(1, (int)$limit);
        $page = max(1, (int)$page);
        $offset = ($page - 1) * $limit;
        $paginationQuery = sql_get_limit($limit, $offset, true);

        $query .= $filterQuery . ' ORDER BY created_at DESC ' . $paginationQuery;

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $output[] = $row;
            }
        }

        //pagination metadata
        $metaQuery = "SELECT COUNT(*) as total FROM core_email_queue WHERE 1=1 ";
        $metaQuery .= $filterQuery;

        $totalRes = sql_query($metaQuery);
        $total = sql_fetch_assoc($totalRes)['total'];
        $totalPages = ceil($total / $limit);

        return [
            'records' => $output,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_records' => $total,
                'limit' => $limit
            ]
        ];
    }

    public function getQueueById($id)
    {
        if (!is_numeric($id) || $id <= 0) {
            return [];
        }

        $id = (int) $id;
        $query = "SELECT * FROM core_email_queue WHERE id = $id";

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            return sql_fetch_assoc($res);
        }

        return [];
    }


    public function deleteQueue($id)
    {
        if (!is_numeric($id) || $id <= 0) {
            return false;
        }

        $id = (int) $id;
        $query = "DELETE FROM core_email_queue WHERE id = $id";

        $res = sql_query($query);

        return $res ? true : false;
    }

    public function sendNow($id)
    {
         if (!is_numeric($id) || $id <= 0) {
            return false;
        }

        $id = (int) $id;
        $data = $this->getQueueById($id);

        if(empty($data)){
            return false;
        }

        $recipient  = $data['recipient'];
        $sender      = $data['sender'];
        $subject     = $data['subject'];
        $body        = $data['body'];
        $attachments = json_decode($data['attachments'] ?? '[]', true);
        $params      = json_decode($data['params'] ?? '[]', true);
        $now         = date('Y-m-d H:i:s');

        $mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
        $result = $mailer->SendMail([$recipient], $subject, $body, $sender, $attachments, $params,false);

        $sent = $result[$recipient] ?? false;

        if ($sent) {
            sql_query("UPDATE core_email_queue SET status = 'sent', updated_at = '$now' WHERE id = $id");
        } else {
            sql_query("UPDATE core_email_queue SET attempts = attempts + 1, status = 'failed', updated_at = '$now' WHERE id = $id");
        }

        return $sent;
    }

}
