<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Quizzes\QuizRun;
use Plugin\Gamification\Quizzes\QuizScoring;
use Plugin\Gamification\Quizzes\QuizState;

/** Server-side quiz validation, scoring and state (Phase 5C). */
final class QuizScoringTest extends TestCase
{
    /** Three questions, one point each; correct options 11, 22, 33. */
    private const QUESTIONS = [
        ['id' => 1, 'points' => 1, 'options' => [['id' => 11, 'is_correct' => true], ['id' => 12, 'is_correct' => false]]],
        ['id' => 2, 'points' => 1, 'options' => [['id' => 21, 'is_correct' => false], ['id' => 22, 'is_correct' => true]]],
        ['id' => 3, 'points' => 1, 'options' => [['id' => 31, 'is_correct' => false], ['id' => 32, 'is_correct' => false], ['id' => 33, 'is_correct' => true]]],
    ];

    private static function score(array $answers, int $pass = 60): array
    {
        return QuizScoring::score(self::QUESTIONS, QuizScoring::answers(self::QUESTIONS, $answers), $pass);
    }

    public function testScoresFromTheStoredKeyOnly(): void
    {
        $this->assertSame([0, 3, 0, false, false], self::summary(self::score([1 => 12, 2 => 21, 3 => 31])));
        $this->assertSame([1, 3, 33, false, false], self::summary(self::score([1 => 11, 2 => 21, 3 => 32])));
        $this->assertSame([2, 3, 66, true, false], self::summary(self::score([1 => 11, 2 => 22, 3 => 32])));
        $this->assertSame([3, 3, 100, true, true], self::summary(self::score([1 => 11, 2 => 22, 3 => 33])));
        $this->assertSame([false, true, false], array_column(self::score([1 => 12, 2 => 22, 3 => 31])['answers'], 'correct'), 'per-answer correctness');
    }

    public function testThePercentageNeverRoundsUpToAPass(): void
    {
        $two = [1 => 11, 2 => 22, 3 => 31];
        $this->assertSame([66, true], [self::score($two, 66)['pct'], self::score($two, 66)['passed']]);
        $this->assertSame([66, false], [self::score($two, 67)['pct'], self::score($two, 67)['passed']], '66.67% is not 67%');
        $weighted = [['id' => 1, 'points' => 2, 'options' => [['id' => 5, 'is_correct' => true], ['id' => 6, 'is_correct' => false]]]] + [1 => self::QUESTIONS[1]];
        $r = QuizScoring::score($weighted, [1 => 5, 2 => 21], 50);
        $this->assertSame([2, 3, 66, true, false], self::summary($r), 'points, not question counts');
    }

    /** @dataProvider invalidAnswers */
    public function testInvalidAnswersAreRefused($answers): void
    {
        try {
            QuizScoring::answers(self::QUESTIONS, $answers);
            $this->fail('expected a refusal');
        } catch (CatalogException $e) {
            $this->assertSame(CatalogException::INVALID, $e->status());
        }
    }

    public static function invalidAnswers(): array
    {
        $good = [1 => 11, 2 => 22, 3 => 33];
        return [
            'not an array' => ['11,22,33'], 'nothing' => [[]], 'a missing question' => [[1 => 11, 2 => 22]],
            'an unknown question' => [$good + [4 => 41]], 'an option of another question' => [[1 => 22] + $good],
            'an unknown option' => [[1 => 99] + $good], 'a list for one question' => [[1 => [11, 12]] + $good],
            'a claimed score' => [$good + ['score' => 100]], 'a claimed pass' => [$good + ['passed' => 1]],
            'zero' => [[1 => 0] + $good], 'negative' => [[1 => -11] + $good], 'a float' => [[1 => 11.0] + $good], 'SQL' => [[1 => '11 OR 1=1'] + $good],
        ];
    }

    public function testStatesFollowStatusAndTheLocalWindow(): void
    {
        $quiz = ['archived_at' => null, 'status' => 'active', 'start_at' => '2026-03-01 00:00:00', 'end_at' => '2026-03-31 23:59:59'];
        $this->assertSame(QuizState::SCHEDULED, QuizState::of($quiz, '2026-02-28 23:59:59'));
        $this->assertSame(QuizState::ACTIVE, QuizState::of($quiz, '2026-03-01 00:00:00'));
        $this->assertSame(QuizState::ACTIVE, QuizState::of($quiz, '2026-03-31 23:59:59'));
        $this->assertSame(QuizState::ENDED, QuizState::of($quiz, '2026-04-01 00:00:00'));
        $this->assertSame(QuizState::CLOSED, QuizState::of(['status' => 'closed'] + $quiz, '2026-03-10 12:00:00'));
        $this->assertSame(QuizState::DRAFT, QuizState::of(['status' => 'draft'] + $quiz, '2026-03-10 12:00:00'));
        $this->assertSame(QuizState::ARCHIVED, QuizState::of(['archived_at' => '2026-03-02 00:00:00'] + $quiz, '2026-03-10 12:00:00'));
        $this->assertSame(['Active', 'Scheduled', 'Closed', 'Closed', 'Draft'], array_map([QuizState::class, 'adminLabel'], [QuizState::ACTIVE, QuizState::SCHEDULED, QuizState::ENDED, QuizState::CLOSED, QuizState::DRAFT]));
    }

    public function testARunAcceptsUpToItsDeadlineSecondAndUnlimitedRunsAlways(): void
    {
        $run = new QuizRun(5, 7, null, 1, 1000, 'fp');
        $this->assertSame(1300, $run->deadline(300));
        $this->assertTrue($run->accepts(1000, 300), 'at the start');
        $this->assertTrue($run->accepts(1299, 300), 'one second before');
        $this->assertTrue($run->accepts(1300, 300), 'exactly at the deadline');
        $this->assertFalse($run->accepts(1301, 300), 'one second after');
        $this->assertNull($run->deadline(null));
        $this->assertTrue($run->accepts(1000 + 10 * 86400, null), 'Unlimited: no deadline');
        $this->assertEquals($run, QuizRun::fromArray($run->toArray()), 'round trip through server-side storage');
        foreach ([null, 'x', [], ['quiz' => 5, 'user' => 7, 'tenant' => null, 'attempt' => 1, 'started_at' => '1000', 'fingerprint' => 'fp'], ['quiz' => 5, 'user' => 7, 'attempt' => 1, 'started_at' => 1000, 'fingerprint' => 'fp'], ['quiz' => 5, 'user' => 7, 'tenant' => '3', 'attempt' => 1, 'started_at' => 1000, 'fingerprint' => 'fp']] as $bad) {
            $this->assertNull(QuizRun::fromArray($bad), json_encode($bad));
        }
    }

    private static function summary(array $r): array
    {
        return [$r['score'], $r['max_score'], $r['pct'], $r['passed'], $r['perfect']];
    }
}
