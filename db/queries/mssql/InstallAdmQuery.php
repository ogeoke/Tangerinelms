<?php

namespace FormaLms\db\queries\mssql;

class InstallAdmQuery
{
    public static function getCreateQuery($params = [])
    {
        extract($params, EXTR_SKIP);

        $createQuery = "
            IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = '" . $migrationSettings->getTableName() . "')
            BEGIN
                CREATE TABLE " . $migrationSettings->getTableName() . " (
                    " . $migrationSettings->getVersionColumnName() . " VARCHAR(" . $migrationSettings->getVersionColumnLength() . ") COLLATE utf8mb4_unicode_ci NOT NULL,
                    " . $migrationSettings->getExecutedAtColumnName() . " DATETIME NULL DEFAULT NULL,
                    " . $migrationSettings->getExecutionTimeColumnName() . " INT NULL DEFAULT NULL,
                    PRIMARY KEY (" . $migrationSettings->getVersionColumnName() . ")
                );
            END";

        return $createQuery;
    }

    public static function getInsertQuery($params = [])
    {
        extract($params, EXTR_SKIP);

        $insertQuery = "
                IF NOT EXISTS (SELECT 1 FROM core_migration_versions WHERE version = '$version')
                BEGIN
                    INSERT INTO core_migration_versions (version, executed_at, execution_time)
                    VALUES ('$version', '$dateTime', $executionTime);
                END";

        return $insertQuery;
    }


}
