<?php

namespace Plugin\Gamification\Install;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\DefaultsMarkerRepository;

/**
 * tools/defaults.php: explicit, administrator-run default configuration for
 * ONE scope (the Db's tenant). The protections are the seeder's plus a
 * stricter emptiness check: the scope must hold no Gamification catalogue,
 * reward or learner-activity row (settings and the untouched 5-level default
 * ladder excepted). It never deletes, resets or overwrites data.
 *
 * --allow-activity (seed, retry, preview): an EXISTING installation whose
 * catalogue was never configured but that already holds reward-free
 * activity (e.g. an administrator's sign-in). Eligibility is then
 * DefaultDataSeeder::activityBlockers() - every table classified, nothing
 * that could represent an earned reward - and the run is
 * DefaultDataSeeder::runExplicit(): the activity is kept untouched, and the
 * marker is never left pending for the worker.
 */
final class DefaultsCommand
{
    public const EXIT_OK = 0;
    public const EXIT_FAILED = 1;
    public const EXIT_REFUSED = 3;

    private Db $db;
    private DefaultsMarkerRepository $markers;
    private DefaultDataSeeder $seeder;

    public function __construct(Db $scoped, ?DefaultDataSeeder $seeder = null)
    {
        $this->db = $scoped;
        $this->markers = new DefaultsMarkerRepository($scoped);
        $this->seeder = $seeder ?? new DefaultDataSeeder($scoped);
    }

    /** @return array{exit: int, lines: list<array<string, mixed>>} */
    public function run(string $command, bool $confirm, bool $allowActivity = false): array
    {
        $marker = $this->markers->get();
        $state = DefaultsMarkerRepository::state($marker);
        $held = $this->seeder->populated(array_merge(DefaultDataSeeder::POPULATED_TABLES, DefaultDataSeeder::STRICT_TABLES));
        $base = ['command' => $command, 'scope' => $this->scope(), 'marker' => $marker, 'state' => $state, 'attempts' => DefaultsMarkerRepository::attempts($marker), 'holds_data' => $held];
        if ($allowActivity && $command !== 'status') {
            return $this->runAllowingActivity($command, $confirm, $state, $marker, $base + ['mode' => 'allow-activity']);
        }
        switch ($command) {
            case 'status':
                return $this->out(self::EXIT_OK, $base);
            case 'preview':
                [$eligible, $reason] = $this->eligibility('seed', $state, $marker, $held);
                return ['exit' => self::EXIT_OK, 'lines' => [$base + ['eligible' => $eligible, 'reason' => $reason, 'would_create' => self::preview()]]];
            case 'seed':
            case 'retry':
                [$eligible, $reason] = $this->eligibility($command, $state, $marker, $held);
                if (!$eligible) {
                    return $this->out($state === 'done' && $command === 'seed' ? self::EXIT_OK : self::EXIT_REFUSED, $base + ['result' => $state === 'done' ? 'already_done' : 'refused', 'reason' => $reason]);
                }
                if (!$confirm) {
                    return $this->out(self::EXIT_REFUSED, $base + ['result' => 'refused', 'reason' => 'Nothing was changed. Re-run with --confirm to create the default configuration for ' . $this->scope() . '.', 'would_create' => DefaultCatalogue::counts()]);
                }
                if ($command === 'retry') {
                    if (!$this->markers->compareAndSet((string)$marker, DefaultsMarkerRepository::PENDING)) {
                        return $this->out(self::EXIT_REFUSED, $base + ['result' => 'refused', 'reason' => 'The marker changed meanwhile; run status again.']);
                    }
                } elseif ($marker === null) {
                    $this->markers->createPending();
                }
                $result = $this->seeder->run();
                $ok = $result['state'] === 'created';
                return $this->out($ok ? self::EXIT_OK : ($result['state'] === 'skipped_populated' ? self::EXIT_REFUSED : self::EXIT_FAILED),
                    ['command' => $command, 'scope' => $this->scope(), 'result' => $result['state'], 'marker' => $result['marker'] ?? $this->markers->get()]
                    + (isset($result['counts']) ? ['created' => $result['counts']] : []) + (isset($result['error']) ? ['error' => $result['error']] : []));
        }
        throw new \InvalidArgumentException('Unknown command.');
    }

    /** seed / retry / preview --allow-activity. */
    private function runAllowingActivity(string $command, bool $confirm, string $state, ?string $marker, array $base): array
    {
        $blockers = $this->seeder->activityBlockers();
        [$eligible, $reason] = $this->stateEligibility($command === 'retry' ? 'retry' : 'seed', $state, $marker);
        if ($blockers !== []) {
            [$eligible, $reason] = [false, 'This scope holds data that is configuration, a reward or could become one: ' . implode('; ', $blockers) . '. Nothing was changed.'];
        }
        if ($eligible) {
            $reason = ($command === 'retry' ? 'Previous state ' . $marker . ': it is created again' : 'No catalogue, reward or learner XP: it would be created now')
                . '; the activity counted in preserved_activity is kept unchanged.';
        }
        $base += ['blockers' => $blockers, 'preserved_activity' => $this->activityCounts()];
        if ($command === 'preview') {
            return ['exit' => self::EXIT_OK, 'lines' => [$base + ['eligible' => $eligible, 'reason' => $reason, 'would_create' => self::preview()]]];
        }
        if (!$eligible) {
            return $this->out($state === 'done' && $command === 'seed' ? self::EXIT_OK : self::EXIT_REFUSED, $base + ['result' => $state === 'done' ? 'already_done' : 'refused', 'reason' => $reason]);
        }
        if (!$confirm) {
            return $this->out(self::EXIT_REFUSED, $base + ['result' => 'refused', 'reason' => 'Nothing was changed. Review "preview --allow-activity", then re-run with --confirm.', 'would_create' => DefaultCatalogue::counts()]);
        }
        $result = $this->seeder->runExplicit();
        $exit = $result['state'] === 'created' ? self::EXIT_OK : (in_array($result['state'], ['refused', 'busy'], true) ? self::EXIT_REFUSED : self::EXIT_FAILED);
        return $this->out($exit, ['command' => $command, 'scope' => $this->scope(), 'mode' => 'allow-activity', 'result' => $result['state'], 'marker' => $result['marker'] ?? $this->markers->get()]
            + (isset($result['counts']) ? ['created' => $result['counts'], 'preserved_activity' => $this->activityCounts()] : [])
            + (isset($result['blockers']) ? ['blockers' => $result['blockers']] : []) + (isset($result['error']) ? ['error' => $result['error']] : []));
    }

    /** Rows of reward-free history an --allow-activity run keeps exactly as they are (reported, never changed). */
    private function activityCounts(): array
    {
        $out = [];
        foreach (['event_log', 'event_outbox', 'processed_events', 'streak_log', 'user_state', 'audit_log'] as $table) {
            $out[$table] = (int)$this->db->scalar('SELECT COUNT(*) AS n FROM {' . $table . '} WHERE {tenant}');
        }
        return $out;
    }

    /** @return array{0: bool, 1: string} */
    private function eligibility(string $command, string $state, ?string $marker, array $held): array
    {
        if ($held !== []) {
            $activityOnly = array_diff($held, DefaultDataSeeder::STRICT_TABLES) === [];
            return [false, 'This scope already holds Gamification data (' . implode(', ', $held) . '): the default configuration is only created for a scope without any. Nothing was changed.'
                . ($activityOnly ? ' It is only activity: an existing installation can be initialised explicitly - see "preview --allow-activity".' : '')];
        }
        return $this->stateEligibility($command, $state, $marker);
    }

    /** @return array{0: bool, 1: string} whether the marker state allows the command */
    private function stateEligibility(string $command, string $state, ?string $marker): array
    {
        if ($command === 'seed') {
            switch ($state) {
                case 'done':
                    return [false, 'The default configuration was already created (' . $marker . ').'];
                case 'failed':
                    return [false, 'Earlier attempts failed (' . $marker . '); the reason is in the server error log. Use "retry".'];
                case 'skipped':
                    return [false, 'An earlier run found data in this scope and created nothing (' . $marker . ').'];
                case 'seeding':
                    return [false, 'Another process is creating it right now.'];
                case 'unknown':
                    return [false, 'The marker has an unexpected value (' . $marker . '); nothing is done automatically.'];
                case 'pending':
                    return DefaultsMarkerRepository::attempts($marker) > 0
                        ? [false, 'Automatic attempts are still being retried (' . $marker . '). Use "retry" to try again now.']
                        : [true, 'Pending: it would be created now (instead of waiting for the event worker).'];
            }
            return [true, 'No default configuration yet and no Gamification data: it would be created now.'];
        }
        // retry
        if ($state === 'failed' || ($state === 'pending' && DefaultsMarkerRepository::attempts($marker) > 0)) {
            return [true, 'Previous state ' . $marker . ': the attempt count is reset and it is created again.'];
        }
        return [false, 'Nothing to retry (state: ' . $state . ($marker !== null ? ', ' . $marker : '') . '). Use "status" or "seed".'];
    }

    /** Every record "seed" would create, in creation order. */
    public static function preview(): array
    {
        return [
            'levels' => array_merge(['(the 5-level default ladder when the scope has none)'], array_map(static fn($l) => $l['name'] . ' (' . number_format($l['min_xp']) . ' XP)', array_values(DefaultCatalogue::LEVELS))),
            'badges' => array_map(static fn($b) => $b['name'], array_values(DefaultCatalogue::BADGES)),
            'rules' => array_map(static fn($r) => $r['input']['name'] . ' (' . $r['input']['rewards'][0]['amount'] . ' XP' . ($r['enabled'] ? '' : ', disabled') . ')', array_values(DefaultCatalogue::RULES)),
            'achievements' => array_map(static fn($a) => $a['name'], array_values(DefaultCatalogue::ACHIEVEMENTS)),
            'challenges' => array_map(static fn($c) => $c['input']['title'] . ' (disabled)', array_values(DefaultCatalogue::CHALLENGES)),
            'learner_data' => 'none',
        ];
    }

    private function scope(): string
    {
        $tenant = $this->db->scope()->tenantId();
        return $tenant === null ? 'enterprise' : 'tenant ' . $tenant;
    }

    private function out(int $exit, array $line): array
    {
        return ['exit' => $exit, 'lines' => [$line]];
    }
}
