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
use Tangerine365\lib\Helpers\MssqlHelper;
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');


class DomainconfigAdm extends Model {


    protected $db;


    public function __construct() {
        $this->db = \Tangerine365\db\DbConn::getInstance();
    }


    public function get($domainConfigId = null, $mailConfigs = [], $orgs = []) {
        $output = [];
        $groupByColumns = MssqlHelper::getTableColumnList('core_domain_configs','ac',['idCourse']);
        $query = "SELECT ac.*, count(adc.parentId) as childrenNumber FROM %adm_domain_configs ac
                    LEFT JOIN %adm_domain_configs adc ON ac.id = adc.parentId";

        if($domainConfigId) {
            $query .= " WHERE ac.parentId = '".$domainConfigId."'";
        } else {
            $query .= " WHERE ac.parentId IS NULL";
        }
        $query .= " GROUP BY ac.id" . (!empty($groupByColumns) ? ", ".$groupByColumns : '');
        $queryResult = sql_query($query) ?? [];

        foreach($queryResult as $result) {
            if($mailConfigs) {
                $result['mailConfigName'] = array_key_exists($result['mailConfigId'], $mailConfigs) ? $mailConfigs[$result['mailConfigId']] : null;
            }

            if($orgs) {
                $result['orgName'] = array_key_exists($result['orgId'], $orgs) ?  $orgs[$result['orgId']] : null;
            }
            $output[] = $result;
        }

        return $output;
    }

    public function read($domainConfigId) {
        $output = [];
        $query = "SELECT * FROM %adm_domain_configs WHERE id ='".$domainConfigId."'";


        $queryResult = sql_query($query) ?? [];

        foreach($queryResult as $result) {
            $output[] = $result;
        }

        return $output[0];
    }


    public function save($params = []) {

        $parentId = $params['parentId'] ?? 'NULL';

        if(array_key_exists('id', $params)) {
            $query = "UPDATE %adm_domain_configs SET
                                title ='".$params['title']."',
                                domain ='".$params['domain']."',
                                template ='".$params['template']."',
                                orgId ='".$params['orgId']."',
                                mailConfigId = '".$params['mailConfigId']."'
                                WHERE id ='".$params['id']."'";
        } else {
             $query = "INSERT INTO %adm_domain_configs (title,
                                                    domain,
                                                    parentId,
                                                    template,
                                                    orgId,
                                                    mailConfigId)
                                                    VALUES (
                                                        '".$params['title']."',
                                                        '".$params['domain']."',
                                                        ".($parentId=='NULL' ? "NULL" : "'".$parentId."'").",
                                                       '".$params['template']."',
                                                       '".$params['orgId']."',
                                                       '".$params['mailConfigId']."'
                                                        )";
        }





        $queryResult = sql_query($query);

        if(!array_key_exists('id', $params)) {
            $params['id'] = $this->db->insert_id();
        }


        \Events::trigger('core.domainconfig.save', $params);

        return $queryResult;
    }




    public function delete($id) {

        $query = "DELETE FROM %adm_domain_configs WHERE id ='" . $id . "'";
        $queryResult = sql_query($query);

        return $queryResult;
    }

    public function checkChildren($id) {

        $query = "SELECT * FROM %adm_domain_configs WHERE parentId ='" . $id . "'";
        $queryResult = sql_query($query) ?? [];
        $output = [];
        foreach($queryResult as $result) {
            $output[] = $result;
        }
        return count($output);
    }


}