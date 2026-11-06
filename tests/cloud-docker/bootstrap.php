<?php
/**
 * Test harness bootstrap: runs the LMS's own SQL helpers and database drivers (db/DbHelper.php, db/drivers/*) against a throwaway
 * MySQL or MSSQL container. Environment: DB_DRIVER (mysqli|mssql), DB_HOST, DB_USER, DB_PASS, DB_NAME.
 * MSSQL: this PHP has no pdo_sqlsrv, so the driver class is extended to connect with PDO_ODBC; everything else is the real driver.
 */
define('IN_TANGERINE365', 1);
define('_base_', dirname(__DIR__, 2));
define('_adm_', _base_ . '/appCore');
define('_lms_', _base_ . '/appLms');
define('_lib_', _base_ . '/lib');
define('_i18n_', _base_ . '/i18n');
define('_plugins_', _base_ . '/plugins');
define('_templates_', _base_ . '/templates');
define('_folder_adm_', 'appCore');
define('_folder_lms_', 'appLms');
define('_files_', sys_get_temp_dir() . '/cd_files');
define('_folder_files_', 'files');
define('ADMIN_GROUP_GODADMIN', '/framework/level/godadmin');
define('ADMIN_GROUP_ADMIN', '/framework/level/admin');
define('ADMIN_GROUP_USER', '/framework/level/user');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

$driver = getenv('DB_DRIVER') ?: 'mysqli';
$GLOBALS['cfg'] = [
    'db_type' => $driver, 'db_host' => getenv('DB_HOST'), 'db_user' => getenv('DB_USER'), 'db_pass' => getenv('DB_PASS'), 'db_name' => getenv('DB_NAME'),
    'prefix_fw' => 'core', 'prefix_lms' => 'learning', 'prefix_cms' => 'cms', 'prefix_scs' => 'scs', 'do_debug' => false,
    'pathlesson' => 'item/', 'pathscorm' => 'scorm/',
];
$GLOBALS['prefix_fw'] = 'core';
$GLOBALS['prefix_lms'] = 'learning';
require _base_ . '/vendor/autoload.php';
// there is no web session in a command line run: an in-memory one stands in
$sm = \Tangerine365\lib\Session\SessionManager::getInstance();
$sp = new ReflectionProperty($sm, 'session');
$sp->setAccessible(true);
$sp->setValue($sm, new \Symfony\Component\HttpFoundation\Session\Session(new \Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));

$GLOBALS['sql_errors'] = [];
if (!class_exists('Events')) {
    class Events
    {
        /** listeners of a page event (the plugins' Event.php files), run by a test that builds a page with fire() */
        public static $listeners = [];

        public static function listen($name, $callback)
        {
            self::$listeners[$name][] = $callback;
        }

        public static function fire($name)
        {
            foreach (self::$listeners[$name] ?? [] as $callback) {
                $callback();
            }
        }

        /** the drivers report a failed query here: keep the message and the SQL for the test report */
        public static function trigger($name, $data = [])
        {
            if (($data['action'] ?? '') === 'SQL QUERY' && isset($data['exception'])) {
                $GLOBALS['sql_errors'][] = $data['exception']->getMessage() . ' :: ' . trim(preg_replace('/\s+/', ' ', str_replace(['<br>', 'An error occured while processing the below query:', 'Query:'], ' ', $data['details'])));
            }

            // a test can ask to see what the audit log would receive (EVENT_LOG = a file)
            if ($name === 'core.logger.activitylog' && getenv('EVENT_LOG')) {
                file_put_contents(getenv('EVENT_LOG'), json_encode($data) . "\n", FILE_APPEND);
            }

            return $data;
        }
    }
}

if ($driver === 'mssql') {
    /**
     * PDO_ODBC reads the text of a statement as single-byte characters, so any non-ASCII character written inline in the SQL (an em dash, an
     * accent, a Chinese character) would arrive as several wrong ones. The real pdo_sqlsrv driver sends statements as UTF-8; to match it,
     * each such character is written as NCHAR(code) joined to the text around it ('Course ' + NCHAR(8212) + ' done').
     */
    class OdbcPdo extends \PDO
    {
        public static function safe(string $sql): string
        {
            if (!preg_match('/[^\x00-\x7F]/', $sql) || !preg_match('//u', $sql)) {
                return $sql;
            }

            return preg_replace_callback('/[^\x00-\x7F]+/u', static function (array $m): string {
                $parts = [];
                foreach (mb_str_split($m[0], 1, 'UTF-8') as $char) {
                    $code = mb_ord($char, 'UTF-8');
                    if ($code > 0xFFFF) {
                        $code -= 0x10000;
                        $parts[] = 'NCHAR(' . (0xD800 + ($code >> 10)) . ')+NCHAR(' . (0xDC00 + ($code & 0x3FF)) . ')';
                    } else {
                        $parts[] = 'NCHAR(' . $code . ')';
                    }
                }

                return "'+" . implode('+', $parts) . "+'";
            }, $sql);
        }

        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            return parent::prepare(self::safe($query), $options);
        }

        public function exec(string $statement): int|false
        {
            return parent::exec(self::safe($statement));
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
        {
            return $fetchMode === null ? parent::query(self::safe($query)) : parent::query(self::safe($query), $fetchMode, ...$fetchModeArgs);
        }
    }

    class OdbcMssql extends \Tangerine365\db\drivers\Mssql
    {
        public function connect($host, $user, $pwd, $dbname = null)
        {
            $this->conn = new OdbcPdo('odbc:Driver={ODBC Driver 18 for SQL Server};Server=' . $host . ';TrustServerCertificate=yes;Encrypt=no;MARS_Connection=yes;Database=' . $dbname, $user, $pwd);
            $this->conn->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $GLOBALS['dbConn'] = $this;

            return $this;
        }

        /** PDO_ODBC has no lastInsertId(); pdo_sqlsrv, which the LMS really uses, answers it with @@IDENTITY */
        public function insert_id()
        {
            return $this->conn->query('SELECT @@IDENTITY')->fetchColumn();
        }
    }
    $inst = new OdbcMssql();
    $inst->connect(getenv('DB_HOST'), getenv('DB_USER'), getenv('DB_PASS'), getenv('DB_NAME'));
    $ref = new ReflectionProperty(\Tangerine365\db\DbConn::class, 'instance');
    $ref->setAccessible(true);
    $ref->setValue(null, $inst);
}
\Tangerine365\db\DbConn::getInstance();

require_once _base_ . '/lib/lib.utils.php';
// the same files the LMS bootstrap loads (lib/lib.bootstrap.php, utility())
require_once _base_ . '/lib/lib.autoload.php';
require_once _base_ . '/lib/lib.utils_ext.php';
require_once _base_ . '/multitenancy/lib.tenant_utils.php';
class_exists('Lang'); // loads i18n/lib.lang.php, which also holds Tangerine365LangManager

// the LMS's page header and translation helpers (lib.template.php, lib.lang.php), used by the Course Creator screens
if (!function_exists('getContentHeader')) { function getContentHeader($title, $breadcrumbs = []) { return '<h3 class="page-title">' . $title . '</h3>'; } }
if (!class_exists('Lang', false)) { class Lang { public static function t($key, $module = '') { return $key; } } }
