<?php

namespace Plugin\AdminInsights\Plan;

/**
 * Finds the course a question talks about among the courses the administrator can see. The AI only gives the words it read in the
 * question; the course itself is chosen here, from the administrator's own list, so a course can never be one they cannot see.
 */
final class CourseResolver
{
    private const MOST_MATCHES = 8;

    /**
     * @param array[] $courses id, name, code of the courses the administrator can see
     *
     * @return array ['status' => 'one'|'many'|'none', 'id' => int (when one), 'exact' => bool (the name or code was written in full), 'matches' => [['id', 'name']] (when many)]
     */
    public static function resolve(string $text, array $courses): array
    {
        $wanted = self::clean($text);
        if ($wanted === '') {
            return ['status' => 'none', 'id' => 0, 'exact' => false, 'matches' => []];
        }
        $exact = [];
        $partial = [];
        foreach ($courses as $course) {
            $name = self::clean((string)$course['name']);
            $code = self::clean((string)($course['code'] ?? ''));
            if ($name === $wanted || ($code !== '' && $code === $wanted)) {
                $exact[] = $course;
            } elseif (strpos($name, $wanted) !== false || (strpos($name, ' ') !== false && strpos($wanted, $name) !== false)) {
                $partial[] = $course;
            }
        }
        $matches = $exact ?: $partial;
        if (!$matches) {
            // a typo in the name ("fire saftey"): the courses whose names are a couple of letters away are offered, never run on their own
            $matches = self::near($wanted, $courses);
            if ($matches) {
                return ['status' => 'many', 'id' => 0, 'exact' => false, 'matches' => array_map(static function (array $c): array {
                    return ['id' => (int)$c['id'], 'name' => (string)$c['name']];
                }, array_slice($matches, 0, self::MOST_MATCHES))];
            }
        }
        if (count($matches) === 1) {
            return ['status' => 'one', 'id' => (int)$matches[0]['id'], 'exact' => (bool)$exact, 'matches' => []];
        }
        if (!$matches) {
            return ['status' => 'none', 'id' => 0, 'exact' => false, 'matches' => []];
        }

        return ['status' => 'many', 'id' => 0, 'exact' => (bool)$exact, 'matches' => array_map(static function (array $c): array {
            return ['id' => (int)$c['id'], 'name' => (string)$c['name']];
        }, array_slice($matches, 0, self::MOST_MATCHES))];
    }

    /** @return array[] the courses whose cleaned name is within a couple of letters of the words written (names of 5 letters or more only) */
    private static function near(string $wanted, array $courses): array
    {
        if (strlen($wanted) < 5 || strlen($wanted) > 120) {
            return [];
        }
        $found = [];
        foreach ($courses as $course) {
            $name = self::clean((string)$course['name']);
            if (strlen($name) >= 5 && strlen($name) <= 120 && levenshtein($name, $wanted) <= max(1, min(3, (int)floor(strlen($name) / 5)))) {
                $found[] = $course;
            }
        }

        return $found;
    }

    private static function clean(string $text): string
    {
        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim((string)$text);
    }
}
