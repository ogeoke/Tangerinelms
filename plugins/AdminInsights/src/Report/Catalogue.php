<?php

namespace Plugin\AdminInsights\Report;

/**
 * The reports that can be asked for, and what each accepts. This list is all the AI can choose from: it picks a report and the
 * options here, and never anything else. A new report is added here and in Reports, by a developer.
 */
final class Catalogue
{
    public const PERIODS = ['last_7_days' => 'the last 7 days', 'last_30_days' => 'the last 30 days', 'last_90_days' => 'the last 90 days', 'this_month' => 'this month', 'last_month' => 'last month', 'this_year' => 'this year'];

    /**
     * title    shown on the screen
     * about    one line for the AI and for the screen
     * example  a question the report answers
     * course   whether the report can be limited to one course
     * days     [what the number means, default, smallest, largest], when the report takes a number of days
     * period   whether the report takes one of PERIODS (the first is the default)
     */
    public const REPORTS = [
        'overdue' => [
            'title' => 'Overdue learners',
            'about' => 'Learners who have not completed a course by its due date (compliance). The due date is the earliest of the enrolment expiry, the course end date and the first access plus the days to complete.',
            'example' => 'Who is overdue on compliance?',
            'course' => true, 'days' => ['Overdue by at least this many days', 0, 0, 365], 'period' => false,
        ],
        'due_soon' => [
            'title' => 'Due soon',
            'about' => 'Learners whose course is due within the next number of days and who have not completed it.',
            'example' => 'Who has a course due in the next two weeks?',
            'course' => true, 'days' => ['Due within this many days', 14, 1, 90], 'period' => false,
        ],
        'not_started' => [
            'title' => 'Enrolled but not started',
            'about' => 'Learners who were enrolled in a course at least a number of days ago and have not started it.',
            'example' => 'Who enrolled but never started the course?',
            'course' => true, 'days' => ['Enrolled at least this many days ago', 14, 1, 365], 'period' => false,
        ],
        'expiring' => [
            'title' => 'Courses about to expire',
            'about' => 'Courses whose end date comes within a number of days, with how many learners are enrolled and how many have not completed them yet.',
            'example' => 'Which courses end next month?',
            'course' => true, 'days' => ['Ends within this many days', 30, 1, 365], 'period' => false,
        ],
        'inactive' => [
            'title' => 'Learners who have not logged in',
            'about' => 'Learners who have not logged in for a number of days.',
            'example' => 'Who has not logged in for 60 days?',
            'course' => false, 'days' => ['No login for at least this many days', 30, 7, 365], 'period' => false,
        ],
        'never_logged_in' => [
            'title' => 'Never logged in',
            'about' => 'Learners who have never logged in.',
            'example' => 'Who has never logged in?',
            'course' => false, 'days' => false, 'period' => false,
        ],
        'completions' => [
            'title' => 'Completions',
            'about' => 'How many learners completed each course in a period.',
            'example' => 'How many completed a course last month?',
            'course' => true, 'days' => false, 'period' => true,
        ],
        'enrolments' => [
            'title' => 'New enrolments',
            'about' => 'How many learners were enrolled in each course in a period.',
            'example' => 'How many people enrolled this month?',
            'course' => true, 'days' => false, 'period' => true,
        ],
        'completion_rate' => [
            'title' => 'Completion rate',
            'about' => 'For each course, how many learners are enrolled, how many completed it, and the percentage.',
            'example' => 'Which courses have the lowest completion rate?',
            'course' => true, 'days' => false, 'period' => false,
        ],
        'learner_progress' => [
            'title' => 'Progress per learner',
            'about' => 'For each learner: the courses enrolled in, completed, in progress and not started, and the percentage completed. The learners with the least progress come first.',
            'example' => 'How far along is each learner?',
            'course' => true, 'days' => false, 'period' => false,
        ],
        'long_in_progress' => [
            'title' => 'Started but not finished',
            'about' => 'Learners who started a course at least a number of days ago and have still not completed it (stuck or slow learners).',
            'example' => 'Who started a course over a month ago and has not finished?',
            'course' => true, 'days' => ['Started at least this many days ago', 30, 1, 365], 'period' => false,
        ],
        'new_learners' => [
            'title' => 'New learners',
            'about' => 'Learners whose account was made in a period.',
            'example' => 'Who joined this month?',
            'course' => false, 'days' => false, 'period' => true,
        ],
        'active_learners' => [
            'title' => 'Active learners',
            'about' => 'Learners whose last login was in a period.',
            'example' => 'Who logged in during the last 7 days?',
            'course' => false, 'days' => false, 'period' => true,
        ],
        'unused_courses' => [
            'title' => 'Courses nobody takes',
            'about' => 'Open courses that have no learner enrolled.',
            'example' => 'Which courses have no learners?',
            'course' => false, 'days' => false, 'period' => false,
        ],
        'test_results' => [
            'title' => 'Test results',
            'about' => 'For each test: the learners, the finished attempts, the average score, the pass mark and how many attempts reached it.',
            'example' => 'How did learners do in the tests?',
            'course' => true, 'days' => false, 'period' => false,
        ],
        'question_difficulty' => [
            'title' => 'Questions learners get wrong',
            'about' => 'For each test question: how many attempts answered it and the share that got points, the hardest first.',
            'example' => 'Which test questions do most learners get wrong?',
            'course' => true, 'days' => false, 'period' => false,
        ],
        'certificates_issued' => [
            'title' => 'Certificates issued',
            'about' => 'How many certificates were generated for each course in a period.',
            'example' => 'How many certificates were issued last month?',
            'course' => true, 'days' => false, 'period' => true,
        ],
        'no_certificate' => [
            'title' => 'Completed without a certificate',
            'about' => 'Learners who completed a course that has a certificate and have not generated it yet.',
            'example' => 'Who completed a course but has no certificate?',
            'course' => true, 'days' => false, 'period' => false,
        ],
        'group_progress' => [
            'title' => 'Progress per group',
            'about' => 'For each group of learners: the learners, the enrolments, the completed ones and the percentage, the lowest first.',
            'example' => 'Which group has the lowest completion?',
            'course' => true, 'days' => false, 'period' => false,
        ],
    ];

    public static function has(string $report): bool
    {
        return isset(self::REPORTS[$report]);
    }

    /**
     * The options for a report, kept to what the report accepts and inside its limits. The course must be one the administrator
     * can see. Anything else is ignored or brought back to the default.
     *
     * @param array $input course (a course id), days, period
     * @param int[] $allowedCourses ids of the courses the administrator can see
     *
     * @return array ['course' => int (0 for all courses), 'days' => int|null, 'period' => string|null]
     *
     * @throws \InvalidArgumentException for a report that does not exist or a course that is not allowed
     */
    public static function params(string $report, array $input, array $allowedCourses): array
    {
        if (!self::has($report)) {
            throw new \InvalidArgumentException('That report does not exist.');
        }
        $def = self::REPORTS[$report];
        $course = 0;
        if ($def['course'] && isset($input['course']) && (int)$input['course'] !== 0) {
            $course = (int)$input['course'];
            if (!in_array($course, array_map('intval', $allowedCourses), true)) {
                throw new \InvalidArgumentException('That course is not one you can see.');
            }
        }
        $days = null;
        if ($def['days'] !== false) {
            [, $default, $min, $max] = $def['days'];
            $days = isset($input['days']) && is_numeric($input['days']) ? max($min, min($max, (int)$input['days'])) : $default;
        }
        $period = null;
        if ($def['period']) {
            $period = isset($input['period']) && isset(self::PERIODS[(string)$input['period']]) ? (string)$input['period'] : 'last_30_days';
        }

        return ['course' => $course, 'days' => $days, 'period' => $period];
    }

    /**
     * @return array [from, to, label]: from is the first moment of the period and to the first moment after it, as Y-m-d H:i:s
     */
    public static function period(string $period, string $today): array
    {
        $day = new \DateTimeImmutable($today);
        $tomorrow = $day->modify('+1 day');
        switch ($period) {
            case 'last_7_days':
                $from = $day->modify('-6 days');
                $to = $tomorrow;
                break;
            case 'last_90_days':
                $from = $day->modify('-89 days');
                $to = $tomorrow;
                break;
            case 'this_month':
                $from = $day->modify('first day of this month');
                $to = $tomorrow;
                break;
            case 'last_month':
                $from = $day->modify('first day of last month');
                $to = $day->modify('first day of this month');
                break;
            case 'this_year':
                $from = new \DateTimeImmutable($day->format('Y') . '-01-01');
                $to = $tomorrow;
                break;
            default:
                $period = 'last_30_days';
                $from = $day->modify('-29 days');
                $to = $tomorrow;
        }

        return [$from->format('Y-m-d') . ' 00:00:00', $to->format('Y-m-d') . ' 00:00:00', self::PERIODS[$period]];
    }
}
