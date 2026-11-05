<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Repositories\StreakSummaryStateRepository;
use Plugin\Gamification\Services\StreakSummaryStatus;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Settings\SettingsSchema;
use Plugin\Gamification\Streaks\StreakSql;
use Plugin\Gamification\Support\GamificationReportExporter;
use Plugin\Gamification\Support\GamificationReports;

/** Streak Tracking S5: the effective-streak SQL, the summary marker and the report streak columns. */
final class StreakAdminReportTest extends TestCase
{
    protected function setUp(): void
    {
        defined('IN_TANGERINE365') || define('IN_TANGERINE365', true);
        (new \ReflectionProperty(TerminologyService::class, 'current'))->setValue(null, new TerminologyService('XP', 'XP'));
    }

    protected function tearDown(): void
    {
        TerminologyService::reset();
    }

    public function testEffectiveStreakExpressionIsTheGraceRule(): void
    {
        [$sql, $params] = StreakSql::effective('s', 'lss', '2026-03-01');
        $this->assertSame('CASE WHEN s.last_activity_date >= :lssy AND s.last_activity_date <= :lsst THEN s.current_streak ELSE 0 END', $sql);
        $this->assertSame(['2026-02-28', '2026-03-01'], [$params['lssy']->value, $params['lsst']->value], 'yesterday and today, calendar dates');
        $this->assertSame('COALESCE(s.longest_streak, 0)', StreakSql::longest('s'));
        foreach ([['s; DROP', 'p'], ['s', 'p q'], ['', 'p'], ['s', '1p']] as [$alias, $prefix]) {
            try {
                StreakSql::effective($alias, $prefix, '2026-03-01');
                $this->fail('accepted ' . $alias . ' / ' . $prefix);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        StreakSql::effective('s', 'p', '2026-02-30');
    }

    public function testMarkerDecodingTrustsNothingMalformed(): void
    {
        $good = StreakSummaryStatus::marker('login', 'current');
        $this->assertSame('login', StreakSummaryStateRepository::decode(StreakSummaryStateRepository::encode($good))['mode']);
        foreach ([null, '', 'x', '[]', '{"mode":"login"}', '{"mode":"login","state":"done"}', '{"mode":1,"state":"current"}'] as $raw) {
            $this->assertNull(StreakSummaryStateRepository::decode($raw), (string)$raw);
        }
        $this->assertNotSame(StreakSummaryStatus::marker('login', 'rebuilding')['token'], StreakSummaryStatus::marker('login', 'rebuilding')['token'], 'every request a new token');
        $this->assertTrue(SettingsSchema::isInternal(StreakSummaryStateRepository::KEY), 'never shown or posted as a setting');
        $this->assertFalse(SettingsSchema::has(StreakSummaryStateRepository::KEY));
        $this->expectException(\InvalidArgumentException::class);
        (new \ReflectionClass(StreakSummaryStatus::class))->newInstanceWithoutConstructor()->request('weekly');
    }

    public function testReportStreakColumnsFollowTheModuleAndTheSummaryState(): void
    {
        $streakColumns = static fn(array $defs, string $r): array => array_values(array_filter($defs[$r]['columns'], static fn($c) => in_array($c[0], ['streak', 'longest_streak'], true)));
        $current = GamificationReports::definitions(['shown' => true, 'current' => true]);
        $this->assertSame([['streak', 'Current streak (days)', 'streak', true], ['longest_streak', 'Longest streak (days)', 'streak', true]], $streakColumns($current, 'learner_summary'));
        $this->assertSame([['streak', 'Current streak (days)', 'streak', true]], $streakColumns($current, 'leaderboard'));
        $this->assertSame([['streak', 'Current streak (days)', 'streak', true]], $streakColumns($current, 'engagement'));
        $this->assertStringContainsString('not limited by the date range', $current['engagement']['notes']['Current streak']);

        $updating = GamificationReports::definitions(['shown' => true, 'current' => false, 'done' => 40, 'total' => 120]);
        foreach (['learner_summary', 'leaderboard', 'engagement'] as $r) {
            foreach ($streakColumns($updating, $r) as $c) {
                $this->assertSame(['streak_pending', false], [$c[2], $c[3]], "$r: updating, not sortable");
            }
            $this->assertStringStartsWith('Updating: ', $updating[$r]['notes']['Current streak']);
            $this->assertStringContainsString('(40 of 120 learners)', $updating[$r]['notes']['Current streak']);
        }
        $off = GamificationReports::definitions(['shown' => false, 'current' => true]);
        foreach (['learner_summary', 'leaderboard', 'engagement'] as $r) {
            $this->assertSame([], $streakColumns($off, $r), "$r: module off, no streak column");
            $this->assertArrayNotHasKey('Current streak', $off[$r]['notes']);
        }
        $this->assertSame('5', GamificationReports::cellText(['streak', 'Current streak (days)', 'streak', true], ['streak' => 5]));
        $this->assertSame('—', GamificationReports::cellText(['streak', 'Current streak (days)', 'streak', true], ['streak' => null]));
        $this->assertSame('Updating', GamificationReports::cellText(['streak', 'Current streak (days)', 'streak_pending', false], ['streak' => 5]), 'never a stale value');
        $this->assertSame(1, preg_match("/NUMERIC = \\[[^\\]]*'streak'/", (string)file_get_contents(dirname(__DIR__, 2) . '/src/Support/GamificationReportExporter.php')), 'exported as a number');
        $this->assertTrue(class_exists(GamificationReportExporter::class));
    }
}
