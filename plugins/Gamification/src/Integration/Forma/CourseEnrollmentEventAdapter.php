<?php

namespace Plugin\Gamification\Integration\Forma;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * lms.course_user.created -> course.enrolled
 *
 * Source: appLms/lib/lib.subscribe.php subscribeUserToCourse(), after the
 * INSERT into learning_courseuser. Payload: id_user, id_course, level,
 * waiting, date_begin_validity, date_expire_validity. Several admin paths
 * call it inside a core transaction (SubscriptionAlmsController,
 * CourseSubscriptionService, enrolment rules, course paths), which is why
 * processing may be deferred (LmsEventDispatcher).
 *
 * Learners only (level 3 = student), not waiting for approval - checked on
 * the payload and again on the persisted row, which must exist for an
 * existing course.
 *
 * Occurrence: "enrolled:<date_inscr as YmdHis>" - a re-enrolment after a
 * removal has a new enrolment date, a redelivery has the same.
 */
final class CourseEnrollmentEventAdapter implements FormaEventAdapter
{
    public const STUDENT_LEVEL = 3;

    public function capture(string $formaEvent, array $args): array
    {
        $userId = Payload::id($args['id_user'] ?? null);
        $courseId = Payload::id($args['id_course'] ?? null);
        if ($userId === 0 || $courseId === 0) {
            return [];
        }
        if ((int)($args['level'] ?? 0) !== self::STUDENT_LEVEL || !empty($args['waiting'])) {
            return [];
        }
        return [['user_id' => $userId, 'course_id' => $courseId]];
    }

    public function normalize(array $capture, LmsSourceRepository $source): array
    {
        $userId = (int)$capture['user_id'];
        $courseId = (int)$capture['course_id'];
        $row = $source->enrollment($userId, $courseId);
        if ($row === null || $row['level'] !== self::STUDENT_LEVEL || $row['waiting'] || $row['enrolled_at'] === null) {
            return [];
        }
        return [NormalizedEvent::create('course.enrolled', $userId, Payload::at($row['enrolled_at']), ['course_id' => $courseId], 'enrolled:' . Payload::stamp($row['enrolled_at']))];
    }
}
