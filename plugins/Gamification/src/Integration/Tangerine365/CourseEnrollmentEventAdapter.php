<?php

namespace Plugin\Gamification\Integration\Tangerine365;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * lms.course_user.created / lms.course_user.approved -> course.enrolled
 *
 * Sources (appLms/lib/lib.subscribe.php):
 *   lms.course_user.created   after every INSERT of a learning_courseuser row:
 *       CourseSubscribe_Manager::subscribeUserToCourse() (admin, catalogue
 *       self-enrolment, cart, editions, classroom dates, API) and, through
 *       CourseSubscribe_Manager::triggerCourseUserCreated(), the
 *       CourseSubscribe_Management paths (course paths, enrolment rules,
 *       registration codes, assessment rules, connector imports) and the
 *       legacy catalogue. Payload: id_user, id_course, level, waiting,
 *       date_begin_validity, date_expire_validity.
 *   lms.course_user.approved  after a waiting subscription became active:
 *       waiting-list approval (SubscriptionAlmsController::waitinguser) and
 *       e-commerce activation (TransactionAlms::saveTransaction). Payload:
 *       id_user, id_course, approved_by.
 * Several paths run inside a core transaction (bulk subscribe, enrolment
 * rules, course paths), hence the possible deferral (LmsEventDispatcher).
 *
 * Learners only (level 3 = student), and only once the subscription is not
 * waiting: a waiting subscription is enrolled when it is approved. Checked
 * on the payload where it says so, and always on the persisted row, which
 * must exist for an existing course.
 *
 * Occurrence: "enrolled:<date_inscr>" from the persisted row - the created
 * and the approved events of one subscription, and any redelivery, are the
 * same occurrence; a re-enrolment after a removal has a new date.
 */
final class CourseEnrollmentEventAdapter implements Tangerine365EventAdapter
{
    public const STUDENT_LEVEL = 3;

    public function capture(string $tangerine365Event, array $args): array
    {
        $userId = Payload::id($args['id_user'] ?? null);
        $courseId = Payload::id($args['id_course'] ?? null);
        if ($userId === 0 || $courseId === 0) {
            return [];
        }
        // lms.course_user.approved carries no level / waiting: the persisted row decides.
        if ($tangerine365Event !== 'lms.course_user.approved' && ((int)($args['level'] ?? 0) !== self::STUDENT_LEVEL || !empty($args['waiting']))) {
            return [];
        }
        return [['user_id' => $userId, 'course_id' => $courseId]];
    }

    public function normalize(array $capture, LmsSourceRepository $source, \DateTimeImmutable $observedAt): array
    {
        $userId = (int)$capture['user_id'];
        $courseId = (int)$capture['course_id'];
        $row = $source->enrollment($userId, $courseId);
        if ($row === null || $row['level'] !== self::STUDENT_LEVEL || $row['waiting'] || $row['enrolled_at'] === null) {
            return [];
        }
        return [NormalizedEvent::create('course.enrolled', $userId, $observedAt, ['course_id' => $courseId], 'enrolled:' . Payload::stamp($row['enrolled_at']))
            ->withCompletedAt(Payload::instant($row['enrolled_at']))]; // learning_courseuser.date_inscr
    }
}
