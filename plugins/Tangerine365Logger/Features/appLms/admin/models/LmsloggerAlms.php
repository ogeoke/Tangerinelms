<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class LmsloggerAlms extends Model
{
    protected $db;
    protected $logtypeMap;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        parent::__construct();

        $this->logtypeMap = [
            'activity' => 1,
            'system' => 2
        ];
    }

    public function getAuditLogs($logtype=null, $filterArr = []){
        $validLogtypes = ['activity', 'system'];
        if (empty($logtype) || !in_array($logtype, $validLogtypes)) {
            $logtype = null;
        }
        $output = [];

        $query = "SELECT * FROM core_auditlogs WHERE 1=1 ";

        //check filters
        if(!empty($logtype)){
            $query .= " AND logtype=".$this->logtypeMap[$logtype];
        }
        if(!empty($filterArr)){
            foreach ($filterArr as $filterKey => $filterValue) {
                if(!empty($filterValue)){
                    if ($filterKey == 'start_date') {
                        $startDate = date('Y-m-d', strtotime($filterValue));
                        $query .= " AND created_at >= '$startDate 00:00:00' ";
                    } elseif ($filterKey == 'end_date') {
                        $endDate = date('Y-m-d', strtotime($filterValue));
                        $query .= " AND created_at <= DATEADD(day, 1, '$endDate 23:59:59') ";
                    } else {
                        $query .= " AND $filterKey = '$filterValue' ";
                    }
                }
            }

        }
        $query .= " ORDER BY logtype ASC, created_at DESC ";
        $res = $this->db->query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            while($row = $this->db->fetch_assoc($res)){
                $row['logtype'] = array_flip($this->logtypeMap)[$row['logtype']];
                if(empty($logtype)){
                    if(array_key_exists('id',$filterArr)){
                        $output[] = $row;
                    }
                    else{
                        if(!isset($output[$row['logtype']])){
                            $output[$row['logtype']] = [];
                        }
                        $output[$row['logtype']][] = $row;
                    }
                }else{
                    $output[] = $row;
                }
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
        $osplatform = $requestData['osplatform'];
        $browser = $requestData['browser'];
        $action = $requestData['action'];
        $detail = !empty($requestData['detail']) ? $this->db->real_escape_string($requestData['detail']) : '';
        $url = $requestData['url'];
        $originatingfile = !empty($requestData['originatingfile']) ? $this->db->real_escape_string($requestData['originatingfile']) : '';
        $debuginfo = !empty($requestData['debuginfo']) ? $this->db->real_escape_string($requestData['debuginfo']) : '';
        $logtype = $requestData['logtype'];
        $logtype = $this->logtypeMap[$logtype];

        $sql = "INSERT INTO core_auditlogs ([userid], [ip], [osplatform], [browser], [action], [detail], [url], [originatingfile], [debuginfo], [logtype])
        VALUES ('$userid', '$ip', '$osplatform', '$browser', '$action', '$detail', '$url', '$originatingfile', '$debuginfo', '$logtype')";
        $res = $this->db->query($sql);

        // \FormaLms\lib\Helpers\HelperTool::logDebugData($res);
        return $res;
    }

    public function getActivitylogActions(){
        $result = [];
        $query = "SELECT DISTINCT([action]) FROM core_auditlogs WHERE logtype=1 AND [action] !=''";
        $res = $this->db->query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            while($row = $this->db->fetch_assoc($res)){
                $result[] = $row['action'];
            }
        }

        return $result;
    }

    public function getSystemlogActions(){
        $result = [];
        $query = "SELECT DISTINCT([action]) FROM core_auditlogs WHERE logtype=2 AND [action] !=''";
        $res = $this->db->query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            while($row = $this->db->fetch_assoc($res)){
                $result[] = $row['action'];
            }
        }

        return $result;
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



