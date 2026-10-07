<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Phase 5C invariants, checked on the source:
 *  - THE ANSWER KEY never reaches the learner: no learner view, partial,
 *    controller action or browser script reads or emits correctness; the
 *    learner service reads the key only to score, inside the submission
 *    transaction; the runner's questions carry ids and labels only;
 *  - the browser never scores: no score / pass arithmetic in the learner
 *    script; the server computes everything in QuizScoring;
 *  - no controller, view, admin handler or script pays XP, grants badges or
 *    stores attempts; an attempt and its quiz.completed / quiz.passed are
 *    written in ONE transaction under the quiz row lock;
 *  - the quiz reward goes through RewardEngine / BadgeService with
 *    deterministic per-quiz keys, only for a stored passing attempt;
 *  - quiz SQL is tenant scoped; attempts and answers are append-only;
 *  - the Quizzes pages read the quiz services, not mock data.
 */
final class QuizArchitectureTest extends TestCase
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

    /** The learner quiz script: initQuizzes and the runner. */
    private static function learnerScript(): string
    {
        $js = (string)file_get_contents(self::root() . '/assets/js/gamification-learner.js');
        $from = (int)strpos($js, 'function initQuizzes');
        return substr($js, $from, (int)strpos($js, '// ---------------------------------------------------------- Challenges') - $from);
    }

    /** The learner quiz code path that renders or answers (views, partial, controller action). */
    private static function learnerServerSide(): array
    {
        $lms = self::code('Features/appLms/controllers/GamificationLmsController.php');
        $from = (int)strpos($lms, 'public function quizzes()');
        return [
            'Features/appLms/views/gamification/quizzes.php' => self::code('Features/appLms/views/gamification/quizzes.php'),
            'Features/appLms/views/gamification/partials/_quiz-card.php' => self::code('Features/appLms/views/gamification/partials/_quiz-card.php'),
            'GamificationLmsController::quizzes' => substr($lms, $from, (int)strpos($lms, 'public function', $from + 30) - $from),
        ];
    }

    public function testNoLearnerViewControllerOrScriptCarriesTheAnswerKey(): void
    {
        foreach (self::learnerServerSide() + ['assets/js/gamification-learner.js (quizzes)' => self::learnerScript()] as $path => $code) {
            $this->assertDoesNotMatchRegularExpression('/is_correct|\bcorrect\b(?!ly)|answer_?key|data-gmf-quiz-data|QuizRepository|questions\(/i', $code, $path);
        }
        $this->assertStringNotContainsString('GamificationMockData', self::learnerServerSide()['GamificationLmsController::quizzes']);
    }

    public function testTheLearnerServiceReadsTheKeyOnlyToScoreInsideTheSubmission(): void
    {
        $code = self::code('src/Services/QuizAttemptService.php');
        $this->assertSame(1, substr_count($code, 'questions($quizId, true)'), 'the key is read once');
        $record = substr($code, (int)strpos($code, 'private function record('), 3000);
        $this->assertStringContainsString('$this->quizzes->questions($quizId, true)', $record, '... in record(), the submission transaction');
        $this->assertStringContainsString('$this->quizzes->questions($quizId, false)', substr($code, (int)strpos($code, 'public function start('), 1500), 'start() sends questions without the key');
        $runner = substr($code, (int)strpos($code, 'private static function runnerQuiz('), 1200);
        $this->assertStringContainsString("['id' => \$o['id'], 'label' => \$o['label']]", $runner, 'options: id and label only');
        $this->assertStringNotContainsString('is_correct', $runner);
        $result = substr($code, (int)strpos($code, 'private static function result('), 900);
        $this->assertDoesNotMatchRegularExpression('/answers|is_correct|option/', $result, 'the result: score and pass / fail only');
        $card = substr($code, (int)strpos($code, 'private function card('));
        $this->assertDoesNotMatchRegularExpression("/'questions'|is_correct|answersOf/", $card, 'cards carry no questions');
        $repo = self::code('src/Repositories/QuizRepository.php');
        $this->assertStringContainsString("\$key = \$withKey ? ', is_correct' : '';", $repo, 'without the key, correctness is not even selected');
    }

    public function testTheBrowserNeverScores(): void
    {
        $js = self::learnerScript();
        $this->assertDoesNotMatchRegularExpression('/\.correct\b|scorePct|[<>]=?\s*(quiz\.)?pass_score|(quiz\.)?xp_reward\s*\+|best_score\s*=|Math\.(round|floor)\(\(?\s*(correct|score)/', $js, 'no score, pass or reward arithmetic');
        $this->assertStringContainsString("op: 'start'", $js);
        $this->assertStringContainsString("op: 'submit'", $js);
        $this->assertMatchesRegularExpression('/result\.pct|result\.passed/', $js, 'the result shown is the server\'s');
        $this->assertDoesNotMatchRegularExpression('/attempt(_number)?\s*:/', $js, 'the browser never sends an attempt number');
        $lms = self::learnerServerSide()['GamificationLmsController::quizzes'];
        $this->assertStringContainsString("\$input->raw()['answers'] ?? null", $lms, 'only the answers are read from the request');
        $this->assertDoesNotMatchRegularExpression("/raw\(\)\['(score|pct|passed|attempt|correct|points|started_at)'\]|->int\('attempt'/", $lms);
        $this->assertStringContainsString('QuizRun::fromArray($this->quizRun($quizId))', $lms, 'the run (attempt number, start, deadline) comes from the server-side session');
        $sent = implode("\n", array_filter(explode("\n", $js), static fn($l) => str_contains($l, 'append(') || str_contains($l, 'post({')));
        $this->assertDoesNotMatchRegularExpression('/started_at|startedAt|deadline|remaining|elapsed|time_left|seconds_left|endsAt/', $sent, 'the browser never sends timing');
        $this->assertDoesNotMatchRegularExpression("/raw\(\)\['(started_at|deadline|remaining|elapsed|time_limit|seconds_left)'\]/", $lms, 'no timing is read from the request');
        $service = self::code('src/Services/QuizAttemptService.php');
        $record = substr($service, (int)strpos($service, 'private function record('), 3500);
        $lock = strpos($record, '$this->quizzes->lock($quizId)');
        $clock = strpos($record, '$at = ($this->clock)();');
        $deadline = strpos($record, "\$run->accepts(\$at->getTimestamp(), \$quiz['time_limit_seconds'])");
        $store = strpos($record, '->addAttempt(');
        $this->assertTrue($lock !== false && $clock !== false && $deadline !== false && $store !== false && $lock < $clock && $clock < $deadline && $deadline < $store,
            'the submission time is read after the lock; the deadline uses the persisted time limit and is checked before anything is stored');
    }

    public function testNoControllerOrScriptPaysScoresOrStoresAttempts(): void
    {
        foreach (self::files(['Features', 'src/Admin'], ['php']) + self::files(['assets/js'], ['js']) as $path => $code) {
            $this->assertDoesNotMatchRegularExpression('/RewardEngine|BadgeService|QuizRewardService|->award\(|grantAutomatic|->addAttempt\(|QuizScoring|quiz_attempts|quiz_answers/', $code, $path);
        }
        foreach (self::files(['src', 'Features', 'tools'], ['php']) as $path => $code) {
            if (!in_array($path, ['src/Repositories/QuizRepository.php', 'src/Services/QuizAttemptService.php'], true)) {
                $this->assertStringNotContainsString('->addAttempt(', $code, $path);
            }
            if ($path !== 'src/Services/QuizAttemptService.php' && $path !== 'src/Quizzes/QuizScoring.php') {
                $this->assertStringNotContainsString('QuizScoring::', $code, $path);
            }
        }
    }

    public function testTheAttemptAndItsEventsShareOneLockedTransaction(): void
    {
        $code = self::code('src/Services/QuizAttemptService.php');
        $this->assertStringContainsString('$this->db->transaction(fn(): array => $this->record(', $code);
        $record = substr($code, (int)strpos($code, 'private function record('), 3000);
        $lock = strpos($record, '$this->quizzes->lock($quizId)');
        $score = strpos($record, 'QuizScoring::score(');
        $store = strpos($record, '->addAttempt(');
        $completed = strpos($record, 'EventRegistry::QUIZ_COMPLETED');
        $passed = strpos($record, 'EventRegistry::QUIZ_PASSED');
        $this->assertTrue($lock !== false && $score !== false && $store !== false && $completed !== false && $passed !== false
            && $lock < $score && $score < $store && $store < $completed && $completed < $passed, 'lock, score, store, then the events - in record()');
        $this->assertStringContainsString("'attempt:' . \$attemptId", $record, 'the occurrence is the stored attempt');
        $this->assertMatchesRegularExpression('/if \(\$result\[\'passed\'\]\) \{\s*\$queued\[\] = \$outbox->enqueue\(NormalizedEvent::create\(EventRegistry::QUIZ_PASSED/', $record, 'quiz.passed only for a server pass');
        $this->assertStringContainsString("'score' => \$result['pct']", $record, 'the event score is the server\'s');
        $this->assertDoesNotMatchRegularExpression('/RewardEngine|BadgeService|->award\(|RuleEngine/', $code, 'the attempt service pays nothing');
        $this->assertDoesNotMatchRegularExpression('/\$_(GET|POST|REQUEST|COOKIE|SESSION)\b/', $code, 'no request input');
        $catalog = self::code('src/Services/QuizCatalogService.php');
        foreach (['update', 'close', 'activate', 'delete'] as $method) {
            $body = substr($catalog, (int)strpos($catalog, "public function $method("), 900);
            $this->assertMatchesRegularExpression('/->lock\(\$id\)|lockLive\(\$id\)/', $body, "$method takes the quiz lock submissions take");
        }
    }

    public function testTheQuizRewardGoesThroughRewardEngineOncePerQuiz(): void
    {
        $code = self::code('src/Services/QuizRewardService.php');
        $this->assertSame(2, substr_count($code, '$this->rewards->award('), 'pass reward and perfect bonus');
        $this->assertStringContainsString("IdempotencyKey::forEvent(EventRegistry::QUIZ_PASSED, \$event->userId(), 'quiz', \$ref)", $code);
        $this->assertStringContainsString("IdempotencyKey::forEvent(EventRegistry::QUIZ_PASSED, \$event->userId(), 'quiz', \$ref, null, 'perfect')", $code);
        $this->assertStringContainsString("grantAutomatic(\$event->userId(), \$quiz['badge_id'], 'quiz', \$ref)", $code);
        $this->assertStringContainsString("!\$attempt['passed']", $code, 'only a stored passing attempt');
        $this->assertStringContainsString("\$attempt['user_id'] !== \$event->userId()", $code);
        $this->assertStringContainsString("\$attempt['perfect'] && ", $code, 'the bonus for a stored perfect attempt');
        $this->assertDoesNotMatchRegularExpression('/xp_ledger|user_state|->(insert|update|execute)\(|\$event->field\(\'(score|perfect|passed)\'\)/', $code, 'never the event\'s claims');
        $this->assertStringContainsString('new QuizRewardService($scoped)', self::code('src/Services/EventSubscribers.php'));
    }

    public function testQuizSqlIsTenantScopedAndAttemptsAreHistory(): void
    {
        $code = self::code('src/Repositories/QuizRepository.php');
        $flat = preg_replace("/'\\s*\\.\\s*'/", '', str_replace(["' . self::COLUMNS . self::COUNTS . '", "' . self::COLUMNS . '", "' . self::ATTEMPT . '", "' . \$key . '", "' . \$where . '"], ' ', $code));
        preg_match_all('/\'((?:SELECT|UPDATE|DELETE)\b[^\']*)\'/', $flat, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $sql) {
            if (preg_match('/\bFROM\b/', $sql)) {
                $this->assertSame(preg_match_all('/\{(quiz\w*|xp_ledger)\}/', $sql), substr_count($sql, '{tenant'), "every table reference scoped: $sql");
            }
        }
        $this->assertDoesNotMatchRegularExpression('/(UPDATE|DELETE FROM) \{quiz_(attempts|answers)\}/', $code, 'attempts and answers are never changed or removed');
        $this->assertDoesNotMatchRegularExpression('/tenant_id\s*=|TenantContext|getTenantId/', $code);
        $this->assertContains('quiz_attempts', \Plugin\Gamification\Infrastructure\Db::IMMUTABLE_TABLES);
        $this->assertContains('quiz_answers', \Plugin\Gamification\Infrastructure\Db::IMMUTABLE_TABLES);
        $this->assertMatchesRegularExpression('/COUNT\(DISTINCT user_id\) AS participants, COUNT\(\*\) AS attempts, AVG\(1\.0 \* score_pct\) AS average FROM \{quiz_attempts\}/', $code, 'admin results aggregated in the database');
    }

    public function testTheQuizPagesUseTheQuizServicesNotMockData(): void
    {
        $adm = self::code('Features/appCore/controllers/GamificationAdmController.php');
        $quizzes = substr($adm, (int)strpos($adm, 'public function quizzes()'), 2500);
        $this->assertStringContainsString('new QuizActionHandler(', $quizzes);
        $this->assertStringContainsString('->rows()', $quizzes);
        $lms = self::learnerServerSide()['GamificationLmsController::quizzes'];
        $this->assertStringContainsString('->board($this->userId())', $lms);
        $this->assertStringContainsString('learnerWrite()', $lms, 'start and submit are CSRF-checked POSTs');
        foreach ([$quizzes, $lms, self::code('Features/appCore/views/gamification/quizzes.php'), self::code('Features/appCore/views/gamification/partials/_quiz-rows.php')] as $code) {
            $this->assertDoesNotMatchRegularExpression('/GamificationMockData::(quiz|learnerQuizzes|QUIZ)/', $code);
        }
        // No quiz mock data is read anywhere (the Reports compatibility layer went with M9B2).
        foreach (self::files(['src', 'Features'], ['php']) as $path => $code) {
            if ($path !== 'src/Support/GamificationMockData.php') {
                $this->assertDoesNotMatchRegularExpression('/GamificationMockData::quiz/', $code, $path);
            }
        }
        $mock = self::code('src/Support/GamificationMockData.php');
        foreach (['learnerQuizzes', 'quizQuestions', 'quizQuestionSets', 'quizQuestionBank', 'quizStatuses', 'quizFilters', 'quizSummary', 'QUIZ_PARTICIPANTS'] as $removed) {
            $this->assertStringNotContainsString($removed, $mock, "$removed was removed");
        }
        // M9B2: the Reports compatibility catalog is gone with the last sample report.
        $this->assertStringNotContainsString('function quizCatalog(', $mock, 'no quiz mock data remains');
        $this->assertDoesNotMatchRegularExpression("/'correct'|'questions'/", $mock, 'no mock questions or answers anywhere');
    }
}
