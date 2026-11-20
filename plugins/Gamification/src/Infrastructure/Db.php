<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * Database access for the Gamification plugin, on top of Tangerine365's own
 * connection (Tangerine365\db\DbConn and its Mysqli / Mssql drivers): the same
 * connection, the same transactions, no second connection architecture.
 *
 * SQL is written as a developer-controlled template:
 *
 *   SELECT l.id, l.name FROM {levels} l
 *   WHERE {tenant:l} AND l.min_xp <= :xp ORDER BY l.min_xp
 *
 *   {levels}         a Gamification table, from the TABLES allow-list
 *   {tenant}         this Db's TenantScope predicate (tenant_id = 7 / IS NULL)
 *   {tenant:alias}   the same, for a table alias
 *   :name            a typed value (SqlValue, or int/bool/null/string/DateTime)
 *
 * Values are never concatenated: every placeholder is rendered by SqlValue
 * rules as a literal that no driver rewrite can alter (see SqlValue). The
 * template itself may not contain string literals, quotes, comments, ";",
 * "?", "%", brackets or the constructs Tangerine365's drivers rewrite, so no data
 * and no user input can reach the SQL text except through a placeholder.
 * Identifiers (tables, columns, aliases, ORDER BY) come from code:
 * tables are allow-listed, other identifiers are validated, and ORDER BY
 * input goes through orderBy() and an explicit map.
 *
 * Tenant scope is enforced by the helpers: select()/execute() templates must
 * contain {tenant}; insert() sets tenant_id from the scope and refuses a
 * caller-supplied one; update() appends the tenant predicate itself.
 */
final class Db
{
    public const MYSQL = 'mysql';
    public const MSSQL = 'mssql';

    /** Gamification tables that templates may reference as {name}. */
    public const TABLES = [
        'settings', 'levels', 'rules', 'badges', 'achievements', 'user_state', 'processed_events', 'event_log',
        'xp_ledger', 'user_badges', 'user_achievements', 'notifications', 'audit_log', 'challenges',
        'challenge_participants', 'streak_log', 'leaderboard_cache', 'polls', 'poll_options', 'poll_responses',
        'poll_response_options', 'quizzes', 'quiz_questions', 'quiz_options', 'quiz_attempts', 'quiz_answers',
        'event_outbox', 'challenge_progress',
        'rewards', 'reward_redemptions', 'challenge_gift_awards', 'reward_events', 'reward_operations',
        'badge_shares', 'ob_keys', 'ob_credentials',
    ];
    public const TABLE_PREFIX = 'learning_gamification_';

    /**
     * Core LMS tables the plugin may READ (never write), as {core_<name>}.
     * The name is Tangerine365's framework prefix (prefix_fw, "core" by default)
     * plus the suffix, like core's own %adm_ token.
     */
    public const CORE_TABLES = ['core_setting' => 'setting', 'core_user' => 'user', 'core_domain_configs' => 'domain_configs'];

    /**
     * LMS tables the plugin may READ (never write), as {lms_<name>}: the LMS
     * prefix (prefix_lms, "learning" by default) plus the suffix, like core's
     * own %lms_ token. Used only by the event integration to confirm what an
     * LMS event reports against the persisted state.
     */
    public const LMS_TABLES = [
        'lms_course' => 'course', 'lms_courseuser' => 'courseuser', 'lms_organization' => 'organization',
        'lms_commontrack' => 'commontrack', 'lms_testtrack' => 'testtrack', 'lms_test' => 'test',
        'lms_certificate_assign' => 'certificate_assign', 'lms_aggregated_cert_assign' => 'aggregated_cert_assign', 'lms_certificate' => 'certificate',
        'lms_competence_user' => 'competence_user',
    ];

    /**
     * Operational tables that trusted maintenance code (the event outbox
     * worker, src/Integration/Outbox) may lock and write ACROSS tenants: each
     * row carries its own tenant_id, which the worker turns into the
     * TenantScope it processes the row under. Nothing else may be written
     * across tenants.
     */
    public const MAINTENANCE_TABLES = ['event_outbox', 'reward_operations', 'challenge_gift_awards', 'rewards'];

    /**
     * Append-only tables: no UPDATE or DELETE through Db, ever. Corrections
     * are new rows (a reversal points at the original ledger row). A quiz
     * attempt is stored complete and scored in one transaction (Phase 5C):
     * neither it nor its answers ever change afterwards.
     */
    public const IMMUTABLE_TABLES = ['xp_ledger', 'quiz_attempts', 'quiz_answers', 'reward_events'];

    /**
     * Constructs a template may not contain: quoting and comments (no string
     * literals in templates), statement separators, PDO placeholders, Tangerine365's
     * %prefix tokens, and the functions/keywords the Mysqli / Mssql drivers
     * rewrite (translateQuery / correctQuery). Paging goes through select().
     */
    private const TEMPLATE_HAZARDS = [
        '/[\'"`\\\\;?%\[\]#]/' => 'quotes, backslashes, ";", "?", "%", "#" and brackets',
        '/--|\/\*|\*\//' => 'SQL comments',
        '/\b(ISNULL|CONVERT|DATEDIFF|DATE_FORMAT|UNIX_TIMESTAMP|LAST_INSERT_ID|SCOPE_IDENTITY|GETDATE|GETUTCDATE|NOW|NEWID|CHARINDEX|STRING_AGG)\s*\(/i' => 'driver-rewritten functions',
        '/\b(LIMIT|TOP|OFFSET|FETCH|BIT|IDENTITY|OUTFILE|DUMPFILE|EXEC|EXECUTE|GO)\b/i' => 'driver-rewritten or unsafe keywords',
        '/@@/' => 'server variables',
        '/\bWHERE\s+(1\b|:)/i' => 'a WHERE clause starting with a number or placeholder (the MSSQL driver deletes "WHERE 1 AND" / "WHERE 1")',
    ];

    /** @var object Tangerine365\db\DbConn driver instance */
    private $conn;
    private string $driver;
    private TenantScope $scope;

    /** @var \WeakMap<object, array{depth: int, rollbackOnly: bool}> transaction state per connection */
    private static ?\WeakMap $transactions = null;

    /**
     * @param object $conn Tangerine365 DbConn driver (Tangerine365\db\drivers\Mysqli or Mssql)
     * @param string $driver self::MYSQL or self::MSSQL
     */
    public function __construct($conn, string $driver, TenantScope $scope)
    {
        if (!in_array($driver, [self::MYSQL, self::MSSQL], true)) {
            throw new \InvalidArgumentException('Unknown database driver.');
        }
        $this->conn = $conn;
        $this->driver = $driver;
        $this->scope = $scope;
    }

    /**
     * Db for the current LMS request: Tangerine365's connection and the request's
     * TenantScope. The one way runtime code obtains the database, so it is
     * where the installer invariant is enforced: it refuses when the schema
     * has not been verified for this plugin version (SchemaGuard).
     *
     * @throws \Plugin\Gamification\Install\SchemaNotReadyException
     */
    public static function current(): self
    {
        $conn = \Tangerine365\db\DbConn::getInstance();
        $driver = self::driverOf($conn);
        \Plugin\Gamification\Install\SchemaGuard::assertReady($conn, $driver === self::MSSQL ? 'mssql' : 'mysqli');
        return new self($conn, $driver, TenantScope::current());
    }

    /**
     * Db for trusted maintenance code without a request (the event outbox
     * worker run from cron): Tangerine365's connection, the same schema guard, and
     * the Enterprise scope as a placeholder - such code works across tenants
     * only through the *AcrossTenants helpers on MAINTENANCE_TABLES, and
     * processes each row under its own tenant (withScope). Never use it for
     * request-driven work.
     *
     * @throws \Plugin\Gamification\Install\SchemaNotReadyException
     */
    public static function system(): self
    {
        $conn = \Tangerine365\db\DbConn::getInstance();
        $driver = self::driverOf($conn);
        \Plugin\Gamification\Install\SchemaGuard::assertReady($conn, $driver === self::MSSQL ? 'mssql' : 'mysqli');
        return new self($conn, $driver, TenantScope::forTenant(null));
    }

    /** Same connection, another trusted scope (e.g. a listener acting for a learner's tenant). */
    public function withScope(TenantScope $scope): self
    {
        return new self($this->conn, $this->driver, $scope);
    }

    public static function driverOf($conn): string
    {
        return $conn instanceof \Tangerine365\db\drivers\Mssql ? self::MSSQL : self::MYSQL;
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function scope(): TenantScope
    {
        return $this->scope;
    }

    public static function table(string $name): string
    {
        if (!in_array($name, self::TABLES, true)) {
            throw new \InvalidArgumentException('Unknown Gamification table "' . $name . '".');
        }
        return self::TABLE_PREFIX . $name;
    }

    /** Full name of an allow-listed LMS table (read-only use). */
    public static function lmsTable(string $name): string
    {
        if (!isset(self::LMS_TABLES[$name])) {
            throw new \InvalidArgumentException('LMS table "' . $name . '" is not readable by Gamification.');
        }
        $prefix = class_exists(\Tangerine365\lib\Get::class) ? (string)\Tangerine365\lib\Get::cfg('prefix_lms', 'learning') : 'learning';
        return self::identifier($prefix . '_' . self::LMS_TABLES[$name]);
    }

    /** Full name of an allow-listed core table (read-only use). */
    public static function coreTable(string $name): string
    {
        if (!isset(self::CORE_TABLES[$name])) {
            throw new \InvalidArgumentException('Core table "' . $name . '" is not readable by Gamification.');
        }
        $prefix = class_exists(\Tangerine365\lib\Get::class) ? (string)\Tangerine365\lib\Get::cfg('prefix_fw', 'core') : 'core';
        return self::identifier($prefix . '_' . self::CORE_TABLES[$name]);
    }

    /**
     * Whether a table in the current database has a column. The table is
     * a Gamification table name or an allow-listed core table.
     */
    public function columnExists(string $table, string $column): bool
    {
        $name = isset(self::CORE_TABLES[$table]) ? self::coreTable($table) : (isset(self::LMS_TABLES[$table]) ? self::lmsTable($table) : self::table($table));
        $params = ['t' => SqlValue::string($name), 'c' => SqlValue::string(self::identifier($column))];
        $sql = $this->driver === self::MSSQL
            ? 'SELECT COUNT(*) AS n FROM sys.columns WHERE object_id = OBJECT_ID(:t) AND name = :c'
            : 'SELECT COUNT(*) AS n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c';
        $rows = $this->selectAcrossTenants($sql, $params);
        return (int)($rows[0]['n'] ?? 0) > 0;
    }

    /** Validates a developer-supplied identifier (column or alias) and returns it unchanged. */
    public static function identifier(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $name)) {
            throw new \InvalidArgumentException('Invalid SQL identifier.');
        }
        return $name;
    }

    /**
     * An ORDER BY clause from an allow-list: $allowed maps request keys to
     * developer-written column expressions. Unknown keys fall back to
     * $default; the direction is normalised to ASC/DESC.
     */
    public static function orderBy(?string $requested, array $allowed, string $default, ?string $direction = 'asc'): string
    {
        $key = ($requested !== null && array_key_exists($requested, $allowed)) ? $requested : $default;
        if (!array_key_exists($key, $allowed)) {
            throw new \InvalidArgumentException('The default sort key is not in the allow-list.');
        }
        return ' ORDER BY ' . $allowed[$key] . (strtolower((string)$direction) === 'desc' ? ' DESC' : ' ASC');
    }

    // ------------------------------------------------------------------ queries

    /**
     * Rows (associative arrays) of a tenant-scoped SELECT. With $limit, the
     * template must have an ORDER BY; paging is added per driver.
     *
     * @return array<int, array<string, mixed>>
     */
    public function select(string $template, array $params = [], ?int $limit = null, int $offset = 0): array
    {
        $this->requireTenantToken($template);
        return $this->fetchAll($this->pagedSql($this->compile($template, $params), $template, $limit, $offset));
    }

    /**
     * A tenant-scoped SELECT read row by row: $each receives every row as it
     * is fetched and nothing is accumulated here, so a long narrow result
     * (e.g. an export's key set) costs only the driver's own buffer. One
     * statement, so the rows come from one consistent read. Run no other
     * query from $each (SQL Server streams the result on the connection).
     *
     * @param callable(array<string, mixed>): void $each
     * @return int rows read
     */
    public function selectEach(string $template, array $params, callable $each): int
    {
        $this->requireTenantToken($template);
        $result = $this->run($this->compile($template, $params));
        $n = 0;
        while (($row = $this->conn->fetch_assoc($result)) !== false && $row !== null) {
            $each($row);
            $n++;
        }
        return $n;
    }

    /**
     * A SELECT that deliberately spans tenants (maintenance / reporting across
     * the whole install). Never used for request-driven reads.
     *
     * @return array<int, array<string, mixed>>
     */
    public function selectAcrossTenants(string $template, array $params = [], ?int $limit = null, int $offset = 0): array
    {
        return $this->fetchAll($this->pagedSql($this->compile($template, $params), $template, $limit, $offset));
    }

    /**
     * A tenant-scoped SELECT that locks the rows it reads until the
     * transaction ends, and always reads the latest committed data (not an
     * older snapshot). The template marks where SQL Server's table hint
     * goes with {lock}, right after the table alias:
     *
     *   SELECT xp_total FROM {user_state} s {lock} WHERE {tenant:s} AND s.user_id = :u
     *
     * MySQL / MariaDB: "... FOR UPDATE"; SQL Server: WITH (UPDLOCK, ROWLOCK, HOLDLOCK).
     * Must run inside transaction().
     *
     * @return array<int, array<string, mixed>>
     */
    public function selectForUpdate(string $template, array $params = []): array
    {
        if (!$this->inTransaction()) {
            throw new \LogicException('selectForUpdate() needs an open transaction.');
        }
        if (substr_count($template, '{lock}') !== 1) {
            throw new \InvalidArgumentException('selectForUpdate() templates need exactly one {lock} marker after the table.');
        }
        $this->requireTenantToken($template);
        $sql = $this->compile(str_replace('{lock}', $this->driver === self::MSSQL ? 'WITH (UPDLOCK, ROWLOCK, HOLDLOCK)' : '', $template), $params);
        return $this->fetchAll($this->driver === self::MSSQL ? $sql : $sql . ' FOR UPDATE');
    }

    public function selectOne(string $template, array $params = []): ?array
    {
        $rows = $this->select($template, $params);
        return $rows[0] ?? null;
    }

    /** First column of the first row, or null. */
    public function scalar(string $template, array $params = [])
    {
        $row = $this->selectOne($template, $params);
        return $row === null ? null : reset($row);
    }

    /**
     * Inserts one row into a Gamification table and returns its id.
     * tenant_id is always taken from the TenantScope.
     *
     * @param array<string, mixed> $row column => value (SqlValue or raw scalar)
     */
    public function insert(string $table, array $row): int
    {
        if (array_key_exists('tenant_id', $row) || array_key_exists('id', $row)) {
            throw new \InvalidArgumentException('insert() sets id and tenant_id itself.');
        }
        if ($row === []) {
            throw new \InvalidArgumentException('Nothing to insert.');
        }
        $row = ['tenant_id' => SqlValue::nullableInt($this->scope->insertValue())] + $row;
        $columns = [];
        $values = [];
        foreach ($row as $column => $value) {
            $columns[] = self::identifier((string)$column);
            $values[] = $this->literal(SqlValue::from($value));
        }
        $name = self::table($table);
        if ($this->driver === self::MSSQL) {
            $rows = $this->fetchAll('INSERT INTO ' . $name . ' (' . implode(', ', $columns) . ') OUTPUT INSERTED.id VALUES (' . implode(', ', $values) . ')');
            if (!isset($rows[0]['id'])) {
                throw new DbException('Insert did not return an id.');
            }
            return (int)$rows[0]['id'];
        }
        $this->run('INSERT INTO ' . $name . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
        $id = (int)$this->conn->insert_id();
        if ($id <= 0) {
            throw new DbException('Insert did not return an id.');
        }
        return $id;
    }

    /**
     * Updates rows of a Gamification table that match $whereTemplate AND the
     * tenant scope. Returns the number of rows changed.
     *
     * @param array<string, mixed> $set column => value
     */
    public function update(string $table, array $set, string $whereTemplate, array $params = []): int
    {
        if (in_array($table, self::IMMUTABLE_TABLES, true)) {
            throw new \LogicException('"' . $table . '" is append-only and cannot be updated.');
        }
        if ($set === [] || array_key_exists('tenant_id', $set) || array_key_exists('id', $set)) {
            throw new \InvalidArgumentException('update() needs columns to set and never changes id or tenant_id.');
        }
        $assignments = [];
        foreach ($set as $column => $value) {
            $assignments[] = self::identifier((string)$column) . ' = ' . $this->literal(SqlValue::from($value));
        }
        $where = $this->compile($whereTemplate, $params);
        return $this->affected('UPDATE ' . self::table($table) . ' SET ' . implode(', ', $assignments) . ' WHERE (' . $where . ') AND ' . $this->scope->predicate());
    }

    /**
     * Runs a tenant-scoped INSERT ... SELECT / UPDATE / DELETE template (for
     * example an atomic "SET xp_total = xp_total + :delta") and returns the
     * number of affected rows.
     */
    public function execute(string $template, array $params = []): int
    {
        $this->requireTenantToken($template);
        if (preg_match('/\{(core|lms)_/', $template)) {
            throw new \InvalidArgumentException('Core LMS tables are read-only for Gamification.');
        }
        foreach (self::IMMUTABLE_TABLES as $immutable) {
            if (preg_match('/^\s*(UPDATE|DELETE)\b/i', $template) && strpos($template, '{' . $immutable . '}') !== false) {
                throw new \LogicException('"' . $immutable . '" is append-only: no UPDATE or DELETE.');
            }
        }
        return $this->affected($this->compile($template, $params));
    }

    /**
     * insert(), unless a row of this tenant already has the same value in
     * the $unique column (which must carry a UNIQUE index): returns the new
     * id, or null when the row already existed.
     *
     * Single statements and no transaction control, so it may run inside a
     * transaction the LMS owns and then commits or rolls back with it. A
     * pre-check avoids the duplicate-key error in the common case; a lost
     * race (another connection inserted the same value meanwhile) surfaces
     * as a duplicate-key error, recognised from the driver's message or by
     * re-reading. MySQL's error does not end the surrounding transaction
     * (statement rollback) and neither does SQL Server's 2627 / 2601
     * (statement-terminating, XACT_ABORT is off).
     *
     * @param array<string, mixed> $row as insert()
     */
    public function insertIfAbsent(string $table, array $row, string $unique): ?int
    {
        if (!array_key_exists($unique, $row)) {
            throw new \InvalidArgumentException('insertIfAbsent() needs the unique column\'s value.');
        }
        $exists = fn(): bool => $this->fetchAll('SELECT id FROM ' . self::table($table) . ' WHERE ' . $this->scope->predicate()
            . ' AND ' . self::identifier($unique) . ' = ' . $this->literal(SqlValue::from($row[$unique]))) !== [];
        if ($exists()) {
            return null;
        }
        try {
            return $this->insert($table, $row);
        } catch (DbException $e) {
            if (stripos($e->getMessage(), 'duplicate') !== false || $exists()) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * Claims rows of a MAINTENANCE table for this caller: a locking SELECT
     * that skips rows other connections hold locked, so concurrent workers
     * never wait for, or claim, the same row. Must run inside transaction()
     * (the claim's short transaction); the template needs an ORDER BY and a
     * {lock} marker after the table alias:
     *
     *   SELECT o.id FROM {event_outbox} o {lock} WHERE o.status = :s ORDER BY o.occurred_at, o.id
     *
     * MySQL 8 / MariaDB 10.6+: "... LIMIT n FOR UPDATE SKIP LOCKED";
     * SQL Server: WITH (UPDLOCK, READPAST, ROWLOCK) + OFFSET / FETCH.
     *
     * @return array<int, array<string, mixed>>
     */
    public function lockAcrossTenants(string $template, array $params, int $limit): array
    {
        if (!$this->inTransaction()) {
            throw new \LogicException('lockAcrossTenants() needs an open transaction.');
        }
        if (substr_count($template, '{lock}') !== 1) {
            throw new \InvalidArgumentException('lockAcrossTenants() templates need exactly one {lock} marker after the table.');
        }
        self::requireMaintenance($template);
        $sql = $this->compile(str_replace('{lock}', $this->driver === self::MSSQL ? 'WITH (UPDLOCK, READPAST, ROWLOCK)' : '', $template), $params);
        $sql = $this->pagedSql($sql, $template, $limit, 0);
        return $this->fetchAll($this->driver === self::MSSQL ? $sql : $sql . ' FOR UPDATE SKIP LOCKED');
    }

    /**
     * An UPDATE / DELETE on MAINTENANCE tables that deliberately spans
     * tenants (the outbox worker: claims, state changes, cleanup). Returns
     * the number of affected rows.
     */
    public function executeAcrossTenants(string $template, array $params = []): int
    {
        self::requireMaintenance($template);
        return $this->affected($this->compile($template, $params));
    }

    private static function requireMaintenance(string $template): void
    {
        preg_match_all('/\{([a-z_]+)\}/', $template, $m);
        $tables = array_diff($m[1], ['lock']);
        if ($tables === [] || array_diff($tables, self::MAINTENANCE_TABLES) !== []) {
            throw new \InvalidArgumentException('Only maintenance tables may be written across tenants.');
        }
    }

    // ------------------------------------------------------------------ transactions

    /**
     * Runs $work in one database transaction and returns its result.
     *
     * Tangerine365's drivers cannot nest transactions (MySQL "START TRANSACTION"
     * implicitly commits an open one; PDO sqlsrv refuses a second
     * beginTransaction), so there are no savepoints: a transaction() inside
     * another joins the outermost one. If an inner block throws, the whole
     * transaction is rolled back - even if the caller catches the exception,
     * the outer commit is refused. The plugin must not call transaction()
     * inside a transaction opened by core code it does not control.
     *
     * @throws \Throwable whatever $work throws, after the rollback
     */
    public function transaction(callable $work)
    {
        $state = $this->transactionState();
        $outermost = $state['depth'] === 0;
        if ($outermost) {
            if ($this->driver === self::MSSQL && (int)$this->serverVariable('TRANCOUNT') > 0) {
                throw new \LogicException('A transaction the plugin does not own is open on this connection.');
            }
            if ($this->driver === self::MYSQL) {
                // This plugin's transactions serialise with row locks and unique indexes, then
                // read the rows they decide on; under REPEATABLE READ a plain read made before a
                // lock would pin an older snapshot (e.g. RewardEngine nested in RuleEngine), so
                // run them at READ COMMITTED - SQL Server's default. Applies to this transaction only.
                $this->run('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            }
            if ($this->conn->start_transaction() === false) {
                throw new DbException('Could not start a transaction.');
            }
            $state['rollbackOnly'] = false;
        }
        $state['depth']++;
        $this->saveTransactionState($state);
        try {
            $result = $work($this);
        } catch (\Throwable $e) {
            $state = $this->transactionState();
            $state['depth']--;
            $state['rollbackOnly'] = true;
            $this->saveTransactionState($state);
            if ($outermost) {
                try {
                    $this->endTransaction(false);
                } catch (\Throwable $rollbackError) {
                    // The original failure is the one to report.
                    error_log('[Gamification] Rollback failed after an error: ' . $rollbackError->getMessage());
                }
            }
            throw $e;
        }
        $state = $this->transactionState();
        $state['depth']--;
        $this->saveTransactionState($state);
        if ($outermost) {
            if ($state['rollbackOnly']) {
                $this->endTransaction(false);
                throw new DbException('The transaction was rolled back because an inner operation failed.');
            }
            $this->endTransaction(true);
        }
        return $result;
    }

    public function inTransaction(): bool
    {
        return $this->transactionState()['depth'] > 0;
    }

    /**
     * Whether ANY transaction is open on the shared LMS connection: this
     * plugin's, or one the LMS itself started (e.g. a bulk enrolment wrapped
     * in start_transaction / commit). The plugin must never start, join or
     * end a transaction it does not own.
     *   SQL Server  @@TRANCOUNT
     *   MariaDB     @@in_transaction
     *   MySQL       has no such variable: re-declaring the session's own
     *               isolation level for the next transaction (a no-op) is
     *               refused with error 1568 while a transaction is open.
     */
    public function connectionInTransaction(): bool
    {
        if ($this->inTransaction()) {
            return true;
        }
        if ($this->driver === self::MSSQL) {
            return (int)$this->serverVariable('TRANCOUNT') > 0;
        }
        if ($this->isMariaDb()) {
            return (int)$this->serverVariable('in_transaction') > 0;
        }
        $level = (string)$this->serverVariable('transaction_isolation');
        if (!preg_match('/^(READ-UNCOMMITTED|READ-COMMITTED|REPEATABLE-READ|SERIALIZABLE)$/', $level)) {
            return true; // cannot tell: assume busy (fail closed)
        }
        try {
            $this->run('SET TRANSACTION ISOLATION LEVEL ' . str_replace('-', ' ', $level));
            return false;
        } catch (DbException $e) {
            return true;
        }
    }

    /**
     * A server variable (@@name) from a fixed allow-list. Templates may not
     * reference server variables (TEMPLATE_HAZARDS), so these few reads use
     * constant SQL that never passes through compile().
     */
    private function serverVariable(string $name)
    {
        $allowed = [self::MSSQL => ['TRANCOUNT'], self::MYSQL => ['in_transaction', 'transaction_isolation', 'version']];
        if (!in_array($name, $allowed[$this->driver], true)) {
            throw new \InvalidArgumentException('Server variable not readable.');
        }
        $row = $this->fetchAll('SELECT @@' . $name . ' AS v')[0] ?? [];
        return $row['v'] ?? null;
    }

    /** @var array<int, bool> connection object id => MariaDB server */
    private static array $mariaDb = [];

    private function isMariaDb(): bool
    {
        return self::$mariaDb[spl_object_id($this->conn)] ??= stripos((string)$this->serverVariable('version'), 'mariadb') !== false;
    }

    private function endTransaction(bool $commit): void
    {
        $this->saveTransactionState(['depth' => 0, 'rollbackOnly' => false]);
        $ok = $commit ? $this->conn->commit() : $this->conn->rollback();
        if ($ok === false) {
            throw new DbException($commit ? 'Commit failed; the transaction was rolled back.' : 'Rollback failed.');
        }
    }

    private function transactionState(): array
    {
        self::$transactions ??= new \WeakMap();
        return self::$transactions[$this->conn] ?? ['depth' => 0, 'rollbackOnly' => false];
    }

    private function saveTransactionState(array $state): void
    {
        self::$transactions ??= new \WeakMap();
        self::$transactions[$this->conn] = $state;
    }

    // ------------------------------------------------------------------ SQL generation

    /**
     * Expands {table} / {tenant[:alias]} tokens and :placeholders of a
     * developer template. Every placeholder needs a parameter and every
     * parameter must be used.
     */
    public function compile(string $template, array $params = []): string
    {
        foreach (self::TEMPLATE_HAZARDS as $pattern => $what) {
            if (preg_match($pattern, $template)) {
                throw new \InvalidArgumentException('SQL templates may not contain ' . $what . '.');
            }
        }
        $sql = preg_replace_callback('/\{([a-z_]+)(?::([A-Za-z_][A-Za-z0-9_]*))?\}/', function (array $m): string {
            if ($m[1] === 'tenant') {
                return $this->scope->predicate($m[2] ?? '');
            }
            if (isset($m[2])) {
                throw new \InvalidArgumentException('Only {tenant} takes an alias.');
            }
            if (isset(self::CORE_TABLES[$m[1]])) {
                return self::coreTable($m[1]);
            }
            if (isset(self::LMS_TABLES[$m[1]])) {
                return self::lmsTable($m[1]);
            }
            return self::table($m[1]);
        }, $template);
        if (strpbrk($sql, '{}') !== false) {
            throw new \InvalidArgumentException('Unrecognised {token} in SQL template.');
        }
        $used = [];
        $sql = preg_replace_callback('/:([A-Za-z_][A-Za-z0-9_]*)/', function (array $m) use ($params, &$used): string {
            if (!array_key_exists($m[1], $params)) {
                throw new \InvalidArgumentException('Missing value for :' . $m[1] . '.');
            }
            $used[$m[1]] = true;
            return $this->literal(SqlValue::from($params[$m[1]]));
        }, $sql);
        $unused = array_diff(array_keys($params), array_keys($used));
        if ($unused !== []) {
            throw new \InvalidArgumentException('Unused SQL parameter(s): ' . implode(', ', $unused) . '.');
        }
        return $sql;
    }

    /** The driver-specific literal for a typed value (see SqlValue). */
    public function literal(SqlValue $value): string
    {
        switch ($value->type) {
            case SqlValue::NULL:
                return 'NULL';
            case SqlValue::INT:
                return (string)(int)$value->value;
            case SqlValue::BOOL:
                return $value->value ? '1' : '0';
            case SqlValue::STRING:
                return $this->stringLiteral($value->value);
            case SqlValue::DATE:
                [$y, $mo, $d] = array_map('intval', explode('-', $value->value));
                return $this->driver === self::MSSQL ? sprintf('DATEFROMPARTS(%d, %d, %d)', $y, $mo, $d) : sprintf("'%04d-%02d-%02d'", $y, $mo, $d);
            case SqlValue::DATETIME:
                [$date, $time] = explode(' ', $value->value);
                [$y, $mo, $d] = array_map('intval', explode('-', $date));
                [$h, $mi, $s] = array_map('intval', explode(':', $time));
                return $this->driver === self::MSSQL
                    ? sprintf('DATETIMEFROMPARTS(%d, %d, %d, %d, %d, %d, 0)', $y, $mo, $d, $h, $mi, $s)
                    : sprintf("'%04d-%02d-%02d %02d:%02d:%02d'", $y, $mo, $d, $h, $mi, $s);
            case SqlValue::INT_LIST:
                return implode(', ', array_map('strval', $value->value));
            case SqlValue::STRING_LIST:
                return implode(', ', array_map([$this, 'stringLiteral'], $value->value));
        }
        throw new \LogicException('Unhandled SQL value type.');
    }

    private function stringLiteral(string $value): string
    {
        if ($this->driver === self::MSSQL) {
            if ($value === '') {
                return "CAST(0x AS NVARCHAR(1))";
            }
            $utf16 = mb_convert_encoding($value, 'UTF-16LE', 'UTF-8');
            $units = intdiv(strlen($utf16), 2);
            return 'CAST(0x' . strtoupper(bin2hex($utf16)) . ' AS NVARCHAR(' . ($units > 4000 ? 'MAX' : $units) . '))';
        }
        return $value === '' ? "_utf8mb4 X''" : "_utf8mb4 X'" . strtoupper(bin2hex($value)) . "'";
    }

    // ------------------------------------------------------------------ execution

    private function requireTenantToken(string $template): void
    {
        if (!preg_match('/\{tenant(:[A-Za-z_][A-Za-z0-9_]*)?\}/', $template)) {
            throw new \InvalidArgumentException('Tenant-scoped queries must contain {tenant}; use selectAcrossTenants() for deliberate cross-tenant reads.');
        }
    }

    private function pagedSql(string $sql, string $template, ?int $limit, int $offset): string
    {
        if ($limit === null && $offset === 0) {
            return $sql;
        }
        if ($limit === null || $limit < 1 || $offset < 0) {
            throw new \InvalidArgumentException('Paging needs a positive limit and a non-negative offset.');
        }
        if (!preg_match('/\bORDER\s+BY\b/i', $template)) {
            throw new \InvalidArgumentException('Paged queries need an ORDER BY for stable results.');
        }
        return $this->driver === self::MSSQL
            ? $sql . ' OFFSET ' . $offset . ' ROWS FETCH NEXT ' . $limit . ' ROWS ONLY'
            : $sql . ' LIMIT ' . $limit . ' OFFSET ' . $offset;
    }

    /** @return array<int, array<string, mixed>> */
    private function fetchAll(string $sql): array
    {
        $result = $this->run($sql);
        $rows = [];
        while (($row = $this->conn->fetch_assoc($result)) !== false && $row !== null) {
            $rows[] = $row;
        }
        return $rows;
    }

    private function affected(string $sql): int
    {
        $result = $this->run($sql);
        // PDO sqlsrv: the statement's own count. Mssql::affected_rows() runs a
        // separate "SELECT @@ROWCOUNT", which does not report this statement.
        if (is_object($result) && method_exists($result, 'rowCount')) {
            return (int)$result->rowCount();
        }
        return (int)$this->conn->affected_rows();
    }

    private function run(string $sql)
    {
        $result = $this->conn->query($sql);
        if ($result === false) {
            $error = '';
            try {
                $error = (string)$this->conn->error();
            } catch (\Throwable $ignored) {
                // Some drivers cannot report the error of a failed statement.
            }
            throw new DbException('Database query failed' . ($error !== '' ? ': ' . $error : '.'));
        }
        return $result;
    }
}
