<?php

namespace Tangerine365\db\queries\mysqli;

class SmtpHandlerQuery
{
    public static function fetchData($params=[]): string
    {
        extract($params, EXTR_SKIP);

        $tenant_query = '';

        if(isCloudInstance()) {
            if($useBaseSMTP && sql_column_exists("%adm_mail_configs", 'tenant_id')) {
                $tenant_query = " AND tenant_id IS NULL ";
            }
            else{
                $tenant_query = getTenantQuery("%adm_mail_configs");
            }
        }

        return 'SELECT * FROM %adm_mail_configs_fields WHERE mailConfigId = (SELECT id FROM %adm_mail_configs WHERE `system` = "1" ' . $tenant_query . ' LIMIT 1)';
    }
}