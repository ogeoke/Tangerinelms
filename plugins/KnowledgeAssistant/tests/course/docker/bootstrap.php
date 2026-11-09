<?php
// Shims of the LMS database functions and settings, for running outside the LMS.

namespace {
define('IN_TANGERINE365', 1);
define('_files_', sys_get_temp_dir() . '/ca_files');
define('_folder_lms_', 'appLms');
mysqli_report(MYSQLI_REPORT_OFF);

$db = new mysqli(getenv('DB_HOST'), getenv('DB_USER'), getenv('DB_PASS'), getenv('DB_NAME'));
if ($db->connect_errno) {
    fwrite(STDERR, 'Cannot connect: ' . $db->connect_error . "\n");
    exit(2);
}
$db->set_charset('utf8mb4');
$GLOBALS['sql_errors'] = [];

function sql_query($sql)
{
    global $db;
    $sql = str_replace(['%lms_', '%adm_'], ['learning_', 'core_'], $sql);
    $result = $db->query($sql);
    if ($result === false) {
        $GLOBALS['sql_errors'][] = $db->error . ' :: ' . substr($sql, 0, 200);
    }

    return $result;
}
function sql_fetch_assoc($r) { return $r->fetch_assoc(); }
function sql_escape_string($s) { global $db; return $db->real_escape_string((string)$s); }
function sql_get_current_date() { return 'NOW()'; }
function sql_get_limit($n, $o = 0, $x = false) { return 'LIMIT ' . (int)$n; }
function sql_column_exists($table, $column)
{
    global $db;
    $r = $db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $db->real_escape_string($table) . "' AND COLUMN_NAME = '" . $db->real_escape_string($column) . "'");

    return $r && $r->num_rows > 0;
}

}

namespace Tangerine365\lib {

class Get
{
    public static $settings = ['knowledgeassistant_course_enabled' => 'on', 'knowledgeassistant_ai_enabled' => 'on', 'knowledgeassistant_semantic_enabled' => 'off', 'pathlesson' => 'item/', 'pathscorm' => 'scorm/'];

    public static function sett($k, $d = null)
    {
        return array_key_exists($k, self::$settings) ? self::$settings[$k] : $d;
    }
}

}
