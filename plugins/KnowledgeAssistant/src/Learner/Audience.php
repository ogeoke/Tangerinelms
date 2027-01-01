<?php

namespace Plugin\KnowledgeAssistant\Learner;

use Plugin\KnowledgeAssistant\Core\Support\Text;

/**
 * Who is asking: an administrator (Admin or Super Admin level of the LMS), a course teacher (instructor or manager of at
 * least one course) or a learner. Learners are not told how to run the platform, even when an article they can open
 * explains it; teachers are also told how to build their courses and tests, but not how to run the platform. It is read from the signed-in account,
 * never from the request; anyone whose level cannot be read counts as a learner.
 */
final class Audience
{
    /** running the platform: making and managing courses, tests, people and reports */
    private const ADMIN_PATTERNS = [
        '/\b(create|creating|add|adding|delete|deleting|remove|removing|configure|configuring|set up|setting up|manage|managing|publish|publishing|assign|assigning|import|importing|export|exporting|build|building|schedule|scheduling|suspend|suspending|approve|approving)\b (?!my\b)(\w+ ){0,3}?(tests?|quizz?e?s?|exams?|courses?|lessons?|users?|learners?|groups?|branch(es)?|certificates?|reports?|catalogues?|roles?|permissions?|competenc\w*|curricul\w*|enrol?ment rules?|notifications?|plugins?|questions?|training objects?)\b/u',
        '/\b(admins?|administrators?)\b (can|create|creates|add|adds|configure|configures|manage|manages|do|does)\b/u',
        '/\b(how|can|does|do|where)\b.*\b(an|the) (admin|administrator|super ?admin)\b (create|add|configure|manage|delete|assign|publish|set|see|view|change)\b/u',
        '/\b(admin (area|panel|menu|settings)|suspended users|user levels?)\b/u',
        '/\breports?\b.*\b(exclude|include|export|schedule|run)\b/u',
    ];

    public static function isAdmin(): bool
    {
        try {
            $class = '\\Tangerine365\\lib\\Tangerine365User';
            if (!class_exists($class) || !defined('ADMIN_GROUP_GODADMIN') || !defined('ADMIN_GROUP_ADMIN')) {
                return false;
            }

            return in_array((string)$class::getCurrentUser()->getUserLevelId(), [(string)ADMIN_GROUP_GODADMIN, (string)ADMIN_GROUP_ADMIN], true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** course levels from instructor (6) up: instructor and course manager */
    private const TEACHER_LEVEL = 6;

    /** what a teacher does in a course */
    private const COURSE_WORK = '/\\b(tests?|quizz?e?s?|exams?|courses?|lessons?|questions?|training objects?|certificates?)\\b/u';

    /** running the platform itself: administrators only, whoever else asks */
    private const PLATFORM_WORK = '/\\b(users?|groups?|branch(es)?|roles?|permissions?|plugins?|catalogues?|admins?|administrators?|user levels?|suspended)\\b/u';

    public static function isTeacher(): bool
    {
        try {
            $class = '\\Tangerine365\\lib\\Tangerine365User';
            if (!class_exists($class) || !function_exists('sql_query')) {
                return false;
            }
            $result = sql_query('SELECT COUNT(*) FROM %lms_courseuser WHERE idUser = ' . (int)$class::getCurrentUser()->getIdSt() . ' AND level >= ' . self::TEACHER_LEVEL);

            return $result && (int)sql_fetch_row($result)[0] > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** may the person asking be answered? */
    public static function allows(string $question): bool
    {
        if (!self::isAdminQuestion($question) || self::isAdmin()) {
            return true;
        }

        return self::isCourseWork($question) && self::isTeacher();
    }

    public static function isCourseWork(string $question): bool
    {
        $text = LearnerQuestionMatcher::normalize($question);

        return (bool)preg_match(self::COURSE_WORK, $text) && !preg_match(self::PLATFORM_WORK, $text);
    }

    public static function isAdminQuestion(string $question): bool
    {
        $text = LearnerQuestionMatcher::normalize($question);
        foreach (self::ADMIN_PATTERNS as $pattern) {
            if (preg_match($pattern, $text)) {
                return true;
            }
        }

        return false;
    }

    /** may this text be offered to the person asking? (suggested questions) */
    public static function suits(string $question): bool
    {
        return self::allows($question);
    }

    public static function refusal(): string
    {
        return Text::t('That is something an administrator does, so I cannot help with it here. I can help with your own courses, deadlines, progress, results and certificates, or with using the platform as a learner.', [], 'knowledgeassistant');
    }

    /** added to the instructions of the AI */
    public static function instruction(): string
    {
        if (self::isAdmin()) {
            return ' The person asking is an administrator of the platform.';
        }
        if (self::isTeacher()) {
            return ' The person asking is a course teacher, not an administrator. You may explain how to build and run their own courses, lessons and tests. Never explain platform administration (users, groups, branches, roles, permissions, settings or plugins): say that an administrator does it.';
        }

        return ' The person asking is a learner, not an administrator. Never explain or offer administrator, instructor or manager tasks (creating or configuring courses, tests, users, groups, reports or settings), even if the context describes them: leave them out, and if the question is only about such a task, say that an administrator does it.';
    }
}
