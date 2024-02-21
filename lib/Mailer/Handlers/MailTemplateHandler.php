<?php

namespace FormaLms\lib\Mailer\Handlers;
/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class MailTemplateHandler
{
    protected $db;
    public function __construct($mailConfigId = null)
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
    }

    public function getTemplate($templateCode, $templatePart = null){
        if(empty($templateCode)){
            return [];
        }

        $templateData = [];
        $query = 'SELECT * FROM %adm_mail_templates WHERE emailCode="'.$templateCode.'" OR id="'.$templateCode.'"';
        $queryResult = $this->db->query($query);
        if($queryResult){
            $templateData = $this->db->fetch_assoc($queryResult);

            if(!empty($templateData)){
                foreach ($templateData as $key => $value) {
                    $templateData[$key] = html_entity_decode($value);
                }
            }
        }

        if (empty($templateData)) {
            if ($templatePart !== null && !empty($templatePart)) {
                return '';
            }
            return [];
        }

        if ($templatePart !== null && !empty($templatePart) && array_key_exists($templatePart, $templateData)) {
            return $templateData[$templatePart];
        }

        return $templateData;
    }

}
