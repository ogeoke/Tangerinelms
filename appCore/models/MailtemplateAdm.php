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


class MailtemplateAdm extends Model
{


    protected $db;

    const SETTINGS = [
        'title' => 'string',
        'email_code' => 'string',
        'subject' => 'string',
        'active' => 'boolean',
        'body' => 'tinymyce_textarea'
    ];

    const MINIMUM_SETTINGS = [
        'title' => 'string',
        'email_code' => 'string',
        'subject' => 'string',
        'active' => 'boolean',
        'body' => 'tinymyce_textarea'
    ];

    const EMAIL_TEMPLATE_FIELDS = [
        'firstname' => 'First Name',
        'lastname' => 'Last Name',
        'userid' => 'Username',
        'password' => 'Password',
        'course' => 'Course',
        'course_id' => 'Course Id',
        'classroom_code' => 'Classroom Code',
        'classroom_date' => 'Classroom date',
        'url' => 'Site Url',
        'password_reset_link' => 'Password Reset Link',
        'dynamic_link' => 'Dynamic Site Url associated with sub-domain',
        'course_start_date' => 'Course Start Date',
        'course_end_date' => 'Course End Date',
    ];


    const OPTIONAL_FIELDS = [];

    public function __construct()
    {
        parent::__construct();
        $this->db = \Tangerine365\db\DbConn::getInstance();
    }


    public function get($params = [])
    {
        $output = [];
        $tenant_query = getTenantQuery("%adm_mail_templates");
        $query = 'SELECT * FROM %adm_mail_templates WHERE 1 ' . $tenant_query;
        $queryResult = sql_query($query);
        if($queryResult){
            foreach ($queryResult as $result) {
                $output[] = $result;
            }
        }

        return $output;
    }

    private function buildSearchClause($search)
    {
        if (empty($search)) {
            return '';
        }
        $safe = sql_escape_string(trim($search));
        return " AND (
            emailCode LIKE '%" . $safe . "%'
            OR title LIKE '%" . $safe . "%'
            OR subject LIKE '%" . $safe . "%'
        )";
    }

    public function getTotalCount($search = '')
    {
        $tenant_query = getTenantQuery("%adm_mail_templates");
        $searchClause = $this->buildSearchClause($search);
        $query = "SELECT COUNT(*) AS cnt FROM %adm_mail_templates WHERE 1 " . $searchClause . $tenant_query;
        $result = sql_query($query);
        if ($result) {
            $row = sql_fetch_assoc($result);
            return (int)($row['cnt'] ?? 0);
        }
        return 0;
    }

    public function getPaginated($startIndex, $results, $search = '')
    {
        $output = [];
        $tenant_query = getTenantQuery("%adm_mail_templates");
        $searchClause = $this->buildSearchClause($search);
        $limitClause = sql_get_limit((int)$results, (int)$startIndex, true);
        $query = "SELECT * FROM %adm_mail_templates WHERE 1 " . $searchClause . $tenant_query
            . " ORDER BY id ASC" . $limitClause;
        $queryResult = sql_query($query);
        if ($queryResult) {
            foreach ($queryResult as $result) {
                $output[] = $result;
            }
        }
        return $output;
    }

    public function getTemplate($templateCode)
    {
        if(empty($templateCode)){
            return [];
        }
        $tenant_query = getTenantQuery("%adm_mail_templates");
        $output = [];
        $query = "SELECT * FROM %adm_mail_templates WHERE emailCode='".$templateCode."' OR id='".$templateCode."'" . $tenant_query;
        $queryResult = sql_query($query);
        if($queryResult){
            $output = $this->db->fetch_assoc($queryResult);

            if(!empty($output)){
                // Decode HTML entities in the output
                foreach ($output as $key => $value) {
                    $output[$key] = html_entity_decode($value);
                }
            }
        }

        return $output;
    }

    public function upsert($params = [])
    {
        $result = $this->validate($params);

        if (!$result['error']) {
            if (isset($params['id']) && !empty($params['id'])) {
                $this->update($params);
                $id = $params['id'];
            } else {
                if(!$this->isEmailCodeExist($params['email_code'])){
                    $id = $this->insert($params);
                }
                else{
                    \Tangerine365\lib\Tangerine365::addError("Email Code Already exist");
                    $result['error'] = true;
                }

            }

            unset($result['fields']['title']);
        }

        if (isset($params['id']) && !empty($params['id'])) {
            $result['view'] = 'update';
        } else {
            $result['view'] = 'insert';
        }
        //echo "<pre>";print_r($result);echo "</pre>";exit;

        return $result;
    }


    public function getRequiredSettings()
    {
        return self::MINIMUM_SETTINGS;
    }


    public function getSettings()
    {
        return self::SETTINGS;
    }

    public function getEmailFields(){
        return self::EMAIL_TEMPLATE_FIELDS;
    }

    private function validate($params)
    {

        $output['error'] = false;
        $params = array_intersect_key($params, $this->getSettings());

        if (count($params) < count($this->getRequiredSettings())) {
            $missingKeys = array_keys(array_diff_key($this->getRequiredSettings(), $params));
            foreach ($missingKeys as $key) {
                $missingFields[] = Lang::t('_' . strtoupper($key), 'mailtemplate');
            }
            $errorMessage = Lang::t('_MISSING_FIELDS', 'mailtemplate', [
                '[fields]' => implode(',', $missingFields),
            ]);

            \Tangerine365\lib\Tangerine365::addError($errorMessage);
            $output['error'] = true;
        }
        $blankKeys = [];
        foreach ($params as $key => $param) {
            if (in_array($key, array_keys($this->getRequiredSettings()))) {
                if ($param == '') {
                    $blankKeys[] = $key;
                }

            }
            $output['fields'][$key] = (string)$param;
        }

        if (count($blankKeys)) {
            foreach ($blankKeys as $key) {
                $blankFields[] = Lang::t('_' . strtoupper($key), 'mailtemplate');
            }
            $errorMessage = Lang::t('_BLANK_FIELDS', 'mailtemplate', [
                '[fields]' => implode(',', $blankFields),
            ]);

            \Tangerine365\lib\Tangerine365::addError($errorMessage);
            $output['error'] = true;
        }

        return $output;
    }

    public function insert($params)
    { 
        $query = getQuery('MailtemplateAdm','insert',$params);
        $queryResult = sql_query($query);

        if($queryResult){
            //Created New mail template
            Events::trigger('core.logger.activitylog', [
                'action' => 'Mail template creation',
                'details' =>"Mail template created: <br>" .
                            "Title: {$params['title']} <br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            ]);
        }

        $insertId = $this->db->insert_id();

        $query = 'SELECT id FROM %adm_mail_templates';

        $queryResult = sql_query($query);

        foreach ($queryResult as $result) {
            $inserted[] = $result;
        }

        return $insertId;
    }

    public function update($params)
    {
        $oldTemplateData = $this->getConfigItem($params['id']);
        $query = "UPDATE %adm_mail_templates SET title = '" . $params['title'] . "', emailCode ='".trim($params['email_code'])."', subject='".sanitizeData($params['subject'])."', body='".sanitizeData($params['body'])."', ".sql_format_column('status')."='".$params['active']."' WHERE id='" . $params['id'] . "'";
        $queryResult = sql_query($query);

        $newTemplateData = $this->getConfigItem($params['id']);
        if($queryResult){
            //Edited New mail template
            Events::trigger('core.logger.activitylog', [
                'action' => 'Mail template Edit',
                'details' =>"Mail template edited: <br>" .
                            "Title: {$params['title']} <br>" .
                            "Fields Edited: " . implode(', ', getUpdatedKeys($oldTemplateData,$newTemplateData)),
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            ]);
        }
        return $queryResult;
    }

    public function delete($id)
    {
        $query = "DELETE FROM %adm_mail_templates WHERE id = '" . $id . "'";
        $queryResult = sql_query($query);

        if($queryResult){
            //Deleted New mail template
            Events::trigger('core.logger.activitylog', [
                'action' => 'Mail template deletion',
                'details' =>"Mail template deleted: <br>" .
                            "Template ID: $id <br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            ]);
        }

        return $queryResult;
    }

    public function getConfigItem($id)
    {
        $tenant_query = getTenantQuery("%adm_mail_templates");
        $query = "SELECT * FROM %adm_mail_templates WHERE id = '" . $id . "'" . $tenant_query;
        $queryResult = sql_query($query);

        foreach ($queryResult as $result) {
            $output['id'] = $result['id'];
            $output['title'] = $result['title'];
            $output['email_code'] = $result['emailCode'];
            $output['subject'] = $result['subject'];
            $output['body'] = $result['body'];
            $output['active'] = $result['status'];
            $output['created_at'] = $result['created_at'];
            $output['updated_at'] = $result['updated_at'];
        }
        return $output;
    }


    public function toggleActive($id)
    {
        $query = getQuery('MailtemplateAlms','toggleActive',['id'=>$id]);
        $queryResult = sql_query($query);

        return $queryResult;
    }

    public function isEmailCodeExist($emailCode){
        $output = false;
        $tenant_query = getTenantQuery("%adm_mail_templates");
        $query = "SELECT * FROM %adm_mail_templates WHERE emailCode='".$emailCode."'" . $tenant_query;
        $queryResult = sql_query($query);

        if($queryResult ){
            $output = $this->db->num_rows($queryResult) > 0;
        }

        return $output;
    }
}