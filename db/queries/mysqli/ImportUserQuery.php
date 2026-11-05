<?php

namespace Tangerine365\db\queries\mysqli;

class ImportUserQuery
{
  public static function connect()
  {
    return "SHOW FIELDS FROM " . $GLOBALS['prefix_fw'] . "_user";
  }
}