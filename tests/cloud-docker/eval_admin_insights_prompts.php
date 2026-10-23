<?php
// Admin Insights: how well does a language model pick the right report? This writes what a model is given (the plugin's own instructions, today's date fixed,
// and each question of the labelled set, one chunk per file) so that models can be run on them. INVENTED questions only; no learner data is involved.
// Usage: php eval_admin_insights_prompts.php <out dir> [chunks] [first case number]
require __DIR__ . '/bootstrap.php';
spl_autoload_register(static function (string $class): void {
    if (preg_match('/^Plugin\\\\([A-Za-z]+)\\\\(.+)$/', $class, $m)) {
        $file = _base_ . '/plugins/' . $m[1] . '/src/' . str_replace('\\', '/', $m[2]) . '.php';
        if (is_file($file)) { require_once $file; }
    }
});
$out = rtrim($argv[1] ?? '/tmp/ai_eval', '/');
$chunks = (int)($argv[2] ?? 4);
@mkdir($out, 0775, true);
$cases = json_decode(file_get_contents(__DIR__ . '/eval/admin_insights_eval_set.json'), true);
$from = (int)($argv[3] ?? 1);   // only the cases from this number on
$cases = array_values(array_filter($cases, function ($c) use ($from) { return $c['id'] >= $from; }));
file_put_contents($out . '/system.txt', Plugin\AdminInsights\Plan\Planner::instructions('2026-10-18'));
$per = (int)ceil(count($cases) / $chunks);
foreach (array_chunk($cases, $per) as $i => $part) {
    file_put_contents($out . '/questions_' . ($from > 1 ? 'hard_' : '') . ($i + 1) . '.json', json_encode(array_map(function ($c) { return ['id' => $c['id'], 'question' => $c['q']]; }, $part), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}
echo count($cases) . " questions in " . ceil(count($cases) / $per) . " files in $out\n";
