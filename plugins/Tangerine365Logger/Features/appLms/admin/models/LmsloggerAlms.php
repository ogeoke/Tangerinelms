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

    public function getAuditLogs_old($logtype=null, $filterArr = []){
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
        $res = sql_query($query);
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

    public function getAuditLogs($logtype = null, $filterArr = [], $page = 1, $limit = 20)
    {
        $validLogtypes = ['activity', 'system'];
        if (empty($logtype) || !in_array($logtype, $validLogtypes)) {
            $logtype = null;
        }
        $tenant_query = getTenantQuery('core_auditlogs', '','tenant_id', false);
        $output = [];
        $query = "SELECT * FROM core_auditlogs WHERE 1=1 $tenant_query";

        $filterQuery = "";
        //log type filters
        if(!empty($logtype)){
            $filterQuery .= " AND logtype=".$this->logtypeMap[$logtype];
        }

        //handle other filters
        if(!empty($filterArr)){
            foreach ($filterArr as $filterKey => $filterValue) {
                if(!empty($filterValue)){
                    if ($filterKey == 'start_date') {
                        $startDate = date('Y-m-d', strtotime($filterValue));
                        $filterQuery .= " AND created_at >= '$startDate 00:00:00' ";
                    } elseif ($filterKey == 'end_date') {
                        $endDate = date('Y-m-d', strtotime($filterValue));
                        $filterQuery .= " AND created_at <= DATEADD(day, 1, '$endDate 23:59:59') ";
                    } else {
                        $filterQuery .= " AND $filterKey = '$filterValue' ";
                    }
                }
            }

        }

        //order by
        $orderQuery = " ORDER BY logtype ASC, created_at DESC ";

        //Calculate pagination OFFSET and LIMIT
        $limit = max(1, (int)$limit);
        $page = max(1, (int)$page);
        $offset = ($page - 1) * $limit;
        $paginationQuery = sql_get_limit($limit, $offset, true);

        $query .= $filterQuery . $orderQuery . $paginationQuery;

        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            while($row = sql_fetch_assoc($res)){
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
        $tenant_query = getTenantQuery('core_auditlogs', '','tenant_id', false);
        //pagination metadata
        $metaQuery = "SELECT COUNT(*) as total FROM core_auditlogs WHERE 1=1 $tenant_query";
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
        $osplatform = $requestData['osplatform'];
        $browser = $requestData['browser'];
        $action = $requestData['action'];
        $detail = !empty($requestData['detail']) ? sanitizeData($requestData['detail']) : '';
        $url = $requestData['url'];
        $originatingfile = !empty($requestData['originatingfile']) ? sanitizeData($requestData['originatingfile']) : '';
        $debuginfo = !empty($requestData['debuginfo']) ? sanitizeData($requestData['debuginfo']) : '';
        $logtype = $requestData['logtype'];
        $logtype = $this->logtypeMap[$logtype];

        $sql = "INSERT INTO core_auditlogs (userid, ip, osplatform, browser, action, detail, url, originatingfile, debuginfo, logtype)
        VALUES ('$userid', '$ip', '$osplatform', '$browser', '$action', '$detail', '$url', '$originatingfile', '$debuginfo', '$logtype')";
        $res = sql_query($sql);
        if($res){
            updateTenantIdAfterInsert('core_auditlogs', null);
        }
        return $res;
    }

    public function getLogActions($logTypeId){
        $result = [];
        $tenant_query = getTenantQuery('core_auditlogs', '','tenant_id', false);
        $query = "SELECT DISTINCT(action) FROM core_auditlogs WHERE logtype=$logTypeId AND action !='' $tenant_query";
        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            while($row = sql_fetch_assoc($res)){
                $result[] = $row['action'];
            }
        }

        return $result;
    }
    
    public function clearLogs($logtype){
        if(empty($logtype)){
            return false;
        }
        $tenant_query = getTenantQuery('core_auditlogs', '','tenant_id', false);
        $query = "DELETE FROM core_auditlogs WHERE logtype=$logtype $tenant_query";
        $res = sql_query($query);
        return $res;
    }

}



