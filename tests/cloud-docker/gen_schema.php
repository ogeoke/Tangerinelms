<?php
// Generates CREATE TABLE statements from the repo's Doctrine entities. Usage: php gen_schema.php mysql|mssql > out.sql
use Doctrine\ORM\Tools\Setup;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\SchemaTool;

$loader = require getenv('DOCTRINE_AUTOLOAD'); $loader->addPsr4('Tangerine365\\Entity\\', dirname(__DIR__, 2) . '/Entity');
// the entities use this trait under a spelling the autoloader does not match (Formalms vs Tangerine365); load it first, whatever order the files are read in
require_once dirname(__DIR__, 2) . '/Entity/Timestamps.php';
class OfflineConnection extends \Doctrine\DBAL\Connection
{
    public function getDatabase()
    {
        return 'lms';
    }
}
$which = $argv[1] ?? 'mysql';
$cfg = Setup::createAnnotationMetadataConfiguration([dirname(__DIR__, 2) . '/Entity'], true, null, null, false);
$platform = $which === 'mssql' ? new \Doctrine\DBAL\Platforms\SQLServerPlatform() : new \Doctrine\DBAL\Platforms\MySQL80Platform();
$platform->registerDoctrineTypeMapping('enum', 'string');
// the platform is given, so no connection is ever opened: only the SQL dialect is needed
$conn = \Doctrine\DBAL\DriverManager::getConnection(['driver' => $which === 'mssql' ? 'pdo_sqlsrv' : 'pdo_mysql', 'platform' => $platform, 'dbname' => 'lms', 'wrapperClass' => OfflineConnection::class]);
$em = EntityManager::create($conn, $cfg);
$meta = $em->getMetadataFactory()->getAllMetadata();
// two entities can map the same table: keep the first and say so
$seen = [];
$meta = array_values(array_filter($meta, function ($m) use (&$seen) {
    $t = $m->getTableName();
    if (isset($seen[$t])) {
        fwrite(STDERR, 'duplicate table mapping skipped: ' . $t . ' (' . $m->getName() . ' vs ' . $seen[$t] . ")\n");
        return false;
    }
    $seen[$t] = $m->getName();
    return true;
}));
$tool = new SchemaTool($em);
$schema = $tool->getSchemaFromMetadata($meta);
foreach ($schema->toSql($platform) as $sql) {
    if ($which === 'mssql') {
        // the entities say "boolean" for MySQL TINYINT(1) columns that hold 0, 1 or 2 (can_subscribe, subscribe_method...): a BIT would turn 2 into 1
        $sql = preg_replace('/\bBIT\b/', 'TINYINT', $sql);
        // an ENUM column is not valid T-SQL (the entity says enum for a few small text columns)
        $sql = preg_replace("/\bENUM\([^)]*\)/", 'NVARCHAR(50)', $sql);
    }
    echo $sql, ";\n--GO--\n";
}
