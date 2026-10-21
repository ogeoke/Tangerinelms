<?php

namespace Plugin\Gamification\Install;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\ChallengeRepository;
use Plugin\Gamification\Repositories\DefaultsMarkerRepository;
use Plugin\Gamification\Repositories\LevelRepository;
use Plugin\Gamification\Repositories\RuleRepository;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\RuleCatalogService;

/**
 * Creates the approved default configuration (DefaultCatalogue) for ONE scope
 * - the Db's tenant: Enterprise (tenant_id NULL) or one Cloud tenant - when,
 * and only when, that scope's marker says it is owed (pending).
 *
 * run():
 *   - no marker, or a marker that is not pending: does nothing (a missing
 *     marker never authorises seeding);
 *   - a transaction already open on the connection (one the plugin does not
 *     own, e.g. core's): defers - the next trigger completes it;
 *   - otherwise ONE transaction: claim the marker (compare-and-set pending ->
 *     seeding:<token>; a concurrent runner's claim matches nothing and it
 *     stops), re-check that the scope holds no data (else the marker becomes
 *     skipped:populated and nothing is created), insert every record through
 *     the catalog services' own validation and the repositories, audit each,
 *     and set done:<version>:<utc> - all committed together or not at all;
 *   - a failure rolls everything back; the marker then records the attempt
 *     (pending:<n>) and, at MAX_ATTEMPTS, becomes failed:<n>:<utc> (no
 *     automatic retry; tools/defaults.php retry).
 *
 * It only inserts: nothing is updated or deleted, and it writes no learner
 * data (no ledger, grant, unlock, participation, streak or notification).
 */
final class DefaultDataSeeder
{
    public const MAX_ATTEMPTS = 5;

    /**
     * Tables whose rows mean the scope is already configured or has earned
     * rewards: the automatic (pending) path refuses such a scope. Activity
     * records a brand-new tenant can legitimately have before its defaults
     * are created (event log, streak days, learner state, notifications) do
     * not count there; the manual command is stricter (STRICT_TABLES).
     */
    public const POPULATED_TABLES = [
        'rules', 'badges', 'achievements', 'challenges', 'quizzes', 'polls',
        'xp_ledger', 'user_badges', 'user_achievements', 'challenge_participants', 'challenge_progress', 'quiz_attempts', 'poll_responses',
    ];

    /** The manual command also refuses a scope with any learner activity. */
    public const STRICT_TABLES = ['user_state', 'streak_log', 'notifications', 'event_log', 'processed_events'];

    private Db $db;
    private DefaultsMarkerRepository $markers;
    /** @var callable|null test hook: called with a label after each inserted record */
    private $checkpoint;
    /** @var callable(): \DateTimeImmutable */
    private $clock;
    private \DateTimeZone $timezone;

    public function __construct(Db $db, ?callable $checkpoint = null, ?callable $clock = null, ?\DateTimeZone $timezone = null)
    {
        $this->db = $db;
        $this->markers = new DefaultsMarkerRepository($db);
        $this->checkpoint = $checkpoint;
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now');
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
    }

    /**
     * @return array{state: string, marker: ?string, counts?: array<string, int>, error?: string}
     *   state: none | done | skipped | failed | seeding | unknown (not owed),
     *          deferred, busy, created, skipped_populated, retry, failed_now
     */
    public function run(): array
    {
        $marker = $this->markers->get();
        if (!DefaultsMarkerRepository::isPending($marker)) {
            return ['state' => DefaultsMarkerRepository::state($marker), 'marker' => $marker];
        }
        if ($this->db->connectionInTransaction()) {
            return ['state' => 'deferred', 'marker' => $marker];
        }
        $token = 'seeding:' . bin2hex(random_bytes(6));
        try {
            $result = $this->db->transaction(function () use ($marker, $token): array {
                if (!$this->markers->compareAndSet($marker, $token)) {
                    return ['state' => 'busy'];
                }
                $populated = $this->populated(self::POPULATED_TABLES);
                if ($populated !== []) {
                    $this->claimed($token, 'skipped:populated:' . $this->utc());
                    error_log('[Gamification] Default configuration skipped for ' . $this->scopeLabel() . ': the scope already holds ' . implode(', ', $populated) . '.');
                    return ['state' => 'skipped_populated', 'populated' => $populated];
                }
                $counts = $this->insertCatalogue();
                $this->claimed($token, 'done:' . DefaultCatalogue::VERSION . ':' . $this->utc());
                return ['state' => 'created', 'counts' => $counts];
            });
        } catch (\Throwable $e) {
            return $this->recordFailure($marker, $e);
        }
        return $result + ['marker' => $this->markers->get()];
    }

    /**
     * Which of the given tables hold rows for this scope (plus "levels" when
     * the ladder is not empty and not the untouched 5-level default).
     *
     * @param string[] $tables
     * @return string[]
     */
    public function populated(array $tables): array
    {
        $out = [];
        foreach ($tables as $table) {
            if ((int)$this->db->scalar('SELECT COUNT(*) AS n FROM {' . $table . '} WHERE {tenant}') > 0) {
                $out[] = $table;
            }
        }
        $ladder = $this->ladder();
        if ($ladder !== [] && !self::isBaseLadder($ladder)) {
            $out[] = 'levels';
        }
        return $out;
    }

    /**
     * EXPLICIT initialisation of an existing installation
     * (tools/defaults.php seed|retry --allow-activity --confirm; never the
     * installer or the worker). Like run(), one transaction: the marker is
     * claimed there (inserted as seeding:<token>, or compare-and-set from
     * none / pending / failed), activityBlockers() is re-checked, the same
     * catalogue is inserted and the marker becomes done. Differences:
     *   - the marker is never "pending" outside the transaction, so the
     *     worker cannot complete this initialisation on its own;
     *   - a scope that turns out not to be eligible rolls back completely
     *     (state "refused": nothing changed, marker as before);
     *   - a failure rolls back and is recorded as failed:<n>:<utc> - never
     *     retried automatically, only by "retry --allow-activity".
     * Historical activity (event log, streak days, zero-XP learner state,
     * processed events) is only read, never changed.
     *
     * @return array{state: string, marker: ?string, counts?: array<string, int>, blockers?: string[], error?: string}
     *   state: created, refused, busy, deferred, failed_now
     */
    public function runExplicit(): array
    {
        $before = $this->markers->get();
        if (!in_array(DefaultsMarkerRepository::state($before), ['none', 'pending', 'failed'], true)) {
            return ['state' => 'refused', 'marker' => $before, 'blockers' => ['the default-configuration marker is ' . $before]];
        }
        if ($this->db->connectionInTransaction()) {
            return ['state' => 'deferred', 'marker' => $before];
        }
        $token = 'seeding:' . bin2hex(random_bytes(6));
        try {
            $result = $this->db->transaction(function () use ($before, $token): array {
                $claimed = $before === null ? $this->markers->insertIfAbsent($token) : $this->markers->compareAndSet($before, $token);
                if (!$claimed) {
                    return ['state' => 'busy'];
                }
                $blockers = $this->activityBlockers();
                if ($blockers !== []) {
                    throw new DefaultsRefusedException($blockers);
                }
                $counts = $this->insertCatalogue();
                $this->claimed($token, 'done:' . DefaultCatalogue::VERSION . ':' . $this->utc());
                error_log('[Gamification] Default configuration created for ' . $this->scopeLabel() . ' by explicit initialisation (--allow-activity).');
                return ['state' => 'created', 'counts' => $counts];
            });
        } catch (DefaultsRefusedException $e) {
            return ['state' => 'refused', 'marker' => $this->markers->get(), 'blockers' => $e->blockers];
        } catch (\Throwable $e) {
            if ($this->markers->get() !== $before) {
                return ['state' => 'busy', 'marker' => $this->markers->get()]; // a concurrent initialisation moved the marker on
            }
            return $this->recordExplicitFailure($before, $e);
        }
        return $result + ['marker' => $this->markers->get()];
    }

    /**
     * Why this scope may NOT be initialised explicitly despite holding
     * activity (empty = eligible). Every Gamification table is classified:
     *   - settings and the audit log: configuration / administration history;
     *   - levels: none, or exactly the untouched 5-level default ladder;
     *   - activity that is kept, each proven reward-free: learner state with
     *     no XP and no level above 0 XP; streak days; event-log entries that
     *     rewarded nothing; processed-event records (rule executions - with
     *     an empty ledger and no grant none of them paid anything);
     *     outbox events only once processed (a pending, processing or failed
     *     one could still be processed - or retried - under the new rules);
     *     leaderboard rows with 0 XP;
     *   - everything else (catalogue, ledger, grants, unlocks, challenges,
     *     quizzes, polls, their participation, notifications, and any table
     *     not listed here) must be empty.
     *
     * @return string[]
     */
    public function activityBlockers(): array
    {
        $out = [];
        $count = fn(string $sql, array $params = []): int => (int)$this->db->scalar($sql, $params);
        foreach (array_keys(CanonicalSchema::TABLES) as $table) {
            switch ($table) {
                case 'settings':
                case 'audit_log':
                case 'streak_log':
                case 'processed_events':
                    break;
                case 'levels':
                    $ladder = $this->ladder();
                    if ($ladder !== [] && (!self::isBaseLadder($ladder) || $count('SELECT COUNT(*) AS n FROM {levels} WHERE {tenant} AND (updated_at IS NOT NULL OR updated_by IS NOT NULL OR image_path IS NOT NULL)') > 0)) {
                        $out[] = 'levels: the ladder is not the untouched 5-level default';
                    }
                    break;
                case 'user_state':
                    $n = $count('SELECT COUNT(*) AS n FROM {user_state} us WHERE {tenant:us} AND (us.xp_total <> 0 OR us.xp_earned_total <> 0'
                        . ' OR (us.level_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {levels} l WHERE {tenant:l} AND l.id = us.level_id AND l.min_xp = 0)))');
                    if ($n > 0) {
                        $out[] = 'user_state: ' . $n . ' learner(s) with XP or a level above 0 XP';
                    }
                    break;
                case 'event_log':
                    $n = $count('SELECT COUNT(*) AS n FROM {event_log} WHERE {tenant} AND result = :r', ['r' => 'rewarded']);
                    if ($n > 0) {
                        $out[] = 'event_log: ' . $n . ' event(s) that rewarded a learner';
                    }
                    break;
                case 'event_outbox':
                    $n = $count('SELECT COUNT(*) AS n FROM {event_outbox} WHERE {tenant} AND status <> :s', ['s' => 'processed']);
                    if ($n > 0) {
                        $out[] = 'event_outbox: ' . $n . ' historical event(s) not processed yet (pending, processing or failed); they would be processed under the new rules - run "php plugins/Gamification/tools/process-events.php run" first, and resolve failed ones (retry-failed, then run)';
                    }
                    break;
                case 'leaderboard_cache':
                    $n = $count('SELECT COUNT(*) AS n FROM {leaderboard_cache} WHERE {tenant} AND xp <> 0');
                    if ($n > 0) {
                        $out[] = 'leaderboard_cache: ' . $n . ' row(s) with XP';
                    }
                    break;
                default:
                    $n = $count('SELECT COUNT(*) AS n FROM {' . $table . '} WHERE {tenant}');
                    if ($n > 0) {
                        $out[] = $table . ': ' . $n . ' row(s)';
                    }
            }
        }
        return $out;
    }

    /** @return list<array{name: string, min_xp: int, level_number: int, active: bool, archived: bool}> every level row of the scope, by threshold */
    private function ladder(): array
    {
        return array_map(static fn($r) => ['name' => (string)$r['name'], 'min_xp' => (int)$r['min_xp'], 'level_number' => (int)$r['level_number'], 'active' => (int)$r['is_active'] === 1, 'archived' => $r['archived_at'] !== null],
            $this->db->select('SELECT name, min_xp, level_number, is_active, archived_at FROM {levels} WHERE {tenant} ORDER BY min_xp, level_number'));
    }

    /** Exactly the 5 default levels, active, never archived, numbered 1-5. */
    private static function isBaseLadder(array $ladder): bool
    {
        if (count($ladder) !== count(DefaultCatalogue::BASE_LADDER)) {
            return false;
        }
        foreach (DefaultCatalogue::BASE_LADDER as $i => $level) {
            $row = $ladder[$i];
            if ($row['name'] !== $level['name'] || $row['min_xp'] !== $level['min_xp'] || $row['level_number'] !== $i + 1 || !$row['active'] || $row['archived']) {
                return false;
            }
        }
        return true;
    }

    /** @return array<string, int> inserted per catalogue */
    private function insertCatalogue(): array
    {
        $audit = new AuditLogRepository($this->db);
        $record = function (string $action, string $type, int $id, string $key, string $name) use ($audit): void {
            $audit->record($action, $type, (string)$id, null, null, ['key' => $key, 'name' => $name, 'catalogue' => DefaultCatalogue::VERSION], 'Default configuration');
            if ($this->checkpoint !== null) {
                ($this->checkpoint)($key);
            }
        };
        $counts = ['levels' => 0, 'rules' => 0, 'badges' => 0, 'achievements' => 0, 'challenges' => 0];

        // Levels: the 5-level default ladder when the scope has none, then levels 6-8.
        $levels = new LevelRepository($this->db);
        $ladder = $this->ladder();
        $toInsert = $ladder === [] ? array_map(static fn(array $l, int $i) => ['key' => 'L' . ($i + 1)] + $l, LevelCatalogService::DEFAULT_LADDER, array_keys(LevelCatalogService::DEFAULT_LADDER)) : [];
        foreach (DefaultCatalogue::LEVELS as $key => $level) {
            $toInsert[] = ['key' => $key] + $level;
        }
        $number = count($ladder);
        foreach ($toInsert as $level) {
            $v = LevelCatalogService::validate(['name' => $level['name'], 'description' => $level['description'], 'min_xp' => (string)$level['min_xp'], 'icon' => $level['icon'], 'active' => '1']);
            $id = $levels->insert($v + ['tone' => $level['tone']], ++$number, null);
            $counts['levels']++;
            $record('level.created', 'level', $id, $level['key'], $level['name']);
        }

        // Badges (manual criteria: earned through an achievement, or awarded by an administrator).
        // No artwork is uploaded here, so the storage's files root is never touched.
        $badgeCatalog = new BadgeCatalogService($this->db, new BadgeArtworkStorage(defined('_files_') ? (string)constant('_files_') : sys_get_temp_dir(), $this->db->scope()->tenantId()));
        $badgeRepo = new BadgeRepository($this->db);
        $badgeIds = [];
        foreach (DefaultCatalogue::BADGES as $key => $badge) {
            $v = $badgeCatalog->validate($badge + ['criteria' => 'manual', 'active' => '1']);
            $badgeIds[$key] = $badgeRepo->insert($v, null);
            $counts['badges']++;
            $record('badge.created', 'badge', $badgeIds[$key], $key, $badge['name']);
        }

        // XP rules (R7 disabled).
        $ruleCatalog = new RuleCatalogService($this->db);
        $ruleRepo = new RuleRepository($this->db);
        foreach (DefaultCatalogue::RULES as $key => $rule) {
            $v = $ruleCatalog->validate($rule['input']);
            $v['active'] = $rule['enabled'];
            $id = $ruleRepo->insert($v, null);
            $counts['rules']++;
            $record('rule.created', 'rule', $id, $key, $rule['input']['name']);
        }

        // Achievements: badge and level keys resolved to this scope's ids.
        $level3 = $this->db->scalar('SELECT id FROM {levels} WHERE {tenant} AND level_number = :n AND archived_at IS NULL', ['n' => 3]);
        $achievementCatalog = new AchievementCatalogService($this->db);
        $achievementRepo = new AchievementRepository($this->db);
        foreach (DefaultCatalogue::ACHIEVEMENTS as $key => $achievement) {
            $input = $achievement;
            $input['badge'] = $achievement['badge'] === '' ? '' : (string)$badgeIds[$achievement['badge']];
            if (isset($achievement['level'])) {
                $input['level'] = (string)(int)$level3;
            }
            $v = $achievementCatalog->validate($input + ['active' => '1']);
            $id = $achievementRepo->insert($v, null);
            $counts['achievements']++;
            $record('achievement.created', 'achievement', $id, $key, $achievement['name']);
        }

        // Challenge templates: dated from today (LMS timezone), stored disabled.
        $today = ($this->clock)()->setTimezone($this->timezone)->setTime(0, 0);
        $challengeCatalog = new ChallengeCatalogService($this->db);
        $challengeRepo = new ChallengeRepository($this->db);
        foreach (DefaultCatalogue::CHALLENGES as $key => $challenge) {
            $v = $challengeCatalog->validate($challenge['input'] + ['start_date' => $today->format('Y-m-d'), 'end_date' => $today->modify('+' . $challenge['days'] . ' days')->format('Y-m-d')]);
            $id = $challengeRepo->insert($v, null, 'disabled');
            $counts['challenges']++;
            $record('challenge.created', 'challenge', $id, $key, $challenge['input']['title']);
        }
        return $counts;
    }

    /** Moves the claimed marker on; losing it inside our own transaction is a bug, so it fails the run. */
    private function claimed(string $token, string $value): void
    {
        if (!$this->markers->compareAndSet($token, $value)) {
            throw new \RuntimeException('The default-configuration marker changed while it was claimed.');
        }
    }

    /** After a rolled-back attempt: count it, and stop retrying at MAX_ATTEMPTS. */
    private function recordFailure(string $marker, \Throwable $e): array
    {
        $attempts = DefaultsMarkerRepository::attempts($marker) + 1;
        $next = $attempts >= self::MAX_ATTEMPTS ? 'failed:' . $attempts . ':' . $this->utc() : 'pending:' . $attempts;
        error_log('[Gamification] Default configuration for ' . $this->scopeLabel() . ' failed (attempt ' . $attempts . ' of ' . self::MAX_ATTEMPTS . '): '
            . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300) . ($attempts >= self::MAX_ATTEMPTS ? ' - no further automatic retry; see tools/defaults.php retry.' : ''));
        try {
            $this->markers->compareAndSet($marker, $next);
        } catch (\Throwable $markerError) {
            error_log('[Gamification] The default-configuration attempt could not be recorded: ' . get_class($markerError));
        }
        return ['state' => $attempts >= self::MAX_ATTEMPTS ? 'failed_now' : 'retry', 'marker' => $this->markers->get(), 'error' => get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300)];
    }

    /** After a rolled-back explicit attempt: failed:<n> (never pending - the worker must not resume it). */
    private function recordExplicitFailure(?string $before, \Throwable $e): array
    {
        $attempts = DefaultsMarkerRepository::attempts($before) + 1;
        $next = 'failed:' . $attempts . ':' . $this->utc();
        error_log('[Gamification] Explicit default configuration for ' . $this->scopeLabel() . ' failed (attempt ' . $attempts . '): '
            . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300) . ' - nothing was changed; see tools/defaults.php retry --allow-activity.');
        try {
            $before === null ? $this->markers->insertIfAbsent($next) : $this->markers->compareAndSet($before, $next);
        } catch (\Throwable $markerError) {
            error_log('[Gamification] The default-configuration attempt could not be recorded: ' . get_class($markerError));
        }
        return ['state' => 'failed_now', 'marker' => $this->markers->get(), 'error' => get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300)];
    }

    private function scopeLabel(): string
    {
        $tenant = $this->db->scope()->tenantId();
        return $tenant === null ? 'Enterprise' : 'tenant ' . $tenant;
    }

    private function utc(): string
    {
        return ($this->clock)()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
