<?php
// Many AI calls at the same moment: the running total must equal the sum of the detail rows (no call lost, none counted twice).
// INVENTED rows only. Usage (DB_* set): php load_ai_concurrent.php [workers] [callsEach]
require __DIR__ . '/harness.php';

use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;

if (($argv[1] ?? '') === 'worker') {
    $meter = new UsageMeter();
    for ($i = 0; $i < (int)$argv[2]; $i++) { $meter->record('courseassistant', 'chat', 7); }
    exit(0);
}
$workers = (int)($argv[1] ?? 8);
$each = (int)($argv[2] ?? 250);
wipe();
Seed::exec('DELETE FROM aicore_usage'); Seed::exec('DELETE FROM aicore_usage_month');
$t = microtime(true);
$procs = [];
for ($w = 0; $w < $workers; $w++) {
    $procs[] = proc_open([PHP_BINARY, __FILE__, 'worker', (string)$each], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
}
foreach ($procs as $p) { proc_close($p); }
$secs = microtime(true) - $t;
$sum = (int)Seed::all('SELECT SUM(tokens) AS s FROM aicore_usage')[0]['s'];
$count = (int)Seed::all('SELECT COUNT(*) AS c FROM aicore_usage')[0]['c'];
$total = (int)Seed::all('SELECT SUM(tokens) AS s FROM aicore_usage_month')[0]['s'];
$expect = $workers * $each * 7;
printf("%s: %d workers x %d calls in %.1fs (%.0f calls/s); rows %d, detail sum %d, running total %d, expected %d => %s\n", getDatabaseDriver(), $workers, $each, $secs, $workers * $each / $secs, $count, $sum, $total, $expect,
    ($sum === $expect && $total === $expect && $count === $workers * $each) ? 'EXACT' : 'MISMATCH');
