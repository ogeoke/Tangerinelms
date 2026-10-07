<?php

namespace Plugin\Gamification\Support;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Single source of Phase 2 demonstration data for every LMS Gamification
 * admin and learner screen. Nothing here is persisted to the database -
 * it exists purely so the UI can be reviewed before the real domain
 * (Phase 3+) is implemented. Replace call sites with real services/
 * repositories when the database schema lands; this class should then
 * be deleted wholesale.
 */
class GamificationMockData
{
    /** The learner treated as "you" throughout the learner-facing screens. */
    const CURRENT_LEARNER_ID = 1;

    public static function levels(): array
    {
        return [
            ['id' => 1, 'number' => 1, 'name' => 'Beginner', 'min_xp' => 0, 'icon' => 'sprout', 'tone' => 'slate', 'description' => 'Just getting started.', 'active' => true],
            ['id' => 2, 'number' => 2, 'name' => 'Explorer', 'min_xp' => 500, 'icon' => 'compass', 'tone' => 'blue', 'description' => 'Building momentum across courses.', 'active' => true],
            ['id' => 3, 'number' => 3, 'name' => 'Achiever', 'min_xp' => 1500, 'icon' => 'target', 'tone' => 'purple', 'description' => 'Consistently finishing what you start.', 'active' => true],
            ['id' => 4, 'number' => 4, 'name' => 'Expert', 'min_xp' => 3500, 'icon' => 'award', 'tone' => 'orange', 'description' => 'Deep, demonstrated mastery.', 'active' => true],
            ['id' => 5, 'number' => 5, 'name' => 'Master', 'min_xp' => 7500, 'icon' => 'crown', 'tone' => 'yellow', 'description' => 'The top of the learning curve.', 'active' => true],
        ];
    }

    public static function levelForXp(int $xp): array
    {
        $level = self::levels()[0];
        foreach (self::levels() as $candidate) {
            if ($xp >= $candidate['min_xp']) {
                $level = $candidate;
            }
        }
        return $level;
    }

    public static function nextLevel(array $currentLevel): ?array
    {
        foreach (self::levels() as $level) {
            if ($level['number'] === $currentLevel['number'] + 1) {
                return $level;
            }
        }
        return null;
    }

    /**
     * Mock learners: the remaining Phase 2 previews (the learner Hub's
     * streak, the mock Reports page). No real admin or learner page lists
     * them since M8a.
     */
    public static function learners(): array
    {
        $rows = [
            ['id' => 1, 'name' => 'Jordan Blake', 'initials' => 'JB', 'department' => 'Customer Success', 'xp' => 3750, 'streak' => 7, 'longest_streak' => 14, 'badges' => 5, 'achievements' => 3],
            ['id' => 2, 'name' => 'Priya Natarajan', 'initials' => 'PN', 'department' => 'Engineering', 'xp' => 8120, 'streak' => 21, 'longest_streak' => 21, 'badges' => 9, 'achievements' => 6],
            ['id' => 3, 'name' => 'Marcus Ondera', 'initials' => 'MO', 'department' => 'Sales', 'xp' => 6430, 'streak' => 3, 'longest_streak' => 18, 'badges' => 7, 'achievements' => 5],
            ['id' => 4, 'name' => 'Elena Fischer', 'initials' => 'EF', 'department' => 'Engineering', 'xp' => 5990, 'streak' => 0, 'longest_streak' => 9, 'badges' => 6, 'achievements' => 4],
            ['id' => 5, 'name' => 'Sam Whitfield', 'initials' => 'SW', 'department' => 'Marketing', 'xp' => 4520, 'streak' => 2, 'longest_streak' => 11, 'badges' => 4, 'achievements' => 3],
            ['id' => 6, 'name' => 'Aiko Tanaka', 'initials' => 'AT', 'department' => 'Customer Success', 'xp' => 4110, 'streak' => 5, 'longest_streak' => 8, 'badges' => 4, 'achievements' => 2],
            ['id' => 7, 'name' => 'Diego Ramirez', 'initials' => 'DR', 'department' => 'Sales', 'xp' => 2980, 'streak' => 1, 'longest_streak' => 6, 'badges' => 3, 'achievements' => 2],
            ['id' => 8, 'name' => 'Nadia Hussein', 'initials' => 'NH', 'department' => 'People', 'xp' => 2340, 'streak' => 0, 'longest_streak' => 4, 'badges' => 2, 'achievements' => 1],
            ['id' => 9, 'name' => 'Liam O\'Connor', 'initials' => 'LO', 'department' => 'Engineering', 'xp' => 1870, 'streak' => 4, 'longest_streak' => 4, 'badges' => 2, 'achievements' => 1],
            ['id' => 10, 'name' => 'Grace Kim', 'initials' => 'GK', 'department' => 'Marketing', 'xp' => 1120, 'streak' => 0, 'longest_streak' => 3, 'badges' => 1, 'achievements' => 1],
        ];
        // XP earned this month / this week (learner Leaderboard periods).
        $periodXp = [1 => [620, 140], 2 => [910, 210], 3 => [480, 60], 4 => [350, 0], 5 => [700, 190], 6 => [530, 120], 7 => [260, 80], 8 => [410, 0], 9 => [300, 95], 10 => [150, 40]];
        usort($rows, static fn($a, $b) => $b['xp'] <=> $a['xp']);
        $rank = 1;
        foreach ($rows as &$row) {
            $row['rank'] = $rank++;
            $row['level'] = self::levelForXp($row['xp']);
            [$row['xp_month'], $row['xp_week']] = $periodXp[$row['id']] ?? [0, 0];
        }
        unset($row);
        return $rows;
    }

    public static function learner(int $id): ?array
    {
        foreach (self::learners() as $learner) {
            if ($learner['id'] === $id) {
                return $learner;
            }
        }
        return null;
    }

    public static function currentLearner(): array
    {
        return self::learner(self::CURRENT_LEARNER_ID);
    }

    /**
     * The tenant's real point terminology (M3): the mock screens format
     * their sample numbers with it, so renaming XP in Settings shows on
     * every screen, mock-backed or not.
     */
    public static function terminology(): array
    {
        return \Plugin\Gamification\Services\TerminologyService::current()->toArray();
    }

    public static function formatXp(int $amount): string
    {
        return \Plugin\Gamification\Services\TerminologyService::current()->formatXp($amount);
    }

    public static function badges(): array
    {
        return [
            ['id' => 1, 'name' => 'First Steps', 'description' => 'Complete your first course.', 'icon' => 'footprints', 'tone' => 'blue', 'category' => 'Onboarding', 'rarity' => 'Common', 'criteria' => 'Complete 1 course', 'xp_reward' => 50, 'status' => 'Active', 'earned_count' => 214],
            ['id' => 2, 'name' => 'Course Master', 'description' => 'Complete a full course with distinction.', 'icon' => 'graduation-cap', 'tone' => 'blue', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'Complete "Leadership Fundamentals" with a final score of 90%+', 'xp_reward' => 500, 'status' => 'Active', 'earned_count' => 42],
            ['id' => 3, 'name' => 'Quiz Champion', 'description' => 'Win 5 gamification quizzes.', 'icon' => 'zap', 'tone' => 'blue', 'category' => 'Engagement', 'rarity' => 'Uncommon', 'criteria' => 'Pass 5 gamification quizzes', 'xp_reward' => 150, 'status' => 'Active', 'earned_count' => 88],
            ['id' => 4, 'name' => 'Perfect Score', 'description' => 'Score 100% on any assessment.', 'icon' => 'star', 'tone' => 'purple', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'Score 100% on a test', 'xp_reward' => 250, 'status' => 'Active', 'earned_count' => 31],
            ['id' => 5, 'name' => 'Seven Day Streak', 'description' => 'Learn something 7 days in a row.', 'icon' => 'flame', 'tone' => 'orange', 'category' => 'Consistency', 'rarity' => 'Uncommon', 'criteria' => 'Maintain a 7-day learning streak', 'xp_reward' => 300, 'status' => 'Active', 'earned_count' => 67],
            ['id' => 6, 'name' => 'Learning Explorer', 'description' => 'Touch every corner of the catalogue.', 'icon' => 'compass', 'tone' => 'blue', 'category' => 'Engagement', 'rarity' => 'Epic', 'criteria' => 'Complete learning activity across 8 different courses', 'xp_reward' => 400, 'status' => 'Active', 'earned_count' => 19],
            ['id' => 7, 'name' => 'Early Finisher', 'description' => 'Finish a course well ahead of its deadline.', 'icon' => 'rocket', 'tone' => 'slate', 'category' => 'Consistency', 'rarity' => 'Common', 'criteria' => 'Complete a course 7+ days before its deadline', 'xp_reward' => 100, 'status' => 'Active', 'earned_count' => 133],
            ['id' => 8, 'name' => 'Legendary Mentor', 'description' => 'A rarely awarded recognition badge.', 'icon' => 'gem', 'tone' => 'blue', 'category' => 'Special', 'rarity' => 'Legendary', 'criteria' => 'Awarded manually by an administrator', 'xp_reward' => 1000, 'status' => 'Disabled', 'earned_count' => 3],
        ];
    }

    /** Badge catalog decorated with the current learner's earned/progress state. */
    public static function learnerBadges(): array
    {
        // Badge id => date the current learner earned it.
        $earned = [1 => '2026-08-02', 2 => '2026-09-19', 3 => '2026-08-20', 5 => '2026-09-01', 7 => '2026-07-15'];
        $progress = [4 => ['current' => 0, 'target' => 1], 6 => ['current' => 5, 'target' => 8], 8 => ['current' => 0, 'target' => 1]];
        $out = [];
        foreach (self::badges() as $badge) {
            $badge['earned'] = isset($earned[$badge['id']]);
            $badge['earned_at'] = $earned[$badge['id']] ?? null;
            $badge['progress'] = $progress[$badge['id']] ?? null;
            $badge['locked'] = !$badge['earned'] && $badge['status'] !== 'Disabled';
            $out[] = $badge;
        }
        return $out;
    }

    /**
     * Everything the learner Hub shows, in one shape (the backend will later
     * supply the same): level progress, the summary cards, the featured and
     * challenge switch, this week's streak, recent activity, the mini
     * leaderboard and recently earned badges. Sections whose module is off
     * in the tenant's Settings -> Modules come back empty (null / []). Other
     * values derive from the mock sources - nothing here is display-only.
     */
    public static function learnerHub(): array
    {
        // Module switches are the tenant's real settings (M3).
        $settings = \Plugin\Gamification\Services\SettingsService::current();
        $modules = [];
        foreach (['leaderboards', 'challenges', 'achievements', 'streaks', 'polls', 'quizzes', 'notifications'] as $module) {
            $modules[$module] = (bool)$settings->get('module_' . $module);
        }
        $learner = self::currentLearner();
        $level = $learner['level'];
        $next = self::nextLevel($level);
        $progress = $next ? (int)min(100, round(($learner['xp'] - $level['min_xp']) * 100 / max(1, $next['min_xp'] - $level['min_xp']))) : 100;
        $month = date('Y-m');

        // This Monday-Sunday week, filled from streakWeek() (last 7 days, today last).
        $streak = null;
        if (!empty($modules['streaks'])) {
            $history = self::streakWeek();
            $today = new \DateTimeImmutable('today');
            $monday = $today->modify('-' . ((int)$today->format('N') - 1) . ' days');
            $days = [];
            for ($i = 0; $i < 7; $i++) {
                $date = $monday->modify('+' . $i . ' days');
                $ago = (int)$date->diff($today)->format('%r%a');
                $state = $ago < 0 ? 'upcoming' : (!empty($history[count($history) - 1 - $ago]) ? 'done' : 'missed');
                $days[] = ['label' => $date->format('D'), 'name' => $date->format('l'), 'state' => $state, 'today' => $ago === 0];
            }
            $streak = ['current' => $learner['streak'], 'longest' => $learner['longest_streak'], 'days' => $days];
        }

        $earned = array_values(array_filter(self::learnerBadges(), static fn($b) => $b['earned']));
        usort($earned, static fn($a, $b) => strcmp($b['earned_at'], $a['earned_at']));

        return [
            'learner' => $learner,
            'level' => $level,
            'nextLevel' => $next,
            'levelProgress' => $progress,
            // Rank and the mini leaderboard come from LeaderboardService (M7).
            'rank' => false,
            'rankedTotal' => 0,
            'streak' => $streak,
            'badgeCount' => count($earned),
            'badgesThisMonth' => count(array_filter($earned, static fn($b) => strpos($b['earned_at'], $month) === 0)),
            'achievementCount' => !empty($modules['achievements']) ? $learner['achievements'] : null,
            'achievementsThisMonth' => 0, // the real count comes from LearnerCatalogService::counts()
            // Challenge cards come from ChallengeLearnerService (Phase 5A); false = module off.
            'featuredChallenge' => !empty($modules['challenges']) ? null : false,
            'resumeChallenge' => null,
            // Recent activity comes from ActivityService (M8a).
            'activity' => [],
            'leaders' => [],
            'you' => null,
            'recentBadges' => array_slice($earned, 0, 4),
        ];
    }

    /** Mock LMS courses, shared by the Rule Builder and the achievement editor. */
    public static function courseOptions(): array
    {
        return ['Leadership Fundamentals', 'Product Essentials', 'Compliance Essentials 2026', 'Customer Service Excellence', 'Data Privacy Basics', 'Onboarding Journey'];
    }

    /**
     * Options for the editor's contextual scope fields. Courses, badge
     * categories, badges and levels come from the shared mock catalogs.
     */
    public static function achievementScopeOptions(): array
    {
        return [
            'course' => [['value' => 'all', 'label' => 'All courses'], ['value' => 'specific', 'label' => 'Specific course'], ['value' => 'category', 'label' => 'Course category']],
            'course_categories' => ['Leadership', 'Compliance', 'Product', 'Customer Service', 'Onboarding'],
            'object' => [['value' => 'any', 'label' => 'Any learning object'], ['value' => 'type', 'label' => 'Specific object type'], ['value' => 'course', 'label' => 'Within a course']],
            'object_types' => ['Video', 'SCORM package', 'Document / reading', 'Test', 'Poll'],
            'assessment' => [['value' => 'any', 'label' => 'Any quiz or assessment'], ['value' => 'gamification', 'label' => 'Gamification quizzes only'], ['value' => 'course_tests', 'label' => 'Course tests only']],
            'badge' => [['value' => 'any', 'label' => 'Any badge'], ['value' => 'specific', 'label' => 'A specific badge'], ['value' => 'category', 'label' => 'Badge category']],
        ];
    }

    public static function streakWeek(): array
    {
        // true = qualifying activity logged that day, most recent day last.
        return [true, true, true, true, true, true, true];
    }

    public static function celebrationDemoQueue(): array
    {
        return [
            ['kind' => 'xp', 'eyebrow' => 'XP earned', 'title' => '+500 XP', 'body' => 'Course completed!', 'xp' => 500, 'major' => false],
            ['kind' => 'badge', 'eyebrow' => 'Badge unlocked', 'title' => 'Course Master', 'body' => 'Awarded for finishing Leadership Fundamentals.', 'xp' => null, 'major' => true],
            ['kind' => 'achievement', 'eyebrow' => 'Achievement unlocked', 'title' => '7 Day Learning Streak', 'body' => 'You showed up seven days in a row.', 'xp' => 300, 'major' => true],
            ['kind' => 'level', 'eyebrow' => 'Level up!', 'title' => 'You reached Level 4 — Expert', 'body' => '', 'xp' => null, 'major' => true],
        ];
    }

    /**
     * Admin Event Log: observed LMS events and how Gamification evaluated
     * them - including events that produced no reward. The first eight
     * follow the approved reference; older history is generated
     * deterministically so filters and paging have data. Event names are
     * illustrative mock names, not verified LMS hooks (see the planning
     * document, section 28). Each row carries:
     *   context   [[label, value], ...] - what the event was about
     *   rules     [['name', 'outcome' => matched|not_matched|disabled, 'conditions' => [...]]]
     *   result    ['status' => granted|skipped|rule_disabled|no_reward|no_matching_rule,
     *              'label', 'rewards' => [...], 'note']
     *   raw       the mock event payload shown in "Raw Event Data"
     */
    public static function eventLog(): array
    {
        $grant = static fn(array $rewards) => ['status' => 'granted', 'rewards' => $rewards, 'note' => ''];
        $rows = [
            ['lms.course_user.updated', 'Jordan Blake', '2026-09-19 09:14', [['Course', 'Leadership Fundamentals'], ['Status', 'completed'], ['Course ID', '1042']],
                [['Leadership Fundamentals completion bonus', 'matched', ['Event is Course Completed', 'Status equals completed', 'Course equals Leadership Fundamentals']]],
                $grant(['+500 XP', 'Badge: Course Master'])],
            ['lms.test.complete', 'Marcus Ondera', '2026-09-18 16:40', [['Test', 'Product Essentials'], ['Score', '96%'], ['Test ID', '318']],
                [['High score quiz bonus', 'matched', ['Event is Test Completed', 'Score is at least 90%']]],
                $grant(['+150 XP'])],
            ['lms.test.complete', 'Elena Fischer', '2026-09-18 11:05', [['Test', 'Product Essentials'], ['Score', '82%'], ['Test ID', '318']],
                [['High score quiz bonus', 'not_matched', ['Event is Test Completed', 'Score is at least 90% - failed (82%)']]],
                ['status' => 'skipped', 'rewards' => [], 'note' => 'Score below threshold']],
            ['core.user.logged_in', 'Diego Ramirez', '2026-09-19 08:01', [['Login', 'First login today']],
                [['Daily login XP', 'matched', ['Event is User Login', 'First login of the day']]],
                $grant(['+10 XP'])],
            ['lms.certificate_user.assigned', 'Nadia Hussein', '2026-09-11 13:22', [['Certificate', 'Compliance 2026'], ['Certificate ID', '77']],
                [['Certificate earned bonus', 'disabled', ['Rule is disabled - not evaluated']]],
                ['status' => 'rule_disabled', 'rewards' => [], 'note' => 'No reward granted']],
            ['lms.course_enrolled', 'Aiko Tanaka', '2026-09-10 15:30', [['Course', 'Advanced Analytics'], ['Course ID', '1107']],
                [['Course enrolment bonus', 'matched', ['Event is Course Enrolled']]],
                $grant(['+50 XP'])],
            ['lms.quiz.attempt_failed', 'Sam Whitfield', '2026-09-10 11:12', [['Quiz', 'Product Knowledge'], ['Score', '40%']],
                [],
                ['status' => 'no_reward', 'rewards' => [], 'note' => 'Attempt did not pass']],
            ['lms.course_completed', 'Liam O\'Connor', '2026-09-09 14:25', [['Course', 'Product Essentials'], ['Course ID', '1015']],
                [['Course Completion Reward', 'matched', ['Event is Course Completed']]],
                $grant(['+200 XP'])],
        ];

        // Older history, cycling through the same kinds of evaluation.
        $templates = [
            ['core.user.logged_in', [['Login', 'First login today']], [['Daily login XP', 'matched', ['Event is User Login', 'First login of the day']]], $grant(['+10 XP'])],
            ['lms.test.complete', [['Test', 'Data Protection Quick Check'], ['Score', '93%']], [['High score quiz bonus', 'matched', ['Event is Test Completed', 'Score is at least 90%']]], $grant(['+150 XP'])],
            ['lms.course_user.updated', [['Course', 'Onboarding Journey'], ['Status', 'in progress']], [], ['status' => 'no_matching_rule', 'rewards' => [], 'note' => 'No rule applies to this event']],
            ['lms.course_completed', [['Course', 'Customer Service Excellence']], [['Course Completion Reward', 'matched', ['Event is Course Completed']]], $grant(['+200 XP'])],
            ['core.user.logged_in', [['Login', 'Second login today']], [['Daily login XP', 'not_matched', ['Event is User Login', 'First login of the day - failed']]], ['status' => 'skipped', 'rewards' => [], 'note' => 'Already rewarded today']],
            ['lms.test.complete', [['Test', 'Compliance Essentials 2026'], ['Score', '71%']], [['High score quiz bonus', 'not_matched', ['Event is Test Completed', 'Score is at least 90% - failed (71%)']]], ['status' => 'skipped', 'rewards' => [], 'note' => 'Score below threshold']],
            ['lms.certificate_user.assigned', [['Certificate', 'Data Privacy Basics']], [['Certificate earned bonus', 'disabled', ['Rule is disabled - not evaluated']]], ['status' => 'rule_disabled', 'rewards' => [], 'note' => 'No reward granted']],
            ['lms.course_enrolled', [['Course', 'Leadership Fundamentals']], [['Course enrolment bonus', 'matched', ['Event is Course Enrolled']]], $grant(['+50 XP'])],
            ['lms.quiz.attempt_failed', [['Quiz', 'Product Knowledge'], ['Score', '55%']], [], ['status' => 'no_reward', 'rewards' => [], 'note' => 'Attempt did not pass']],
        ];
        $learners = self::learners();
        $time = strtotime('2026-09-09 10:40');
        for ($i = 0; $i < 32; $i++) {
            [$event, $context, $rules, $result] = $templates[($i * 4) % count($templates)];
            $learner = $learners[($i * 7 + 2) % count($learners)];
            $time -= 3600 * (9 + ($i * 11) % 23);
            $rows[] = [$event, $learner['name'], date('Y-m-d H:i', $time), $context, $rules, $result];
        }

        $byName = array_column($learners, null, 'name');
        $labels = ['granted' => 'Granted', 'skipped' => 'Skipped', 'rule_disabled' => 'Rule disabled', 'no_reward' => 'No reward', 'no_matching_rule' => 'No matching rule'];
        $events = [];
        foreach ($rows as $i => [$event, $learnerName, $at, $context, $rules, $result]) {
            $learner = $byName[$learnerName] ?? null;
            $id = $i + 1;
            $result['label'] = $labels[$result['status']];
            $events[] = [
                'id' => $id, 'reference' => 'EVT-' . str_pad((string)(20480 + $id), 6, '0', STR_PAD_LEFT),
                'event' => $event, 'category' => self::eventCategory($event),
                'learner' => $learnerName, 'initials' => $learner['initials'] ?? '', 'department' => $learner['department'] ?? '',
                'context' => $context,
                'rules' => array_map(static fn($r) => ['name' => $r[0], 'outcome' => $r[1], 'conditions' => $r[2]], $rules),
                'result' => $result, 'tenant' => 'Default', 'at' => $at,
                'raw' => [
                    'event' => $event,
                    'event_id' => 'EVT-' . str_pad((string)(20480 + $id), 6, '0', STR_PAD_LEFT),
                    'occurred_at' => str_replace(' ', 'T', $at) . ':00',
                    'tenant' => 'default',
                    'user' => ['id' => $learner['id'] ?? null, 'name' => $learnerName],
                    'payload' => array_combine(
                        array_map(static fn($c) => strtolower(str_replace(' ', '_', $c[0])), $context),
                        array_column($context, 1)
                    ),
                ],
            ];
        }
        return $events;
    }

    /** Event Log filter category for a (mock) event name. */
    public static function eventCategory(string $event): string
    {
        if (str_contains($event, 'enrolled')) {
            return 'Enrollment';
        }
        if (str_contains($event, 'certificate')) {
            return 'Certificate';
        }
        if (str_contains($event, 'test') || str_contains($event, 'quiz')) {
            return 'Test / Quiz';
        }
        if (str_contains($event, 'logged_in')) {
            return 'Login';
        }
        if (str_contains($event, 'course')) {
            return 'Course';
        }
        return 'Other';
    }

    public static function analytics(): array
    {
        return [
            'most_triggered_rules' => [
                ['name' => 'Daily Login', 'count' => 5210],
                ['name' => 'High Score Quiz Bonus', 'count' => 318],
                ['name' => 'Certificate Earned Bonus', 'count' => 156],
                ['name' => 'Seven Day Streak Reward', 'count' => 67],
                ['name' => 'Course Completion Bonus', 'count' => 42],
            ],
        ];
    }

    /**
     * The page-level Overview date filter. `multiplier` is applied
     * client-side to every KPI's raw `value`, to the "most triggered
     * rules" counts, and to the Top Learners XP figures, purely as a mock
     * demonstration of the filter affecting the page - see gamification-
     * charts.js. This is independent of the XP chart's own period filter.
     */
    public static function overviewPeriods(): array
    {
        return [
            '7d' => ['label' => 'Last 7 days', 'multiplier' => 0.24],
            '30d' => ['label' => 'Last 30 days', 'multiplier' => 1],
            '90d' => ['label' => 'Last 90 days', 'multiplier' => 2.85],
            'year' => ['label' => 'This year', 'multiplier' => 9.4],
        ];
    }

    /**
     * The 8 Overview KPI cards, in display order. `color` is a key into the
     * `.gmf-pastel-*` icon-background variants defined in gamification.css.
     * `value` is the raw number the "Last 30 days" baseline represents;
     * `value_type` tells the view/JS how to format it (see
     * gamification-charts.js::formatKpiValue). `trend` is the baseline
     * percentage shown alongside it; both are recalculated client-side
     * when the page-level date filter (see overviewPeriods()) changes.
     */
    public static function overviewKpis(): array
    {
        return [
            ['key' => 'active_learners', 'label' => 'Active Learners', 'value' => 214, 'value_type' => 'number', 'icon' => 'users', 'color' => 'purple', 'trend' => 12, 'context' => 'vs last 30 days'],
            ['key' => 'total_xp_awarded', 'label' => 'Total XP Awarded', 'value' => 486300, 'value_type' => 'number', 'icon' => 'award', 'color' => 'amber', 'trend' => 24, 'context' => 'vs last 30 days'],
            ['key' => 'badges_awarded', 'label' => 'Badges Awarded', 'value' => 612, 'value_type' => 'number', 'icon' => 'shield', 'color' => 'blue', 'trend' => 18, 'context' => 'vs last 30 days'],
            ['key' => 'achievements_unlocked', 'label' => 'Achievements Unlocked', 'value' => 341, 'value_type' => 'number', 'icon' => 'trophy', 'color' => 'green', 'trend' => 16, 'context' => 'vs last 30 days'],
            // Challenge KPIs: card layout only - the values always come from OverviewMetrics (Phase 5A).
            ['key' => 'active_challenges', 'label' => 'Active Challenges', 'value' => 0, 'value_type' => 'number', 'icon' => 'flag', 'color' => 'red', 'trend' => null, 'context' => 'Running now'],
            ['key' => 'challenge_completions', 'label' => 'Challenge Completions', 'value' => 0, 'value_type' => 'number', 'icon' => 'target', 'color' => 'violet', 'trend' => null, 'context' => 'vs last 30 days'],
            // Poll participation: card layout only - the value comes from OverviewMetrics (Phase 5B).
            ['key' => 'poll_participation', 'label' => 'Poll Participation', 'value' => 0, 'value_type' => 'number', 'icon' => 'bar-chart-2', 'color' => 'cyan', 'trend' => null, 'context' => 'vs last 30 days'],
            // Quiz participation: card layout only - the value (scored attempts) comes from OverviewMetrics (Phase 5C).
            ['key' => 'quiz_participation', 'label' => 'Quiz Participation', 'value' => 0, 'value_type' => 'number', 'icon' => 'file-text', 'color' => 'pink', 'trend' => null, 'context' => 'vs last 30 days'],
        ];
    }
}
