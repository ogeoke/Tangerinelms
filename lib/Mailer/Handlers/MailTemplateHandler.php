<?php

namespace Tangerine365\lib\Mailer\Handlers;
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

class MailTemplateHandler
{
    protected $db;
    public function __construct($mailConfigId = null)
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
    }

    public function getTemplate($templateCode, $templatePart = null){
        if (empty($templateCode)) {
            return [];
        }

        $templateData = [];
        $tenant_query = getTenantQuery("%adm_mail_templates");
        $query = "SELECT * FROM %adm_mail_templates WHERE emailCode = '" . $templateCode . "'" . $tenant_query;

        $result = sql_query($query);

        if ($result && $this->db->num_rows($result) > 0) {
            $templateData = $this->db->fetch_assoc($result);

            if (!empty($templateData)) {
                foreach ($templateData as $key => $value) {
                    $templateData[$key] = html_entity_decode($value);
                }
            }
        }

        if (empty($templateData)) {
            return $templatePart !== null ? '' : [];
        }

        if (!empty($templatePart) && isset($templateData[$templatePart])) {
            return $templateData[$templatePart];
        }

        return $templateData;
    }



}
