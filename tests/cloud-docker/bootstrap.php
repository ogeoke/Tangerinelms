<?php
/**
 * Test harness bootstrap: runs the LMS's own SQL helpers and database drivers (db/DbHelper.php, db/drivers/*) against a throwaway
 * MySQL or MSSQL container. Environment: DB_DRIVER (mysqli|mssql), DB_HOST, DB_USER, DB_PASS, DB_NAME.
 * MSSQL: this PHP has no pdo_sqlsrv, so the driver class is extended to connect with PDO_ODBC; everything else is the real driver.
 */
define('IN_FORMA', 1);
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
$sm = \FormaLms\lib\Session\SessionManager::getInstance();
$sp = new ReflectionProperty($sm, 'session');
$sp->setAccessible(true);
$sp->setValue($sm, new \Symfony\Component\HttpFoundation\Session\Session(new \Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));

$GLOBALS['sql_errors'] = [];
if (!class_exists('Events')) {
    class Events
    {
        /** the drivers report a failed query here: keep the message and the SQL for the test report */
        public static function trigger($name, $data = [])
        {
            if (($data['action'] ?? '') === 'SQL QUERY' && isset($data['exception'])) {
                $GLOBALS['sql_errors'][] = $data['exception']->getMessage() . ' :: ' . trim(preg_replace('/\s+/', ' ', str_replace(['<br>', 'An error occured while processing the below query:', 'Query:'], ' ', $data['details'])));
            }

            return $data;
        }
    }
}

if ($driver === 'mssql') {
    class OdbcMssql extends \FormaLms\db\drivers\Mssql
    {
        public function connect($host, $user, $pwd, $dbname = null)
        {
            $this->conn = new \PDO('odbc:Driver={ODBC Driver 18 for SQL Server};Server=' . $host . ';TrustServerCertificate=yes;Encrypt=no;MARS_Connection=yes;Database=' . $dbname, $user, $pwd);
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
    $ref = new ReflectionProperty(\FormaLms\db\DbConn::class, 'instance');
    $ref->setAccessible(true);
    $ref->setValue(null, $inst);
}
\FormaLms\db\DbConn::getInstance();

require_once _base_ . '/lib/lib.utils.php';
// the same files the LMS bootstrap loads (lib/lib.bootstrap.php, utility())
require_once _base_ . '/lib/lib.autoload.php';
require_once _base_ . '/lib/lib.utils_ext.php';
require_once _base_ . '/multitenancy/lib.tenant_utils.php';
class_exists('Lang'); // loads i18n/lib.lang.php, which also holds FormaLangManager
