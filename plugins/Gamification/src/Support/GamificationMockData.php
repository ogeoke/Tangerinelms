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
            ['id' => 1, 'number' => 1, 'name' => 'Beginner', 'min_xp' => 0, 'icon' => 'seedling', 'description' => 'Just getting started.', 'active' => true],
            ['id' => 2, 'number' => 2, 'name' => 'Explorer', 'min_xp' => 500, 'icon' => 'compass', 'description' => 'Building momentum across courses.', 'active' => true],
            ['id' => 3, 'number' => 3, 'name' => 'Achiever', 'min_xp' => 1500, 'icon' => 'target', 'description' => 'Consistently finishing what you start.', 'active' => true],
            ['id' => 4, 'number' => 4, 'name' => 'Expert', 'min_xp' => 3500, 'icon' => 'award', 'description' => 'Deep, demonstrated mastery.', 'active' => true],
            ['id' => 5, 'number' => 5, 'name' => 'Master', 'min_xp' => 7500, 'icon' => 'crown', 'description' => 'The top of the learning curve.', 'active' => true],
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
        usort($rows, static fn($a, $b) => $b['xp'] <=> $a['xp']);
        $rank = 1;
        foreach ($rows as &$row) {
            $row['rank'] = $rank++;
            $row['level'] = self::levelForXp($row['xp']);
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

    public static function terminology(): array
    {
        return ['singular' => 'XP', 'plural' => 'XP', 'symbol' => ''];
    }

    public static function formatXp(int $amount): string
    {
        $terminology = self::terminology();
        $unit = $amount === 1 ? $terminology['singular'] : $terminology['plural'];
        return number_format($amount) . ' ' . $unit;
    }

    public static function badges(): array
    {
        return [
            ['id' => 1, 'name' => 'First Steps', 'description' => 'Complete your first course.', 'icon' => 'footprints', 'category' => 'Onboarding', 'rarity' => 'Common', 'criteria' => 'Complete 1 course', 'xp_reward' => 50, 'status' => 'Active', 'earned_count' => 214],
            ['id' => 2, 'name' => 'Course Master', 'description' => 'Complete a full course with distinction.', 'icon' => 'graduation-cap', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'Complete "Leadership Fundamentals" with a final score of 90%+', 'xp_reward' => 500, 'status' => 'Active', 'earned_count' => 42],
            ['id' => 3, 'name' => 'Quiz Champion', 'description' => 'Win 5 gamification quizzes.', 'icon' => 'zap', 'category' => 'Engagement', 'rarity' => 'Uncommon', 'criteria' => 'Pass 5 gamification quizzes', 'xp_reward' => 150, 'status' => 'Active', 'earned_count' => 88],
            ['id' => 4, 'name' => 'Perfect Score', 'description' => 'Score 100% on any assessment.', 'icon' => 'star', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'Score 100% on a test', 'xp_reward' => 250, 'status' => 'Active', 'earned_count' => 31],
            ['id' => 5, 'name' => 'Seven Day Streak', 'description' => 'Learn something 7 days in a row.', 'icon' => 'flame', 'category' => 'Consistency', 'rarity' => 'Uncommon', 'criteria' => 'Maintain a 7-day learning streak', 'xp_reward' => 300, 'status' => 'Active', 'earned_count' => 67],
            ['id' => 6, 'name' => 'Learning Explorer', 'description' => 'Touch every corner of the catalogue.', 'icon' => 'compass', 'category' => 'Engagement', 'rarity' => 'Epic', 'criteria' => 'Complete learning activity across 8 different courses', 'xp_reward' => 400, 'status' => 'Active', 'earned_count' => 19],
            ['id' => 7, 'name' => 'Early Finisher', 'description' => 'Finish a course well ahead of its deadline.', 'icon' => 'rocket', 'category' => 'Consistency', 'rarity' => 'Common', 'criteria' => 'Complete a course 7+ days before its deadline', 'xp_reward' => 100, 'status' => 'Active', 'earned_count' => 133],
            ['id' => 8, 'name' => 'Legendary Mentor', 'description' => 'A rarely awarded recognition badge.', 'icon' => 'gem', 'category' => 'Special', 'rarity' => 'Legendary', 'criteria' => 'Awarded manually by an administrator', 'xp_reward' => 1000, 'status' => 'Disabled', 'earned_count' => 3],
        ];
    }

    /** Badge catalog decorated with the current learner's earned/progress state. */
    public static function learnerBadges(): array
    {
        $earnedIds = [1, 2, 3, 5, 7];
        $progress = [4 => ['current' => 0, 'target' => 1], 6 => ['current' => 5, 'target' => 8], 8 => ['current' => 0, 'target' => 1]];
        $out = [];
        foreach (self::badges() as $badge) {
            $badge['earned'] = in_array($badge['id'], $earnedIds, true);
            $badge['earned_at'] = $badge['earned'] ? date('Y-m-d', strtotime('-' . random_int(1, 40) . ' days')) : null;
            $badge['progress'] = $progress[$badge['id']] ?? null;
            $badge['locked'] = !$badge['earned'] && $badge['status'] !== 'Disabled';
            $out[] = $badge;
        }
        return $out;
    }

    public static function achievements(): array
    {
        return [
            ['id' => 1, 'name' => 'Complete Your First Course', 'description' => 'Finish any single course.', 'icon' => 'flag', 'target' => 1, 'current' => 1, 'xp_reward' => 100, 'badge_id' => 1, 'status' => 'Active'],
            ['id' => 2, 'name' => 'Complete 10 Courses', 'description' => 'Build a habit of finishing what you start.', 'icon' => 'library', 'target' => 10, 'current' => 7, 'xp_reward' => 750, 'badge_id' => null, 'status' => 'Active'],
            ['id' => 3, 'name' => 'Pass 5 Assessments', 'description' => 'Demonstrate knowledge across 5 assessments.', 'icon' => 'clipboard-check', 'target' => 5, 'current' => 5, 'xp_reward' => 350, 'badge_id' => 4, 'status' => 'Active'],
            ['id' => 4, 'name' => 'Earn 5 Badges', 'description' => 'Collect a spread of recognitions.', 'icon' => 'medal', 'target' => 5, 'current' => 5, 'xp_reward' => 400, 'badge_id' => null, 'status' => 'Active'],
            ['id' => 5, 'name' => 'Reach Level 5', 'description' => 'Climb all the way to Master.', 'icon' => 'crown', 'target' => 5, 'current' => 3, 'xp_reward' => 1000, 'badge_id' => null, 'status' => 'Active'],
            ['id' => 6, 'name' => 'Maintain a 7-Day Streak', 'description' => 'Show up seven days running.', 'icon' => 'flame', 'target' => 7, 'current' => 7, 'xp_reward' => 300, 'badge_id' => 5, 'status' => 'Active'],
            ['id' => 7, 'name' => 'Complete 20 Learning Objects', 'description' => 'Grind through 20 lessons, videos or SCORM objects.', 'icon' => 'layers', 'target' => 20, 'current' => 12, 'xp_reward' => 500, 'badge_id' => null, 'status' => 'Active'],
        ];
    }

    public static function challenges(): array
    {
        return [
            ['id' => 1, 'title' => 'First Course Finisher', 'description' => 'Be the first eligible learner to complete "Leadership Fundamentals".', 'type' => 'First to Complete', 'status' => 'Completed', 'start_date' => '2026-08-01', 'end_date' => '2026-08-31', 'max_winners' => 1, 'reward_xp' => 500, 'reward_badge' => 'Course Master', 'participants' => 34, 'progress' => 100, 'target' => 1, 'winner' => ['name' => 'Priya Natarajan', 'at' => '2026-08-06']],
            ['id' => 2, 'title' => '7 Day Learning Streak', 'description' => 'Perform a qualifying learning activity for 7 consecutive days.', 'type' => 'Streak', 'status' => 'Active', 'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'max_winners' => 0, 'reward_xp' => 300, 'reward_badge' => 'Seven Day Streak', 'participants' => 58, 'progress' => 7, 'target' => 7, 'winner' => null],
            ['id' => 3, 'title' => 'First Perfect Quiz Score', 'description' => 'First learner to score 100% on the "Product Essentials" assessment.', 'type' => 'Score', 'status' => 'Active', 'start_date' => '2026-09-10', 'end_date' => '2026-10-10', 'max_winners' => 1, 'reward_xp' => 250, 'reward_badge' => 'Perfect Score', 'participants' => 21, 'progress' => 0, 'target' => 1, 'winner' => null],
            ['id' => 4, 'title' => 'Course Sprint: Onboarding', 'description' => 'Complete the Onboarding course before the deadline.', 'type' => 'Score', 'status' => 'Upcoming', 'start_date' => '2026-10-01', 'end_date' => '2026-10-14', 'max_winners' => 0, 'reward_xp' => 200, 'reward_badge' => null, 'participants' => 0, 'progress' => 0, 'target' => 1, 'winner' => null],
            ['id' => 5, 'title' => 'Learning Explorer', 'description' => 'Complete learning activity across 8 different courses.', 'type' => 'Milestone', 'status' => 'Active', 'start_date' => '2026-09-01', 'end_date' => '2026-11-30', 'max_winners' => 0, 'reward_xp' => 400, 'reward_badge' => 'Learning Explorer', 'participants' => 46, 'progress' => 5, 'target' => 8, 'winner' => null],
            ['id' => 6, 'title' => 'Q2 Compliance Sprint', 'description' => 'Complete all mandatory compliance courses this quarter.', 'type' => 'Milestone', 'status' => 'Completed', 'start_date' => '2026-04-01', 'end_date' => '2026-06-30', 'max_winners' => 0, 'reward_xp' => 350, 'reward_badge' => null, 'participants' => 120, 'progress' => 4, 'target' => 4, 'winner' => null],
        ];
    }

    public static function rules(): array
    {
        return [
            ['id' => 1, 'name' => 'Leadership Fundamentals completion bonus', 'trigger' => 'Course Completed', 'conditions_summary' => 'Course = Leadership Fundamentals', 'reward_summary' => '+500 XP, Award "Course Master"', 'frequency' => 'Once', 'status' => 'Active', 'times_triggered' => 42],
            ['id' => 2, 'name' => 'High score quiz bonus', 'trigger' => 'Quiz Passed', 'conditions_summary' => 'Score >= 90%', 'reward_summary' => '+150 XP', 'frequency' => 'Repeatable', 'status' => 'Active', 'times_triggered' => 318],
            ['id' => 3, 'name' => 'Seven day streak reward', 'trigger' => 'Qualifying Activity', 'conditions_summary' => '7 consecutive qualifying days', 'reward_summary' => '+300 XP, Award "Seven Day Streak"', 'frequency' => 'Once per achievement', 'status' => 'Active', 'times_triggered' => 67],
            ['id' => 4, 'name' => 'Daily login XP', 'trigger' => 'User Login', 'conditions_summary' => 'First login of the day', 'reward_summary' => '+10 XP', 'frequency' => 'Once per day', 'status' => 'Active', 'times_triggered' => 5210],
            ['id' => 5, 'name' => 'Certificate earned bonus', 'trigger' => 'Certificate Issued', 'conditions_summary' => '(no conditions)', 'reward_summary' => '+200 XP', 'frequency' => 'Repeatable', 'status' => 'Disabled', 'times_triggered' => 156],
        ];
    }

    public static function ruleEventOptions(): array
    {
        return ['Course Completed', 'Course Enrolled', 'Learning Object Completed', 'Quiz Passed', 'Test Completed', 'Certificate Issued', 'User Login', 'Qualifying Activity'];
    }

    public static function ruleFieldOptions(): array
    {
        return ['Course', 'Score', 'User Status', 'Department', 'Attempt Number'];
    }

    public static function ruleOperatorOptions(): array
    {
        return ['equals', 'not equals', 'greater than or equal to', 'less than or equal to', 'contains'];
    }

    public static function transactions(): array
    {
        $sources = [
            ['learner' => 'Jordan Blake', 'reward' => '+500 XP', 'amount' => 500, 'source' => 'Course Completed', 'rule' => 'Leadership Fundamentals completion bonus', 'tenant' => 'Default', 'status' => 'Granted', 'at' => '2026-09-19 09:14'],
            ['learner' => 'Priya Natarajan', 'reward' => 'Badge: Course Master', 'amount' => null, 'source' => 'Course Completed', 'rule' => 'Leadership Fundamentals completion bonus', 'tenant' => 'Default', 'status' => 'Granted', 'at' => '2026-08-06 14:02'],
            ['learner' => 'Marcus Ondera', 'reward' => '+150 XP', 'amount' => 150, 'source' => 'Quiz Passed', 'rule' => 'High score quiz bonus', 'tenant' => 'Default', 'status' => 'Granted', 'at' => '2026-09-18 16:40'],
            ['learner' => 'Elena Fischer', 'reward' => '+150 XP', 'amount' => 150, 'source' => 'Quiz Passed', 'rule' => 'High score quiz bonus', 'tenant' => 'Default', 'status' => 'Skipped', 'at' => '2026-09-18 11:05'],
            ['learner' => 'Sam Whitfield', 'reward' => '-200 XP', 'amount' => -200, 'source' => 'Admin Adjustment', 'rule' => '(manual)', 'tenant' => 'Default', 'status' => 'Reversed', 'at' => '2026-09-15 08:30'],
            ['learner' => 'Aiko Tanaka', 'reward' => '+300 XP', 'amount' => 300, 'source' => 'Streak Milestone', 'rule' => 'Seven day streak reward', 'tenant' => 'Default', 'status' => 'Granted', 'at' => '2026-09-14 07:55'],
            ['learner' => 'Diego Ramirez', 'reward' => '+10 XP', 'amount' => 10, 'source' => 'Daily Login', 'rule' => 'Daily login XP', 'tenant' => 'Default', 'status' => 'Granted', 'at' => '2026-09-19 08:01'],
            ['learner' => 'Nadia Hussein', 'reward' => '+200 XP', 'amount' => 200, 'source' => 'Certificate Issued', 'rule' => 'Certificate earned bonus', 'tenant' => 'Default', 'status' => 'Granted', 'at' => '2026-09-11 13:22'],
        ];
        $decorated = [];
        foreach ($sources as $i => $row) {
            $row['id'] = $i + 1;
            $row['evaluated_conditions'] = ['Trigger matched: ' . $row['source'], 'Rule "' . $row['rule'] . '" active', 'No duplicate-award conflict'];
            $decorated[] = $row;
        }
        return $decorated;
    }

    public static function activity(): array
    {
        return [
            ['id' => 1, 'kind' => 'xp', 'title' => '+500 XP', 'detail' => 'Course completed: Leadership Fundamentals', 'xp' => 500, 'at' => '2026-09-19 09:14'],
            ['id' => 2, 'kind' => 'badge', 'title' => 'Badge unlocked', 'detail' => 'Course Master', 'xp' => null, 'at' => '2026-09-19 09:14'],
            ['id' => 3, 'kind' => 'challenge', 'title' => 'Challenge progress', 'detail' => '7 Day Learning Streak: 7 / 7 days', 'xp' => null, 'at' => '2026-09-18 21:00'],
            ['id' => 4, 'kind' => 'level', 'title' => 'Level up!', 'detail' => 'You reached Level 4 — Expert', 'xp' => null, 'at' => '2026-09-12 18:44'],
            ['id' => 5, 'kind' => 'achievement', 'title' => 'Achievement unlocked', 'detail' => 'Pass 5 Assessments', 'xp' => 350, 'at' => '2026-09-10 10:30'],
            ['id' => 6, 'kind' => 'xp', 'title' => '+150 XP', 'detail' => 'Quiz passed: Product Essentials (96%)', 'xp' => 150, 'at' => '2026-09-08 15:12'],
            ['id' => 7, 'kind' => 'xp', 'title' => '+10 XP', 'detail' => 'Daily login', 'xp' => 10, 'at' => '2026-09-08 08:03'],
            ['id' => 8, 'kind' => 'badge', 'title' => 'Badge unlocked', 'detail' => 'Seven Day Streak', 'xp' => null, 'at' => '2026-09-01 07:40'],
        ];
    }

    public static function leaderboard(): array
    {
        return self::learners();
    }

    public static function streakWeek(): array
    {
        // true = qualifying activity logged that day, most recent day last.
        return [true, true, true, true, true, true, true];
    }

    public static function polls(): array
    {
        return [
            [
                'id' => 1, 'question' => 'Which learning format do you enjoy most?', 'description' => 'Help us plan next quarter\'s content mix.',
                'status' => 'Active', 'xp_reward' => 25, 'anonymous' => false, 'multiple' => false, 'show_results' => true, 'voted' => false,
                'options' => [
                    ['id' => 1, 'label' => 'Short video lessons', 'votes' => 128],
                    ['id' => 2, 'label' => 'Interactive scenarios', 'votes' => 96],
                    ['id' => 3, 'label' => 'Live classroom sessions', 'votes' => 54],
                    ['id' => 4, 'label' => 'Written guides & articles', 'votes' => 41],
                ],
            ],
            [
                'id' => 2, 'question' => 'How many gamification quizzes have you enjoyed so far?', 'description' => '',
                'status' => 'Active', 'xp_reward' => 15, 'anonymous' => true, 'multiple' => false, 'show_results' => true, 'voted' => true,
                'options' => [
                    ['id' => 1, 'label' => 'None yet', 'votes' => 40],
                    ['id' => 2, 'label' => '1-3', 'votes' => 152],
                    ['id' => 3, 'label' => '4+', 'votes' => 61],
                ],
            ],
            [
                'id' => 3, 'question' => 'Which badge are you most proud of?', 'description' => 'Closed poll from last month.',
                'status' => 'Closed', 'xp_reward' => 10, 'anonymous' => false, 'multiple' => true, 'show_results' => true, 'voted' => true,
                'options' => [
                    ['id' => 1, 'label' => 'Course Master', 'votes' => 61],
                    ['id' => 2, 'label' => 'Seven Day Streak', 'votes' => 74],
                    ['id' => 3, 'label' => 'Learning Explorer', 'votes' => 22],
                ],
            ],
        ];
    }

    public static function quizzes(): array
    {
        return [
            [
                'id' => 1, 'title' => 'Product Essentials Sprint', 'description' => 'Five quick questions on our core product areas.',
                'status' => 'Active', 'attempts_allowed' => 3, 'pass_score' => 70, 'xp_reward' => 100, 'perfect_bonus' => 50, 'participants' => 214, 'average_score' => 78,
                'questions' => [
                    ['id' => 1, 'prompt' => 'Which plan tier includes SSO?', 'options' => ['Starter', 'Growth', 'Enterprise', 'All plans'], 'correct' => 2],
                    ['id' => 2, 'prompt' => 'What does "LMS" stand for?', 'options' => ['Learning Management System', 'Live Media Server', 'Learner Motivation Score', 'Login Management Service'], 'correct' => 0],
                    ['id' => 3, 'prompt' => 'Which of these is a gamification reward type?', 'options' => ['XP', 'Badge', 'Achievement', 'All of the above'], 'correct' => 3],
                    ['id' => 4, 'prompt' => 'How many consecutive days make a "Seven Day Streak"?', 'options' => ['5', '6', '7', '10'], 'correct' => 2],
                    ['id' => 5, 'prompt' => 'What triggers a leaderboard rank change?', 'options' => ['Earning XP', 'Changing your password', 'Logging out', 'Nothing'], 'correct' => 0],
                ],
            ],
            [
                'id' => 2, 'title' => 'Onboarding Trivia', 'description' => 'A light welcome quiz for new starters.',
                'status' => 'Active', 'attempts_allowed' => 2, 'pass_score' => 60, 'xp_reward' => 60, 'perfect_bonus' => 30, 'participants' => 89, 'average_score' => 82,
                'questions' => [
                    ['id' => 1, 'prompt' => 'Where do you find your gamification Hub?', 'options' => ['Email', 'Learner navigation menu', 'You cannot', 'Admin panel only'], 'correct' => 1],
                    ['id' => 2, 'prompt' => 'What happens when you level up?', 'options' => ['Nothing', 'A celebration notification appears', 'You are logged out', 'Your XP resets'], 'correct' => 1],
                    ['id' => 3, 'prompt' => 'Can you lose a badge once earned?', 'options' => ['Yes, automatically', 'Only if an admin revokes it', 'Every Monday', 'Never, under any circumstance'], 'correct' => 1],
                ],
            ],
            [
                'id' => 3, 'title' => 'Compliance Refresher (Draft)', 'description' => 'Not yet published.',
                'status' => 'Scheduled', 'attempts_allowed' => 1, 'pass_score' => 80, 'xp_reward' => 80, 'perfect_bonus' => 40, 'participants' => 0, 'average_score' => 0,
                'questions' => [
                    ['id' => 1, 'prompt' => 'Placeholder question 1', 'options' => ['A', 'B', 'C', 'D'], 'correct' => 0],
                ],
            ],
        ];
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

    public static function eventLog(): array
    {
        return [
            ['id' => 1, 'event' => 'lms.course_user.updated', 'learner' => 'Jordan Blake', 'context' => 'Course: Leadership Fundamentals, status: completed', 'rules_evaluated' => ['Leadership Fundamentals completion bonus'], 'result' => 'Granted +500 XP, Badge: Course Master', 'at' => '2026-09-19 09:14'],
            ['id' => 2, 'event' => 'lms.test.complete', 'learner' => 'Marcus Ondera', 'context' => 'Test: Product Essentials, score: 96%', 'rules_evaluated' => ['High score quiz bonus'], 'result' => 'Granted +150 XP', 'at' => '2026-09-18 16:40'],
            ['id' => 3, 'event' => 'lms.test.complete', 'learner' => 'Elena Fischer', 'context' => 'Test: Product Essentials, score: 82%', 'rules_evaluated' => ['High score quiz bonus'], 'result' => 'Skipped (score below threshold)', 'at' => '2026-09-18 11:05'],
            ['id' => 4, 'event' => 'core.user.logged_in', 'learner' => 'Diego Ramirez', 'context' => 'First login today', 'rules_evaluated' => ['Daily login XP'], 'result' => 'Granted +10 XP', 'at' => '2026-09-19 08:01'],
            ['id' => 5, 'event' => 'lms.certificate_user.assigned', 'learner' => 'Nadia Hussein', 'context' => 'Certificate: Compliance 2026', 'rules_evaluated' => ['Certificate earned bonus'], 'result' => 'Rule disabled — no reward granted', 'at' => '2026-09-11 13:22'],
        ];
    }

    public static function analytics(): array
    {
        return [
            'summary' => [
                'total_xp_awarded' => 486300,
                'active_users' => 214,
                'badges_awarded' => 612,
                'achievements_unlocked' => 341,
                'active_challenges' => 3,
                'challenge_completion_rate' => 68,
                'average_xp_per_learner' => 2272,
                'active_streaks' => 96,
            ],
            'xp_over_time' => [120, 180, 160, 240, 300, 260, 340, 410, 380, 460, 520, 610, 590, 640],
            'most_triggered_rules' => [
                ['name' => 'Daily login XP', 'count' => 5210],
                ['name' => 'High score quiz bonus', 'count' => 318],
                ['name' => 'Certificate earned bonus', 'count' => 156],
                ['name' => 'Seven day streak reward', 'count' => 67],
                ['name' => 'Leadership Fundamentals completion bonus', 'count' => 42],
            ],
            'most_earned_badges' => [
                ['name' => 'First Steps', 'count' => 214],
                ['name' => 'Early Finisher', 'count' => 133],
                ['name' => 'Seven Day Streak', 'count' => 67],
                ['name' => 'Quiz Champion', 'count' => 88],
                ['name' => 'Course Master', 'count' => 42],
            ],
            'challenge_participation' => [
                ['name' => 'First Course Finisher', 'participants' => 34],
                ['name' => '7 Day Learning Streak', 'participants' => 58],
                ['name' => 'Learning Explorer', 'participants' => 46],
                ['name' => 'First Perfect Quiz Score', 'participants' => 21],
            ],
            'poll_quiz_engagement' => ['poll_responses' => 647, 'quiz_attempts' => 512, 'quiz_pass_rate' => 81],
        ];
    }

    public static function settingsDefaults(): array
    {
        return [
            'enable_gamification' => true,
            'terminology' => self::terminology(),
            'show_on_dashboard' => true,
            'show_popups' => true,
            'modules' => [
                'leaderboards' => true, 'challenges' => true, 'achievements' => true,
                'streaks' => true, 'polls' => true, 'quizzes' => true, 'notifications' => true,
            ],
            'notifications' => [
                'position' => 'top-right', 'celebration' => 'standard',
                'xp' => true, 'badge' => true, 'achievement' => true, 'level_up' => true,
            ],
            'leaderboard' => ['default_period' => 'all-time', 'default_scope' => 'global', 'anonymize' => false, 'show_department' => true],
            'streak' => ['qualifying_activity' => 'course_progress'],
            'privacy' => ['leaderboard_visibility' => 'everyone'],
        ];
    }
}
