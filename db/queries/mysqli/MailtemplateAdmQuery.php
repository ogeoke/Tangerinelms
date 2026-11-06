<?php

namespace Tangerine365\db\queries\mysqli;

class MailtemplateAdmQuery
{
    public static function toggleActive($params = [])
    {
        extract($params, EXTR_SKIP);

        return "UPDATE %adm_mail_templates SET `status` = CASE WHEN `status` = 0 THEN 1 ELSE 0 END WHERE id =". $id;

    }

    public static function insert($params = []){
        extract($params, EXTR_SKIP);

        return "INSERT INTO %adm_mail_templates (title,emailCode,subject,body,`status`)
        VALUES ('" . $title . "','".trim($email_code)."','".sanitizeData($subject)."','".sanitizeData($body)."','".$active."')";
    }

}
