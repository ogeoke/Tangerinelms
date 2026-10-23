<?php
// Small database helper for entrypoint.sh (no mysql program needed in the image).
//   php demo/db.php wait            waits until the database answers (exit 1 after two minutes)
//   php demo/db.php built 3         exit 0 when the demo was already built by build version 3
//   php demo/db.php reset           empties the database
//   php demo/db.php mark 3          records that the demo was built by build version 3
//   php demo/db.php file x.sql      runs the statements of a file
// Reads DB_HOST (host:port), DB_USER, DB_PASS, DB_NAME from the environment.
mysqli_report(MYSQLI_REPORT_OFF);
[$host, $port] = array_pad(explode(':', (string)getenv('DB_HOST'), 2), 2, '3306');
$connect = static function () use ($host, $port) {
    return @new mysqli($host, (string)getenv('DB_USER'), (string)getenv('DB_PASS'), (string)getenv('DB_NAME'), (int)$port);
};
$mode = $argv[1] ?? '';
if ($mode === 'wait') {
    for ($i = 0; $i < 60; $i++) {
        $db = $connect();
        if (!$db->connect_errno) {
            exit(0);
        }
        sleep(2);
    }
    fwrite(STDERR, "The database does not answer: " . $db->connect_error . "\n");
    exit(1);
}
$db = $connect();
if ($db->connect_errno) {
    fwrite(STDERR, "The database does not answer: " . $db->connect_error . "\n");
    exit(1);
}
$db->set_charset('utf8mb4');
switch ($mode) {
    case 'built':
        // built with this version of the build steps? (a changed build version rebuilds the demo on the next start)
        $r = $db->query("SELECT 1 FROM demo_ready WHERE build = '" . $db->real_escape_string((string)($argv[2] ?? '')) . "' LIMIT 1");
        exit($r && $r->num_rows > 0 ? 0 : 1);
    case 'reset':
        $db->query('SET FOREIGN_KEY_CHECKS=0');
        $tables = $db->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()");
        while ($tables && ($t = $tables->fetch_row())) {
            $db->query('DROP TABLE IF EXISTS `' . $t[0] . '`');
        }
        $db->query("ALTER DATABASE `" . $db->real_escape_string((string)getenv('DB_NAME')) . "` CHARACTER SET utf8mb4");
        exit(0);
    case 'mark':
        $db->query("DROP TABLE IF EXISTS demo_ready");
        $db->query("CREATE TABLE demo_ready (build VARCHAR(20) NOT NULL, built_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
        $db->query("INSERT INTO demo_ready (build) VALUES ('" . $db->real_escape_string((string)($argv[2] ?? '')) . "')");
        exit(0);
    case 'file':
        $failed = 0;
        // a file saved with Windows line endings (Git does that on Windows) is read the same: statements end with a semicolon and a line break, whichever kind
        foreach (array_filter(array_map('trim', explode(";\n", str_replace(["\r\n", "\r"], "\n", file_get_contents($argv[2]))))) as $sql) {
            if (!$db->query($sql)) {
                $failed++;
                fwrite(STDERR, "SQL failed: " . $db->error . "\n");
            }
        }
        exit($failed ? 1 : 0);
}
fwrite(STDERR, "unknown mode\n");
exit(2);
