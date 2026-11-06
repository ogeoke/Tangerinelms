<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;

/**
 * The two clocks plugin timestamps use (M7 / M8a):
 *   - columns written by PHP (badge awarded_at, achievement unlocked_at,
 *     challenge, quiz and poll times) hold the LMS-local wall time (PHP's
 *     default zone, DST-aware);
 *   - columns defaulted by the database (xp_ledger.created_at,
 *     notifications.created_at) hold the database's CURRENT_TIMESTAMP: the
 *     server zone, or with Tangerine365's set_mysql_tz the fixed offset PHP had
 *     when the connection opened. Either way a fixed offset from UTC,
 *     measured once (rounded to 15 minutes).
 * This converts between them exactly per value (no hard-coded hours), and
 * gives the SQL expression that puts a database-clock column on the
 * LMS-local basis for cross-source ORDERING (shifted by the current
 * local offset; values on the other side of a DST change sort up to the
 * DST difference off, which never affects filters or displayed times).
 */
final class DatabaseClock
{
    private Db $db;
    private ?int $offset = null;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** Seconds the database wall clock is ahead of UTC. */
    public function offset(): int
    {
        if ($this->offset === null) {
            $row = $this->db->selectAcrossTenants('SELECT CURRENT_TIMESTAMP AS n');
            $wall = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', substr((string)($row[0]['n'] ?? ''), 0, 19), new \DateTimeZone('UTC'));
            $this->offset = $wall === false ? 0 : (int)(round(($wall->getTimestamp() - time()) / 900) * 900);
        }
        return $this->offset;
    }

    /** The database-clock wall time of an instant (for comparing with a database-clock column). */
    public function toDatabase(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->modify(sprintf('%+d seconds', $this->offset()));
    }

    /** A database-clock wall value as an LMS-local time. */
    public function fromDatabase(string $wall): \DateTimeImmutable
    {
        $utc = new \DateTimeImmutable(substr($wall, 0, 19), new \DateTimeZone('UTC'));
        return $utc->modify(sprintf('%+d seconds', -$this->offset()))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    /** An LMS-local wall value (PHP-written column). */
    public static function fromLocal(string $wall): \DateTimeImmutable
    {
        return new \DateTimeImmutable(substr($wall, 0, 19), new \DateTimeZone(date_default_timezone_get()));
    }

    /**
     * SQL expression of a database-clock column on the LMS-local basis, for
     * ORDER BY across sources (see the class note). Engine-specific syntax
     * kept here: MySQL DATE_ADD / SQL Server DATEADD.
     */
    public function localSortExpression(string $column): string
    {
        if (!preg_match('/^[a-z0-9_]+\.[a-z_]+$/', $column)) {
            throw new \InvalidArgumentException('Column expected.');
        }
        $shift = (new \DateTimeImmutable('now'))->getOffset() - $this->offset();
        if ($shift === 0) {
            return $column;
        }
        return $this->db->driver() === Db::MSSQL
            ? 'DATEADD(second, ' . (int)$shift . ', ' . $column . ')'
            : 'DATE_ADD(' . $column . ', INTERVAL ' . (int)$shift . ' SECOND)';
    }
}
