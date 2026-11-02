<?php

namespace Plugin\Gamification\Catalog;

/**
 * What an achievement can track and how it can be scoped - the single
 * source for the achievement editor and server-side validation.
 *
 * Scopes that would point at LMS courses or course categories (a specific
 * course, a course category, objects within a course) are not offered yet:
 * they need real LMS course pickers and arrive with achievement evaluation.
 * Until then every stored scope refers only to plugin data (badges, levels)
 * or to fixed vocabularies below.
 */
final class AchievementOptions
{
    /** key => [label, icon, unit, unit plural, target kind (count|level), scope kind|null, help, tone] */
    private const TYPES = [
        'course_completion' => ['Course completion', 'book-open', 'course', 'courses', 'count', 'course', 'Number of courses required.', 'green'],
        'lo_completion' => ['Learning object completion', 'layers', 'learning object', 'learning objects', 'count', 'object', 'Number of learning objects required.', 'blue'],
        'quiz_passed' => ['Quiz / assessment passed', 'clipboard-check', 'quiz', 'quizzes', 'count', 'assessment', 'Number of quizzes or assessments to pass.', 'purple'],
        'perfect_quiz' => ['Perfect quiz score', 'target', 'quiz', 'quizzes', 'count', null, 'Number of 100% results required.', 'pink'],
        'badge_earned' => ['Badge earned', 'award', 'badge', 'badges', 'count', 'badge', 'Number of badges to earn.', 'yellow'],
        'level_reached' => ['Level reached', 'trending-up', 'level', 'level', 'level', null, 'The level learners must reach.', 'blue'],
        'learning_streak' => ['Learning streak', 'flame', 'day', 'days', 'count', null, 'Consecutive days of qualifying learning.', 'orange'],
        'learning_hours' => ['Learning hours', 'hourglass', 'hour', 'hours', 'count', null, 'Hours of tracked learning time.', 'orange'],
        'xp_earned' => ['%points% earned', 'zap', '%points%', '%points%', 'count', null, 'Lifetime %points% a learner must accumulate.', 'yellow'],
        'certificate_earned' => ['Certificate earned', 'badge-check', 'certificate', 'certificates', 'count', null, 'Number of certificates to earn.', 'green'],
        'poll_answered' => ['Poll answered', 'vote', 'poll', 'polls', 'count', null, 'Number of polls to answer.', 'cyan'],
    ];

    /** scope kind => [value => label]; the first value is the default. */
    public const SCOPES = [
        'course' => ['all' => 'All courses'],
        'object' => ['any' => 'Any learning object', 'type' => 'Specific object type'],
        'assessment' => ['any' => 'Any quiz or assessment', 'gamification' => 'Gamification quizzes only', 'course_tests' => 'Course tests only'],
        'badge' => ['any' => 'Any badge', 'specific' => 'A specific badge', 'category' => 'Badge category'],
    ];

    /** Learning object types an "object type" scope can name (key => label). */
    public const OBJECT_TYPES = ['video' => 'Video', 'scorm' => 'SCORM package', 'document' => 'Document / reading', 'test' => 'Test', 'poll' => 'Poll'];

    public const TARGET_MAX = 1000000;

    /** The editor's progress types (keys internal, labels in the tenant's point terminology). */
    public static function types(string $points): array
    {
        $out = [];
        foreach (self::TYPES as $key => [$label, $icon, $unit, $plural, $target, $scope, $help, $tone]) {
            $fill = static fn(string $s): string => str_replace('%points%', $points, $s);
            $out[$key] = ['label' => $fill($label), 'icon' => $icon, 'unit' => $fill($unit), 'unit_plural' => $fill($plural), 'target' => $target, 'scope' => $scope, 'help' => $fill($help)];
        }
        return $out;
    }

    public static function has(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    public static function scopeKind(string $type): ?string
    {
        return self::TYPES[$type][5] ?? null;
    }

    public static function isLevelTarget(string $type): bool
    {
        return (self::TYPES[$type][4] ?? null) === 'level';
    }

    public static function tone(string $type): string
    {
        return self::TYPES[$type][7] ?? 'blue';
    }

    /** "course" / "courses" etc. for a target of $n. */
    public static function unit(string $type, int $n, string $points): string
    {
        $t = self::TYPES[$type] ?? null;
        if ($t === null) {
            return '';
        }
        return str_replace('%points%', $points, $n === 1 ? $t[2] : $t[3]);
    }

    /** Editor option lists for the scope selects, in the view's shape. */
    public static function scopeSelects(): array
    {
        $out = [];
        foreach (self::SCOPES as $kind => $options) {
            $out[$kind] = array_map(static fn($v, $l) => ['value' => $v, 'label' => $l], array_keys($options), $options);
        }
        return $out;
    }
}
