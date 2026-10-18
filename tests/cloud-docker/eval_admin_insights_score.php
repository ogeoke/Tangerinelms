<?php
// Scores the answers models gave to the labelled set (see eval_admin_insights_prompts.php) the way the plugin would read them (Planner::parse): was the right
// report chosen, and were the options right. Usage: [EVAL_FROM=n] [EVAL_TO=n] php eval_admin_insights_score.php <model name> <answers file>...   (each file: [{"id":1,"reply":"..."}, ...])
require __DIR__ . '/bootstrap.php';
spl_autoload_register(static function (string $class): void {
    if (preg_match('/^Plugin\\\\([A-Za-z]+)\\\\(.+)$/', $class, $m)) {
        $file = _base_ . '/plugins/' . $m[1] . '/src/' . str_replace('\\', '/', $m[2]) . '.php';
        if (is_file($file)) { require_once $file; }
    }
});
use Plugin\AdminInsights\Plan\Planner;
$model = $argv[1];
$cases = [];
foreach (json_decode(file_get_contents(__DIR__ . '/eval/admin_insights_eval_set.json'), true) as $c) { $cases[$c['id']] = $c; }
$only = getenv('EVAL_FROM') ? (int)getenv('EVAL_FROM') : 0;   // score only the cases from this number on (the second, harder set)
$upTo = getenv('EVAL_TO') ? (int)getenv('EVAL_TO') : PHP_INT_MAX;   // ... and up to this one (the first, plainer set is 1 to 84)
$answers = [];
foreach (array_slice($argv, 2) as $file) { foreach (json_decode(file_get_contents($file), true) ?: [] as $a) { $answers[(int)$a['id']] = (string)$a['reply']; } }
$norm = function (?string $s): string { return preg_replace('/[^a-z0-9]+/', ' ', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$s))); };
$stats = []; $wrongRun = 0; $declined = 0; $misses = []; $confusion = []; $missing = 0; $unreadable = 0;
foreach ($cases as $id => $c) {
    if ($id < $only || $id > $upTo) { continue; }
    if (!isset($answers[$id])) { $missing++; continue; }
    $p = Planner::parse($answers[$id]);
    if ($p['report'] === null && strpos($answers[$id], '{') === false) { $unreadable++; }
    $got = $p['report'] ?? 'none';
    $okReport = $got === $c['report'] || in_array($got, $c['accept'], true);
    $okOptions = null;
    if ($okReport && $got === $c['report'] && $got !== 'none') {
        $okOptions = true;
        $why = [];
        if ($c['course'] === null ? $p['course'] !== null : ($p['course'] === null || strpos($norm($p['course']), $norm($c['course'])) === false && strpos($norm($c['course']), $norm($p['course'])) === false)) { $okOptions = false; $why[] = 'course ' . json_encode($p['course']) . ' expected ' . json_encode($c['course']); }
        if (isset($c['days_ok']) ? !in_array($p['days'], $c['days_ok'], true) : ($c['days'] === null ? $p['days'] !== null : $p['days'] !== $c['days'])) { $okOptions = false; $why[] = 'days ' . json_encode($p['days']) . ' expected ' . json_encode($c['days']); }
        if (isset($c['period_ok']) ? !in_array($p['period'], $c['period_ok'], true) : ($c['period'] === null ? $p['period'] !== null : $p['period'] !== $c['period'])) { $okOptions = false; $why[] = 'period ' . json_encode($p['period']) . ' expected ' . json_encode($c['period']); }
    }
    $s = &$stats[$c['cat']];
    $s['n'] = ($s['n'] ?? 0) + 1;
    $s['report'] = ($s['report'] ?? 0) + ($okReport ? 1 : 0);
    $s['exact'] = ($s['exact'] ?? 0) + ($okReport && $okOptions !== false ? 1 : 0);
    unset($s);
    if (!$okReport) { if ($got !== 'none') { $wrongRun++; } else { $declined++; } $confusion[$c['report'] . ' -> ' . $got] = ($confusion[$c['report'] . ' -> ' . $got] ?? 0) + 1; $misses[] = "#$id [{$c['cat']}] {$c['q']}\n      expected {$c['report']}" . ($c['accept'] ? ' (or ' . implode('/', $c['accept']) . ')' : '') . ", got $got :: " . substr(preg_replace('/\s+/', ' ', $answers[$id]), 0, 140); }
    elseif ($okOptions === false) { $misses[] = "#$id [{$c['cat']}] {$c['q']}\n      right report ($got), wrong options: " . implode('; ', $why); }
}
$tot = ['n' => 0, 'report' => 0, 'exact' => 0];
printf("%s\n%-16s %4s %8s %8s\n", $model, 'category', 'n', 'report', 'exact');
foreach ($stats as $cat => $s) { printf("%-16s %4d %7.0f%% %7.0f%%\n", $cat, $s['n'], 100 * $s['report'] / $s['n'], 100 * $s['exact'] / $s['n']); foreach ($tot as $k => $_) { $tot[$k] += $s[$k]; } }
printf("%-16s %4d %7.0f%% %7.0f%%\n", 'ALL', $tot['n'], 100 * $tot['report'] / max(1, $tot['n']), 100 * $tot['exact'] / max(1, $tot['n']));
echo "counts: right report {$tot['report']} of {$tot['n']}, right report and options {$tot['exact']} of {$tot['n']}\n";
echo "a different report was run than the right one (or one where none was right): $wrongRun; the model declined (none) where a report fitted: $declined\n";
echo "missing answers: $missing, replies with no JSON at all: $unreadable\n";
if ($confusion) { arsort($confusion); echo "wrong reports: " . json_encode($confusion) . "\n"; }
echo "\n" . implode("\n", $misses) . "\n";
