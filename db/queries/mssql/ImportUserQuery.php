<?php

namespace Tangerine365\db\queries\mssql;

class ImportUserQuery
{
  public static function connect()
  {
    return "SELECT COLUMN_NAME AS 'Field', DATA_TYPE AS 'Type', IS_NULLABLE AS 'Null',
      CASE
          WHEN COLUMNPROPERTY(OBJECT_ID(TABLE_SCHEMA + '.' + TABLE_NAME), COLUMN_NAME, 'IsIdentity') = 1 THEN 'PRI'
          ELSE CASE
                   WHEN COLUMNPROPERTY(OBJECT_ID(TABLE_SCHEMA + '.' + TABLE_NAME), COLUMN_NAME, 'IsUnique') = 1 THEN 'UNI'
                   ELSE ''
               END
      END AS 'Key', COLUMN_DEFAULT AS 'Default'
      FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_NAME = '" . $GLOBALS['prefix_fw'] . "_user';";

  }
}