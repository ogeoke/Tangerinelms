<?php

/*
 * Proctoring
 *
 * How long the recordings of test attempts are kept, who is told before they are deleted, how much space each client may use, and the learner's consent.
 *
 *   - A recording is deleted 90 days after the end of the attempt, for every client, by the daily job (the number of days is not a setting: like the free
 *     tier of a messaging service, keeping more needs more space). The administrators of the client are told by e-mail, and on the Attempts page, when a
 *     recording is within 14 days of its deletion, so that they can download it first. A reviewer can put a hold on a recording so that the job does not delete
 *     it, but only a client that has space of its own (see canKeep); a held recording counts in that space.
 *   - Each client has a space for recordings. On a multi-tenant installation only the platform sets it (a default for every tenant, and one per tenant);
 *     on an installation of one client it is that client's own setting. 0 means no limit. A recording that does not fit when the job merges it is not kept
 *     (the violations of the attempt are); the administrators are told at 70, 90 and 100 per cent.
 *   - What is recorded in the audit log is the attempt, the size and the reason; never the video or what was seen in it.
 */

defined('IN_FORMA') or defined('PROCTORING_TEST') or exit('Direct access is forbidden.');

require_once __DIR__ . '/ProctoringAudit.php';

final class ProctoringRetention
{
    /** days a recording is kept after the end of its attempt, and the days before that on which the administrators are warned: the same for every client */
    public const DAYS = 90;
    public const WARN_DAYS = 14;
    public const MAX_MB = 100000000;

    /** the levels of the space that are told, once a month each */
    public const LEVELS = [70, 90, 100];

    public const REASON_RETENTION = 'retention';
    public const REASON_MANUAL = 'manual';
    public const REASON_FULL = 'storage_full';

    /** @var callable|null fn(array $to, string $subject, string $body): void, for tests; the default is the LMS mailer */
    public static $mailer = null;

    /** @var callable|null fn(?int $tenant): string[], for tests */
    public static $adminEmails = null;

    private static $ready = false;

    private static function mssql(): bool
    {
        return function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql';
    }

    private static function now(): string
    {
        return self::mssql() ? 'GETDATE()' : 'NOW()';
    }

    public static function ensureTables(): void
    {
        if (self::$ready) {
            return;
        }
        $tables = [
            'proctoring_media' => ['testtrack_id INT NOT NULL PRIMARY KEY, tenant_id INT NULL, bytes BIGINT NOT NULL DEFAULT 0, held INT NOT NULL DEFAULT 0, warned_at DATETIME NULL, deleted_at DATETIME NULL, deleted_reason VARCHAR(16) NULL, created_at DATETIME DEFAULT %NOW%'],
            'proctoring_limits' => ['tenant_id INT NOT NULL PRIMARY KEY, limit_mb INT NOT NULL DEFAULT 0, updated_at DATETIME DEFAULT %NOW%'],
            'proctoring_notices' => ['tenant_id INT NOT NULL, kind VARCHAR(16) NOT NULL, ref VARCHAR(32) NOT NULL, notified_at DATETIME DEFAULT %NOW%, PRIMARY KEY (tenant_id, kind, ref)'],
            'proctoring_consent' => ['testtrack_id INT NOT NULL PRIMARY KEY, user_id INT NOT NULL, rules_hash VARCHAR(40) NOT NULL, consented_at DATETIME DEFAULT %NOW%'],
        ];
        foreach ($tables as $name => [$columns]) {
            $columns = str_replace('%NOW%', self::mssql() ? 'GETDATE()' : 'CURRENT_TIMESTAMP', $columns);
            if (self::mssql()) {
                sql_query("IF OBJECT_ID('" . $name . "', 'U') IS NULL CREATE TABLE " . $name . ' (' . $columns . ')');
            } else {
                sql_query('CREATE TABLE IF NOT EXISTS ' . $name . ' (' . $columns . ') DEFAULT CHARSET=utf8mb4');
            }
        }
        self::$ready = true;
    }

    // ---- cleaning

    /** @return int a whole number of megabytes from 0 (no limit) to MAX_MB */
    public static function cleanMb($value): int
    {
        $ok = is_int($value) || (is_string($value) && ctype_digit(trim($value)));

        return $ok ? max(0, min(self::MAX_MB, (int) $value)) : 0;
    }

    // ---- the settings of a client

    /** @return int|null the client this request is for (null: the platform site, or an installation of one client) */
    public static function currentTenant(): ?int
    {
        if (!function_exists('isCloudInstance') || !isCloudInstance() || !function_exists('getCurrentTenantId')) {
            return null;
        }
        $id = getCurrentTenantId();

        return $id !== null && (int) $id > 0 ? (int) $id : null;
    }

    private static function settingOf(string $name, ?int $tenant): ?string
    {
        $row = self::first("SELECT param_value FROM core_setting WHERE param_name = '" . sql_escape_string($name) . "' AND " . ($tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant));

        return $row === null ? null : (string) $row['param_value'];
    }

    /** @return array days, warn: the same for every client (the argument is kept for the callers that pass a client) */
    public static function settings(?int $tenant = null): array
    {
        return ['days' => self::DAYS, 'warn' => self::WARN_DAYS];
    }

    /**
     * @return bool true when the client may keep a recording longer than the 90 days: an installation of one client (it pays its own storage), the platform's own
     *              site, or a client of a multi-tenant installation that has space of its own (the platform set a figure above 0 for it or as the default)
     */
    public static function canKeep(?int $tenant): bool
    {
        $cloud = function_exists('isCloudInstance') && isCloudInstance();
        if (!$cloud || $tenant === null) {
            return true;
        }

        return self::limitBytes($tenant) > 0;
    }

    /** @return int the moment (a time stamp) a recording that ended at $ended is deleted */
    public static function expiresAt(string $ended, int $days): int
    {
        $time = strtotime($ended);

        return ($time === false ? 0 : $time) + $days * 86400;
    }

    // ---- the recordings

    private static function root(): string
    {
        return (defined('_files_lms_') ? _files_lms_ : sys_get_temp_dir()) . '/proctoring';
    }

    /** @return string|null the file of a recording, only when it is really inside the folder of the recordings (a path from the database is never trusted outside it) */
    public static function safePath(?string $relative, ?string $root = null): ?string
    {
        $relative = (string) $relative;
        if ($relative === '' || strpos($relative, "\0") !== false) {
            return null;
        }
        $root = realpath($root ?? self::root());
        $base = defined('_base_') ? _base_ : '';
        $file = realpath(($relative[0] === '/' || preg_match('~^[A-Za-z]:[\\\\/]~', $relative)) ? $relative : $base . '/' . $relative);
        if ($root === false || $file === false || !is_file($file)) {
            return null;
        }
        $root = rtrim(str_replace('\\', '/', $root), '/') . '/';

        return strpos(str_replace('\\', '/', $file) . '', $root) === 0 ? $file : null;
    }

    /** the browser must not be able to reach the recordings by their address: only the controller serves them (Apache; other servers need the same rule) */
    public static function protectFolder(): void
    {
        $root = self::root();
        if (!is_dir($root)) {
            @mkdir($root, 0755, true);
        }
        if (is_dir($root) && !is_file($root . '/.htaccess')) {
            @file_put_contents($root . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        }
    }

    private static function tenantOfTrack(int $idTrack): ?int
    {
        $row = self::first('SELECT u.tenant_id FROM learning_testtrack tt JOIN core_user u ON u.idst = tt.idUser WHERE tt.idTrack = ' . $idTrack);

        return $row !== null && $row['tenant_id'] !== null && (int) $row['tenant_id'] > 0 ? (int) $row['tenant_id'] : null;
    }

    /** registers the recordings that exist and are not yet known (the first run on a site that had the plugin already) */
    public static function sync(): int
    {
        self::ensureTables();
        $n = 0;
        $result = sql_query("SELECT tt.idTrack, tt.proctoring_video_path FROM learning_testtrack tt LEFT JOIN proctoring_media m ON m.testtrack_id = tt.idTrack WHERE tt.proctoring_video_path IS NOT NULL AND tt.proctoring_video_path <> '' AND m.testtrack_id IS NULL");
        $rows = [];
        while ($result && ($row = sql_fetch_assoc($result))) {
            $rows[] = $row;
        }
        foreach ($rows as $row) {
            $file = self::safePath($row['proctoring_video_path']);
            self::insertMedia((int) $row['idTrack'], $file === null ? 0 : (int) filesize($file));
            ++$n;
        }

        return $n;
    }

    private static function insertMedia(int $idTrack, int $bytes): void
    {
        $tenant = self::tenantOfTrack($idTrack);
        sql_query('INSERT INTO proctoring_media (testtrack_id, tenant_id, bytes) VALUES (' . $idTrack . ', ' . ($tenant === null ? 'NULL' : $tenant) . ', ' . $bytes . ')');
    }

    /**
     * Called when the job has merged a recording: it is registered, and if the client has no space left for it, it is not kept.
     *
     * @return bool true when the recording is kept
     */
    public static function afterMerge(int $idTrack): bool
    {
        self::ensureTables();
        if ($idTrack <= 0) {
            return false;
        }
        $row = self::first('SELECT proctoring_video_path FROM learning_testtrack WHERE idTrack = ' . $idTrack);
        $file = $row === null ? null : self::safePath($row['proctoring_video_path']);
        $bytes = $file === null ? 0 : (int) filesize($file);
        $existing = self::first('SELECT testtrack_id FROM proctoring_media WHERE testtrack_id = ' . $idTrack);
        if ($existing === null) {
            self::insertMedia($idTrack, $bytes);
        } else {
            sql_query('UPDATE proctoring_media SET bytes = ' . $bytes . ', deleted_at = NULL, deleted_reason = NULL WHERE testtrack_id = ' . $idTrack);
        }
        $tenant = self::tenantOfTrack($idTrack);
        $limit = self::limitBytes($tenant);
        $used = self::usedBytes($tenant);
        if ($limit > 0 && $used > $limit) {
            self::delete($idTrack, self::REASON_FULL, null);
            self::tellStorage($tenant, $limit, $limit);

            return false;
        }
        if ($limit > 0) {
            self::tellStorage($tenant, $limit, $used);
        }

        return true;
    }

    /** a reviewer keeps a recording (or lets it go back to the normal period); a held recording is never deleted by the job and counts in the space of the client */
    public static function hold(int $idTrack, bool $on, int $by): bool
    {
        self::ensureTables();
        if ($idTrack <= 0 || $by <= 0) {
            return false;
        }
        if ($on && !self::canKeep(self::tenantOfTrack($idTrack))) {
            return false;
        }
        sql_query('UPDATE proctoring_media SET held = ' . ($on ? 1 : 0) . ' WHERE testtrack_id = ' . $idTrack . ' AND deleted_at IS NULL AND held = ' . ($on ? 0 : 1));
        $done = function_exists('sql_affected_rows') ? (int) sql_affected_rows() === 1 : true;
        if ($done) {
            ProctoringAudit::record($on ? 'proctoring.video_held' : 'proctoring.video_released', $on ? 'Recording of a proctored attempt kept' : 'Hold on a recording of a proctored attempt released', 'Proctoring Recording Hold', $idTrack, []);
        }

        return $done;
    }

    /** deletes the file of a recording, forgets its address; the violations of the attempt stay */
    public static function delete(int $idTrack, string $reason, ?int $by): bool
    {
        self::ensureTables();
        $media = $idTrack > 0 ? self::first('SELECT bytes, held, deleted_at FROM proctoring_media WHERE testtrack_id = ' . $idTrack) : null;
        if ($media === null || $media['deleted_at'] !== null) {
            return false;
        }
        if ((int) $media['held'] === 1 && $reason === self::REASON_RETENTION) {
            return false;
        }
        $row = self::first('SELECT proctoring_video_path FROM learning_testtrack WHERE idTrack = ' . $idTrack);
        $file = $row === null ? null : self::safePath($row['proctoring_video_path']);
        if ($file !== null) {
            @unlink($file);
        }
        sql_query('UPDATE learning_testtrack SET proctoring_video_path = NULL WHERE idTrack = ' . $idTrack);
        sql_query('UPDATE proctoring_media SET deleted_at = ' . self::now() . ", deleted_reason = '" . sql_escape_string(substr($reason, 0, 16)) . "', held = 0 WHERE testtrack_id = " . $idTrack);
        ProctoringAudit::record($reason === self::REASON_FULL ? 'proctoring.video_not_kept' : 'proctoring.video_deleted',
            $reason === self::REASON_FULL ? 'Recording of a proctored attempt not kept: the space of the client is full' : 'Recording of a proctored attempt deleted',
            'Proctoring Recording Deleted', $idTrack, ['Reason' => $reason, 'Size in bytes' => (int) $media['bytes']], $by);

        return true;
    }

    /**
     * The daily job: registers what is not yet known, deletes the recordings past their period, and tells each client about the ones that will go soon.
     *
     * @return array deleted, warned
     */
    public static function run(?int $now = null): array
    {
        self::ensureTables();
        $now = $now ?? time();
        self::sync();
        $rows = [];
        $result = sql_query('SELECT m.testtrack_id, m.tenant_id, m.warned_at, m.created_at, COALESCE(tt.date_end_attempt, tt.date_attempt) AS ended FROM proctoring_media m JOIN learning_testtrack tt ON tt.idTrack = m.testtrack_id WHERE m.deleted_at IS NULL AND m.held = 0');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $rows[] = $row;
        }
        $settings = [];
        $deleted = 0;
        $soon = [];
        foreach ($rows as $row) {
            $tenant = $row['tenant_id'] === null ? null : (int) $row['tenant_id'];
            $key = (string) $tenant;
            $settings[$key] = $settings[$key] ?? self::settings($tenant);
            $ended = (string) ($row['ended'] ?: $row['created_at']);
            $expires = self::expiresAt($ended, $settings[$key]['days']);
            if ($expires <= $now) {
                $deleted += self::delete((int) $row['testtrack_id'], self::REASON_RETENTION, null) ? 1 : 0;
            } elseif ($row['warned_at'] === null && $settings[$key]['warn'] > 0 && $expires - $now <= $settings[$key]['warn'] * 86400) {
                $soon[$key][] = ['id' => (int) $row['testtrack_id'], 'expires' => $expires, 'tenant' => $tenant];
            }
        }
        $warned = 0;
        foreach ($soon as $items) {
            $warned += self::tellExpiry($items[0]['tenant'], $items);
        }

        return ['deleted' => $deleted, 'warned' => $warned];
    }

    /** @return int how many recordings were warned about */
    private static function tellExpiry(?int $tenant, array $items): int
    {
        $first = min(array_column($items, 'expires'));
        foreach ($items as $item) {
            sql_query('UPDATE proctoring_media SET warned_at = ' . self::now() . ' WHERE testtrack_id = ' . $item['id']);
        }
        ProctoringAudit::record('proctoring.retention_warning', 'Recordings of proctored attempts will be deleted soon', 'Proctoring Recordings Expiring', 0,
            ['Recordings' => count($items), 'First deletion' => date('Y-m-d', $first)], null);
        self::mail($tenant, 'Proctoring recordings will be deleted on ' . date('j F Y', $first),
            count($items) . ' proctoring recording' . (count($items) === 1 ? '' : 's') . ' will be deleted from your account, the first on ' . date('j F Y', $first) . ", because they pass the number of days they are kept.\n\n"
            . "If you need them, open Proctoring > Attempts and download them before that day. Recordings are kept for 90 days; to keep them longer you need more space on your account, which you can ask for.\n\n"
            . 'The violations of each attempt stay; only the video is deleted.');

        return count($items);
    }

    /** @return array [count, bytes, first deletion time stamp|null] of the recordings of the client that are in the warning period and not held */
    public static function expiringSoon(?int $tenant, ?int $now = null): array
    {
        self::ensureTables();
        $now = $now ?? time();
        $set = self::settings($tenant);
        $count = 0;
        $first = null;
        $result = sql_query('SELECT m.testtrack_id, m.created_at, COALESCE(tt.date_end_attempt, tt.date_attempt) AS ended FROM proctoring_media m JOIN learning_testtrack tt ON tt.idTrack = m.testtrack_id WHERE m.deleted_at IS NULL AND m.held = 0 AND ' . ($tenant === null ? 'm.tenant_id IS NULL' : 'm.tenant_id = ' . $tenant));
        while ($result && ($row = sql_fetch_assoc($result))) {
            $expires = self::expiresAt((string) ($row['ended'] ?: $row['created_at']), $set['days']);
            if ($set['warn'] > 0 && $expires - $now <= $set['warn'] * 86400) {
                ++$count;
                $first = $first === null ? $expires : min($first, $expires);
            }
        }

        return ['count' => $count, 'first' => $first, 'days' => $set['days'], 'warn' => $set['warn']];
    }

    // ---- the space of a client

    /** @return int bytes of recordings the client keeps */
    public static function usedBytes(?int $tenant): int
    {
        self::ensureTables();
        $row = self::first('SELECT SUM(bytes) AS b FROM proctoring_media WHERE deleted_at IS NULL AND ' . ($tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant));

        return (int) ($row['b'] ?? 0);
    }

    /** @return string platform | tenant | default | own: who decided the space of the client */
    public static function limitSource(?int $tenant): string
    {
        self::ensureTables();
        if ($tenant !== null) {
            $rows = self::first('SELECT COUNT(*) AS n FROM proctoring_limits WHERE tenant_id = ' . $tenant);
            if ((int) ($rows['n'] ?? 0) > 0) {
                return 'tenant';
            }
            $rows = self::first('SELECT COUNT(*) AS n FROM proctoring_limits WHERE tenant_id = 0');
            if ((int) ($rows['n'] ?? 0) > 0) {
                return 'default';
            }
        }

        return 'own';
    }

    /**
     * @return int bytes the client may keep, 0 for no limit. A tenant follows what the platform set for it, else the platform's default for tenants, else
     *             its own setting; as soon as the platform sets either, what a tenant writes in its own settings no longer counts.
     */
    public static function limitBytes(?int $tenant): int
    {
        self::ensureTables();
        $mb = null;
        if ($tenant !== null) {
            $row = self::first('SELECT limit_mb FROM proctoring_limits WHERE tenant_id = ' . $tenant);
            $mb = $row === null ? null : (int) $row['limit_mb'];
            if ($mb === null) {
                $row = self::first('SELECT limit_mb FROM proctoring_limits WHERE tenant_id = 0');
                $mb = $row === null ? null : (int) $row['limit_mb'];
            }
        }
        if ($mb === null) {
            $mb = self::cleanMb(self::settingOf('Proctoring_storage_limit_mb', $tenant) ?? '0');
        }

        return $mb * 1048576;
    }

    /** the platform sets the space of one client (tenant id), or the default for every client (0); null takes the row away */
    public static function setLimit(int $tenant, ?int $mb, int $by): bool
    {
        self::ensureTables();
        if ($tenant < 0 || $by <= 0) {
            return false;
        }
        $old = self::first('SELECT limit_mb FROM proctoring_limits WHERE tenant_id = ' . $tenant);
        sql_query('DELETE FROM proctoring_limits WHERE tenant_id = ' . $tenant);
        if ($mb !== null) {
            sql_query('INSERT INTO proctoring_limits (tenant_id, limit_mb) VALUES (' . $tenant . ', ' . self::cleanMb($mb) . ')');
        }
        ProctoringAudit::record('proctoring.storage_limit_changed', $tenant === 0 ? 'Default space for proctoring recordings changed' : 'Space for the proctoring recordings of a client changed', 'Proctoring Storage Limit', 0,
            ['Tenant' => $tenant === 0 ? 'default' : (string) $tenant, 'Old megabytes' => $old === null ? 'none' : (string) $old['limit_mb'], 'New megabytes' => $mb === null ? 'none' : (string) self::cleanMb($mb)], $by);

        return true;
    }

    /** @return array [tenant id => ['mb' => limit, 'used' => bytes]], the default of the tenants under 0 */
    public static function overview(): array
    {
        self::ensureTables();
        $out = [];
        $result = sql_query('SELECT tenant_id, limit_mb FROM proctoring_limits');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $out[(int) $row['tenant_id']] = ['mb' => (int) $row['limit_mb'], 'used' => 0];
        }
        $result = sql_query('SELECT tenant_id, SUM(bytes) AS b FROM proctoring_media WHERE deleted_at IS NULL AND tenant_id IS NOT NULL GROUP BY tenant_id');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $id = (int) $row['tenant_id'];
            $out[$id] = ['mb' => $out[$id]['mb'] ?? null, 'used' => (int) $row['b']];
        }
        ksort($out);

        return $out;
    }

    /** the administrators are told once a month at 70, 90 and 100 per cent of the space */
    private static function tellStorage(?int $tenant, int $limit, int $used): void
    {
        foreach (self::LEVELS as $level) {
            if ($used * 100 < $level * $limit) {
                continue;
            }
            if (!self::claim($tenant, 'storage', $level . '-' . date('Y-m'))) {
                continue;
            }
            ProctoringAudit::record('proctoring.storage_warning', 'The space for proctoring recordings passed ' . $level . '% ', 'Proctoring Storage Warning', 0,
                ['Level' => $level . '%', 'Used megabytes' => (int) round($used / 1048576), 'Space megabytes' => (int) round($limit / 1048576)], null);
            if ($level >= 100 && $tenant !== null && class_exists('ProctoringNotify')) {
                ProctoringNotify::platform('space_full', 'A client has no space left for proctoring recordings', ['The proctoring recording space of client ' . $tenant . ' is full (' . (int) round($used / 1048576) . ' MB of ' . (int) round($limit / 1048576) . ' MB). New recordings are not kept for it until it frees space or is given more.'], (string) $tenant);
            }
            self::mail($tenant, $level >= 100 ? 'Your proctoring recording space is full' : 'Your proctoring recording space is ' . $level . '% used',
                'Your account has used ' . (int) round($used / 1048576) . ' MB of ' . (int) round($limit / 1048576) . " MB for proctoring recordings.\n\n"
                . ($level >= 100 ? "It is full: new recordings are not kept until you free space (download and delete recordings in Proctoring > Attempts) or ask for more space. The violations of each attempt are still recorded.\n" : "Download and delete recordings you no longer need in Proctoring > Attempts, or ask for more space.\n"));
        }
    }

    /** @return bool true the first time a notice (kind and ref) is asked for a client, false after: a message is sent once */
    public static function once(?int $tenant, string $kind, string $ref): bool
    {
        self::ensureTables();

        return self::claim($tenant, $kind, $ref);
    }

    /** @return string|null the value a client wrote for a setting of the plugin (its own row, not the platform's), null when it wrote none */
    public static function setting(string $name, ?int $tenant): ?string
    {
        return self::settingOf($name, $tenant);
    }

    private static function claim(?int $tenant, string $kind, string $ref): bool
    {
        $id = (int) ($tenant ?? 0);
        $exists = self::first('SELECT ref FROM proctoring_notices WHERE tenant_id = ' . $id . " AND kind = '" . sql_escape_string($kind) . "' AND ref = '" . sql_escape_string($ref) . "'");
        if ($exists !== null) {
            return false;
        }

        return (bool) sql_query('INSERT INTO proctoring_notices (tenant_id, kind, ref) VALUES (' . $id . ", '" . sql_escape_string($kind) . "', '" . sql_escape_string($ref) . "')");
    }

    // ---- the e-mail to the administrators of a client

    /** @return string[] valid addresses of the administrators of the client */
    public static function adminEmails(?int $tenant): array
    {
        if (self::$adminEmails !== null) {
            return array_values((self::$adminEmails)($tenant));
        }
        $groups = [];
        try {
            $acl = \FormaLms\lib\Forma::getAclManager();
            foreach ([ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN] as $group) {
                $id = (int) $acl->getGroupST($group);
                if ($id > 0) {
                    $groups[] = $id;
                }
            }
        } catch (\Throwable $e) {
            return [];
        }
        if (!$groups) {
            return [];
        }
        $out = [];
        $result = sql_query('SELECT DISTINCT u.email FROM core_user u JOIN core_group_members m ON m.idstMember = u.idst WHERE ' . ($tenant === null ? 'u.tenant_id IS NULL' : 'u.tenant_id = ' . $tenant) . ' AND u.valid = 1 AND m.idst IN (' . implode(',', $groups) . ')');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $email = trim((string) ($row['email'] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $out[strtolower($email)] = $email;
            }
        }

        return array_values($out);
    }

    private static function mail(?int $tenant, string $subject, string $body): void
    {
        $to = self::adminEmails($tenant);
        if (!$to) {
            return;
        }
        try {
            if (self::$mailer !== null) {
                (self::$mailer)($to, $subject, $body);
            } else {
                \FormaLms\lib\Mailer\FormaMailer::getInstance()->SendMail($to, $subject, nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')));
            }
        } catch (\Throwable $e) {
            // a notice that cannot be e-mailed must never stop the job that caused it
        }
    }

    // ---- the learner's consent

    /** the learner ticked the proctoring rules and started the attempt: the moment and which text of the rules are kept (once per attempt) */
    public static function recordConsent(int $idTrack, int $userId, string $rules): bool
    {
        self::ensureTables();
        if ($idTrack <= 0 || $userId <= 0) {
            return false;
        }
        if (self::first('SELECT testtrack_id FROM proctoring_consent WHERE testtrack_id = ' . $idTrack) !== null) {
            return true;
        }

        return (bool) sql_query('INSERT INTO proctoring_consent (testtrack_id, user_id, rules_hash) VALUES (' . $idTrack . ', ' . $userId . ", '" . sha1($rules) . "')");
    }

    private static function first(string $sql): ?array
    {
        $result = sql_query($sql);
        $row = $result ? sql_fetch_assoc($result) : false;

        return is_array($row) ? $row : null;
    }
}

require_once __DIR__ . '/ProctoringNotify.php';
