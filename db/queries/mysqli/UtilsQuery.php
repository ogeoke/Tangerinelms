<?php

namespace Tangerine365\db\queries\mysqli;

class UtilsQuery
{
  public static function TwoFAInit()
  {
    return  "
    CREATE TABLE IF NOT EXISTS core_auth_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            useridst INT NOT NULL,
            email VARCHAR(255) NOT NULL,
            otp VARCHAR(10) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )";
  }
}
