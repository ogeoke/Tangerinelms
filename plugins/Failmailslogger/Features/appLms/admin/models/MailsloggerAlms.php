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

    public function getMailLogs($status=null, $startdate = null, $enddate = null){
        $output = [];

        $query = "SELECT * FROM core_failed_emails WHERE 1=1 ";
        if(!empty($status)){
            $query .= " AND sent_status = $status ";
        }

        // Swap dates if startdate is greater than enddate
        if (!empty($startdate) && !empty($enddate)) {
            if (strtotime($startdate) > strtotime($enddate)) {
                $temp = $startdate;
                $startdate = $enddate;
                $enddate = $temp;
            }
        }

        if(!empty($startdate)){
            $query .= " AND created_at >= '$startdate' ";
        }

        if(!empty($enddate)){
            $query .= " AND created_at <= '$enddate' ";
        }

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            while($row = sql_fetch_assoc($res)){
                $output[] = $row;
            }
        }

        return $output;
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

        $sql = "INSERT INTO core_failed_emails (mail_data, failure_reason)
        VALUES ('$mailData', '$failureReason')";

        $res = $this->db->query($sql);

        return $res;
    }

    public function clearLogs($logtype){
        if(empty($logtype)){
            return false;
        }
        $query = "DELETE FROM core_auditlogs WHERE logtype=$logtype";
        $res = $this->db->query($query);
        return $res;
    }

}



