<?php

// Permanently purge the deleted-users archive (core_deleted_user) and the deleted course
// enrolments archive (learning_courseuser_deleted). CLI only, so it needs shell access to the server.
//
//   php bin/purge_deleted.php --token=SECRET [--older-than-days=N] [--tenant=ID] [--confirm]
//
// Without --confirm nothing is deleted (dry run: only the counts are shown).
// Setup: put the SHA-256 of a secret in the root .env, never the secret itself:
//   PURGE_TOKEN_HASH=<output of: php -r 'echo hash("sha256", "YOUR_SECRET");'>
// Purged rows cannot be restored.

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

define('CORE', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '../');

require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

$opts = getopt('', ['token:', 'older-than-days:', 'tenant:', 'confirm']);
$expected = (string) \EnvUtil::getEnv('PURGE_TOKEN_HASH');
$given = (string) ($opts['token'] ?? '');
if ($expected === '') {
    fwrite(STDERR, "PURGE_TOKEN_HASH is not set in the root .env.\n");
    exit(1);
}
if ($given === '' || !hash_equals(strtolower(trim($expected)), hash('sha256', $given))) {
    fwrite(STDERR, "Token does not match PURGE_TOKEN_HASH (hash the secret exactly as typed, with no trailing newline).\n");
    exit(1);
}

$days = isset($opts['older-than-days']) ? max(0, (int) $opts['older-than-days']) : null;

$userWhere = '1=1';
$enrolWhere = '1=1';
if ($days !== null) {
    $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
    $userWhere .= " AND deletion_date < '$cutoff'";
    $enrolWhere .= " AND deleted_at < '$cutoff'";
}
if (isset($opts['tenant'])) {
    $tenant = (int) $opts['tenant'];
    $userWhere .= " AND tenant_id = $tenant";
    $enrolWhere .= " AND tenant_id = $tenant";
}

$count = static function (string $table, string $where): int {
    $res = sql_query("SELECT COUNT(*) FROM $table WHERE $where");
    if (!$res) {
        fwrite(STDERR, "Query on $table failed: cannot reach the database from here (host '" . \Tangerine365\lib\Get::cfg('db_host') . "'). Nothing was changed.\n");
        exit(1);
    }

    return (int) sql_fetch_row($res)[0];
};

$users = $count('core_deleted_user', $userWhere);
$enrols = $count('learning_courseuser_deleted', $enrolWhere);
printf("core_deleted_user: %d row(s)\nlearning_courseuser_deleted: %d row(s)\n", $users, $enrols);

if (!isset($opts['confirm'])) {
    echo "Dry run. Re-run with --confirm to permanently delete these rows.\n";
    exit(0);
}

if (!sql_query("DELETE FROM learning_courseuser_deleted WHERE $enrolWhere") || !sql_query("DELETE FROM core_deleted_user WHERE $userWhere")) {
    fwrite(STDERR, "Delete failed, the purge may be incomplete.\n");
    exit(1);
}
echo "Purged.\n";

try {
    \Tangerine365\lib\Audit\AuditLog::record('Deleted Data Purged', [
        'summary' => 'Deleted users and deleted course enrolments purged from the command line',
        'event_type' => 'user.purged',
        'category' => 'security',
        'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS,
        'severity' => 'warning',
        'context' => ['Deleted users' => $users, 'Deleted enrolments' => $enrols, 'Older than days' => $days ?? 'any', 'Tenant' => $opts['tenant'] ?? 'all'],
        'userid' => 'cli:' . (get_current_user() ?: 'unknown'),
    ]);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Purged, but audit entry failed: ' . $e->getMessage() . "\n");
}
