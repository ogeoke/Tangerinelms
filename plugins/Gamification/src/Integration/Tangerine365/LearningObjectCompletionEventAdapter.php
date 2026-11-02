<?php

namespace Plugin\Gamification\Integration\Tangerine365;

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
 * Historical completion protection - the original completion time is
 * learning_commontrack.first_complete, which Tangerine365 writes at the FIRST
 * completion (Track_Object::_setCourseCompleted, the SCORM runtime), right
 * AFTER raising the status event above. The adapter reads the tracking row
 * while Tangerine365 raises that event, so:
 *   - neither first_complete nor last_complete: Tangerine365 has never recorded a
 *     completion of this track and is recording the first one now - emitted,
 *     completed now (the moment Tangerine365 raised it, which is what it then
 *     writes as first_complete);
 *   - first_complete set: a re-completion or a re-opened completed object,
 *     emitted completed at its ORIGINAL first_complete (so it is historical
 *     for anything activated later);
 *   - first_complete empty but last_complete set (older Tangerine365 data, or
 *     dates Tangerine365 copied in from another track - below): unknown - emitted
 *     without a completion time (fail closed).
 * Tangerine365's own first-completion record (a status-less lms.lo_user.updated
 * carrying first_complete / last_complete) is NOT used: _setCourseCompleted
 * reads and writes the dates by idTrack ALONE, and track ids are only
 * unique per object type (links, tests, SCORM... each have their own
 * sequence), so when two learners' tracks of different types share an
 * idTrack the record carries the other track's dates and leaves
 * first_complete empty - a genuine first completion would be lost.
 * Limitations (see the documentation): a track Tangerine365 marked completed
 * WITHOUT ever storing a completion date (very old Tangerine365 data) is, when
 * re-opened, indistinguishable from a first completion and treated as one;
 * dates Tangerine365 copied onto a not-yet-completed track through such an idTrack
 * collision make its genuine completion look historical or unknown, so it
 * earns nothing (it fails closed - never over-awards).
 * Other variants (last completion only, games scores, first / last access)
 * carry no status and are ignored. old_data is
 * NOT a reliable previous status: update() builds it from the object itself
 * (get_class() is a string, so its "instanceof" re-read never happens), so
 * old and new status are always equal - it is not used.
 *
 * Completion = Tangerine365's own definition (Track_Object::_setCourseCompleted,
 * the SCORM runtime): status 'completed' or 'passed', in a course
 * ('course_lo' environment). Progress statuses (attempted, incomplete,
 * failed, ab-initio...) never emit. Normalized only when the persisted
 * tracking row has a completion status, belongs to the learner and LO, and
 * the LO belongs to a course.
 *
 * Occurrence: "track:<idTrack>" - Tangerine365 keeps one tracking row per learner
 * and LO, so every later update of a completed LO is the same occurrence.
 * lo_type is set only when Tangerine365's objectType is one the registry knows;
 * an unfamiliar type still emits (without lo_type).
 */
final class LearningObjectCompletionEventAdapter implements Tangerine365EventAdapter
{
    public const COMPLETED = ['completed', 'passed'];

    public function capture(string $tangerine365Event, array $args): array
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

    public function normalize(array $capture, LmsSourceRepository $source, \DateTimeImmutable $observedAt): array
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
        $event = NormalizedEvent::create('lo.completed', $row['user_id'], $observedAt, $fields, 'track:' . $row['track_id']);
        if ($row['completed_at'] === null && $row['last_completed_at'] === null) {
            return [$event]; // never completed before: Tangerine365 is recording the first completion now (completed = observed)
        }
        // Original completion: learning_commontrack.first_complete, written once by Tangerine365 at the FIRST completion (later
        // ones only move last_complete, which is never used here). NULL with a last_complete = unknown.
        return [$event->withCompletedAt(Payload::instant($row['completed_at']))];
    }
}
