<?php

// Run from the project root: php tests/subscription_payment_check.php
// Subscription payments and what a tenant may use, driven through the real payment handlers (MultitenancyAdmController),
// model (MultitenancyAdm) and PluginManager on an in-memory SQLite database. The payment provider's answer is faked.

namespace Tangerine365\db {
    class DbConn { public static function getInstance() { return null; } }
}

namespace Tangerine365\lib\Audit {
    class AuditLog
    {
        public const RESULT_SUCCESS = 'ok';
        public const RESULT_FAILED = 'failed';
        public static function record($action, $data) { $GLOBALS['audit'][] = $data; }
        public static function resource(...$args) { return []; }
    }
}

namespace {
    define('IN_TANGERINE365', true);
    date_default_timezone_set('Africa/Lagos');

    class Model { public function __construct() {} }
    class AdmController {}
    class Redirected extends \Error {} // not an \Exception, so the handlers' own catch blocks do not swallow it
    class Util { public static function jump_to($url) { throw new Redirected($url); } }
    class Notification
    {
        public static function error($m) { $GLOBALS['notice'] = ['error', $m]; }
        public static function success($m) { $GLOBALS['notice'] = ['success', $m]; }
    }
    class EnvUtil { public static function getEnv($key) { return $key === 'APP_INSTANCE' ? 'cloud' : null; } }

    $GLOBALS['pdo'] = new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT]);
    function sql_query($q)
    {
        $res = $GLOBALS['pdo']->query($q);
        return $res === false ? false : (object)['rows' => $res->columnCount() ? $res->fetchAll(\PDO::FETCH_ASSOC) : []];
    }
    function sql_fetch_assoc($r) { return $r && $r->rows ? array_shift($r->rows) : null; }
    function sql_fetch_row($r) { $row = sql_fetch_assoc($r); return $row ? array_values($row) : null; }
    function sql_num_rows($r) { return $r ? count($r->rows) : 0; }
    function sql_get_last_id() { return 'SELECT last_insert_rowid()'; }
    function sql_start_transaction() { $GLOBALS['pdo']->beginTransaction(); }
    function sql_commit() { $GLOBALS['pdo']->commit(); }
    function sql_rollback() { $GLOBALS['pdo']->rollBack(); }
    function sanitizeData($v) { return str_replace("'", "''", (string)$v); }
    function isCloudInstance() { return true; }
    function isTenantInstance() { return true; }
    function is1Gov() { return false; }
    function isTenantUnmanaged($id) { return $id === 99; }
    function getCurrentTenantId() { return $GLOBALS['tenant']; }
    function getTenantDisabledPlugins() { return []; }
    function getTenantExtraPlugins($id = null) { return ['Extra']; }
    function verifyTransaction($provider, $key, $ref) { return $GLOBALS['provider_answer']; }

    $root = dirname(__DIR__);
    require $root . '/appCore/models/MultitenancyAdm.php';
    require $root . '/appCore/controllers/MultitenancyAdmController.php';
    require $root . '/lib/lib.pluginmanager.php';

    /** getTenantDetails() only feeds the audit entry and needs the user tables. */
    class CheckModel extends MultitenancyAdm { public function getTenantDetails(int $orgId) { return []; } }

    foreach ([
        'CREATE TABLE core_subscription_packages (id INTEGER PRIMARY KEY, name, monthly_price, annual_discount, is_trial, is_active, hide_price, features, plugins)',
        'CREATE TABLE core_subscription_package_user_ranges (id INTEGER PRIMARY KEY, package_id INTEGER, min_users, max_users, monthly_price)',
        'CREATE TABLE core_subscription_payment_settings (id INTEGER PRIMARY KEY, currency_code, paystack_secret_key, flutterwave_secret_key)',
        'CREATE TABLE core_course_library (id INTEGER PRIMARY KEY, price, course_count, description, active)',
        'CREATE TABLE core_tenant_subscriptions (id INTEGER PRIMARY KEY, tenant_id, package_id, billing_cycle, price_per_cycle, start_date, end_date, renewal_date, status, is_trial, trial_ends_at, created_at, updated_at, user_range_id, course_library_enabled)',
        'CREATE TABLE core_subscription_payments (id INTEGER PRIMARY KEY, subscription_id, trx_ref UNIQUE, amount, currency, payment_date, billing_period_start, billing_period_end, status, discount_amount, payment_method, created_at)',
        'CREATE TABLE core_subscription_activation_logs (id INTEGER PRIMARY KEY, tenant_id, subscription_id, billing_cycle, activation_date)',
        "INSERT INTO core_subscription_packages VALUES (1,'Basic',1000,10,0,1,0,'{}','[\"Gamification\"]')",
        "INSERT INTO core_subscription_packages VALUES (2,'Ranged',1000,0,0,1,0,'{}','[]')",
        "INSERT INTO core_subscription_packages VALUES (3,'Custom',1000,0,0,1,1,'{}','[]')",
        "INSERT INTO core_subscription_package_user_ranges VALUES (5,2,1,50,3000)",
        "INSERT INTO core_subscription_payment_settings VALUES (1,'NGN','x','y')",
        "INSERT INTO core_course_library VALUES (1,500,100,'',1)",
    ] as $sql) {
        if (sql_query($sql) === false) {
            exit('Setup failed: ' . $sql . PHP_EOL);
        }
    }

    $failures = 0;
    function check(string $label, $got, $want): void
    {
        global $failures;
        $ok = $got == $want;
        $failures += $ok ? 0 : 1;
        echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok ? '' : ' (got ' . json_encode($got) . ', want ' . json_encode($want) . ')') . PHP_EOL;
    }

    /** Runs a payment handler as the browser would after checkout; true when the subscription was applied. */
    function pay(string $provider, int $tenant, string $ref, float $amount, array $meta = [], string $currency = 'NGN'): bool
    {
        $meta += ['frequency' => 'monthly', 'package_id' => 1, 'tenant_id' => $tenant, 'original_amount' => $amount,
            'discounted_amount' => $amount, 'user_range_id' => '', 'course_library_enabled' => 0];
        $data = ['reference' => $ref, 'tx_ref' => $ref, 'currency' => $currency, 'paid_at' => '2026-01-01T00:00:00Z', 'created_at' => '2026-01-01T00:00:00Z'];
        if ($provider === 'paystack') {
            $fields = [];
            foreach ($meta as $name => $value) {
                $fields[] = ['variable_name' => $name, 'value' => $value];
            }
            $data += ['status' => 'success', 'amount' => (int)round($amount * 100), 'metadata' => ['custom_fields' => $fields]];
        } else {
            $data += ['status' => 'successful', 'amount' => $amount, 'meta' => $meta];
        }
        $GLOBALS['provider_answer'] = ['data' => $data];
        $GLOBALS['tenant'] = $tenant;
        $GLOBALS['notice'] = null;

        $before = subscriptions($tenant);
        $controller = (new \ReflectionClass('MultitenancyAdmController'))->newInstanceWithoutConstructor();
        $controller->model = new CheckModel();
        (new \ReflectionProperty('MultitenancyAdmController', 'queryString'))
            ->setValue($controller, ['package_id' => base64_encode((string)$meta['package_id']), 'ref' => $ref]);
        try {
            $controller->{$provider . 'Webhook'}();
        } catch (Redirected $e) {
        }

        return subscriptions($tenant) > $before && ($GLOBALS['notice'][0] ?? '') === 'success';
    }
    function subscriptions(int $tenant): int { return (int)sql_fetch_row(sql_query("SELECT COUNT(*) FROM core_tenant_subscriptions WHERE tenant_id = $tenant"))[0]; }
    function price(int $tenant): float { return (float)sql_fetch_row(sql_query("SELECT price_per_cycle FROM core_tenant_subscriptions WHERE tenant_id = $tenant ORDER BY id DESC"))[0]; }

    $t = 100;
    foreach (['paystack', 'flutterwave'] as $p) {
        check("$p: full monthly price is accepted", pay($p, ++$t, "$p-1", 1000), true);
        check("$p: the same reference again is refused", pay($p, $t, "$p-1", 1000), false);
        check("$p: the refused reference added no subscription", subscriptions($t), 1);
        check("$p: paying less than the price is refused", pay($p, ++$t, "$p-2", 1), false);
        check("$p: an underpayment activates nothing", subscriptions($t), 0);
        check("$p: another currency is refused", pay($p, ++$t, "$p-3", 1000, [], 'KES'), false);
        check("$p: annual price with discount is accepted", pay($p, ++$t, "$p-4", 10800, ['frequency' => 'yearly']), true);
        check("$p: annual subscription stores the annual price", price($t), 10800);
        check("$p: a month's price for a year is refused", pay($p, ++$t, "$p-5", 1000, ['frequency' => 'yearly']), false);
        check("$p: user range price is accepted", pay($p, ++$t, "$p-6", 3000, ['package_id' => 2, 'user_range_id' => 5]), true);
        check("$p: leaving out the user range is refused", pay($p, ++$t, "$p-7", 1000, ['package_id' => 2]), false);
        check("$p: course library is part of the price", pay($p, ++$t, "$p-8", 1000, ['course_library_enabled' => 1]), false);
        check("$p: price with course library is accepted", pay($p, ++$t, "$p-9", 1500, ['course_library_enabled' => 1]), true);
        check("$p: a contact-sales package cannot be bought", pay($p, ++$t, "$p-10", 1000, ['package_id' => 3]), false);
    }

    // a payment that cannot be recorded must not leave a subscription behind
    sql_query("CREATE TRIGGER no_payment BEFORE INSERT ON core_subscription_payments WHEN NEW.trx_ref = 'broken' BEGIN SELECT RAISE(ABORT, 'x'); END");
    check('payment not recorded: refused', pay('paystack', ++$t, 'broken', 1000), false);
    check('payment not recorded: nothing activated', subscriptions($t), 0);

    // plugins by subscription state: Gamification is in package 1, Extra was granted to the tenant, Other is in no package
    (new \ReflectionProperty('PluginManager', 'plugin_list'))->setValue(null, ['Gamification' => 1, 'Extra' => 1, 'Other' => 1, 'SupportDesk' => 1]);
    foreach ([
        // label, tenant, [status, days to the end date (null = no end)] or null for no subscription, Gamification, Other
        ['no subscription (API tenant): everything', 1, null, true, true],
        ['active: the package only', 2, ['active', 10], true, false],
        ['active without an end date: the package only', 3, ['active', null], true, false],
        ['ended 5 days ago (grace period): still the package', 4, ['active', -5], true, false],
        ['ended 31 days ago: no package plugin', 5, ['active', -31], false, false],
        ['expired: no package plugin', 6, ['expired', -40], false, false],
        ['suspended: no package plugin', 7, ['suspended', 10], false, false],
        ['unmanaged tenant: everything', 99, ['expired', -40], true, true],
    ] as [$label, $tenant, $sub, $package, $other]) {
        if ($sub) {
            $end = $sub[1] === null ? 'NULL' : "'" . date('Y-m-d H:i:s', strtotime("{$sub[1]} days")) . "'";
            sql_query("INSERT INTO core_tenant_subscriptions (tenant_id, package_id, status, end_date) VALUES ($tenant, 1, '{$sub[0]}', $end)");
        }
        $GLOBALS['tenant'] = $tenant;
        check($label, [PluginManager::is_plugin_active('Gamification'), PluginManager::is_plugin_active('Other'),
            PluginManager::is_plugin_active('Extra'), PluginManager::is_plugin_active('SupportDesk')], [$package, $other, true, true]);
    }

    echo PHP_EOL . ($failures ? "$failures failed" : 'All passed') . PHP_EOL;
    exit($failures ? 1 : 0);
}
