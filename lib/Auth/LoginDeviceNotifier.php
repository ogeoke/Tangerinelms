<?php

namespace Tangerine365\lib\Auth;

/**
 * Tells a user when their account is signed in from a device or network we have not seen before.
 *
 * A "device" is the browser family plus the operating system; a "network" is the /24 (IPv4) or /64 (IPv6) the request
 * came from, so a changing address on the same connection does not look like a new sign-in. Known combinations are
 * kept per user; the first sign-in we ever see for a user only records a baseline and sends nothing.
 *
 * Call onSignIn() once a sign-in is complete (after the second factor, if any). It never throws and never blocks a login.
 */
final class LoginDeviceNotifier
{
    private const TABLE = 'core_user_login_devices';
    private const MAX_KNOWN_PER_USER = 25;

    public static function onSignIn(int $idst): void
    {
        try {
            if ($idst <= 0) {
                return;
            }
            // on 1Gov only administrators and super administrators are notified (learners would mean a lot of mail)
            if (function_exists('is1Gov') && is1Gov()
                && !in_array(\Tangerine365\lib\Tangerine365::getAclManager()->getUserLevelId($idst), [ADMIN_GROUP_ADMIN, ADMIN_GROUP_GODADMIN], true)) {
                return;
            }
            if (!self::ensureTable()) {
                return;
            }
            // 1Gov users sign in through Gov Workspace, which owns that notification
            if (function_exists('is1GovImportedUsers') && !empty(is1GovImportedUsers([$idst]))) {
                return;
            }

            $client = self::describeClient((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
            $ip = self::clientIp();
            $network = self::networkOf($ip);
            $now = date('Y-m-d H:i:s');

            $known = self::knownRows($idst);
            foreach ($known as $row) {
                if ($row['device_hash'] === $client['hash'] && $row['network'] === $network) {
                    sql_query('UPDATE ' . self::TABLE . " SET last_seen = '$now', ip = '" . sql_escape_string($ip) . "' WHERE id = " . (int)$row['id']);

                    return;
                }
            }

            sql_query('INSERT INTO ' . self::TABLE . ' (idst, device_hash, network, ip, user_agent, first_seen, last_seen) VALUES ('
                . $idst . ", '" . $client['hash'] . "', '" . sql_escape_string($network) . "', '" . sql_escape_string($ip) . "', '"
                . sql_escape_string(mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)) . "', '$now', '$now')");
            self::prune($idst, array_column($known, 'id'));

            if (empty($known)) {
                return; // first sign-in we see for this user: baseline only
            }

            $deviceIsNew = !in_array($client['hash'], array_column($known, 'device_hash'), true);
            if (function_exists('sendLoginNotification')) {
                sendLoginNotification($idst, $ip, [
                    'device' => $client['label'],
                    'reason' => $deviceIsNew ? 'a device we have not seen before' : 'a network we have not seen before',
                    'time' => $now,
                ]);
            }
        } catch (\Throwable $e) {
            // a notification problem must never stop someone signing in
        }
    }

    /**
     * @return array{label:string,hash:string} e.g. "Chrome on Windows"
     */
    public static function describeClient(string $userAgent): array
    {
        $browser = 'Unknown browser';
        // order matters: Edge and Opera also say Chrome, Chrome also says Safari
        foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'CriOS' => 'Chrome'] as $token => $name) {
            if (stripos($userAgent, $token) !== false) {
                $browser = $name;
                break;
            }
        }
        if ($browser === 'Unknown browser' && stripos($userAgent, 'Safari') !== false) {
            $browser = 'Safari';
        }

        $os = 'unknown system';
        foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iOS', 'Mac OS X' => 'macOS', 'Macintosh' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'] as $token => $name) {
            if (stripos($userAgent, $token) !== false) {
                $os = $name;
                break;
            }
        }

        return ['label' => $browser . ' on ' . $os, 'hash' => hash('sha256', $browser . '|' . $os)];
    }

    /**
     * REMOTE_ADDR, or the first public address of X-Forwarded-For when REMOTE_ADDR is a private/reserved proxy.
     */
    public static function clientIp(): string
    {
        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $isPublic = fn($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        if ($remote !== '' && !$isPublic($remote) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            foreach (explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']) as $candidate) {
                $candidate = trim($candidate);
                if ($isPublic($candidate)) {
                    return $candidate;
                }
            }
        }

        return $remote !== '' ? $remote : 'unknown';
    }

    public static function networkOf(string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return $ip;
        }
        if (strlen($packed) === 4) {
            return implode('.', array_slice(array_map('ord', str_split($packed)), 0, 3)) . '.0/24';
        }

        return bin2hex(substr($packed, 0, 8)) . '/64';
    }

    private static function knownRows(int $idst): array
    {
        $rows = [];
        $res = sql_query('SELECT id, device_hash, network FROM ' . self::TABLE . ' WHERE idst = ' . $idst);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** keep only the most recently seen combinations */
    private static function prune(int $idst, array $knownIds): void
    {
        if (count($knownIds) < self::MAX_KNOWN_PER_USER) {
            return;
        }
        $keep = [];
        $res = sql_query('SELECT id FROM ' . self::TABLE . ' WHERE idst = ' . $idst . ' ORDER BY last_seen DESC, id DESC');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $keep[] = (int)$row['id'];
        }
        $drop = array_slice($keep, self::MAX_KNOWN_PER_USER);
        if (!empty($drop)) {
            sql_query('DELETE FROM ' . self::TABLE . ' WHERE id IN (' . implode(',', $drop) . ')');
        }
    }

    private static function ensureTable(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }

        $create = isMssql()
            ? "IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = '" . self::TABLE . "')
               CREATE TABLE " . self::TABLE . " (
                   id INT IDENTITY(1,1) PRIMARY KEY,
                   idst INT NOT NULL,
                   device_hash VARCHAR(64) NOT NULL,
                   network VARCHAR(64) NOT NULL,
                   ip VARCHAR(45) NOT NULL,
                   user_agent VARCHAR(255) NULL,
                   first_seen DATETIME NOT NULL,
                   last_seen DATETIME NOT NULL,
                   CONSTRAINT uq_login_devices UNIQUE (idst, device_hash, network)
               )"
            : 'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                   id INT AUTO_INCREMENT PRIMARY KEY,
                   idst INT NOT NULL,
                   device_hash VARCHAR(64) NOT NULL,
                   network VARCHAR(64) NOT NULL,
                   ip VARCHAR(45) NOT NULL,
                   user_agent VARCHAR(255) NULL,
                   first_seen DATETIME NOT NULL,
                   last_seen DATETIME NOT NULL,
                   UNIQUE KEY uq_login_devices (idst, device_hash, network)
               )';

        return $ready = (bool)sql_query($create);
    }
}
