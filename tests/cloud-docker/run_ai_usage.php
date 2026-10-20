<?php
// The AI usage and limits screen on real databases: the figures from the usage table (worked out in this script from the dates, not by the screen's
// own code), who may open it, and the monthly allowance. INVENTED data only. Usage (DB_* set): php run_ai_usage.php
require __DIR__ . '/harness.php';

use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Usage\UsageReport;

wipe();
foreach (['aicore_usage'] as $t) { Seed::exec("DELETE FROM $t"); }
Seed::exec("DELETE FROM core_domain_configs");
$W = world('m', null);
$god = $W['god'];
$now = time();
$day = function (int $offset, string $time = '10:00:00') use ($now) { return date('Y-m-d', strtotime($offset . ' days', strtotime(date('Y-m-d', $now)))) . ' ' . $time; };
// [days ago (negative = in the past), plugin, tokens, tenant]
$rows = [
    [0, 'knowledgeassistant', 120, null], [0, 'courseassistant', 80, null], [-1, 'knowledgeassistant', 300, null], [-3, 'coursecreator', 500, null], [-3, 'admininsights', 40, null], [-10, 'knowledgeassistant', 1000, null],
    [-29, 'courseassistant', 70, null], [-30, 'courseassistant', 9999, null], [-45, 'knowledgeassistant', 5000, null],
    [0, 'knowledgeassistant', 60, 1], [-2, 'courseassistant', 25, 1], [-2, 'knowledgeassistant', 5, 2], [-40, 'knowledgeassistant', 777, 2],
];
foreach ($rows as $i => [$ago, $plugin, $tokens, $tenant]) {
    Seed::insert('aicore_usage', ['tenant_id' => $tenant, 'plugin' => $plugin, 'kind' => 'chat', 'tokens' => $tokens, 'created_at' => $day($ago, sprintf('%02d:%02d:00', 8 + $i % 10, $i))]);
}
// the setting rows the plugin manager creates when the plugin is installed (the platform's, and one a tenant made for itself)
Seed::exec("DELETE FROM core_setting WHERE param_name = 'knowledgeassistant_monthly_token_limit'");
$settingRow = ['param_name' => 'knowledgeassistant_monthly_token_limit', 'param_value' => '0', 'value_type' => 'int', 'max_size' => 10, 'pack' => 'KnowledgeAssistant', 'regroup' => 99, 'sequence' => 110];
Seed::insert('core_setting', $settingRow);
Seed::insert('core_domain_configs', ['orgId' => 1, 'title' => 'Acme Ltd', 'domain' => 'acme.example']);
// tenant 2 has no domain config: it is named by its number

// the answers, from the dates alone
$month = date('Y-m', $now);
$stamp = function (int $ago) use ($day) { return strtotime($day($ago)); };
$expect = function (callable $keep) use ($rows, $stamp) { $sum = 0; foreach ($rows as [$ago, $plugin, $tokens, $tenant]) { if ($keep($ago, $plugin, $tenant)) { $sum += $tokens; } } return $sum; };
$inMonth = function (int $ago) use ($stamp, $month) { return date('Y-m', $stamp($ago)) === $month; };
$report = new UsageReport();
$A = 'ai usage screen';

check($A, 'this month, for the platform: the sum of the platform rows whose date is in this month', function () use ($report, $now, $expect, $inMonth) {
    $want = $expect(function ($ago, $p, $t) use ($inMonth) { return $t === null && $inMonth($ago); });

    return $report->summary(null, $now)['used'] === $want ? true : $report->summary(null, $now)['used'] . " vs $want";
});
check($A, 'last month, for the platform', function () use ($report, $now, $rows, $stamp, $month) {
    $last = date('Y-m', strtotime('first day of last month', $now));
    $want = 0;
    foreach ($rows as [$ago, $p, $tokens, $t]) { if ($t === null && date('Y-m', $stamp($ago)) === $last) { $want += $tokens; } }

    return $report->summary(null, $now)['previous'] === $want ? true : $report->summary(null, $now)['previous'] . " vs $want";
});
check($A, "a tenant's month is its own rows only, and the platform's does not include it", function () use ($report, $now, $expect, $inMonth) {
    $t1 = $expect(function ($ago, $p, $t) use ($inMonth) { return $t === 1 && $inMonth($ago); });
    $plat = $expect(function ($ago, $p, $t) use ($inMonth) { return $t === null && $inMonth($ago); });

    return $report->summary(1, $now)['used'] === $t1 && $report->summary(null, $now)['used'] === $plat && $t1 > 0 ? true : json_encode([$report->summary(1, $now)['used'], $t1]);
});
check($A, 'by feature: each feature this month for the platform, biggest first, shares add up to about 100', function () use ($report, $now, $rows, $inMonth) {
    $want = [];
    foreach ($rows as [$ago, $p, $tokens, $t]) { if ($t === null && $inMonth($ago)) { $want[$p] = ($want[$p] ?? 0) + $tokens; } }
    arsort($want);
    $got = [];
    foreach ($report->byFeature(null, $now) as $f) { $got[$f['plugin']] = $f['tokens']; }
    $share = array_sum(array_column($report->byFeature(null, $now), 'share'));

    return $got === $want && abs($share - 100) <= 2 ? true : json_encode([$got, $want, $share]);
});
check($A, 'by day: 30 days, today last, each day the sum of the platform rows of that day, nothing from 30 days ago or more', function () use ($report, $now, $rows, $day) {
    $days = $report->byDay(null, $now);
    if (count($days) !== 30 || $days[29]['date'] !== substr($day(0), 0, 10) || $days[0]['date'] !== substr($day(-29), 0, 10)) { return json_encode([$days[0], $days[29]]); }
    $want = [];
    foreach ($rows as [$ago, $p, $tokens, $t]) { if ($t === null && $ago >= -29) { $want[substr($day($ago), 0, 10)] = ($want[substr($day($ago), 0, 10)] ?? 0) + $tokens; } }
    foreach ($days as $d) { if (($want[$d['date']] ?? 0) !== $d['tokens']) { return $d['date'] . ': ' . $d['tokens'] . ' vs ' . ($want[$d['date']] ?? 0); } }

    return true;
});
check($A, 'by tenant: named from the domain configuration, else by number; the platform is not a tenant', function () use ($report, $now, $rows, $inMonth) {
    $got = [];
    foreach ($report->tenants($now) as $t) { $got[$t['id']] = [$t['name'], $t['tokens']]; }
    $want = [];
    foreach ($rows as [$ago, $p, $tokens, $t]) { if ($t !== null && $inMonth($ago)) { $want[$t] = ($want[$t] ?? 0) + $tokens; } }
    $ok = isset($got[1]) && $got[1] === ['Acme Ltd', $want[1]] && (!isset($want[2]) || $got[2] === ['Tenant 2', $want[2]]) && !isset($got[0]);

    return $ok ? true : json_encode([$got, $want]);
});

// ---- over real HTTP: who may open it, and the allowance
$appPort = 18085;
$env = array_merge(getenv(), ['TEST_USER' => (string)$god, 'EVENT_LOG' => sys_get_temp_dir() . '/usage_audit.log']);
$server = proc_open(['php', '-S', "127.0.0.1:$appPort", __DIR__ . '/usage_app.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . "/usage_$appPort.log", 'w'], 2 => ['file', sys_get_temp_dir() . "/usage_$appPort.log", 'a']], $pipes, __DIR__, $env);
register_shutdown_function(function () use ($server) { proc_terminate($server); });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $appPort)) { break; } usleep(100000); }
@unlink(sys_get_temp_dir() . '/usage_audit.log');
function hit(string $path, array $cookies = [], ?array $post = null): array
{
    $ch = curl_init("http://127.0.0.1:18085$path");
    $headers = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_COOKIE => http_build_query($cookies, '', '; '), CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$headers) { $headers[] = trim($h); return strlen($h); }]);
    if ($post !== null) { curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]); }
    $body = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $loc = '';
    foreach ($headers as $h) { if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); } }

    return ['status' => $status, 'body' => $body, 'location' => $loc];
}
$limit = function () { return (int)(Seed::all("SELECT param_value FROM core_setting WHERE param_name = 'knowledgeassistant_monthly_token_limit'" . (Seed::has('core_setting', 'tenant_id') ? ' AND (tenant_id IS NULL OR tenant_id = 0)' : ''))[0]['param_value'] ?? -1); };
check($A, 'the super administrator of the platform sees the page with this month\'s figures', function () use ($report, $now, $expect, $inMonth) {
    $r = hit('/usage', ['level' => 'god']);
    $used = number_format($expect(function ($ago, $p, $t) use ($inMonth) { return $t === null && $inMonth($ago); }));

    return $r['status'] === 200 && strpos($r['body'], 'AI usage and limits') !== false && strpos($r['body'], $used) !== false && strpos($r['body'], 'Acme Ltd') !== false && strpos($r['body'], 'Usage by feature') !== false ? true : $r['status'] . ' ' . substr(strip_tags($r['body']), 0, 300);
});
check($A, 'the page shows tokens and counts only (no question or answer text can be there: the table has none)', function () {
    $cols = array_keys(Seed::columns('aicore_usage'));
    sort($cols);

    return $cols === ['created_at', 'id', 'kind', 'plugin', 'tenant_id', 'tokens'] ? true : json_encode($cols);
});
check($A, 'the super administrator can look at one tenant, which shows only that tenant', function () {
    $r = hit('/usage?tenant=1', ['level' => 'god']);

    return $r['status'] === 200 && strpos($r['body'], 'Acme Ltd') !== false && strpos($r['body'], 'By tenant') === false && strpos($r['body'], 'Monthly allowance') === false ? true : $r['status'] . ' ' . substr(strip_tags($r['body']), 0, 200);
});
check($A, 'an administrator who is not the super administrator is refused (403), and so is the god administrator of a tenant', function () {
    $a = hit('/usage', ['level' => 'admin']);
    $t = hit('/usage', ['level' => 'god', 'tenant' => 1]);
    $s = hit('/savelimit', ['level' => 'admin'], ['token' => 'tok', 'limit' => '1']);
    $u = hit('/savelimit', ['level' => 'god', 'tenant' => 1], ['token' => 'tok', 'limit' => '1']);

    return [$a['status'], $t['status'], $s['status'], $u['status']] === [403, 403, 403, 403] && strpos($a['body'], 'Tokens') === false && strpos($t['body'], 'Tokens') === false ? true : json_encode([$a['status'], $t['status'], $s['status'], $u['status']]);
});
check($A, 'saving the allowance: a wrong token, a bad number and a refused user change nothing', function () use ($limit) {
    $before = $limit();
    $bad = [hit('/savelimit', ['level' => 'god'], ['token' => 'wrong', 'limit' => '123']), hit('/savelimit', ['level' => 'god'], ['token' => 'tok', 'limit' => 'abc']), hit('/savelimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '-5']),
        hit('/savelimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '99999999999']), hit('/savelimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '1.5'])];

    return $limit() === $before && $bad[0]['status'] === 400 && $bad[1]['location'] !== '' && strpos($bad[1]['location'], 'msg=invalid') !== false && strpos($bad[2]['location'], 'msg=invalid') !== false && strpos($bad[3]['location'], 'msg=invalid') !== false && strpos($bad[4]['location'], 'msg=invalid') !== false ? true : json_encode([$before, $limit(), array_column($bad, 'status'), array_column($bad, 'location')]);
});
check($A, 'saving the allowance sets the platform setting, the page shows it, and the change is audited with the old and the new number only', function () use ($limit) {
    @unlink(sys_get_temp_dir() . '/usage_audit.log');
    $r = hit('/savelimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '5000']);
    $page = hit('/usage?tab=settings', ['level' => 'god']);
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/usage_audit.log');

    $event = json_decode(trim((string)strtok($log, "\n")), true);

    return $limit() === 5000 && strpos($r['location'], 'msg=saved') !== false && strpos($page['body'], 'value="5000"') !== false && $event && $event['event_type'] === 'aicore.limit_changed'
        && strpos($event['details'], '"0" → "5000"') !== false && strpos($log, '"tok"') === false ? true : json_encode([$limit(), $r['location'], substr($log, 0, 500)]);
});
check($A, "saving leaves a tenant's own setting row alone", function () use ($limit) {
    if (!Seed::has('core_setting', 'tenant_id')) { return ['note' => 'this database has no tenant column on the settings: nothing to check']; }
    $row = ['param_name' => 'knowledgeassistant_monthly_token_limit', 'param_value' => '77', 'value_type' => 'int', 'max_size' => 10, 'pack' => 'KnowledgeAssistant', 'regroup' => 99, 'sequence' => 110, 'tenant_id' => 1];
    Seed::insert('core_setting', $row);
    hit('/savelimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '6000']);
    $tenantRow = (int)Seed::all("SELECT param_value FROM core_setting WHERE param_name = 'knowledgeassistant_monthly_token_limit' AND tenant_id = 1")[0]['param_value'];
    $platformRows = Seed::all("SELECT param_value FROM core_setting WHERE param_name = 'knowledgeassistant_monthly_token_limit' AND (tenant_id IS NULL OR tenant_id = 0)");
    Seed::exec("DELETE FROM core_setting WHERE param_name = 'knowledgeassistant_monthly_token_limit' AND tenant_id = 1");

    return $tenantRow === 77 && count($platformRows) === 1 && (int)$platformRows[0]['param_value'] === 6000 ? true : json_encode([$tenantRow, $platformRows]);
});
check($A, 'saving the same number again is not audited a second time', function () {
    $before = count(array_filter(explode("\n", (string)file_get_contents(sys_get_temp_dir() . '/usage_audit.log'))));
    hit('/savelimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '6000']);
    $after = count(array_filter(explode("\n", (string)file_get_contents(sys_get_temp_dir() . '/usage_audit.log'))));

    return $after === $before && $before === 2 ? true : "$before -> $after audit lines";
});
check($A, 'zero means no limit: the page says so and the AI is not paused', function () use ($limit) {
    hit('/savelimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '0']);
    $page = hit('/usage', ['level' => 'god']);

    return $limit() === 0 && strpos($page['body'], 'No monthly limit set') !== false && strpos($page['body'], 'AI features are paused') === false ? true : $limit();
});
check($A, 'a limit below the use shows the pause on the page', function () use ($limit) {
    hit('/savelimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '1']);
    $page = hit('/usage', ['level' => 'god']);

    return strpos($page['body'], 'The monthly allowance has been used') !== false && strpos($page['body'], 'paused') !== false ? true : substr(strip_tags($page['body']), 0, 300);
});

// ---- how long unanswered learner questions are kept
$keep = function () { return (int)(Seed::all("SELECT param_value FROM core_setting WHERE param_name = 'knowledgeassistant_unanswered_days'" . (Seed::has('core_setting', 'tenant_id') ? ' AND (tenant_id IS NULL OR tenant_id = 0)' : ''))[0]['param_value'] ?? -1); };
Seed::exec("DELETE FROM core_setting WHERE param_name = 'knowledgeassistant_unanswered_days'");
Seed::insert('core_setting', ['param_name' => 'knowledgeassistant_unanswered_days', 'param_value' => '0', 'value_type' => 'int', 'max_size' => 3, 'pack' => 'KnowledgeAssistant', 'regroup' => 99, 'sequence' => 111]);
check($A, 'the days for unanswered questions start at 0 (nothing kept)', function () use ($keep) {
    return $keep() === 0 ? true : $keep();
});
check($A, 'an administrator who is not the super administrator, and the god administrator of a tenant, cannot change the days (403) and nothing changes', function () use ($keep) {
    $a = hit('/savekeep', ['level' => 'admin'], ['token' => 'tok', 'days' => '30']);
    $t = hit('/savekeep', ['level' => 'god', 'tenant' => 1], ['token' => 'tok', 'days' => '30']);

    return [$a['status'], $t['status']] === [403, 403] && $keep() === 0 ? true : json_encode([$a['status'], $t['status'], $keep()]);
});
check($A, 'a wrong token and a bad number (letters, negative, over 365, decimal, empty) change nothing', function () use ($keep) {
    $bad = [['token' => 'wrong', 'days' => '30'], ['token' => 'tok', 'days' => 'abc'], ['token' => 'tok', 'days' => '-1'], ['token' => 'tok', 'days' => '366'], ['token' => 'tok', 'days' => '1.5'], ['token' => 'tok', 'days' => '']];
    $out = [];
    foreach ($bad as $post) { $out[] = hit('/savekeep', ['level' => 'god'], $post); }
    $ok = $out[0]['status'] === 400;
    for ($i = 1; $i < count($out); $i++) { $ok = $ok && strpos($out[$i]['location'], 'msg=keepinvalid') !== false; }

    return $ok && $keep() === 0 ? true : json_encode([array_column($out, 'status'), array_column($out, 'location'), $keep()]);
});
check($A, 'the super administrator sets the days: the page shows them, the change is audited with the old and new number, and a tenant row is left alone', function () use ($keep) {
    @unlink(sys_get_temp_dir() . '/usage_audit.log');
    if (Seed::has('core_setting', 'tenant_id')) {
        Seed::exec("DELETE FROM core_setting WHERE param_name = 'knowledgeassistant_unanswered_days' AND tenant_id = 1");
        Seed::insert('core_setting', ['param_name' => 'knowledgeassistant_unanswered_days', 'param_value' => '7', 'value_type' => 'int', 'max_size' => 3, 'pack' => 'KnowledgeAssistant', 'regroup' => 99, 'sequence' => 111, 'tenant_id' => 1]);
    }
    $r = hit('/savekeep', ['level' => 'god'], ['token' => 'tok', 'days' => '30']);
    $page = hit('/usage?tab=settings', ['level' => 'god']);
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/usage_audit.log');
    $tenantRow = Seed::has('core_setting', 'tenant_id') ? (int)Seed::all("SELECT param_value FROM core_setting WHERE param_name = 'knowledgeassistant_unanswered_days' AND tenant_id = 1")[0]['param_value'] : 7;
    if (Seed::has('core_setting', 'tenant_id')) { Seed::exec("DELETE FROM core_setting WHERE param_name = 'knowledgeassistant_unanswered_days' AND tenant_id = 1"); }

    return $keep() === 30 && strpos($r['location'], 'msg=keepsaved') !== false && strpos($page['body'], 'name="days"') !== false && strpos($page['body'], 'value="30"') !== false && $tenantRow === 7
        && strpos($log, 'aicore.unanswered_days_changed') !== false && strpos((string)(json_decode(trim((string)strtok($log, "\n")), true)['details'] ?? ''), '"0" → "30"') !== false ? true : json_encode([$keep(), $r['location'], $tenantRow, substr($log, 0, 400)]);
});
check($A, 'setting 0 deletes what the platform kept, and keeps what a tenant kept', function () use ($keep) {
    Seed::exec('DELETE FROM aicore_unanswered');
    Seed::insert('aicore_unanswered', ['tenant_id' => null, 'plugin' => 'courseassistant', 'course_id' => 1, 'question_key' => sha1('a'), 'question' => 'A platform question', 'times' => 1, 'status' => 'open', 'first_seen' => date('Y-m-d H:i:s'), 'last_seen' => date('Y-m-d H:i:s')]);
    Seed::insert('aicore_unanswered', ['tenant_id' => 1, 'plugin' => 'courseassistant', 'course_id' => 1, 'question_key' => sha1('b'), 'question' => 'A tenant question', 'times' => 1, 'status' => 'open', 'first_seen' => date('Y-m-d H:i:s'), 'last_seen' => date('Y-m-d H:i:s')]);
    $r = hit('/savekeep', ['level' => 'god'], ['token' => 'tok', 'days' => '0']);
    $platform = (int)array_values(Seed::all('SELECT COUNT(*) FROM aicore_unanswered WHERE tenant_id IS NULL')[0])[0];
    $tenant = (int)array_values(Seed::all('SELECT COUNT(*) FROM aicore_unanswered WHERE tenant_id = 1')[0])[0];
    Seed::exec('DELETE FROM aicore_unanswered');

    return $keep() === 0 && $platform === 0 && $tenant === 1 ? true : json_encode([$keep(), $platform, $tenant]);
});

// ---- the allowance of each tenant is the platform's to set; money; the notices at 80% and 100%
use Plugin\KnowledgeAssistant\Core\Limit\AllowanceNotifier;
use Plugin\KnowledgeAssistant\Core\Limit\AllowancePolicy;
use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;
Seed::exec('DELETE FROM aicore_tenant_limits');
Seed::exec('DELETE FROM aicore_limit_notices');
Seed::insert('core_domain_configs', ['orgId' => 3, 'title' => 'Quiet Co', 'domain' => 'quiet.example']);
$limitOf = function (int $tenant): ?int { $r = Seed::all('SELECT token_limit FROM aicore_tenant_limits WHERE tenant_id = ' . $tenant); return $r ? (int)$r[0]['token_limit'] : null; };
$lastEvent = function (): array { $lines = array_values(array_filter(explode("\n", (string)@file_get_contents(sys_get_temp_dir() . '/usage_audit.log')))); return $lines ? (json_decode(end($lines), true) ?: []) : []; };
check($A, 'every tenant is listed, also one that used nothing, so that each can be given an allowance', function () use ($report, $now) {
    $got = array_column($report->tenants($now), null, 'id');

    return isset($got[3]) && $got[3]['tokens'] === 0 && $got[3]['name'] === 'Quiet Co' && $got[3]['source'] === 'own' && isset($got[1]) && isset($got[2]) ? true : json_encode(array_keys($got));
});
check($A, 'the super administrator sets the allowance of one tenant: the row is made, the page shows it, the tenant\'s percentage follows, and the change is audited', function () use ($limitOf, $report, $now, $lastEvent) {
    @unlink(sys_get_temp_dir() . '/usage_audit.log');
    $r = hit('/savetenantlimit', ['level' => 'god'], ['token' => 'tok', 'tenant' => '1', 'limit' => '500']);
    $page = hit('/usage?tab=settings', ['level' => 'god']);
    $one = array_column($report->tenants($now), null, 'id')[1];
    $ev = $lastEvent();

    return $r['status'] === 302 && strpos($r['location'], 'msg=tenantsaved') !== false && $limitOf(1) === 500 && $one['limit'] === 500 && $one['source'] === 'tenant' && $one['percent'] === (int)floor($one['tokens'] * 100 / 500) && strpos($page['body'], 'value="500"') !== false
        && ($ev['event_type'] ?? '') === 'aicore.tenant_limit_changed' && strpos((string)($ev['details'] ?? ''), '"default" → "500"') !== false && strpos((string)($ev['details'] ?? ''), 'Acme Ltd') !== false ? true : json_encode([$r['location'], $limitOf(1), $one, $ev]);
});
check($A, 'a tenant that does not exist, a bad number, a wrong token and anyone who is not the super administrator change nothing', function () use ($limitOf) {
    $before = Seed::all('SELECT COUNT(*) AS c FROM aicore_tenant_limits')[0]['c'];
    $out = [hit('/savetenantlimit', ['level' => 'god'], ['token' => 'tok', 'tenant' => '4242', 'limit' => '10']), hit('/savetenantlimit', ['level' => 'god'], ['token' => 'tok', 'tenant' => '1', 'limit' => 'abc']), hit('/savetenantlimit', ['level' => 'god'], ['token' => 'tok', 'tenant' => '1', 'limit' => '-5']),
        hit('/savetenantlimit', ['level' => 'god'], ['token' => 'tok', 'tenant' => '1', 'limit' => '99999999999999']), hit('/savetenantlimit', ['level' => 'god'], ['token' => 'wrong', 'tenant' => '1', 'limit' => '10']),
        hit('/savetenantlimit', ['level' => 'admin'], ['token' => 'tok', 'tenant' => '1', 'limit' => '10']), hit('/savetenantlimit', ['level' => 'god', 'tenant' => 1], ['token' => 'tok', 'tenant' => '1', 'limit' => '10']), hit('/savedefaulttenantlimit', ['level' => 'admin'], ['token' => 'tok', 'limit' => '10'])];
    $after = Seed::all('SELECT COUNT(*) AS c FROM aicore_tenant_limits')[0]['c'];

    return array_column($out, 'status') === [302, 302, 302, 302, 400, 403, 403, 403] && strpos($out[0]['location'], 'tenantinvalid') !== false && strpos($out[2]['location'], 'tenantinvalid') !== false && $before === $after && $limitOf(1) === 500 ? true : json_encode([array_column($out, 'status'), $before, $after]);
});
check($A, 'the default allowance of the tenants: tenants without their own follow it, a tenant with its own does not', function () use ($report, $now) {
    $r = hit('/savedefaulttenantlimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '300']);
    $got = array_column($report->tenants($now), null, 'id');

    return strpos($r['location'], 'defaultsaved') !== false && $got[3]['limit'] === 300 && $got[3]['source'] === 'default' && $got[2]['limit'] === 300 && $got[1]['limit'] === 500 && $got[1]['source'] === 'tenant' ? true : json_encode($got);
});
check($A, 'the meter stops a tenant at the allowance the platform set, a tenant cannot raise its own, and one tenant using its allowance does not stop another', function () {
    $meter = new UsageMeter();
    set_tenant(3);
    // the tenant writes a huge allowance in its own settings: it no longer counts
    $GLOBALS['framework']['knowledgeassistant_monthly_token_limit'] = '999999999';
    Seed::exec('DELETE FROM aicore_usage WHERE tenant_id = 3');
    $meter->record('courseassistant', 'chat', 299);
    $meter->assertWithinLimit();
    $meter->record('courseassistant', 'chat', 2);
    $blocked = false;
    try { $meter->assertWithinLimit(); } catch (Plugin\KnowledgeAssistant\Core\Ai\AiException $e) { $blocked = true; }
    set_tenant(2);
    $other = true;
    try { $meter->assertWithinLimit(); } catch (Plugin\KnowledgeAssistant\Core\Ai\AiException $e) { $other = false; }
    set_tenant(null);
    unset($GLOBALS['framework']['knowledgeassistant_monthly_token_limit']);

    return $blocked && $other ? true : json_encode([$blocked, $other]);
});
check($A, 'the notices: passing 80% and then 100% tells once each (audit event, e-mail to the addresses set, never twice in a month)', function () {
    Seed::exec('DELETE FROM aicore_usage WHERE tenant_id = 3');
    Seed::exec('DELETE FROM aicore_limit_notices');
    $sent = [];
    $events = [];
    AllowanceNotifier::$mailer = function (array $to, string $subject, string $body) use (&$sent) { $sent[] = [$to, $subject, $body]; };
    Plugin\KnowledgeAssistant\Core\Audit\AiAudit::$sink = function (string $action, array $event) use (&$events) { $events[] = $event['event_type']; };
    $GLOBALS['framework']['knowledgeassistant_alert_email'] = 'boss@example.com';
    $meter = new UsageMeter();
    set_tenant(3);
    $meter->record('courseassistant', 'chat', 200);
    $none = count($sent) + count($events);
    $meter->record('courseassistant', 'chat', 50);
    $meter->record('courseassistant', 'chat', 10);
    $meter->record('courseassistant', 'chat', 50);
    $meter->record('courseassistant', 'chat', 5);
    set_tenant(null);
    AllowanceNotifier::$mailer = null;
    Plugin\KnowledgeAssistant\Core\Audit\AiAudit::$sink = null;
    unset($GLOBALS['framework']['knowledgeassistant_alert_email']);
    $rows = Seed::all('SELECT level FROM aicore_limit_notices WHERE tenant_id = 3 ORDER BY level');

    return $none === 0 && $events === ['aicore.allowance_warning', 'aicore.allowance_reached'] && count($sent) === 2 && $sent[0][0] === ['boss@example.com'] && strpos($sent[0][1], 'Quiet Co') !== false && strpos($sent[1][1], 'AI paused') !== false && array_column($rows, 'level') == [80, 100] ? true : json_encode([$none, $events, count($sent), $rows]);
});
check($A, 'clearing an allowance (empty) takes the row away, and clearing the default takes the tenants back to their own settings', function () use ($limitOf, $report, $now) {
    hit('/savetenantlimit', ['level' => 'god'], ['token' => 'tok', 'tenant' => '1', 'limit' => '']);
    hit('/savedefaulttenantlimit', ['level' => 'god'], ['token' => 'tok', 'limit' => '']);
    $got = array_column($report->tenants($now), null, 'id');

    return $limitOf(1) === null && $limitOf(0) === null && $got[1]['source'] === 'own' && $got[3]['source'] === 'own' ? true : json_encode($got);
});
check($A, 'prices: with none set the page shows no money; with prices it shows an estimate that is tokens times the price, per kind, and the change is audited with no address', function () use ($report, $now, $lastEvent) {
    Seed::exec("DELETE FROM core_setting WHERE param_name IN ('knowledgeassistant_price_chat', 'knowledgeassistant_price_image', 'knowledgeassistant_price_embedding', 'knowledgeassistant_currency', 'knowledgeassistant_alert_email')");
    foreach (['knowledgeassistant_price_chat' => '', 'knowledgeassistant_price_image' => '', 'knowledgeassistant_price_embedding' => '', 'knowledgeassistant_currency' => '$', 'knowledgeassistant_alert_email' => ''] as $name => $value) {
        Seed::insert('core_setting', ['param_name' => $name, 'param_value' => $value, 'value_type' => 'string', 'max_size' => 255, 'pack' => 'KnowledgeAssistant', 'regroup' => 99, 'sequence' => 300]);
    }
    Seed::exec("DELETE FROM aicore_usage WHERE tenant_id IS NULL AND kind <> 'chat'");
    Seed::insert('aicore_usage', ['tenant_id' => null, 'plugin' => 'coursecreator', 'kind' => 'image', 'tokens' => 100000, 'created_at' => date('Y-m-d H:i:s')]);
    $before = hit('/usage', ['level' => 'god']);
    @unlink(sys_get_temp_dir() . '/usage_audit.log');
    $r = hit('/savecost', ['level' => 'god'], ['token' => 'tok', 'price_chat' => '2', 'price_image' => '40,5', 'price_embedding' => '', 'currency' => '€', 'alert_email' => 'a@example.com, b@example.com']);
    $page = hit('/usage', ['level' => 'god']);
    $settingsPage = hit('/usage?tab=settings', ['level' => 'god']);
    $summary = $report->summary(null, $now);
    $chat = (int)Seed::all("SELECT SUM(tokens) AS t FROM aicore_usage WHERE tenant_id IS NULL AND kind = 'chat' AND created_at >= '" . date('Y-m-01 00:00:00', $now) . "'")[0]['t'];
    $want = round($chat * 2 / 1000000 + 100000 * 40.5 / 1000000, 4);
    $ev = $lastEvent();

    return strpos($before['body'], '≈') === false && strpos($r['location'], 'costsaved') !== false && abs($summary['cost'] - $want) < 0.0001 && strpos($page['body'], '≈ €') !== false && strpos($settingsPage['body'], 'value="a@example.com, b@example.com"') !== false
        && ($ev['event_type'] ?? '') === 'aicore.cost_settings_changed' && strpos((string)($ev['details'] ?? ''), 'example.com') === false && strpos((string)($ev['details'] ?? ''), 'Alert addresses: 2') !== false ? true : json_encode([$summary['cost'], $want, $ev]);
});
check($A, 'prices: a negative or text price, a long symbol, a bad address, six addresses and a wrong token are refused and change nothing', function () {
    $good = ['token' => 'tok', 'price_chat' => '2', 'price_image' => '40', 'price_embedding' => '', 'currency' => '€', 'alert_email' => 'a@example.com'];
    $bads = [['price_chat' => '-1'], ['price_chat' => 'free'], ['price_image' => '1000000'], ['currency' => 'EURO!'], ['currency' => "a'b"], ['alert_email' => 'not-an-address'], ['alert_email' => 'a@x.com,b@x.com,c@x.com,d@x.com,e@x.com,f@x.com']];
    $out = [];
    foreach ($bads as $bad) { $out[] = hit('/savecost', ['level' => 'god'], $bad + $good); }
    $wrong = hit('/savecost', ['level' => 'god'], ['token' => 'wrong'] + $good);
    $value = Seed::all("SELECT param_value FROM core_setting WHERE param_name = 'knowledgeassistant_price_chat'")[0]['param_value'];
    $ok = true;
    foreach ($out as $r) { $ok = $ok && strpos($r['location'], 'costinvalid') !== false; }

    return $ok && $wrong['status'] === 400 && $value === '2' ? true : json_encode([array_column($out, 'location'), $wrong['status'], $value]);
});
check($A, 'the Settings tab saves everything with one button: allowance, default, tenant, prices, alerts and days, each change audited, nothing else touched', function () use ($limit, $keep, $limitOf) {
    @unlink(sys_get_temp_dir() . '/usage_audit.log');
    $post = ['token' => 'tok', 'limit' => '7000', 'default_limit' => '', 'tenant_limit' => ['1' => '800'], 'days' => '15', 'price_chat' => '3', 'price_image' => '', 'price_embedding' => '', 'currency' => '€', 'alert_email' => 'x@example.com'];
    $r = hit('/savesettings', ['level' => 'god'], $post);
    $page = hit('/usage?tab=settings', ['level' => 'god']);
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/usage_audit.log');
    $events = [];
    foreach (array_filter(explode("\n", $log)) as $line) { $e = json_decode($line, true); if ($e) { $events[] = $e['event_type']; } }
    sort($events);
    $want = ['aicore.cost_settings_changed', 'aicore.limit_changed', 'aicore.tenant_limit_changed', 'aicore.unanswered_days_changed'];

    return $limit() === 7000 && $keep() === 15 && $limitOf(1) === 800 && strpos($r['location'], 'tab=settings&msg=allsaved') !== false && strpos($page['body'], 'value="7000"') !== false && strpos($page['body'], 'name="tenant_limit[1]"') !== false
        && count(array_intersect($want, $events)) === 4 && strpos($log, 'x@example.com') === false ? true : json_encode([$limit(), $keep(), $limitOf(1), $r['location'], $events]);
});
check($A, 'the Settings tab: one wrong value saves nothing at all, and a wrong token or a refused user change nothing', function () use ($limit, $keep, $limitOf) {
    $good = ['token' => 'tok', 'limit' => '1234', 'default_limit' => '', 'tenant_limit' => ['1' => '900'], 'days' => '20', 'price_chat' => '4', 'price_image' => '', 'price_embedding' => '', 'currency' => '$', 'alert_email' => ''];
    $bads = ['limit' => 'abc', 'days' => '400', 'default_limit' => '1.5', 'price_chat' => 'free', 'currency' => 'EURO!', 'alert_email' => 'nobody'];
    $out = [];
    foreach ($bads as $field => $value) { $out[] = hit('/savesettings', ['level' => 'god'], [$field => $value] + $good); }
    $out[] = hit('/savesettings', ['level' => 'god'], ['tenant_limit' => ['4242' => '10']] + $good);
    $wrong = hit('/savesettings', ['level' => 'god'], ['token' => 'wrong'] + $good);
    $refused = hit('/savesettings', ['level' => 'admin'], $good);
    $ok = true;
    foreach ($out as $r) { $ok = $ok && strpos($r['location'], 'invalid') !== false && strpos($r['location'], 'tab=settings') !== false; }

    return $ok && $wrong['status'] === 400 && $refused['status'] === 403 && $limit() === 7000 && $keep() === 15 && $limitOf(1) === 800 ? true : json_encode([array_column($out, 'location'), $wrong['status'], $refused['status'], $limit(), $keep(), $limitOf(1)]);
});
check($A, 'a month in the past counts only its own days, and the page names it', function () {
    Seed::exec("DELETE FROM aicore_usage WHERE plugin = 'pastmonthcheck'");
    $past = date('Y-m-15 12:00:00', strtotime('first day of last month'));
    Seed::insert('aicore_usage', ['tenant_id' => null, 'plugin' => 'pastmonthcheck', 'kind' => 'chat', 'tokens' => 4321, 'created_at' => $past]);
    $key = date('Y-m', strtotime('first day of last month'));
    $last = hit('/usage?month=' . $key, ['level' => 'god']);
    $now = hit('/usage', ['level' => 'god']);
    Seed::exec("DELETE FROM aicore_usage WHERE plugin = 'pastmonthcheck'");

    return strpos($last['body'], '4,321') !== false && strpos($last['body'], date('F Y', strtotime('first day of last month'))) !== false && strpos($now['body'], 'pastmonthcheck') === false ? true : substr(strip_tags($last['body']), 0, 300);
});
proc_terminate($server);
finish(__DIR__ . '/out/ai_usage_' . getDatabaseDriver() . '.json');
