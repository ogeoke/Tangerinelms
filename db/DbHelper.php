<?php
defined("IN_TANGERINE365") or exit("Direct access is forbidden.");

class DbHelper
{
}

function sql_query($query, $conn = false)
{
    $db = \Tangerine365\db\DbConn::getInstance($conn);

    return $db->query($query);
}


function sql_limit_query($query, $from, $results, $conn = false)
{
    $db = \Tangerine365\db\DbConn::getInstance($conn);
    $re = $db->query_limit($query, $from, $results);

    return $re;
}

function sql_insert_id($conn = false)
{
    $db = \Tangerine365\db\DbConn::getInstance($conn);
    $re = $db->insert_id();

    return $re;
}

function sql_num_rows($res)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->num_rows($res);

    return $re;
}

function sql_fetch_row($res)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->fetch_row($res);

    return $re;
}

function sql_fetch_assoc($res)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->fetch_assoc($res);

    return $re;
}

function sql_fetch_array($res)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->fetch_array($res);

    return $re;
}

function sql_fetch_object($res, $class_name = null, $params = null)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->fetch_obj($res, $class_name, $params);

    return $re;
}

function sql_escape_string($res)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->escape_string($res);

    return $re;
}

function sql_error($link = null)
{
    $db = \Tangerine365\db\DbConn::getInstance($link);
    $re = $db->error();

    return $re;
}

function sql_free_result($res)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->free_result($res);

    return $re;
}

function sql_get_client_info($link = null)
{
    $db = \Tangerine365\db\DbConn::getInstance($link);
    $re = $db->get_client_info();

    return $re;
}

function sql_get_server_info($link = null)
{
    $db = \Tangerine365\db\DbConn::getInstance($link);
    $re = $db->get_server_info();

    return $re;
}

function sql_get_server_version($link = null)
{
    $db = \Tangerine365\db\DbConn::getInstance($link);
    $re = $db->query("SELECT VERSION() as version");

    $result = $db->fetch_assoc($re);

    return $result["version"];
}

function sql_data_seek($result, $row_number)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->data_seek($result, $row_number);

    return $re;
}

function sql_errno($link = null)
{
    $db = \Tangerine365\db\DbConn::getInstance($link);
    $re = $db->errno();

    return $re;
}

function sql_affected_rows($link = null)
{
    $db = \Tangerine365\db\DbConn::getInstance($link);
    $re = $db->affected_rows();

    return $re;
}

function sql_field_seek($result, $fieldnr)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->field_seek($result, $fieldnr);

    return $re;
}

function sql_num_field($res)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->num_fields($res);

    return $re;
}

function sql_fetch_field($result)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->fetch_field($result);

    return $re;
}

function sql_real_escape_string($res)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->real_escape_string($res);

    return $re;
}

function sql_connect($db_host, $db_user, $db_pass, $db_name = false)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->connect($db_host, $db_user, $db_pass, $db_name);

    return $re;
}

function sql_select_db($db_name, $link = false)
{
    $db = \Tangerine365\db\DbConn::getInstance($link);
    $re = $db->select_db($db_name);

    return $re;
}

function sql_close()
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $re = $db->close();

    return $re;
}

function sql_get_last_id(): string
{
    $dbDriver = getDatabaseDriver();
    switch ($dbDriver) {
        case 'mssql':
            return 'SELECT @@IDENTITY';
        case 'mysqli':
            return 'SELECT LAST_INSERT_ID()';
        default:
            return '';
    }
}

function sql_format_column($columnName = ''): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return "[$columnName]";
        case 'mysqli':
            return "`$columnName`";
        default:
            return $columnName;
    }
}

function sql_get_current_date(): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return "GETDATE()";
        default:
            return "NOW()";
    }
}

function sql_get_limit_old($limit, $offset = 0): string
{
    $dbDriver = getDatabaseDriver();
    switch ($dbDriver) {
        case 'mssql':
            return "TOP $limit";
        default:
            return "LIMIT $limit";
    }
}

function sql_get_limit($limit, $offset = 0, $pagination = false): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return $offset === 0 && !$pagination ? " TOP $limit" : " OFFSET $offset ROWS FETCH NEXT $limit ROWS ONLY";
        default:
            return $offset === 0 && !$pagination ? " LIMIT $limit" : " LIMIT $limit OFFSET $offset";
    }
}


function sql_get_date_diff($unit, $column, $date): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return "DATEDIFF($unit, $column, '$date')";
        default:
            return "TIMESTAMPDIFF($unit, $column, '$date')";
    }
}


function sql_convert_date_to_minutes(string $dateColumn): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return "DATEDIFF(MINUTE, '1970-01-01', $dateColumn)";
        default:
            return "TIMESTAMPDIFF(MINUTE, '1970-01-01', $dateColumn)";
    }
}


function sql_convert_time_string_to_minutes(string $timeColumn): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return "(
                CAST(SUBSTRING($timeColumn, 1, 2) AS INT) * 60 +
                CAST(SUBSTRING($timeColumn, 4, 2) AS INT)
            )";
        default:
            return "(
                SUBSTRING_INDEX($timeColumn, ':', 1) * 60 +
                SUBSTRING(SUBSTRING_INDEX($timeColumn, ':', 2), -2)
            )";
    }
}

function sql_convert_to_datetime($dateString): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return "CONVERT(DATETIME2, '$dateString')";
        case 'mysql':
        default:
            return "'$dateString'";
    }
}

function sql_column_exists($tableName, $columnName): bool
{
    $dbDriver = getDatabaseDriver();
    $dbName = \Tangerine365\lib\Get::cfg('db_name') ?: ($cfg['db_name'] ?? '');

    switch ($dbDriver) {
        case 'mssql':
            $query = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_CATALOG = '" . $dbName . "' AND TABLE_NAME = '" . $tableName . "' AND COLUMN_NAME = '" . $columnName . "'";
            break;
        case 'mysqli':
        default:
            $query = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '" . $dbName . "' AND TABLE_NAME = '" . $tableName . "' AND COLUMN_NAME = '" . $columnName . "'";
            break;
    }

    $re = sql_query($query);

    if ($re) {
        $data = sql_fetch_assoc($re);
        if ($data && isset($data['COLUMN_NAME'])) {
            return $columnName === $data['COLUMN_NAME'];
        }
    }

    return false;
}

function sql_value_exists($tableName, $whereClause): bool
{
    $dbDriver = getDatabaseDriver();
    $tableName = sanitizeData($tableName);

    switch ($dbDriver) {
        case 'mssql':
            $query = "
                SELECT TOP 1 1 AS exists_flag
                FROM {$tableName}
                WHERE {$whereClause}
            ";
            break;

        case 'mysqli':
        default:
            $query = "
                SELECT 1 AS exists_flag
                FROM {$tableName}
                WHERE {$whereClause}
                LIMIT 1
            ";
            break;
    }

    $re = sql_query($query);
    return ($re && sql_num_rows($re) > 0);
}



function sql_concatedata(array $data): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return implode(' + ', array_map(function ($item) {
                return  $item;
            }, $data));
        case 'mysql':
        default:
            return "CONCAT(" . implode(', ', array_map(function ($item) {
                    return $item;
                }, $data)) . ")";
    }
}


function sql_get_table_column_list($tableName, $tableAlias = '', $excludeFields = array()) {
    $dbDriver = getDatabaseDriver();
    $query = "";

    $excludeCondition = '';
    if (!empty($excludeFields)) {
        $excludeCondition = "AND COLUMN_NAME NOT IN ('" . implode("', '", $excludeFields) . "')";
    }

    $tableAlias = ($tableAlias !== '') ? "$tableAlias." : '';

    switch ($dbDriver) {
        case 'mssql':
            $query = "SELECT STRING_AGG($tableAlias + COLUMN_NAME, ', ') AS columns_list
                            FROM INFORMATION_SCHEMA.COLUMNS
                            WHERE TABLE_NAME = '$tableName'
                            $excludeCondition";
            break;

        case 'mysqli':
        default:
            return "";
    }

    try {
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            return $row['columns_list'];
        }
    } catch (\Exception $e) {
        logError($e->getMessage());
        return "";
    }
}

function sql_get_random(): string
{
    $dbDriver = getDatabaseDriver();
    switch ($dbDriver) {
        case 'mssql':
            return " NEWID() ";
            break;
        case 'mysql':
        default:
            return " RAND() ";
    }
}

function sql_get_date_format(string $column, string $format): string
{
    $dbDriver = getDatabaseDriver();

    // Define a mapping of generic date format to specific database syntax
    $formatMapping = [
        'dd' => ['mysqli' => '%d', 'mssql' => 'dd'], // Day of the month
        'MM' => ['mysqli' => '%m', 'mssql' => 'MM'], // Month (2 digits)
        'yyyy' => ['mysqli' => '%Y', 'mssql' => 'yyyy'], // Year (4 digits)
        'HH' => ['mysqli' => '%H', 'mssql' => 'HH'], // Hour (24-hour format)
        'mm' => ['mysqli' => '%i', 'mssql' => 'mm'], // Minute
    ];

    // Translate the format string
    $translatedFormat = $format;
    foreach ($formatMapping as $placeholder => $dbFormats) {
        $dbSpecificFormat = $dbFormats[$dbDriver] ?? $placeholder;
        $translatedFormat = str_replace($placeholder, $dbSpecificFormat, $translatedFormat);
    }

    // Return the appropriate SQL syntax
    switch ($dbDriver) {
        case 'mssql':
            return " FORMAT($column, '$translatedFormat') ";
        case 'mysql':
        default:
            return " DATE_FORMAT($column, '$translatedFormat') ";
    }
}

function sql_gettime_difference(string $startColumn, string $endColumn): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return " DATEDIFF(SECOND, $startColumn, $endColumn) ";
        case 'mysql':
        default:
            return " (UNIX_TIMESTAMP($endColumn) - UNIX_TIMESTAMP($startColumn)) ";
    }
}

function sql_get_UNIXTimestamp($column) {
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return " DATEDIFF(SECOND, '1970-01-01 00:00:00', $column) ";
        case 'mysql':
        default:
            return " UNIX_TIMESTAMP($column) ";
    }
}


function sql_alterColumnSize($table, $column, $newSize) {
    $size = strtoupper($newSize) === 'MAX' ? 'MAX' : intval($newSize);

    $dbDriver = getDatabaseDriver();
    switch ($dbDriver) {
        case 'mssql':
            return "ALTER TABLE [$table] ALTER COLUMN [$column] NVARCHAR($size);";
        case 'mysql':
        default:
            if ($size === 'MAX') {
                return "ALTER TABLE `$table` MODIFY COLUMN `$column` TEXT;";
            } else {
                return "ALTER TABLE `$table` MODIFY COLUMN `$column` VARCHAR($size);";
            }
    }
}

function sql_encodeStringForDB($value) {
    $db_type = getDatabaseDriver();
    $value = sanitizeData($value);
    //$value = str_replace("'", "''", $value);

    return ($db_type === "mssql") ? "N'" . $value . "'" : "'" . $value . "'";
}

function sql_start_transaction()
{
    $db = \Tangerine365\db\DbConn::getInstance();

    $db->start_transaction();
}
function sql_commit()
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $db->commit();
}
function sql_rollback()
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $db->rollback();
}

function sql_json_value(string $column, string $jsonPath): string
{
    $dbDriver = getDatabaseDriver();

    switch ($dbDriver) {
        case 'mssql':
            return "JSON_VALUE($column, '$jsonPath')";
        case 'mysqli':
        default:
            return "JSON_UNQUOTE(JSON_EXTRACT($column, '$jsonPath'))";
    }
}

function sql_json_equals(string $column, string $jsonPath, string $value): string
{
    $dbDriver = getDatabaseDriver();
    $value = sanitizeData($value);

    switch ($dbDriver) {
        case 'mssql':
            return "JSON_VALUE($column, '$jsonPath') = '$value'";
        case 'mysqli':
        default:
            return "JSON_UNQUOTE(JSON_EXTRACT($column, '$jsonPath')) = '$value'";
    }
}
