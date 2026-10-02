<?php

namespace Plugin\Gamification\Integration\Forma;

use Plugin\Gamification\Events\EventRegistry;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * lms.lo_user.created / lms.lo_user.updated -> lo.completed
 *
 * Sources (appLms/class.module/track.object.php), for every LO type:
 *   Track_Object::createTrack()  INSERT of learning_commontrack ->
 *       lms.lo_user.created, payload data {firstAttempt, dateAttempt, status}.
 *       A first visit that completes at once (link, FAQ, glossary, file,
 *       HTML page "mark as complete") creates the row as 'completed'.
 *   Track_Object::update()       UPDATE (or INSERT) of the row ->
 *       lms.lo_user.updated, payload old_data / new_data {dateAttempt, status}.
 *       The per-type track classes, the SCORM runtime
 *       (scorm_items_track.php), the test player and the admin status change
 *       CoursestatsLms::changeLOUserStatus() end here.
 * Both carry id_reference (idOrg), id_user, object_type, id_track, environment.
 *
 * Other lms.lo_user.updated variants (first / last completion dates, games
 * scores, first / last access) carry no status and are ignored. old_data is
 * NOT a reliable previous status: update() builds it from the object itself
 * (get_class() is a string, so its "instanceof" re-read never happens), so
 * old and new status are always equal - it is not used.
 *
 * Completion = Forma's own definition (Track_Object::_setCourseCompleted,
 * the SCORM runtime): status 'completed' or 'passed', in a course
 * ('course_lo' environment). Progress statuses (attempted, incomplete,
 * failed, ab-initio...) never emit. Normalized only when the persisted
 * tracking row has a completion status, belongs to the learner and LO, and
 * the LO belongs to a course.
 *
 * Occurrence: "track:<idTrack>" - Forma keeps one tracking row per learner
 * and LO, so every later update of a completed LO is the same occurrence.
 * lo_type is set only when Forma's objectType is one the registry knows;
 * an unfamiliar type still emits (without lo_type).
 */
final class LearningObjectCompletionEventAdapter implements FormaEventAdapter
{
    public const COMPLETED = ['completed', 'passed'];

    public function capture(string $formaEvent, array $args): array
    {
        if (($args['environment'] ?? null) !== 'course_lo') {
            return [];
        }
        $data = $args['new_data'] ?? $args['data'] ?? null; // updated : created
        if (!is_array($data) || !in_array($data['status'] ?? null, self::COMPLETED, true)) {
            return [];
        }
        $userId = Payload::id($args['id_user'] ?? null);
        $loId = Payload::id($args['id_reference'] ?? null);
        $trackId = Payload::id($args['id_track'] ?? null);
        $type = $args['object_type'] ?? null;
        if ($userId === 0 || $loId === 0 || $trackId === 0 || !is_string($type) || !preg_match('/^[A-Za-z0-9_]{1,20}$/', $type)) {
            return [];
        }
        return [['user_id' => $userId, 'lo_id' => $loId, 'track_id' => $trackId, 'object_type' => $type]];
    }

    public function normalize(array $capture, LmsSourceRepository $source): array
    {
        $row = $source->learningObjectTrack((int)$capture['track_id'], (string)$capture['object_type']);
        if ($row === null || $row['user_id'] !== (int)$capture['user_id'] || $row['lo_id'] !== (int)$capture['lo_id']
            || $row['course_id'] <= 0 || !in_array($row['status'], self::COMPLETED, true)) {
            return [];
        }
        $fields = ['lo_id' => $row['lo_id'], 'course_id' => $row['course_id']];
        if (isset(EventRegistry::fields('lo.completed')['lo_type']['options'][$row['object_type']])) {
            $fields['lo_type'] = $row['object_type'];
        }
        $at = $row['completed_at'] ?? $row['attempted_at'];
        return [NormalizedEvent::create('lo.completed', $row['user_id'], $at !== null ? Payload::at($at) : new \DateTimeImmutable(), $fields, 'track:' . $row['track_id'])];
    }
}
