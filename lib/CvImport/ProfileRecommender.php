<?php

namespace Tangerine365\lib\CvImport;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * Profile-based course recommendations.
 *
 * The user's profile (skills they want to develop, learning interests, career goals, department
 * and discipline) is turned into weighted search terms ("signals"). Each available course is
 * scored on how well its name and description match those terms, and the best matches the user
 * is not already enrolled in are returned with a plain-language reason.
 *
 * score() is pure (no database) so it can be unit tested; recommend() adds the database access.
 */
final class ProfileRecommender
{
    private const MIN_SCORE = 2.0;
    private const CANDIDATES = 300;

    private const STOP = [
        'the', 'and', 'for', 'with', 'from', 'your', 'you', 'this', 'that', 'course', 'courses', 'training', 'introduction',
        'basic', 'basics', 'level', 'skills', 'skill', 'learning', 'using', 'into', 'about', 'new', 'how', 'who', 'what',
        'want', 'learn', 'improve', 'become', 'better', 'more', 'become', 'get', 'out', 'all', 'any', 'can', 'will',
    ];

    // ---- pure scoring -------------------------------------------------------------------------

    /**
     * @param array $courses rows with at least idCourse, name, description
     * @param array $signals [['term' => string, 'weight' => float, 'source' => string]]
     *
     * @return array [['course' => row, 'score' => float, 'reason' => string]] best first
     */
    public static function score(array $courses, array $signals, array $excludeIds = [], int $limit = 4): array
    {
        $prepared = [];
        foreach ($signals as $s) {
            $tokens = self::tokens($s['term']);
            if (empty($tokens)) {
                continue;
            }
            $prepared[] = ['term' => $s['term'], 'weight' => (float) $s['weight'], 'source' => $s['source'], 'tokens' => $tokens, 'phrase' => implode(' ', $tokens)];
        }
        if (empty($prepared)) {
            return [];
        }

        $exclude = array_flip(array_map('intval', $excludeIds));
        $ranked = [];
        foreach ($courses as $course) {
            if (isset($exclude[(int) $course['idCourse']])) {
                continue;
            }
            $name = self::tokens((string) $course['name']);
            $desc = self::tokens(strip_tags((string) ($course['description'] ?? '')));
            $nameText = ' ' . implode(' ', $name) . ' ';
            $descText = ' ' . implode(' ', $desc) . ' ';

            $total = 0.0;
            $bestGain = 0.0;
            $bestSignal = null;
            foreach ($prepared as $p) {
                $gain = self::gain($p, $name, $desc, $nameText, $descText);
                $total += $gain;
                if ($gain > $bestGain) {
                    $bestGain = $gain;
                    $bestSignal = $p;
                }
            }
            if ($total >= self::MIN_SCORE && $bestSignal !== null) {
                $ranked[] = [
                    'course' => $course,
                    'score' => round($total, 2),
                    'reason' => 'Matches ' . $bestSignal['source'] . ': ' . $bestSignal['term'],
                ];
            }
        }

        usort($ranked, function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        return array_slice($ranked, 0, $limit);
    }

    private static function gain(array $p, array $name, array $desc, string $nameText, string $descText): float
    {
        $w = $p['weight'];
        // the whole phrase appears
        if (strpos($nameText, ' ' . $p['phrase'] . ' ') !== false) {
            return $w * 3;
        }
        $phraseInDesc = strpos($descText, ' ' . $p['phrase'] . ' ') !== false;

        // otherwise, how many of the words appear
        $inName = count(array_intersect($p['tokens'], $name));
        $inDesc = count(array_diff(array_intersect($p['tokens'], $desc), $name));
        $n = count($p['tokens']);
        $coverage = ($inName + $inDesc) / $n;
        $partial = 0.0;
        if ($coverage >= 0.5) {
            $partial = $w * (1.2 * ($inName / $n) + 0.6 * ($inDesc / $n));
        }

        return max($partial, $phraseInDesc ? $w * 1.5 : 0.0);
    }

    /** Lower-case words without stop words, lightly stemmed so "analytics" matches "analytic". */
    public static function tokens(string $text): array
    {
        $text = strtolower(preg_replace('/[^a-z0-9+#]+/i', ' ', $text) ?? '');
        $out = [];
        foreach (explode(' ', $text) as $word) {
            if (strlen($word) < 3 || in_array($word, self::STOP, true)) {
                continue;
            }
            foreach (['ing', 'es', 'ed', 's'] as $suffix) {
                if (strlen($word) > strlen($suffix) + 3 && substr($word, -strlen($suffix)) === $suffix) {
                    $word = substr($word, 0, -strlen($suffix));
                    break;
                }
            }
            $out[] = $word;
        }

        return $out;
    }

    // ---- database ----------------------------------------------------------------------------

    /** Builds the weighted search terms from the saved profile. */
    public static function signalsFor(int $idUser): array
    {
        $tenantId = DisciplineApproval::tenantOfLearner($idUser);
        $signals = [];
        $add = function (string $term, float $weight, string $source) use (&$signals) {
            $term = trim($term);
            if ($term !== '') {
                $signals[] = ['term' => $term, 'weight' => $weight, 'source' => $source];
            }
        };

        $levelWeight = ['novice' => 2.0, 'beginner' => 2.0, 'intermediate' => 1.0, 'advanced' => 0.5, 'expert' => 0.5];
        foreach (CvImportService::getSkills($idUser) as $s) {
            if ($s['develop']) {
                $add($s['name'], 3.0, 'a skill you want to develop');
            } else {
                $add($s['name'], $levelWeight[$s['level']] ?? 1.0, 'your skills');
            }
        }

        $pref = CvImportService::getPref($idUser);
        $add((string) $pref['desired_role'], 3.0, 'your career goal');
        foreach (preg_split('/[;,\n]+/', (string) $pref['learning_goals']) ?: [] as $goal) {
            $add($goal, 2.5, 'your learning goal');
        }

        $res = sql_query("SELECT department, discipline, learning_interest FROM core_user_profiledetail WHERE user_idst = $idUser");
        $detail = $res ? sql_fetch_assoc($res) : false;
        if ($detail) {
            foreach (preg_split('/[;,]+/', (string) $detail['learning_interest']) ?: [] as $interest) {
                $add($interest, 3.0, 'your learning interest');
            }
            $add(SystemVariables::description((string) $detail['department'], 'dept', $tenantId), 1.5, 'your department');
            $add(SystemVariables::description((string) $detail['discipline'], 'discipline', $tenantId), 1.0, 'your discipline');
        }
        if (!empty($pref['desired_department'])) {
            $add(SystemVariables::description((string) $pref['desired_department'], 'dept', $tenantId), 2.0, 'the department you want to move to');
        }

        return $signals;
    }

    /**
     * Returns the best course rows for the user (raw rows from the course table, each with a
     * "recommend_reason" and "recommend_score"). Empty when the profile has nothing to match.
     */
    public static function recommend(int $idUser, int $limit = 4): array
    {
        $signals = self::signalsFor($idUser);
        if (empty($signals)) {
            return [];
        }

        $conditions = ["idCourse NOT IN (SELECT idCourse FROM learning_courseuser WHERE idUser = $idUser)"];
        if (sql_column_exists('%lms_course', 'enable_recommendation')) {
            $conditions[] = 'enable_recommendation = 1';
        }
        // only the courses of the learner's own tenant (the main instance: the courses that belong to no tenant)
        if (function_exists('getTenantQuery')) {
            $tenantCondition = preg_replace('/^\s*AND\s+/i', '', trim(getTenantQuery('%lms_course')));
            if ($tenantCondition !== '') {
                $conditions[] = $tenantCondition;
            }
        }
        $courses = (new \ElearningLms())->getCourseList($conditions, self::CANDIDATES);

        $out = [];
        foreach (self::score(array_values($courses), $signals, [], $limit) as $r) {
            $row = $r['course'];
            $row['recommend_reason'] = $r['reason'];
            $row['recommend_score'] = $r['score'];
            $out[] = $row;
        }

        return $out;
    }
}
