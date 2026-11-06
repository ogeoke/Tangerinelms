<?php

namespace Plugin\Gamification\Install;

/**
 * The runtime side of the installer invariant: no Gamification code may
 * operate on a database schema that has not passed SchemaInstaller's
 * verification for THIS version of the plugin.
 *
 * SchemaInstaller writes a marker (Enterprise settings row "_schema_verified"
 * = fingerprint of the schema statements) only after a successful
 * install / update / verification. ready() compares it with the fingerprint
 * of the installed schema.sql: one indexed query, cached per request and
 * connection - no schema introspection per request. A failed or partial
 * install, a foreign schema (its settings table has no setting_key /
 * setting_value, or no marker) and plugin code whose schema changed but
 * whose update has not run are all "not ready".
 *
 * Enforced in Db::current() - the one way services, repositories,
 * controllers, listeners and scheduled jobs obtain the database - and
 * checked early by the controllers to show a clear message.
 */
final class SchemaGuard
{
    /** @var array<int, bool> connection object id => verdict */
    private static array $cache = [];

    /** @param object $conn Tangerine365 driver; @param string $driver 'mysqli' or 'mssql' */
    public static function ready($conn, string $driver): bool
    {
        $id = spl_object_id($conn);
        if (!isset(self::$cache[$id])) {
            try {
                self::$cache[$id] = (new SchemaInstaller($conn, $driver))->markerMatches();
            } catch (\Throwable $e) {
                self::$cache[$id] = false;
            }
        }
        return self::$cache[$id];
    }

    /** @throws SchemaNotReadyException */
    public static function assertReady($conn, string $driver): void
    {
        if (!self::ready($conn, $driver)) {
            throw new SchemaNotReadyException();
        }
    }

    /** The LMS request's connection. */
    public static function readyForLms(): bool
    {
        $conn = \Tangerine365\db\DbConn::getInstance();
        return self::ready($conn, $conn instanceof \Tangerine365\db\drivers\Mssql ? 'mssql' : 'mysqli');
    }

    /** Forget cached verdicts (after install / update / activate, and in tests). */
    public static function reset(): void
    {
        self::$cache = [];
    }
}
