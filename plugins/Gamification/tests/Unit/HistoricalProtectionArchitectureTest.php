<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Historical completion protection, checked on the source:
 *  - every Tangerine365 adapter states the ORIGINAL completion time of what it
 *    reports (withCompletedAt), from the persisted LMS record;
 *  - RuleEngine applies the cutoff before frequency, limits and
 *    idempotency; achievements and challenges use the same times;
 *  - the opt-in of legacy items is reachable only from the audited admin
 *    action and the CLI - never the installer, the worker or a page view;
 *  - the activation test clock is never used outside the tests.
 */
final class HistoricalProtectionArchitectureTest extends TestCase
{
    private static function plugin(): string
    {
        return dirname(__DIR__, 2);
    }

    /** A file without its comments. */
    private static function code(string $relative): string
    {
        return (string)preg_replace(['#^[ \t]*/\*.*?\*/#ms', '#^[ \t]*//.*$#m', '#\s//[^\n]*$#m'], '', (string)file_get_contents(self::plugin() . '/' . $relative));
    }

    /** Plugin PHP files (relative) whose code contains $needle; tests and vendor excluded. */
    private static function filesUsing(string $needle): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::plugin(), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = substr($file->getPathname(), strlen(self::plugin()) + 1);
            if ($file->getExtension() === 'php' && !str_starts_with($path, 'tests/') && str_contains(self::code($path), $needle)) {
                $out[] = $path;
            }
        }
        sort($out);
        return $out;
    }

    public function testEveryTangerine365AdapterStatesTheOriginalCompletionTime(): void
    {
        foreach (glob(self::plugin() . '/src/Integration/Tangerine365/*EventAdapter.php') as $file) {
            $code = self::code('src/Integration/Tangerine365/' . basename($file));
            $created = substr_count($code, 'NormalizedEvent::create(');
            if ($created === 0) {
                continue;
            }
            $this->assertSame($created, substr_count($code, '->withCompletedAt('), basename($file) . ': every event it builds carries its original completion time');
            $this->assertStringNotContainsString('withCompletedAt($observedAt', $code, basename($file) . ': the observation time is never passed off as the completion time');
        }
        $lo = self::code('src/Integration/Tangerine365/LearningObjectCompletionEventAdapter.php');
        $this->assertStringContainsString("Payload::instant(\$row['completed_at'])", $lo, 'learning objects: first_complete');
        $this->assertStringNotContainsString("instant(\$row['last_completed_at'])", $lo, 'last_complete is never the original completion');
        $this->assertStringContainsString('t.first_complete AS completed_at', self::code('src/Repositories/LmsSourceRepository.php'));
    }

    public function testTheCutoffRunsBeforeFrequencyLimitsAndIdempotency(): void
    {
        $engine = self::code('src/Services/RuleEngine.php');
        $cutoff = strpos($engine, 'ActivationCutoff::reason($rule->activeSince, $event->completedAt())');
        $frequency = strpos($engine, 'RuleFrequency::identity(');
        $this->assertNotFalse($cutoff);
        $this->assertNotFalse($frequency);
        $this->assertLessThan($frequency, $cutoff);
        $this->assertStringContainsString("\$event->completedAt()", self::code('src/Services/ChallengeEngine.php'), 'challenges: the original completion time against the window');
        $sources = self::code('src/Repositories/AchievementSourceRepository.php');
        foreach (['cu.date_complete', 't.first_complete', 'ca.on_date', 'a.on_date', 'tt.date_end_attempt', 'a.submitted_at', 'r.submitted_at', 'awarded_at'] as $column) {
            $this->assertStringContainsString($column, $sources, "achievements filter on $column");
        }
        $this->assertStringNotContainsString('last_complete', $sources, 'achievements never count by last_complete');
    }

    public function testActivationIsSetOnlyByTheRepositoriesAndTheOptIn(): void
    {
        $this->assertSame(['src/Repositories/AchievementRepository.php', 'src/Repositories/RuleRepository.php', 'src/Services/HistoricalProtectionService.php'],
            self::filesUsing('ActivationCutoff::now('), 'activation times come from one clock');
        $this->assertSame(['src/Admin/HistoricalProtectionHandler.php', 'tools/historical-protection.php'], self::filesUsing('->optIn('), 'opt-in: the audited admin action or the CLI only');
        foreach (['Plugin.php', 'Event.php', 'tools/process-events.php', 'src/Install/DefaultsBootstrap.php', 'src/Install/DefaultDataSeeder.php', 'src/Install/TenantDefaultsListener.php'] as $file) {
            $this->assertStringNotContainsString('HistoricalProtectionService', self::code($file), "$file never opts legacy items in");
        }
        $this->assertSame(['src/Rules/ActivationCutoff.php'], self::filesUsing('useClock('), 'the activation test clock is used by tests only');
        $cli = self::code('tools/historical-protection.php');
        $this->assertMatchesRegularExpression("/if \\(empty\\(\\\$opts\\['confirm'\\]\\)\\) \\{.*?exit\\(3\\);/s", $cli, 'the CLI applies nothing without --confirm');
        $this->assertLessThan(strpos($cli, '->optIn('), strpos($cli, "empty(\$opts['confirm'])"));
    }
}
