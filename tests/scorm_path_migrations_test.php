<?php
/*
 * Test of the three SCORM/file path migrations on a scratch database and a scratch files folder (never the real ones).
 * Run: php tests/scorm_path_migrations_test.php <repo root>
 */
namespace Doctrine\DBAL\Schema { class Schema {} }

namespace Doctrine\Migrations {
    class Conn
    {
        public $pdo;
        public function __construct($pdo) { $this->pdo = $pdo; }
        public function fetchAllAssociative($sql, $p = []) { $s = $this->pdo->prepare($sql); $s->execute($p); return $s->fetchAll(\PDO::FETCH_ASSOC); }
        public function fetchOne($sql, $p = []) { $s = $this->pdo->prepare($sql); $s->execute($p); $v = $s->fetchColumn(); return $v; }
        public function executeStatement($sql, $p = []) { $s = $this->pdo->prepare($sql); $s->execute($p); return $s->rowCount(); }
    }
    abstract class AbstractMigration
    {
        public $connection;
        public static $log = [];
        public function __construct($c) { $this->connection = $c; }
        protected function write($m) { self::$log[] = $m; }
        protected function addSql($sql) { $this->connection->pdo->exec($sql); }
    }
}

namespace {
    function isMssql() { return false; }

    $root = $argv[1];
    $tmp = sys_get_temp_dir() . '/scorm_mig_' . getmypid();
    mkdir($tmp . '/Migrations', 0777, true);
    mkdir($tmp . '/files/appLms/scorm', 0777, true);
    foreach (['Version20260305084456', 'Version20260319120000', 'Version20260416103000'] as $v) {
        copy("$root/Migrations/$v.php", "$tmp/Migrations/$v.php");
        require "$tmp/Migrations/$v.php";
    }

    $pdo = new \PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    $db = 'scorm_mig_scratch';
    $pdo->exec("DROP DATABASE IF EXISTS $db");
    $pdo->exec("CREATE DATABASE $db CHARACTER SET utf8mb4");
    $pdo->exec("USE $db");
    foreach (['learning_scorm_package', 'learning_course_file', 'learning_forummessage', 'learning_materials_lesson', 'learning_testtrack_answer', 'core_setting'] as $t) {
        $pdo->exec("CREATE TABLE $db.$t LIKE tangerinelms.$t");
    }

    $failed = 0;
    $check = function (string $name, bool $ok) use (&$failed) { echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; $failed += $ok ? 0 : 1; };
    $base = $tmp . '/files/appLms/scorm/';
    $mk = function (string $dir) use ($base) { mkdir($base . $dir, 0777, true); file_put_contents($base . $dir . '/imsmanifest.xml', '<manifest/>'); };

    // packages: accented, with spaces and parentheses, already clean, missing on disk, and one whose clean target already exists
    $rows = [
        1 => "1_10_100_Formation s\u{00E9}curit\u{00E9}.zip_content",
        2 => '1_10_101_Safety Basics (v2).zip_content',
        3 => '1_10_102_clean-name.zip_content',
        4 => '1_10_103_Gone away.zip_content',
        5 => '1_10_104_Clash name.zip_content',
        6 => '1_10_105_shared dir.zip_content',
        7 => '1_10_105_shared dir.zip_content',
    ];
    foreach ($rows as $id => $path) {
        $pdo->prepare('INSERT INTO learning_scorm_package (idscorm_package, path) VALUES (?, ?)')->execute([$id, $path]);
    }
    foreach ([1, 2, 3, 5, 6] as $id) {
        $mk($rows[$id]);
    }
    file_put_contents($base . '1_10_100_Formation s' . "\u{00E9}curit\u{00E9}" . '.zip', 'zipbytes');
    $mk('1_10_104_Clash_name.zip_content'); // the clean name of row 5 is already taken by another directory

    $run = function (string $class) use ($pdo) {
        $conn = new \Doctrine\Migrations\Conn($pdo);
        $m = new $class($conn);
        $m->up(new \Doctrine\DBAL\Schema\Schema());
    };
    $path = function (int $id) use ($pdo) { return (string) $pdo->query("SELECT path FROM learning_scorm_package WHERE idscorm_package = $id")->fetchColumn(); };

    $run('Formalms\Migrations\Version20260305084456');
    $run('Formalms\Migrations\Version20260319120000');
    $run('Formalms\Migrations\Version20260416103000');

    $check('accented path: folder and database both renamed', $path(1) === '1_10_100_Formation_securite.zip_content' && is_dir($base . $path(1)) && !is_dir($base . $rows[1]));
    $check('accented path: the zip next to it was renamed too', is_file($base . '1_10_100_Formation_securite.zip'));
    $check('spaces and brackets: renamed in both places', $path(2) === '1_10_101_Safety_Basics_v2.zip_content' && is_dir($base . $path(2)));
    $check('a clean path is left alone', $path(3) === $rows[3] && is_dir($base . $rows[3]));
    $check('missing on disk: database untouched (no drift)', $path(4) === $rows[4]);
    $check('target already exists: nothing overwritten, database untouched', $path(5) === $rows[5] && is_dir($base . $rows[5]) && is_file($base . '1_10_104_Clash_name.zip_content/imsmanifest.xml'));
    $check('two rows sharing one folder follow it together', $path(6) === $path(7) && $path(6) === '1_10_105_shared_dir.zip_content' && is_dir($base . $path(6)));
    $check('the content of a renamed folder is intact', is_file($base . $path(1) . '/imsmanifest.xml'));

    $before = $pdo->query('SELECT idscorm_package, path FROM learning_scorm_package ORDER BY 1')->fetchAll(\PDO::FETCH_KEY_PAIR);
    $listing = scandir($base);
    foreach (['Version20260305084456', 'Version20260319120000', 'Version20260416103000'] as $v) {
        $run('Formalms\Migrations\\' . $v);
    }
    $check('running them again changes nothing', $before === $pdo->query('SELECT idscorm_package, path FROM learning_scorm_package ORDER BY 1')->fetchAll(\PDO::FETCH_KEY_PAIR) && $listing === scandir($base));

    $pdo->exec("DROP DATABASE $db");
    echo "\n" . ($failed === 0 ? 'all checks passed' : "$failed check(s) FAILED") . "\n";
    echo "(log lines: " . count(\Doctrine\Migrations\AbstractMigration::$log) . ")\n";
    exit($failed === 0 ? 0 : 1);
}
