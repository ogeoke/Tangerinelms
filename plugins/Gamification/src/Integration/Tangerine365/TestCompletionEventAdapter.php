<?php

namespace Plugin\Gamification\Integration\Tangerine365;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * lms.test.complete -> test.completed (+ test.passed)
 * lms.lo_user.updated (a corrected test) -> test.passed
 *
 * The learner ends an attempt: appLms/modules/test/do.test.php. Payload:
 * object_test (the test learning object: getId() = idTest), idst, acl,
 * lang, test_score, date. It fires
 *   - while ending an attempt, BEFORE the attempt is saved (non-failed
 *     attempts only) - the tracking row still says "doing";
 *   - again AFTER Track_Test::updateTrack() saved the ended attempt
 *     (score, score_status, number_of_attempt, date_end_attempt);
 *   - when the learner re-opens a test whose attempt is already ended.
 * So the payload says "something happened to this learner's test"; the
 * attempt is resolved from the persisted learning_testtrack row: the most
 * recently ended attempt, only when it is really ended (score_status valid /
 * not_checked / passed / not_passed and date_end_attempt >= date_attempt).
 *
 * A teacher corrects scores: TestManagement::saveTestUsersScores() (course
 * report: score_status 'valid', bonus_score) or roundTestScore(), then
 * Track_Test::update() with status 'passed' / 'failed', which raises
 * lms.lo_user.updated for the test LO (object_type 'test', id_track = the
 * testtrack row). A correction is not a new attempt and not a new
 * completion: it yields test.passed only, for the SAME attempt identity,
 * when the corrected attempt now passes. The original attempt's
 * test.completed is never emitted again; saving the same corrected result
 * again is the same occurrence. (A manual question review -
 * saveManualUserReport() - keeps score_status 'not_checked': not a pass.)
 *
 * Occurrence: "track:<idTrack>:attempt:<number_of_attempt>" - the same for
 * every dispatch about one attempt, new for the next attempt.
 *
 * test.completed for every ended attempt. test.passed ONLY when the pass is
 * established from the persisted server state, as Tangerine365 decides it, on
 * Tangerine365's effective score (score + bonus_score, as lib.test.php and the
 * reports compute it): score_status 'passed', or 'valid' with the effective
 * score >= the test's point_required. 'not_passed' is not a pass;
 * 'not_checked' (manual correction pending) and anything that cannot be
 * decided emit test.completed only. score is the effective score, set only
 * for percentage tests (point_type 1, 0-100).
 */
final class TestCompletionEventAdapter implements Tangerine365EventAdapter
{
    public const ENDED = ['valid', 'not_checked', 'passed', 'not_passed'];
    public const CORRECTION_EVENT = 'lms.lo_user.updated';

    public function capture(string $tangerine365Event, array $args): array
    {
        if ($tangerine365Event === self::CORRECTION_EVENT) {
            $data = $args['new_data'] ?? null;
            if (($args['object_type'] ?? null) !== 'test' || ($args['environment'] ?? null) !== 'course_lo' || !is_array($data) || ($data['status'] ?? null) !== 'passed') {
                return [];
            }
            $userId = Payload::id($args['id_user'] ?? null);
            $trackId = Payload::id($args['id_track'] ?? null);
            return $userId > 0 && $trackId > 0 ? [['user_id' => $userId, 'track_id' => $trackId, 'correction' => 1]] : [];
        }
        $test = $args['object_test'] ?? null;
        $userId = Payload::id($args['idst'] ?? null);
        $testId = is_object($test) && method_exists($test, 'getId') ? Payload::id($test->getId()) : 0;
        return $userId > 0 && $testId > 0 ? [['user_id' => $userId, 'test_id' => $testId]] : [];
    }

    public function normalize(array $capture, LmsSourceRepository $source, \DateTimeImmutable $observedAt): array
    {
        $userId = (int)$capture['user_id'];
        $correction = !empty($capture['correction']);
        $a = $correction
            ? $source->testAttemptByTrack((int)$capture['track_id'], $userId)
            : $source->latestTestAttempt($userId, (int)$capture['test_id']);
        if ($a === null || !in_array($a['score_status'], self::ENDED, true) || $a['attempt'] < 1 || $a['ended_at'] === null
            || ($a['started_at'] !== null && $a['ended_at'] < $a['started_at'])) {
            return [];
        }
        $fields = ['test_id' => $a['test_id'], 'attempt' => $a['attempt']];
        if ($a['course_id'] > 0) {
            $fields['course_id'] = $a['course_id'];
        }
        $score = self::effectiveScore($a);
        if ($a['point_type'] === 1 && $score !== null && $score >= 0 && $score <= 100) {
            $fields['score'] = $score;
        }
        $occurrence = 'track:' . $a['track_id'] . ':attempt:' . $a['attempt'];
        $ended = Payload::instant($a['ended_at']); // the attempt's own end (learning_testtrack.date_end_attempt), also for a later correction
        $events = [];
        if (!$correction) {
            $events[] = NormalizedEvent::create('test.completed', $userId, $observedAt, $fields, $occurrence)->withCompletedAt($ended);
        }
        if (self::passed($a)) {
            $events[] = NormalizedEvent::create('test.passed', $userId, $observedAt, $fields, $occurrence)->withCompletedAt($ended);
        }
        return $events;
    }

    /** Tangerine365's effective score: score + bonus_score (null when there is no score). */
    public static function effectiveScore(array $attempt): ?float
    {
        return $attempt['score'] === null ? null : $attempt['score'] + ($attempt['bonus_score'] ?? 0.0);
    }

    /** Tangerine365's own pass decision on the saved attempt; false when it cannot be established. */
    public static function passed(array $attempt): bool
    {
        if ($attempt['score_status'] === 'passed') {
            return true;
        }
        if ($attempt['score_status'] === 'valid') {
            $score = self::effectiveScore($attempt);
            return $score !== null && $attempt['point_required'] !== null && $score >= $attempt['point_required'];
        }
        return false;
    }
}
