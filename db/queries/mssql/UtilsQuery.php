<?php

namespace Tangerine365\db\queries\mssql;

class UtilsQuery
{
  public static function TwoFAInit()
  {
    return  "
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_auth_tokens')
    BEGIN
        CREATE TABLE core_auth_tokens (
            id INT IDENTITY(1,1) PRIMARY KEY,
            useridst INT NOT NULL,
            email VARCHAR(255) NOT NULL,
            otp VARCHAR(10) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT GETDATE(),
        )
    END;";
  }
}
