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
    /** Re-projects learner levels after a ladder change; checked by testLevelProjectionOnlyWritesTheLevel. */
    private const PROJECTION = 'src/Repositories/LevelProjectionRepository.php';

    /** Writes the cached streak summary (Streak Tracking); checked by testStreakSummaryOnlyWritesTheStreakColumns. */
    private const STREAK = 'src/Repositories/StreakRepository.php';

    /** Writes only user_state.xp_spent_total (reward redemptions); checked by testReservedPointsOnlyWriteTheSpentColumn. */
    private const RESERVED = 'src/Repositories/ReservedPointsRepository.php';

    private const ALLOWED = [
        self::PROJECTION,
        self::STREAK,
        'src/Services/RewardEngine.php',
        'src/Repositories/XpLedgerRepository.php',
        'src/Repositories/UserStateRepository.php',
        self::RESERVED,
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

    /**
     * The level re-projection after a ladder change is the only other code
     * that updates user_state, and it may set nothing but level_id and
     * updated_at: never a balance, lifetime total, streak or the ledger.
     */
    public function testLevelProjectionOnlyWritesTheLevel(): void
    {
        $code = (string)file_get_contents(dirname(__DIR__, 2) . '/' . self::PROJECTION);
        $this->assertDoesNotMatchRegularExpression('/xp_ledger|XpLedgerRepository|UserStateRepository|->insert\(|->update\(|DELETE|INSERT/i', $code);
        preg_match_all('/UPDATE \{user_state\} SET (.*?) WHERE/', $code, $m);
        $this->assertNotEmpty($m[1], 'the projection updates user_state');
        foreach ($m[1] as $assignments) {
            foreach (array_map('trim', explode(',', $assignments)) as $assignment) {
                $this->assertMatchesRegularExpression('/^(level_id|updated_at) = /', $assignment, 'only level_id / updated_at may be set');
            }
        }
        $this->assertSame(substr_count($code, '->execute('), count($m[1]), 'every statement is a user_state level update');
    }

    /**
     * The streak day log may update user_state's cached streak summary and
     * nothing else: never a balance, lifetime total, level, row insert or
     * delete, and never the ledger. Its only other writes are its own
     * streak_log day rows.
     */
    public function testStreakSummaryOnlyWritesTheStreakColumns(): void
    {
        $code = (string)file_get_contents(dirname(__DIR__, 2) . '/' . self::STREAK);
        $this->assertDoesNotMatchRegularExpression('/xp_ledger|XpLedgerRepository|UserStateRepository|DELETE\s+FROM|INSERT\s+INTO|->update\(|learning_gamification_user_state/i', $code);
        preg_match_all('/->insert\(\s*[\'"](\w+)[\'"]/', $code, $inserts);
        $this->assertSame(['streak_log'], array_values(array_unique($inserts[1])), 'the only rows it inserts are streak days');
        preg_match_all('/UPDATE \{(\w+)\} SET (.*?) WHERE/', $code, $m, PREG_SET_ORDER);
        $this->assertSame(substr_count($code, '->execute('), count($m), 'every statement is an UPDATE this test checks');
        $tables = [];
        foreach ($m as [, $table, $assignments]) {
            $tables[] = $table;
            foreach (array_map('trim', explode(',', $assignments)) as $assignment) {
                $allowed = $table === 'user_state' ? '/^(current_streak|longest_streak|last_activity_date|updated_at) = /' : '/^categories = categories \| :c$/';
                $this->assertMatchesRegularExpression($allowed, $assignment, "$table: $assignment");
            }
        }
        $this->assertSame(['streak_log', 'user_state'], array_values(array_unique($tables)));
    }

    /** Redemptions hold points in xp_spent_total only: never XP, earned, level or the ledger. */
    public function testReservedPointsOnlyWriteTheSpentColumn(): void
    {
        $code = (string)file_get_contents(dirname(__DIR__, 2) . '/' . self::RESERVED);
        $this->assertDoesNotMatchRegularExpression('/xp_ledger|XpLedgerRepository|DELETE\s+FROM|INSERT\s+INTO|->insert\(|->update\(|xp_total\s*=|xp_earned_total\s*=|level_id\s*=/i', $code);
        preg_match_all('/UPDATE \{(\w+)\} SET (.*?) WHERE/', $code, $m, PREG_SET_ORDER);
        $this->assertCount(1, $m);
        $this->assertSame(['user_state', 'xp_spent_total = xp_spent_total + :d'], [$m[0][1], trim($m[0][2])]);
    }
}
