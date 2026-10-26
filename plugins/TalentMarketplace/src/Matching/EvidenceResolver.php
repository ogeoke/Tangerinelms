<?php

namespace Plugin\TalentMarketplace\Matching;

/**
 * For each competence a vacancy asks for, says what is known about the employee. Pure: no database, so it can be tested.
 *
 *   met_verified  the LMS holds the competence for the employee (earned), at or above the level asked, and it has not expired
 *   met_self      the employee listed a skill that is linked to the competence, at a level that meets the requirement; nobody has verified it
 *   gap           there is evidence, but it falls short (a lower verified score, an expired one, or a self-declared level that is too low)
 *   unknown       nothing is known either way: missing information, never counted as a gap
 *
 * An employee cannot make a skill "verified": only the LMS (a competence earned through a course or assigned) can.
 */
final class EvidenceResolver
{
    public const MET_VERIFIED = 'met_verified';
    public const MET_SELF = 'met_self';
    public const GAP = 'gap';
    public const UNKNOWN = 'unknown';

    /**
     * @param array $requirements [['id_competence' => int, 'name' => string, 'min_score' => float|null, 'importance' => 'required'|'preferred'], ...]
     * @param array $earned       [id_competence => ['score' => float, 'expired' => bool]]
     * @param array $selfSkills   [id_competence => ['name' => string, 'fraction' => float 0..1]] the best self-declared level per competence
     * @param float $selfThreshold the level (0..1) a self-declared skill needs to meet a requirement
     *
     * @return array one row per requirement: requirement fields + status, evidence (verified|self|none), have, need, reason
     */
    public static function resolve(array $requirements, array $earned, array $selfSkills, float $selfThreshold): array
    {
        $out = [];
        foreach ($requirements as $req) {
            $id = (int)$req['id_competence'];
            $need = isset($req['min_score']) && $req['min_score'] !== null && (float)$req['min_score'] > 0 ? (float)$req['min_score'] : null;
            $row = [
                'id_competence' => $id,
                'name' => (string)($req['name'] ?? ''),
                'importance' => ($req['importance'] ?? 'required') === 'preferred' ? 'preferred' : 'required',
                'need' => $need,
                'have' => null,
                'status' => self::UNKNOWN,
                'evidence' => 'none',
                'reason' => 'no_information',
            ];
            $held = $earned[$id] ?? null;
            $self = $selfSkills[$id] ?? null;

            if ($held !== null && empty($held['expired'])) {
                $row['evidence'] = 'verified';
                $row['have'] = (float)$held['score'];
                if ($need === null || (float)$held['score'] >= $need) {
                    $row['status'] = self::MET_VERIFIED;
                    $row['reason'] = 'earned';
                } else {
                    $row['status'] = self::GAP;
                    $row['reason'] = 'score_too_low';
                }
            } elseif ($self !== null) {
                $row['evidence'] = 'self';
                $row['have'] = (float)$self['fraction'];
                if ((float)$self['fraction'] >= $selfThreshold) {
                    $row['status'] = self::MET_SELF;
                    $row['reason'] = 'self_declared';
                } else {
                    $row['status'] = self::GAP;
                    $row['reason'] = 'level_too_low';
                }
            } elseif ($held !== null) {
                // earned once, but the competence has expired and nothing else says the employee still has it
                $row['evidence'] = 'verified';
                $row['have'] = (float)$held['score'];
                $row['status'] = self::GAP;
                $row['reason'] = 'expired';
            }
            $out[] = $row;
        }

        return $out;
    }
}
