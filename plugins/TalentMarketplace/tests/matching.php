<?php

/**
 * Tests of the matching rules (no database, no LMS, no AI):  php plugins/TalentMarketplace/tests/matching.php
 */

$src = dirname(__DIR__) . '/src';
foreach (['Support/Text', 'Matching/SkillKey', 'Matching/EvidenceResolver', 'Matching/MatchEngine', 'Matching/InterestMatcher', 'Matching/Explainer'] as $f) {
    require_once $src . '/' . $f . '.php';
}

use Plugin\TalentMarketplace\Matching\EvidenceResolver as E;
use Plugin\TalentMarketplace\Matching\Explainer;
use Plugin\TalentMarketplace\Matching\InterestMatcher;
use Plugin\TalentMarketplace\Matching\MatchEngine as M;
use Plugin\TalentMarketplace\Matching\SkillKey;

$failures = 0;
function check(string $what, bool $ok, $detail = ''): void
{
    global $failures;
    if (!$ok) {
        ++$failures;
        echo 'FAIL: ' . $what . ($detail !== '' ? ' (' . (is_string($detail) ? $detail : json_encode($detail)) . ')' : '') . "\n";
    } else {
        echo 'ok: ' . $what . "\n";
    }
}

$req = static function (int $id, string $name, ?float $min = null, string $importance = 'required'): array {
    return ['id_competence' => $id, 'name' => $name, 'min_score' => $min, 'importance' => $importance];
};

// ---- skill keys
check('skill key: case and spaces', SkillKey::normalize("  Power   BI ") === 'power bi');
check('skill key: keeps C# and C++', SkillKey::normalize('C#') === 'c#' && SkillKey::normalize('C++') === 'c++');
check('skill key: strips odd characters', SkillKey::normalize("SQL\t(advanced)!") === 'sql advanced');
check('skill key: at most 150 characters', mb_strlen(SkillKey::normalize(str_repeat('a', 400)), 'UTF-8') === 150);
check('level: expert is 1, unknown level is intermediate', SkillKey::levelFraction('expert') === 1.0 && SkillKey::levelFraction('wizard') === 0.6);

// ---- evidence
$earned = [1 => ['score' => 80.0, 'expired' => false], 2 => ['score' => 30.0, 'expired' => false], 3 => ['score' => 90.0, 'expired' => true], 6 => ['score' => 50.0, 'expired' => true]];
$self = [4 => ['name' => 'Power BI', 'fraction' => 0.6], 5 => ['name' => 'Excel', 'fraction' => 0.2], 6 => ['name' => 'Tax', 'fraction' => 0.8]];
$rows = E::resolve([$req(1, 'SQL', 60), $req(2, 'Python', 60), $req(3, 'Audit', 50), $req(4, 'Power BI'), $req(5, 'Excel'), $req(7, 'Kafka'), $req(6, 'Tax', 40)], $earned, $self, 0.6);
$by = [];
foreach ($rows as $r) {
    $by[$r['id_competence']] = $r;
}
check('verified and high enough: met_verified', $by[1]['status'] === E::MET_VERIFIED && $by[1]['evidence'] === 'verified');
check('verified but too low: gap', $by[2]['status'] === E::GAP && $by[2]['reason'] === 'score_too_low');
check('expired and nothing else: gap, reason expired', $by[3]['status'] === E::GAP && $by[3]['reason'] === 'expired');
check('self-declared at the threshold: met_self', $by[4]['status'] === E::MET_SELF && $by[4]['evidence'] === 'self');
check('self-declared below the threshold: gap', $by[5]['status'] === E::GAP && $by[5]['reason'] === 'level_too_low');
check('no information: unknown, never a gap', $by[7]['status'] === E::UNKNOWN && $by[7]['evidence'] === 'none');
check('expired but self-declared high enough: met_self', $by[6]['status'] === E::MET_SELF);

// an employee cannot make a skill verified by typing it
$typed = E::resolve([$req(9, 'Docker', 50)], [], [9 => ['name' => 'Docker', 'fraction' => 1.0]], 0.6);
check('a typed skill is never verified', $typed[0]['status'] === E::MET_SELF && $typed[0]['evidence'] === 'self');
check('a competence with no minimum is met by any valid record', E::resolve([$req(1, 'SQL')], [1 => ['score' => 1.0, 'expired' => false]], [], 0.6)[0]['status'] === E::MET_VERIFIED);

// ---- the range
$all = E::resolve([$req(1, 'A', 60), $req(2, 'B', 60)], [1 => ['score' => 90, 'expired' => false], 2 => ['score' => 90, 'expired' => false]], [], 0.6);
$m = M::evaluate($all, 0.5, 0.5);
check('everything verified: 100 and 100', $m['confirmed'] === 100 && $m['potential'] === 100, $m);

$none = E::resolve([$req(1, 'A', 60), $req(2, 'B', 60)], [], [], 0.6);
$m = M::evaluate($none, 0.5, 0.5);
check('nothing known: confirmed 0, potential 50 (unknown is not a failure)', $m['confirmed'] === 0 && $m['potential'] === 50 && $m['counts'][E::UNKNOWN] === 2, $m);

$mixed = E::resolve([$req(1, 'A', 60), $req(4, 'B'), $req(7, 'C')], [1 => ['score' => 90, 'expired' => false]], [4 => ['name' => 'B', 'fraction' => 0.6]], 0.6);
$m = M::evaluate($mixed, 0.5, 0.5);
// weights 2,2,2: verified 2, self 1, unknown 0 -> 3/6 = 50; potential adds 0.5*2 = 1 -> 4/6 = 67
check('mixed: 50 confirmed, 67 potential', $m['confirmed'] === 50 && $m['potential'] === 67, $m);
check('potential is never below confirmed', $m['potential'] >= $m['confirmed']);

$pref = E::resolve([$req(1, 'A', 60), $req(2, 'B', 60, 'preferred')], [1 => ['score' => 90, 'expired' => false]], [], 0.6);
$m = M::evaluate($pref, 0.5, 0.0);
check('required weighs twice a preferred one', $m['confirmed'] === 67, $m);   // 2 of 3

$partial = E::resolve([$req(2, 'Python', 60)], [2 => ['score' => 30, 'expired' => false]], [], 0.6);
$m = M::evaluate($partial, 0.5, 0.5);
check('a partly met verified requirement earns partial credit, capped', $m['confirmed'] === 50 && $m['potential'] === 50, $m);

check('no requirements: no percentage', M::evaluate([], 0.5, 0.5)['confirmed'] === null);

// ---- interest and ranking
check('interest: same role words', InterestMatcher::score('Data Analyst', '', 'Senior Data Analyst', '') >= 0.6);
check('interest: nothing in common is 0', InterestMatcher::score('Nurse', 'Health', 'Data Analyst', 'IT') === 0.0);
check('interest: department matches', InterestMatcher::score('', 'Finance', 'Accountant', 'Finance') === 0.25);
check('interest: never above 1', InterestMatcher::score('Data Analyst', 'IT', 'Data Analyst', 'IT', 9) <= 1.0);

$strong = ['confirmed' => 80, 'potential' => 80];
$weak = ['confirmed' => 20, 'potential' => 60];
check('rank: a confirmed match beats headroom', M::rank($strong, 0.0) > M::rank($weak, 0.0));
check('rank: interest can lift a weaker match', M::rank($weak, 1.0, 1.0) > M::rank($weak, 0.0, 0.0));

// ---- explanations come from the facts only
$facts = Explainer::facts($rows);
check('explainer: verified, self, gaps and unknowns are all listed', count($facts['matched']) === 3 && count($facts['gaps']) === 3 && count($facts['unknown']) === 1, array_map('count', $facts));
check('explainer: unknown is not worded as a gap', strpos($facts['unknown'][0], 'no information') !== false);
check('explainer: summary has the range', strpos(Explainer::summary(M::evaluate($mixed, 0.5, 0.5), Explainer::facts($mixed), 'Analyst'), '50%') !== false);
check('explainer: no requirements', strpos(Explainer::summary(M::evaluate([], 0.5, 0.5), Explainer::facts([]), 'X'), 'no listed requirements') !== false);

echo $failures ? "\n$failures failure(s)\n" : "\nAll checks passed.\n";
exit($failures ? 1 : 0);
