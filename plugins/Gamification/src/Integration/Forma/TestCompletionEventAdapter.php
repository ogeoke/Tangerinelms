<?php

namespace Plugin\Gamification\Integration\Forma;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * lms.test.complete -> test.completed (+ test.passed)
 *
 * Source: appLms/modules/test/do.test.php. Payload: object_test (the test
 * learning object: getId() = idTest), idst, acl, lang, test_score, date.
 * It fires
 *   - while ending an attempt, BEFORE the attempt is saved (non-failed
 *     attempts only) - the tracking row still says "doing";
 *   - again AFTER Track_Test::updateTrack() saved the ended attempt
 *     (score, score_status, number_of_attempt, date_end_attempt);
 *   - when the learner re-opens a test whose attempt is already ended.
 * So the payload says "something happened to this learner's test"; the
 * attempt is resolved from the persisted learning_testtrack row: the most
 * recently ended attempt, only when it is really ended (score_status valid /
 * not_checked / passed / not_passed and date_end_attempt >= date_attempt).
 * The early dispatch resolves to nothing (or to the previous, already
 * processed attempt); the later ones resolve to the saved attempt.
 *
 * Occurrence: "track:<idTrack>:attempt:<number_of_attempt>" - the same for
 * every dispatch about one attempt, new for the next attempt.
 *
 * test.completed for every ended attempt. test.passed ONLY when the pass is
 * established from the persisted server state, as Forma decides it:
 * score_status 'passed', or 'valid' with score >= the test's point_required.
 * 'not_passed' is not a pass; 'not_checked' (manual correction pending) and
 * anything that cannot be decided emit test.completed only.
 * score is set only for percentage tests (point_type 1, 0-100).
 */
final class TestCompletionEventAdapter implements FormaEventAdapter
{
    public const ENDED = ['valid', 'not_checked', 'passed', 'not_passed'];

    public function capture(string $formaEvent, array $args): array
    {
        $test = $args['object_test'] ?? null;
        $userId = Payload::id($args['idst'] ?? null);
        $testId = is_object($test) && method_exists($test, 'getId') ? Payload::id($test->getId()) : 0;
        return $userId > 0 && $testId > 0 ? [['user_id' => $userId, 'test_id' => $testId]] : [];
    }

    public function normalize(array $capture, LmsSourceRepository $source): array
    {
        $userId = (int)$capture['user_id'];
        $testId = (int)$capture['test_id'];
        $a = $source->latestTestAttempt($userId, $testId);
        if ($a === null || !in_array($a['score_status'], self::ENDED, true) || $a['attempt'] < 1 || $a['ended_at'] === null
            || ($a['started_at'] !== null && $a['ended_at'] < $a['started_at'])) {
            return [];
        }
        $fields = ['test_id' => $testId, 'attempt' => $a['attempt']];
        if ($a['course_id'] > 0) {
            $fields['course_id'] = $a['course_id'];
        }
        if ($a['point_type'] === 1 && $a['score'] !== null && $a['score'] >= 0 && $a['score'] <= 100) {
            $fields['score'] = $a['score'];
        }
        $at = Payload::at($a['ended_at']);
        $occurrence = 'track:' . $a['track_id'] . ':attempt:' . $a['attempt'];
        $events = [NormalizedEvent::create('test.completed', $userId, $at, $fields, $occurrence)];
        if (self::passed($a)) {
            $events[] = NormalizedEvent::create('test.passed', $userId, $at, $fields, $occurrence);
        }
        return $events;
    }

    /** Forma's own pass decision on the saved attempt; false when it cannot be established. */
    public static function passed(array $attempt): bool
    {
        if ($attempt['score_status'] === 'passed') {
            return true;
        }
        if ($attempt['score_status'] === 'valid') {
            return $attempt['score'] !== null && $attempt['point_required'] !== null && $attempt['score'] >= $attempt['point_required'];
        }
        return false;
    }
}
