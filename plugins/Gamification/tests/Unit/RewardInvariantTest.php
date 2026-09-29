<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ALL XP MUTATIONS MUST PASS THROUGH REWARD ENGINE.
 *
 * Fails if any plugin code other than RewardEngine (and the repositories
 * that persist on its behalf) writes the ledger or learner balances.
 */
final class RewardInvariantTest extends TestCase
{
    private const ALLOWED = [
        'src/Services/RewardEngine.php',
        'src/Repositories/XpLedgerRepository.php',
        'src/Repositories/UserStateRepository.php',
    ];

    public function testOnlyRewardEngineWritesXp(): void
    {
        $root = dirname(__DIR__, 2);
        $patterns = [
            '/insert\(\s*[\'"](xp_ledger|user_state)[\'"]/' => 'Db insert into the ledger / state',
            '/(UPDATE|DELETE\s+FROM|INSERT\s+INTO)\s+\{(xp_ledger|user_state)\}/i' => 'SQL writing the ledger / state',
            '/learning_gamification_(xp_ledger|user_state)/' => 'direct table name',
            '/(XpLedgerRepository|UserStateRepository)\b/' => 'ledger / state repository use',
        ];
        $violations = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS));
        $features = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/Features', \FilesystemIterator::SKIP_DOTS));
        foreach ([$files, $features] as $iterator) {
            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relative = substr($file->getPathname(), strlen($root) + 1);
                if (in_array($relative, self::ALLOWED, true)) {
                    continue;
                }
                $code = (string)file_get_contents($file->getPathname());
                foreach ($patterns as $pattern => $what) {
                    if (preg_match($pattern, $code)) {
                        $violations[] = "$relative: $what";
                    }
                }
            }
        }
        $this->assertSame([], $violations, 'XP may only change through RewardEngine');
    }
}
