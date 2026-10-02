<?php

namespace Plugin\Gamification\Integration\Forma;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * core.competence_user.assigned -> competency.earned, one per learner
 *
 * Source: appCore/models/CompetencesAdm.php assignCompetenceUsers(), after
 * the INSERT into learning_competence_user. Payload: id_competence,
 * users {id_user => score} - one call for many learners; Forma inserts only
 * scores > 0.
 *
 * Fan-out: one capture, and one NormalizedEvent, per learner with a
 * positive score; each is normalized only when the learner's assignment row
 * is persisted with a positive score. competency.earned takes no
 * occurrence (registry), so the identity is (competency, learner): the
 * same learner assigned again is a duplicate.
 */
final class CompetencyEarnedEventAdapter implements FormaEventAdapter
{
    public function capture(string $formaEvent, array $args): array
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

    public function normalize(array $capture, LmsSourceRepository $source): array
    {
        $userId = (int)$capture['user_id'];
        $competencyId = (int)$capture['competency_id'];
        $row = $source->competency($userId, $competencyId);
        if ($row === null || $row['score'] <= 0) {
            return [];
        }
        $at = $row['assigned_at'] !== null ? Payload::at($row['assigned_at']) : new \DateTimeImmutable();
        return [NormalizedEvent::create('competency.earned', $userId, $at, ['competency_id' => $competencyId])];
    }
}
