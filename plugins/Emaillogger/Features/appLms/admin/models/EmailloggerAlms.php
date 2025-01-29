<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class EmailloggerAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        parent::__construct();
    }

    public function logEmail($recipient, $sender, $subject, $body, $status, $extra = null, $errorMessage = null) {
        $sentAt = date('Y-m-d H:i:s');
          $mailLoggerId = $extra['params']['mailLoggerId'] ?? null;
          $currentDate = date('Y-m-d H:i:s');

          $subject = sanitizeData($subject);
          $body = sanitizeData($body);
          $extra = serialize($extra);
          $errorMessage = sanitizeData($errorMessage);


          if(!empty($mailLoggerId)){
              $query = "UPDATE core_email_logs SET error_message = '$errorMessage', status = '$status', updated_at = '$currentDate' WHERE id = $mailLoggerId";
          }
          else{
              $query = "INSERT INTO core_email_logs (recipient, sender, subject, body, extra, sent_at, status, error_message,created_at,updated_at) VALUES ('$recipient', '$sender', '$subject', '$body', '$extra', '$sentAt', '$status', '$errorMessage','$currentDate','$currentDate')";
          }

          $res = sql_query($query);

          return $res ? true : false;

    }

    public function getLogs($recipient =null, $subject=null, $status=null, $startdate = null, $enddate = null, $page = 1, $limit = 20){
        $output = [];

        $query = "SELECT * FROM core_email_logs WHERE 1=1 ";
        $filterQuery = "";

        if(!empty($recipient)){
            $filterQuery .= " AND recipient = '$recipient' ";
        }

         if(!empty($subject)){
             $filterQuery .= " AND subject = '$subject' ";
         }

        if(!empty($status)){
            $filterQuery .= " AND status = '$status' ";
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

        $query .= $filterQuery . ' ORDER BY sent_at DESC ' . $paginationQuery;

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            while($row = sql_fetch_assoc($res)){
                $output[] = $row;
            }
        }

        //pagination metadata
        $metaQuery = "SELECT COUNT(*) as total FROM core_email_logs WHERE 1=1 ";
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

    public function getLogById($mailId){
        if(empty($mailId)){
            return [];
        }

        $query = "SELECT * FROM core_email_logs WHERE id=$mailId ";

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            return sql_fetch_assoc($res);
        }

        return [];
    }

    public function deleteLog($mailId){
        if(empty($mailId)){
            return false;
        }

        $query = "DELETE FROM core_email_logs WHERE id = $mailId";

        $res = sql_query($query);

        return $res ? true : false;
    }

    public function resendMail($mailId){
        $mailRec = $this->getLogById($mailId);

        $recipient = $mailRec['recipient'];
        $sender =  isset($mailRec['sender']) && !empty($mailRec['sender']) ? $mailRec['sender'] : null;
        $subject = $mailRec['subject'];
        $body = $mailRec['body'];
        $extra = $mailRec['extra'];
        $extra_data = unserialize($extra);
        $attachments = $extra_data['attachments'];
        $params = $extra_data['params'];
        $params['mailLoggerId'] = $mailId;

        $mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();

        $resp = $mailer->SendMail([$recipient], $subject, $body, $sender, $attachments, $params);
        if($resp && $resp[$recipient] === true) {
            return 1;
        }
        else{
            return 2;
        }

        return 0;
    }


}



