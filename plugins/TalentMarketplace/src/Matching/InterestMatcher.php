<?php

namespace Plugin\TalentMarketplace\Matching;

/**
 * How well a vacancy fits what the employee said they want (desired role, desired department, skills they want to develop), 0 to 1.
 * It only ranks; it never decides whether the employee may see or apply for a vacancy. Pure: no database.
 */
final class InterestMatcher
{
    private const STOP = ['the', 'and', 'of', 'for', 'a', 'an', 'to', 'in', 'at', 'senior', 'junior', 'lead', 'head'];

    /**
     * @param string $desiredRole        free text from the career preferences
     * @param string $desiredDepartment  free text from the career preferences
     * @param string $roleName           the company role of the vacancy
     * @param string $department         the department of the vacancy (code or name), may be empty
     * @param int    $developSkillsMet   how many requirements are covered by skills the employee marked "I want to develop"
     */
    public static function score(string $desiredRole, string $desiredDepartment, string $roleName, string $department, int $developSkillsMet = 0): float
    {
        $score = 0.0;
        $want = self::tokens($desiredRole);
        $have = self::tokens($roleName);
        if ($want && $have) {
            $score += 0.6 * (count(array_intersect($want, $have)) / count($want));
        }
        $deptWant = SkillKey::normalize($desiredDepartment);
        $deptHave = SkillKey::normalize($department);
        if ($deptWant !== '' && $deptHave !== '' && ($deptWant === $deptHave || strpos($deptHave, $deptWant) !== false || strpos($deptWant, $deptHave) !== false)) {
            $score += 0.25;
        }
        if ($developSkillsMet > 0) {
            $score += min(0.15, 0.05 * $developSkillsMet);
        }

        return min(1.0, $score);
    }

    /** @return string[] */
    private static function tokens(string $text): array
    {
        $words = preg_split('/\s+/u', SkillKey::normalize($text)) ?: [];

        return array_values(array_unique(array_filter($words, static function ($w) {
            return $w !== '' && !in_array($w, self::STOP, true) && mb_strlen($w, 'UTF-8') > 1;
        })));
    }
}
