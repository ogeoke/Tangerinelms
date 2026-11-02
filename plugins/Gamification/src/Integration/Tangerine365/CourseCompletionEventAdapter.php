<?php

namespace Plugin\Gamification\Integration\Tangerine365;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * lms.course_user.updated -> course.completed
 *
 * The same Tangerine365 event reports every course-user update (level, dates,
 * status). Every write of status 2 goes through these sources (Phase 4B
 * audit: LO-driven completion, organization completion, classroom
 * attendance, admin manual and bulk status changes):
 *   appLms/lib/lib.stats.php saveTrackStatusChange()      new_data: status, prev_status
 *   lib.subscribe.php updateUserStatusInCourse()           new_data: status, prev_status, new_date_complete
 *                                                          (id_user may be a list of users)
 *   lib.subscribe.php saveTrackStatusChange()              new_data: status, date_complete
 *                                                          (only fired when the status changed)
 *
 * Captured only when the update SET the status to completed (_CUS_END = 2):
 * new_data.status = 2, and - where Tangerine365 reports it - the previous status
 * was not already 2. Updates that do not touch the status, and re-saves of
 * an already completed enrolment that say so, are ignored.
 *
 * Normalized only when the persisted enrolment is completed (status 2).
 *
 * Occurrence: "completed:<date_complete as YmdHis>" from the persisted row
 * (empty when Tangerine365 stored no completion date). Every later update of the
 * same completion resolves to the same identity, so it cannot be rewarded
 * again; a genuine re-completion after a reset gets a new completion date.
 * No previous status is inferred where Tangerine365 does not report one: the
 * persisted completion identity plus RuleEngine / RewardEngine idempotency
 * are the protection.
 */
final class CourseCompletionEventAdapter implements Tangerine365EventAdapter
{
    public const COMPLETED = 2;

    public function capture(string $tangerine365Event, array $args): array
    {
        $data = $args['new_data'] ?? null;
        if (!is_array($data) || !array_key_exists('status', $data) || (string)$data['status'] !== (string)self::COMPLETED) {
            return [];
        }
        if (array_key_exists('prev_status', $data) && $data['prev_status'] !== null && (string)$data['prev_status'] === (string)self::COMPLETED) {
            return [];
        }
        $courseId = Payload::id($args['id_course'] ?? null);
        if ($courseId === 0) {
            return [];
        }
        $out = [];
        foreach (Payload::ids($args['id_user'] ?? null) as $userId) {
            $out[] = ['user_id' => $userId, 'course_id' => $courseId];
        }
        return $out;
    }

    public function normalize(array $capture, LmsSourceRepository $source, \DateTimeImmutable $observedAt): array
    {
        $userId = (int)$capture['user_id'];
        $courseId = (int)$capture['course_id'];
        $row = $source->enrollment($userId, $courseId);
        if ($row === null || $row['status'] !== self::COMPLETED) {
            return [];
        }
        $completedAt = $row['completed_at'];
        return [NormalizedEvent::create(
            'course.completed',
            $userId,
            $observedAt,
            ['course_id' => $courseId],
            $completedAt !== null ? 'completed:' . Payload::stamp($completedAt) : ''
        )->withCompletedAt(Payload::instant($completedAt))]; // learning_courseuser.date_complete; NULL = unknown
    }
}
