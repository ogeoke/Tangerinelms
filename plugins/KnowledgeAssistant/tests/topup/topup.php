<?php
// Usage: php plugins/KnowledgeAssistant/tests/topup/topup.php
// The token top-ups, against a small database in memory (no LMS, no browser, no Paystack): the price bundles, the requests and the rule that a paid request adds its
// tokens once, the credit that carries over and is spent only above the monthly allowance, the check of a Paystack payment, and the alerts at 70, 80, 90 and 100%.

define('IN_TANGERINE365', 1);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['affected'] = 0;
$GLOBALS['now'] = '2026-10-25 10:00:00';
foreach ([
    'CREATE TABLE aicore_token_tiers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, tokens INTEGER, price REAL, currency TEXT, active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
    'CREATE TABLE aicore_topups (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER, tier_id INTEGER, tier_name TEXT, tokens INTEGER, price REAL, currency TEXT, method TEXT, status TEXT DEFAULT \'pending\', reference TEXT UNIQUE, provider_ref TEXT, po_number TEXT, note TEXT, requested_by INTEGER, requested_at TEXT DEFAULT CURRENT_TIMESTAMP, paid_at TEXT, decided_by INTEGER, decided_at TEXT)',
    'CREATE TABLE aicore_token_credit (tenant_id INTEGER PRIMARY KEY, balance INTEGER DEFAULT 0, purchased INTEGER DEFAULT 0, updated_at TEXT)',
    'CREATE TABLE aicore_usage (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER, plugin TEXT, kind TEXT, tokens INTEGER, created_at TEXT)',
    'CREATE TABLE aicore_usage_month (tenant_id INTEGER, month_key TEXT, tokens INTEGER DEFAULT 0, PRIMARY KEY (tenant_id, month_key))',
    'CREATE TABLE aicore_tenant_limits (tenant_id INTEGER PRIMARY KEY, token_limit INTEGER, updated_at TEXT)',
    'CREATE TABLE aicore_limit_notices (tenant_id INTEGER, month_key TEXT, level INTEGER, notified_at TEXT, PRIMARY KEY (tenant_id, month_key, level))',
    'CREATE TABLE core_subscription_payment_settings (paystack_enabled INTEGER, paystack_public_key TEXT, paystack_secret_key TEXT, currency_code TEXT)',
] as $sql) {
    $pdo->exec($sql);
}

function sql_query($sql)
{
    $sql = str_replace(['%adm_', '%lms_'], ['core_', 'learning_'], $sql);
    $sql = preg_replace('/ON DUPLICATE KEY UPDATE tokens = tokens \+ (\d+)/', 'ON CONFLICT(tenant_id, month_key) DO UPDATE SET tokens = tokens + $1', $sql);
    $sql = str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql);
    if (preg_match('/^\s*SELECT/i', $sql)) {
        return $GLOBALS['pdo']->query($sql);
    }
    $GLOBALS['affected'] = $GLOBALS['pdo']->exec($sql);

    return true;
}
function sql_fetch_assoc($result) { return $result->fetch(PDO::FETCH_ASSOC); }
function sql_affected_rows() { return $GLOBALS['affected']; }
function sql_escape_string($s) { return str_replace("'", "''", (string)$s); }
function sql_get_current_date() { return "'" . $GLOBALS['now'] . "'"; }
function sql_get_limit($n, $offset = 0, $x = true) { return ' LIMIT ' . (int)$n . ' OFFSET ' . (int)$offset; }
function getDatabaseDriver() { return 'mysqli'; }
function isCloudInstance() { return false; }
function getCurrentTenantId() { return null; }

$stub = sys_get_temp_dir() . '/topup_test_' . getmypid();
@mkdir($stub, 0777, true);
file_put_contents($stub . '/get.php', '<?php namespace Tangerine365\lib; class Get { public static $settings = []; public static function sett($k, $d = null) { return array_key_exists($k, self::$settings) ? self::$settings[$k] : $d; } }');
require_once $stub . '/get.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\KnowledgeAssistant\\Core\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../../src/Core/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

use Plugin\KnowledgeAssistant\Core\Limit\AllowanceNotifier;
use Plugin\KnowledgeAssistant\Core\Topup\PaystackGateway;
use Plugin\KnowledgeAssistant\Core\Topup\TokenCredit;
use Plugin\KnowledgeAssistant\Core\Topup\TokenTiers;
use Plugin\KnowledgeAssistant\Core\Topup\Topups;
use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;

$passed = 0;
$failed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        ++$passed;
    } else {
        ++$failed;
        echo "FAIL: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}
function fails(callable $fn): string
{
    try {
        $fn();
    } catch (\InvalidArgumentException $e) {
        return $e->getMessage();
    }

    return '';
}

// ---- the bundles
$tiers = new TokenTiers();
$a = $tiers->save(null, '  Starter  ', '1,000,000', '5000', 'ngn', true, 2);
$b = $tiers->save(null, 'Growth', '5000000', '20000.50', 'NGN', true, 1);
$c = $tiers->save(null, 'Hidden', '2000000', '9000', 'NGN', false, 3);
$all = $tiers->all();
check('tiers: made, named without the spaces, the currency in capitals, sorted by their order', count($all) === 3 && $all[0]['name'] === 'Growth' && $all[1]['name'] === 'Starter' && $all[1]['currency'] === 'NGN' && $all[1]['tokens'] === 1000000 && $all[0]['price'] === 20000.5);
check('tiers: the clients see only the active ones', count($tiers->all(true)) === 2 && $tiers->find($c)['active'] === false);
check('tiers: a name is needed', fails(function () use ($tiers) { $tiers->save(null, '', '1000000', '10', 'NGN', true, 0); }) !== '');
check('tiers: the tokens must be a whole number from 1,000', fails(function () use ($tiers) { $tiers->save(null, 'X', '999', '10', 'NGN', true, 0); }) !== '' && fails(function () use ($tiers) { $tiers->save(null, 'X', '12.5', '10', 'NGN', true, 0); }) !== '');
check('tiers: the price must be above zero with at most two decimals', fails(function () use ($tiers) { $tiers->save(null, 'X', '1000000', '0', 'NGN', true, 0); }) !== '' && fails(function () use ($tiers) { $tiers->save(null, 'X', '1000000', '1.234', 'NGN', true, 0); }) !== '' && fails(function () use ($tiers) { $tiers->save(null, 'X', '1000000', 'free', 'NGN', true, 0); }) !== '');
check('tiers: the currency is three letters', fails(function () use ($tiers) { $tiers->save(null, 'X', '1000000', '10', 'NAIRA', true, 0); }) !== '');
$tiers->save($a, 'Starter+', '1500000', '6000', 'NGN', true, 2);
check('tiers: one can be changed', $tiers->find($a)['name'] === 'Starter+' && $tiers->find($a)['tokens'] === 1500000);

// ---- the requests
$topups = new Topups();
$events = [];
Topups::$after = static function (array $t, string $event) use (&$events): void { $events[] = [$t['reference'], $event]; };
check('topups: a bundle that is switched off cannot be asked for', fails(function () use ($topups, $tiers, $c) { $topups->create(7, $tiers->find($c), Topups::TRANSFER, 5); }) !== '');
check('topups: a way of paying is needed', fails(function () use ($topups, $tiers, $a) { $topups->create(7, $tiers->find($a), 'cash', 5); }) !== '');
$t1 = $topups->create(7, $tiers->find($a), Topups::PAYSTACK, 5);
check('topups: a request copies the price and the tokens of the bundle and starts pending, with a reference of our own', $t1['status'] === 'pending' && $t1['tokens'] === 1500000 && $t1['price'] === 6000.0 && $t1['currency'] === 'NGN' && preg_match('/^KAT-[0-9A-F]{12}$/', $t1['reference']) === 1 && $t1['tenant'] === 7);
$tiers->save($a, 'Starter+', '1500000', '9999', 'NGN', true, 2);
check('topups: a later change of the price does not change the request', $topups->find($t1['id'])['price'] === 6000.0);
check('topups: nothing is credited while it is pending', (new TokenCredit())->balance(7) === 0);
check('topups: paying adds the tokens', $topups->markPaid($t1['id'], 'PSK123', 1) === true && (new TokenCredit())->balance(7) === 1500000 && $topups->find($t1['id'])['status'] === 'paid' && $topups->find($t1['id'])['provider_ref'] === 'PSK123');
check('topups: a second confirmation of the same payment adds nothing', $topups->markPaid($t1['id'], 'PSK123', 1) === false && (new TokenCredit())->balance(7) === 1500000);
$t2 = $topups->create(7, $tiers->find($b), Topups::TRANSFER, 5, 'PO-77', 'Please invoice us');
check('topups: a transfer request keeps the purchase order and the note', $t2['po'] === 'PO-77' && $t2['note'] === 'Please invoice us' && $t2['method'] === 'transfer');
check('topups: a request that was turned down cannot be paid afterwards', $topups->reject($t2['id'], 1, 'No payment found') === true && $topups->markPaid($t2['id'], 'X', 1) === false && (new TokenCredit())->balance(7) === 1500000 && $topups->find($t2['id'])['status'] === 'rejected');
$t3 = $topups->create(8, $tiers->find($b), Topups::TRANSFER, 6);
check('topups: a client can take back only its own pending request', $topups->cancel($t3['id'], 7) === false && $topups->cancel($t3['id'], 8) === true && $topups->find($t3['id'])['status'] === 'cancelled');
check('topups: the events were told once each', $events === [[$t1['reference'], 'requested'], [$t1['reference'], 'paid'], [$t2['reference'], 'requested'], [$t2['reference'], 'rejected'], [$t3['reference'], 'requested']], json_encode($events));
check('topups: a client sees its own requests, the latest first', array_column($topups->forTenant(7), 'id') === [$t2['id'], $t1['id']] && count($topups->forTenant(8)) === 1);
$t4 = $topups->create(9, $tiers->find($b), Topups::TRANSFER, 6, 'PO-9');
[$rows, $total] = $topups->page('pending', '', 0, 10);
check('topups: the platform lists the pending ones, and finds one by its purchase order', $total === 1 && $rows[0]['id'] === $t4['id'] && $topups->page('', 'PO-9', 0, 10)[1] === 1 && $topups->page('', 'nothing', 0, 10)[1] === 0 && $topups->pendingCount() === 1);
check('topups: a search with % and _ is only text', $topups->page('', '%', 0, 10)[1] === 0);

// ---- the credit
$credit = new TokenCredit();
$credit->add(3, 1000);
check('credit: made on the first purchase, with the total bought', $credit->balance(3) === 1000 && $credit->purchased(3) === 1000);
check('credit: spending takes only what there is, and never goes below nothing', $credit->consume(3, 400) === 400 && $credit->balance(3) === 600 && $credit->consume(3, 5000) === 600 && $credit->balance(3) === 0 && $credit->purchased(3) === 1000);

// ---- a call above the allowance is paid from the credit, and a site with credit is not stopped
\Tangerine365\lib\Get::$settings['knowledgeassistant_monthly_token_limit'] = '1000';
$credit->add(0, 500);
$meter = new UsageMeter();
$meter->record('x', 'chat', 900);
check('meter: below the allowance the credit is not touched', $credit->balance(0) === 500);
$meter->record('x', 'chat', 300);
check('meter: only the part above the allowance is taken from the credit (900 + 300 is 200 above 1,000)', $credit->balance(0) === 300, (string)$credit->balance(0));
$meter->record('x', 'chat', 100);
check('meter: every call above the allowance is taken from the credit', $credit->balance(0) === 200);
$stopped = '';
try {
    $meter->assertWithinLimit();
} catch (\Throwable $e) {
    $stopped = $e->getMessage();
}
check('meter: a site past its allowance that has credit is not stopped', $stopped === '');
$meter->record('x', 'chat', 500);
check('meter: the credit is used up and never below nothing', $credit->balance(0) === 0);
try {
    $meter->assertWithinLimit();
} catch (\Throwable $e) {
    $stopped = $e->getMessage();
}
check('meter: with no credit left the site is stopped, and the message says a top-up can be bought', strpos($stopped, 'top-up') !== false, $stopped);

// ---- the check of a Paystack payment
$pdo->exec("INSERT INTO core_subscription_payment_settings VALUES (1, 'pk_test_abc', 'sk_test_secret', 'NGN')");
$gateway = new PaystackGateway();
check('paystack: set up in the Multitenancy payment settings', $gateway->enabled() === true && $gateway->settings()['public'] === 'pk_test_abc' && $gateway->settings()['currency'] === 'NGN');
$asked = [];
PaystackGateway::$http = static function (string $url, array $headers) use (&$asked): string {
    $asked[] = [$url, $headers];

    return json_encode(['status' => true, 'message' => 'Verification successful', 'data' => ['status' => 'success', 'reference' => 'KAT-ABC', 'amount' => 600000, 'currency' => 'NGN', 'paid_at' => '2026-10-25T10:00:00.000Z']]);
};
$ok = $gateway->verify('KAT-ABC');
check('paystack: a payment that went through is read, with the price in the currency, from the transaction asked for by reference', $ok['ok'] === true && $ok['amount'] === 6000.0 && $ok['currency'] === 'NGN' && $asked[0][0] === 'https://api.paystack.co/transaction/verify/KAT-ABC' && in_array('Authorization: Bearer sk_test_secret', $asked[0][1], true));
$mine = ['reference' => 'KAT-ABC', 'price' => 6000.0, 'currency' => 'NGN'];
check('paystack: it counts only for the request whose reference, price and currency it has', PaystackGateway::matches($mine, $ok) === true && PaystackGateway::matches(['reference' => 'KAT-ABC', 'price' => 9000.0, 'currency' => 'NGN'], $ok) === false && PaystackGateway::matches(['reference' => 'KAT-XYZ', 'price' => 6000.0, 'currency' => 'NGN'], $ok) === false && PaystackGateway::matches(['reference' => 'KAT-ABC', 'price' => 6000.0, 'currency' => 'USD'], $ok) === false);
PaystackGateway::$http = static function (string $url, array $headers): string { return json_encode(['status' => true, 'data' => ['status' => 'abandoned', 'reference' => 'KAT-ABC', 'amount' => 600000, 'currency' => 'NGN']]); };
check('paystack: a payment that was not completed is not accepted', $gateway->verify('KAT-ABC')['ok'] === false && PaystackGateway::matches($mine, $gateway->verify('KAT-ABC')) === false);
PaystackGateway::$http = static function (string $url, array $headers): ?string { return null; };
check('paystack: no answer from Paystack is not a payment', $gateway->verify('KAT-ABC')['ok'] === false);
check('paystack: a reference with odd characters is never sent', (function () use ($gateway) { $sent = false; PaystackGateway::$http = static function () use (&$sent) { $sent = true; return '{}'; }; $r = $gateway->verify('../x?y=1'); return $r['ok'] === false && $sent === false; })());

// ---- the alerts: 70, 80, 90 and 100% to the client's administrators, 80 and 100% to the platform's addresses
$GLOBALS['sent'] = [];
$GLOBALS['extra'] = [];
\PluginEventNotifier::$dispatcher = static function (array $def, array $recipients, string $subject, string $body, array $att): string { $GLOBALS['sent'][] = [$recipients, $subject, $body, $def['class']]; return 'sent'; };
\PluginEventNotifier::$extraMailer = static function (array $addresses, string $subject, string $body, array $att): void { $GLOBALS['extra'][] = [$addresses, $subject, $body]; };
\PluginEventNotifier::$godIdsHook = static function (): array { return [1]; };
\Tangerine365\lib\Get::$settings['knowledgeassistant_alert_email'] = 'boss@example.com';
\PluginEventNotifier::$adminIdsHook = static function (?int $tenant): array { return $tenant === 7 ? [707] : ($tenant === 8 ? [708] : []); };
$notifier = new AllowanceNotifier();
$now = strtotime('2026-10-25 10:00:00');
$told = $notifier->after(7, 'Acme', 1000, 0, 1000, $now);
check('alerts: a call from 0 to 100% tells every level', $told === [70, 80, 90, 100], json_encode($told));
$toClient = array_values(array_filter($GLOBALS['sent'], static function ($m) { return $m[0] === [707]; }));
$toPlatform = array_values(array_filter($GLOBALS['sent'], static function ($m) { return $m[0] === [1]; }));
check('alerts: the client\'s administrators get all four, the platform two (and the alert address the same two)', count($toClient) === 4 && count($toPlatform) === 2 && count($GLOBALS['extra']) === 2 && $GLOBALS['extra'][0][0] === ['boss@example.com'] && $toClient[0][3] === 'AiAllowanceClient' && $toPlatform[0][3] === 'AiPlatformAlert');
check('alerts: the client is told the figures and where to buy more', strpos($toClient[0][1], '70% used') !== false && strpos($toClient[0][2], 'top-up') !== false && strpos($toClient[3][1], 'bought tokens are now in use') !== false);   // this client bought tokens earlier in this test
$GLOBALS['sent'] = [];
$notifier->after(8, 'Beta', 1000, 900, 1100, $now);
$nocredit = array_values(array_filter($GLOBALS['sent'], static function ($m) { return $m[0] === [708]; }));
check('alerts: at 100% a client with no bought tokens is told that the AI is paused until the allowance restarts, or until it buys a top-up', count($nocredit) === 1 && strpos($nocredit[0][1], 'paused') !== false && strpos($nocredit[0][2], 'unless you buy a top-up') !== false);
$GLOBALS['sent'] = [];
check('alerts: a level is told once a month', $notifier->after(7, 'Acme', 1000, 0, 1000, $now) === [] && $GLOBALS['sent'] === []);
$GLOBALS['sent'] = [];
$notifier->after(null, 'The platform', 1000, 0, 750, strtotime('2026-12-02 10:00:00'));
check('alerts: the platform itself is told nothing at 70% (its addresses keep 80 and 100)', $GLOBALS['sent'] === []);

// ---- the notifications are events of the Event Manager
$GLOBALS['sent'] = [];
$tn = new \Plugin\KnowledgeAssistant\Core\Topup\TopupNotifier();
$topup = ['tenant' => 7, 'name' => 'Starter', 'tokens' => 1000000, 'price' => 20.0, 'currency' => 'USD', 'method' => 'transfer', 'reference' => 'REF1', 'po' => 'PO-9'];
$tn->notify($topup, 'requested');
check('events: a top-up requested by transfer goes to the platform event', count($GLOBALS['sent']) === 1 && $GLOBALS['sent'][0][3] === 'AiPlatformAlert' && $GLOBALS['sent'][0][0] === [1] && strpos($GLOBALS['sent'][0][2], 'PO-9') !== false);
$GLOBALS['sent'] = [];
$tn->notify($topup, 'paid');
check('events: a paid top-up goes to the platform event and to the client event', count($GLOBALS['sent']) === 2 && $GLOBALS['sent'][0][3] === 'AiPlatformAlert' && $GLOBALS['sent'][1][3] === 'AiTopupClient' && $GLOBALS['sent'][1][0] === [707] && strpos($GLOBALS['sent'][1][1], 'tokens were added') !== false);
$GLOBALS['sent'] = [];
$tn->notify($topup, 'rejected');
check('events: a rejected request goes to the client event only', count($GLOBALS['sent']) === 1 && $GLOBALS['sent'][0][3] === 'AiTopupClient' && strpos($GLOBALS['sent'][0][1], 'not accepted') !== false);
$defs = \Plugin\KnowledgeAssistant\Core\Support\AiEvents::all();
check('events: the three AI notifications are described and put in the Event Manager by the plugin and by a migration', array_keys($defs) === ['AiAllowanceClient', 'AiTopupClient', 'AiPlatformAlert'] && substr_count(file_get_contents(__DIR__ . '/../../Plugin.php'), 'AiEvents::registerAll()') === 3 && is_file(__DIR__ . '/../../../../Migrations/Version20261026000400.php'));
check('events: no AI message is sent straight by the mailer any more', strpos(file_get_contents(__DIR__ . '/../../src/Core/Limit/AllowanceNotifier.php'), 'Tangerine365Mailer') === false && strpos(file_get_contents(__DIR__ . '/../../src/Core/Topup/TopupNotifier.php'), 'Tangerine365Mailer') === false);

echo $failed === 0 ? "all top-up checks passed ($passed)\n" : "$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
