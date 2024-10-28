<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class MailsloggerAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getMailLogs($status=null, $startdate = null, $enddate = null, $page = 1, $limit = 20){
        $output = [];

        $query = "SELECT * FROM core_failed_emails WHERE 1=1 ";
        $filterQuery = "";
        if(!empty($status)){
            $filterQuery .= " AND sent_status = $status ";
        }

        if(!empty($startdate)){
            $startdate = date('Y-m-d', strtotime($startdate));
            $filterQuery .= " AND created_at >= '$startdate 00:00:00' ";
        }

        if(!empty($enddate)){
            $enddate = date('Y-m-d', strtotime($enddate));
            $filterQuery .= " AND created_at <= '$enddate 23:59:59' ";
        }

        //Calculate pagination OFFSET and LIMIT
        $limit = max(1, (int)$limit);
        $page = max(1, (int)$page);
        $offset = ($page - 1) * $limit;
        $paginationQuery = sql_get_limit($limit, $offset, true);

        $query .= $filterQuery . $paginationQuery;

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            while($row = sql_fetch_assoc($res)){
                $output[] = $row;
            }
        }

        //pagination metadata
        $metaQuery = "SELECT COUNT(*) as total FROM core_failed_emails WHERE 1=1 ";
        $metaQuery .= $filterQuery;

        $totalRes = sql_query($metaQuery);
        $total = sql_fetch_assoc($totalRes)['total'];
        $totalPages = ceil($total / $limit);

        return [
            'data' => $output,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_records' => $total,
                'limit' => $limit
            ]
        ];
    }

    public function insLogRecord($requestData){
        if(empty($requestData)){
            return [];
        }


        foreach($requestData as $key => $value){
            if(!empty($value)){
                $requestData[$key] = sanitizeData($value);
            }
        }

        $userid = $requestData['userid'];
        $ip = $requestData['ip'];
        $mailData = $requestData['mail_data'];
        $failureReason = isset($requestData['failure_reason']) ? $requestData['failure_reason'] : '';

        $emailDataJson = json_decode(stripslashes($mailData), true);
        $mailLoggerId = $emailDataJson['params']['mailLoggerId'] ?? null;

        if(!empty($mailLoggerId)){
            $sql = "UPDATE core_failed_emails failure_reason = '$failureReason', updated_at = ".sql_get_current_date()." WHERE id = $mailLoggerId";
        }
        else{
            $sql = "INSERT INTO core_failed_emails (mail_data, failure_reason) VALUES ('$mailData', '$failureReason')";
        }

        $res = $this->db->query($sql);

        return $res;
    }

    public function getMailLogById($mailId){
        if(empty($mailId)){
            return [];
        }

        $query = "SELECT * FROM core_failed_emails WHERE id=$mailId ";

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            return sql_fetch_assoc($res);
        }

        return [];
    }

    public function resendMail($mailId){
        $mailRec = $this->getMailLogById($mailId);

        $emailData = json_decode($mailRec['mail_data'], true);
        $subject = $emailData['subject'];
        $recipient = $emailData['recipient'][0];
        $body = $emailData['body'];
        $sender = $emailData['sender'];
        $attachments = $emailData['attachments'];
        $params = $emailData['params'];
        $params['mailLoggerId'] = $mailId;

        $mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();

        $resp = $mailer->SendMail([$recipient], $subject, $body, $sender, $attachments, $params);
        if($resp && $resp[$recipient] === true) {
            $this->updateMailStatus($mailId, true);
            return 1;
        }
        else{
            return 2;
        }

        return 0;
    }

    public function deleteLog($mailId){
        if(empty($mailId)){
            return false;
        }

        $query = "DELETE FROM core_failed_emails WHERE id = $mailId";

        $res = sql_query($query);

        return $res ? true : false;
    }

    public function updateMailStatus($mailId, $sent=true){
        if(empty($mailId)){
            return;
        }

        $sent_status = $sent ? 1 : 0;

        $query = "UPDATE core_failed_emails SET sent_status = $sent_status WHERE id = $mailId";

        sql_query($query);
    }

}



