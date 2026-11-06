<?php

namespace Plugin\Gamification\Install;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Repositories\DefaultsMarkerRepository;

/**
 * When the default configuration (DefaultDataSeeder) is owed and who
 * completes it. The only places a "pending" marker is ever written:
 *
 *   - Plugin::install() on a FIRST installation (SchemaInstaller::
 *     isFirstInstallation(), checked before the schema runs): Enterprise
 *     scope, tenant_id NULL - then seeded in the same install() call;
 *   - TenantDefaultsListener on Tangerine365's core.tenant.created: the new Cloud
 *     tenant's own scope, inside core's tenant-creation transaction;
 *   - tools/defaults.php seed, explicitly, for a scope that holds no data.
 *
 * Completing a pending marker: Plugin::install() and Plugin::activate() for
 * Enterprise (onExistingInstallation, which also initialises an existing,
 * marker-less Enterprise scope that holds no catalogue or reward data), and the event worker for every pending
 * scope (tools/process-events.php run). Plugin::update(), schema checks and
 * page requests never seed.
 */
final class DefaultsBootstrap
{
    /** First installation: mark the Enterprise defaults as owed and create them now (deferred if that is not possible). */
    public static function onFirstInstallation(Db $enterprise): array
    {
        self::assertEnterprise($enterprise);
        (new DefaultsMarkerRepository($enterprise))->createPending();
        return (new DefaultDataSeeder($enterprise))->run();
    }

    /** Completes the Enterprise defaults if (and only if) they are pending. */
    public static function completeEnterprise(Db $enterprise): array
    {
        self::assertEnterprise($enterprise);
        return (new DefaultDataSeeder($enterprise))->run();
    }

    /**
     * Install over preserved tables, or activation: completes a pending
     * marker, and - when the scope has NO marker yet - initialises it if, and
     * only if, it holds no catalogue, reward or learner-reward data
     * (DefaultDataSeeder::activityBlockers() is empty; reward-free activity
     * such as a sign-in is kept untouched). Any marker already set (done,
     * skipped, failed) is never revisited.
     */
    public static function onExistingInstallation(Db $enterprise): array
    {
        self::assertEnterprise($enterprise);
        $seeder = new DefaultDataSeeder($enterprise);
        if ((new DefaultsMarkerRepository($enterprise))->get() === null && $seeder->activityBlockers() === []) {
            return $seeder->runExplicit();
        }
        return $seeder->run();
    }

    /**
     * The worker's pass: every scope with a pending marker, each in its own
     * tenant scope and transaction. Bounded by $maxScopes per run.
     *
     * @return array{pending: int, created: int, skipped: int, retry: int, failed: int, deferred: int}
     */
    public static function processPending(Db $system, int $maxScopes = 50): array
    {
        $out = ['pending' => 0, 'created' => 0, 'skipped' => 0, 'retry' => 0, 'failed' => 0, 'deferred' => 0];
        foreach ((new DefaultsMarkerRepository($system))->pendingScopes() as $i => $row) {
            if ($i >= $maxScopes) {
                $out['pending']++;
                continue;
            }
            try {
                $result = (new DefaultDataSeeder($system->withScope(TenantScope::forTenant($row['tenant']))))->run();
            } catch (\Throwable $e) {
                // run() records its own failures; this is one it could not even start (e.g. the marker read
                // failed). The scope stays pending for the next pass and the other scopes go on.
                error_log('[Gamification] Default configuration for ' . ($row['tenant'] === null ? 'Enterprise' : 'tenant ' . $row['tenant']) . ' could not be started: ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300));
                $result = ['state' => 'deferred'];
            }
            switch ($result['state']) {
                case 'created':
                    $out['created']++;
                    break;
                case 'skipped_populated':
                    $out['skipped']++;
                    break;
                case 'retry':
                    $out['retry']++;
                    break;
                case 'failed_now':
                    $out['failed']++;
                    break;
                default:
                    $out['deferred']++; // busy (another worker has it) or deferred
            }
        }
        return $out;
    }

    /**
     * The scope's default-configuration state for administrators:
     * state none | pending | seeding | done | skipped | failed | unknown,
     * attempts, and a message when something needs attention (else null).
     */
    public static function status(Db $scoped): array
    {
        $value = (new DefaultsMarkerRepository($scoped))->get();
        $state = DefaultsMarkerRepository::state($value);
        $attempts = DefaultsMarkerRepository::attempts($value);
        $scope = $scoped->scope()->tenantId() === null ? '--tenant=enterprise' : '--tenant=' . $scoped->scope()->tenantId();
        $message = null;
        if ($state === 'pending' || $state === 'seeding') {
            $message = 'The default Gamification configuration is being prepared by the event worker (tools/process-events.php)'
                . ($attempts > 0 ? '; ' . $attempts . ' earlier attempt' . ($attempts === 1 ? '' : 's') . ' failed and will be retried' : '') . '.';
        } elseif ($state === 'failed') {
            $message = 'The default Gamification configuration could not be created after ' . $attempts . ' attempts. The reason is in the server error log; an administrator can retry with: php plugins/Gamification/tools/defaults.php retry ' . $scope . ' --confirm';
        }
        return ['state' => $state, 'attempts' => $attempts, 'marker' => $value, 'message' => $message];
    }

    private static function assertEnterprise(Db $db): void
    {
        if (!$db->scope()->isEnterprise()) {
            throw new \LogicException('Installation defaults are Enterprise-scope (tenant_id NULL).');
        }
    }
}
