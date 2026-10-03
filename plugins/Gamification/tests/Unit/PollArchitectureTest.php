<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Phase 5B invariants, checked on the source:
 *  - no controller, view, admin handler or browser script pays XP, grants
 *    badges or writes poll responses directly;
 *  - a response and its poll.completed are written in ONE transaction by
 *    PollResponseService, under the poll row lock, and nothing else stores
 *    responses;
 *  - the participation reward goes through RewardEngine with a deterministic
 *    key, only for a stored response;
 *  - poll SQL is tenant scoped; responses are never updated or deleted;
 *    results are aggregated by the database;
 *  - the Polls pages read the poll services, not mock data.
 */
final class PollArchitectureTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function code(string $relative): string
    {
        $out = '';
        foreach (token_get_all((string)file_get_contents(self::root() . '/' . $relative)) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }
        return $out;
    }

    /** @return array<string, string> */
    private static function files(array $dirs, array $extensions): array
    {
        $out = [];
        foreach ($dirs as $dir) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (in_array($file->getExtension(), $extensions, true)) {
                    $relative = substr($file->getPathname(), strlen(self::root()) + 1);
                    $out[$relative] = $file->getExtension() === 'php' ? self::code($relative) : (string)file_get_contents($file->getPathname());
                }
            }
        }
        ksort($out);
        return $out;
    }

    public function testNoControllerOrScriptPaysOrStoresResponses(): void
    {
        foreach (self::files(['Features', 'src/Admin'], ['php']) + self::files(['assets/js'], ['js']) as $path => $code) {
            $this->assertDoesNotMatchRegularExpression('/RewardEngine|BadgeService|PollRewardService|->award\(|grantAutomatic|->addResponse\(|poll_responses/', $code, $path);
        }
        foreach (self::files(['src', 'Features', 'tools'], ['php']) as $path => $code) {
            if (!in_array($path, ['src/Repositories/PollRepository.php', 'src/Services/PollResponseService.php'], true)) {
                $this->assertStringNotContainsString('->addResponse(', $code, $path);
            }
        }
    }

    public function testTheResponseAndItsEventShareOneLockedTransaction(): void
    {
        $code = self::code('src/Services/PollResponseService.php');
        $this->assertStringContainsString('$this->db->transaction(fn(): array => $this->record(', $code);
        $record = substr($code, (int)strpos($code, 'private function record('), 2000);
        $lock = strpos($record, '$this->polls->lock($pollId)');
        $store = strpos($record, '->addResponse(');
        $enqueue = strpos($record, '(new OutboxRepository($this->db))->enqueue(');
        $this->assertTrue($lock !== false && $store !== false && $enqueue !== false && $lock < $store && $store < $enqueue, 'lock, then the response, then poll.completed - in record()');
        $this->assertStringContainsString("'response:' . \$responseId", $record, 'the occurrence is the stored response');
        $this->assertDoesNotMatchRegularExpression('/RewardEngine|BadgeService|->award\(|RuleEngine/', $code, 'the response service pays nothing');
        $this->assertDoesNotMatchRegularExpression('/\$_(GET|POST|REQUEST|COOKIE)\b/', $code, 'no request input');
    }

    public function testTheParticipationRewardGoesThroughRewardEngineOnce(): void
    {
        $code = self::code('src/Services/PollRewardService.php');
        $this->assertSame(1, substr_count($code, '$this->rewards->award('));
        $this->assertStringContainsString("IdempotencyKey::forEvent(EventRegistry::POLL_COMPLETED, \$event->userId(), 'poll', 'poll:' . \$pollId)", $code);
        $this->assertStringContainsString("\$response['user_id'] !== \$event->userId()", $code, 'only a stored response of this learner');
        $this->assertDoesNotMatchRegularExpression('/xp_ledger|user_state|->(insert|update|execute)\(/', $code);
    }

    public function testPollSqlIsTenantScopedAndResponsesAreHistory(): void
    {
        $code = self::code('src/Repositories/PollRepository.php');
        $flat = str_replace(["' . self::COLUMNS . self::COUNTS . '", "' . self::COLUMNS . '"], ' ', $code);
        preg_match_all('/\'((?:SELECT|UPDATE|DELETE)\b[^\']*)\'/', $flat, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $sql) {
            if (preg_match('/\bFROM\b/', $sql)) {
                $this->assertSame(substr_count($sql, '{poll'), substr_count($sql, '{tenant'), "every table reference scoped: $sql");
            }
        }
        $this->assertStringContainsString('{poll_responses} r WHERE {tenant:r}', $code, 'the count subquery is scoped');
        $this->assertDoesNotMatchRegularExpression('/(UPDATE|DELETE FROM) \{poll_response/', $code, 'responses are never changed or removed');
        $this->assertDoesNotMatchRegularExpression('/tenant_id\s*=|TenantContext|getTenantId/', $code);
        $this->assertMatchesRegularExpression('/COUNT\(\*\) AS n FROM \{poll_response_options\} WHERE \{tenant\} AND poll_id = :p GROUP BY option_id/', $code, 'results aggregated in the database');
        $this->assertMatchesRegularExpression('/COUNT\(\*\) AS n FROM \{poll_responses\} WHERE \{tenant\} AND poll_id = :p AND rating IS NOT NULL GROUP BY rating/', $code);
    }

    public function testThePollPagesUseThePollServices(): void
    {
        $lms = self::code('Features/appLms/controllers/GamificationLmsController.php');
        $this->assertStringContainsString('->board($this->userId())', $lms);
        $this->assertStringContainsString('->respond(', $lms);
        $this->assertStringContainsString('learnerWrite()', $lms, 'voting is a CSRF-checked POST');
        $adm = self::code('Features/appCore/controllers/GamificationAdmController.php');
        $this->assertStringContainsString('new PollActionHandler(', $adm);
        foreach ([$lms, $adm, self::code('Features/appCore/views/gamification/polls.php'), self::code('Features/appLms/views/gamification/polls.php'), self::code('Features/appLms/views/gamification/partials/_poll-card.php')] as $code) {
            $this->assertDoesNotMatchRegularExpression('/GamificationMockData::(poll|learnerPolls|POLL)/', $code);
        }
        $js = (string)file_get_contents(self::root() . '/assets/js/gamification-learner.js');
        $poll = substr($js, (int)strpos($js, 'function initPolls'), (int)strpos($js, 'function initQuizzes') - (int)strpos($js, 'function initPolls'));
        $this->assertStringNotContainsString('tally', $poll, 'no client-side result arithmetic');
        $this->assertStringContainsString("body.append('op', 'vote')", $poll);
    }
}
