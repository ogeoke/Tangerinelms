<?php

namespace Tangerine365\db\queries\mysqli;

class InstallAdmQuery
{
    public static function getCreateQuery($params = [])
    {
        extract($params, EXTR_SKIP);

        $createQuery = "CREATE TABLE IF NOT EXISTS " . $migrationSettings->getTableName() . "  ("
            . $migrationSettings->getVersionColumnName() . " varchar(" . $migrationSettings->getVersionColumnLength() . ") NOT NULL,"
            . $migrationSettings->getExecutedAtColumnName() . " datetime(0) NULL DEFAULT NULL,"
            . $migrationSettings->getExecutionTimeColumnName() . " int(11) NULL DEFAULT NULL,
            PRIMARY KEY (" . $migrationSettings->getVersionColumnName() . ") USING BTREE
          ) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_unicode_ci ROW_FORMAT = Dynamic";

        return $createQuery;
    }

    public static function getInsertQuery($params = [])
    {
        extract($params, EXTR_SKIP);

        // version is a class name: MySQL reads its backslashes as escapes unless they are doubled
        $version = addslashes($version);
        $insertQuery ="INSERT IGNORE INTO `core_migration_versions`(`version`, `executed_at`, `execution_time`) VALUES ('$version', '$dateTime', $executionTime)";

        return $insertQuery;
    }


}
