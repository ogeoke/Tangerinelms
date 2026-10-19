<?php
// Load test of the AI spending meter on real databases: how long does one AI call's bookkeeping take (limit check + recording) when a
// site has already made many calls this month? INVENTED rows only. Usage (DB_* set): php load_ai_usage.php [maxRows]
require __DIR__ . '/harness.php';

use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;

wipe();
Seed::exec("DELETE FROM aicore_usage"); Seed::exec("DELETE FROM aicore_usage_month");
Seed::exec("DELETE FROM core_setting WHERE param_name = 'knowledgeassistant_monthly_token_limit'");
Seed::insert('core_setting', ['param_name' => 'knowledgeassistant_monthly_token_limit', 'param_value' => '999999999', 'value_type' => 'int', 'max_size' => 12, 'pack' => 'KnowledgeAssistant', 'regroup' => 99, 'sequence' => 110]);
$max = (int)($argv[1] ?? 3000000);
$mssql = Seed::mssql();
$meter = new UsageMeter();
$have = 0;

/** adds $n rows dated this month for the platform, in one statement */
$grow = function (int $n) use ($mssql, &$have) {
    $stamp = date('Y-m-02 10:00:00');
    if ($mssql) {
        Seed::exec("INSERT INTO aicore_usage (tenant_id, plugin, kind, tokens, created_at) SELECT TOP ($n) NULL, 'courseassistant', 'chat', 50, '$stamp' FROM sys.all_objects a CROSS JOIN sys.all_objects b CROSS JOIN sys.all_objects c");
    } else {
        Seed::exec('SET SESSION cte_max_recursion_depth = ' . ($n + 10));
        Seed::exec("INSERT INTO aicore_usage (tenant_id, plugin, kind, tokens, created_at) WITH RECURSIVE s(i) AS (SELECT 1 UNION ALL SELECT i+1 FROM s WHERE i < $n) SELECT NULL, 'courseassistant', 'chat', 50, '$stamp' FROM s");
    }
    $have += $n;
    Seed::exec('DELETE FROM aicore_usage_month');   // rows were added behind the meter, so it works the total out again once
};
$time = function (callable $f, int $times = 20): float {
    $t = microtime(true);
    for ($i = 0; $i < $times; $i++) { $f(); }
    return (microtime(true) - $t) / $times * 1000;
};
echo getDatabaseDriver() . "\n";
foreach ([0, 10000, 100000, 1000000, 3000000] as $target) {
    if ($target > $max) { break; }
    if ($target > $have) { $grow($target - $have); }
    $check = $time(fn() => $meter->assertWithinLimit());
    $rec = $time(fn() => $meter->record('courseassistant', 'chat', 10));
    printf("%9d rows this month: limit check %.1f ms, record %.1f ms\n", $have, $check, $rec);
}
