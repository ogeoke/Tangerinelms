<?php

namespace Plugin\Gamification\Integration\Tangerine365;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * core.competence_user.assigned -> competency.earned, one per learner
 *
 * Source: appCore/models/CompetencesAdm.php assignCompetenceUsers(), after
 * the INSERT into learning_competence_user. Every new learner / competency
 * relationship is created there: admin assignment, competency import,
 * assessment rules and course completion (assignCourseCompetencesToUser()
 * for a competency the learner does not have yet; for one they have, it only
 * adds score - addScoreToUsers() - which is not a new relationship). Payload: id_competence,
 * users {id_user => score} - one call for many learners; Tangerine365 inserts only
 * scores > 0.
 *
 * Fan-out: one capture, and one NormalizedEvent, per learner with a
 * positive score; each is normalized only when the learner's assignment row
 * is persisted with a positive score. competency.earned takes no
 * occurrence (registry), so the identity is (competency, learner): the
 * same learner assigned again is a duplicate.
 */
final class CompetencyEarnedEventAdapter implements Tangerine365EventAdapter
{
    public function capture(string $tangerine365Event, array $args): array
    {
        $competencyId = Payload::id($args['id_competence'] ?? null);
        $users = $args['users'] ?? null;
        if ($competencyId === 0 || !is_array($users)) {
            return [];
        }
        $out = [];
        foreach ($users as $userId => $score) {
            $id = Payload::id(is_int($userId) ? $userId : (string)$userId);
            if ($id > 0 && is_numeric($score) && (float)$score > 0) {
                $out[$id] = ['user_id' => $id, 'competency_id' => $competencyId];
            }
        }
        return array_values($out);
    }

    public function normalize(array $capture, LmsSourceRepository $source, \DateTimeImmutable $observedAt): array
    {
        $userId = (int)$capture['user_id'];
        $competencyId = (int)$capture['competency_id'];
        $row = $source->competency($userId, $competencyId);
        if ($row === null || $row['score'] <= 0) {
            return [];
        }
        // learning_competence_user.last_assign_date: the assignment Tangerine365 reports (a re-assignment moves it, and is new).
        return [NormalizedEvent::create('competency.earned', $userId, $observedAt, ['competency_id' => $competencyId])->withCompletedAt(Payload::instant($row['assigned_at']))];
    }
}
