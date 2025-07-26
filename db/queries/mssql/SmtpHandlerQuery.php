<?php

namespace FormaLms\db\queries\mssql;

class SmtpHandlerQuery
{
    public static function fetchData(): string
    {
        return "SELECT * FROM %adm_mail_configs_fields WHERE mailConfigId = (SELECT TOP 1 id FROM %adm_mail_configs WHERE [system] = '1')";
    }
}