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

    /** Max length of a level description (the planned `levels.description` column). */
    const LEVEL_DESCRIPTION_MAX = 255;

    /** Max length of a badge description (the planned `badges.description` column). */
    const BADGE_DESCRIPTION_MAX = 255;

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

    /**
     * Summary cards above the Levels ladder (Phase 2 mock analytics).
     * `tone` is a .gmf-pastel-* colour; the "most common level" card takes
     * its name and icon from that level so it always matches the ladder.
     */
    public static function levelSummary(): array
    {
        $levels = self::levels();
        $mostCommon = $levels[1];
        return [
            ['key' => 'total_levels', 'value' => (string)count($levels), 'label' => 'Total levels', 'context' => 'Across the current level ladder', 'icon' => 'users', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'learners_with_level', 'value' => number_format(3245), 'label' => 'Learners with a level', 'context' => '78% of active learners', 'icon' => 'trending-up', 'tone' => 'green', 'value_first' => true],
            ['key' => 'most_common_level', 'value' => $mostCommon['name'], 'label' => 'Most common level', 'context' => number_format(1102) . ' learners (34%)', 'icon' => $mostCommon['icon'], 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'level_progression', 'value' => '+18%', 'label' => 'Level progression', 'context' => 'vs. last 30 days', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'purple', 'value_first' => false],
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

    /** Platform learner population for the admin Learners page (mock). */
    const LEARNER_TOTAL = 1428;

    /**
     * Admin Learners page: the learner directory (learners() plus e-mail,
     * status and last activity) and one profile per learner - level
     * progress, streaks, earned badges, achievement progress and recent
     * transactions. Priya Natarajan's profile follows the approved reference;
     * the others are derived deterministically from the same mock sources so
     * every "View" shows a complete profile. The backend will later supply
     * the same shape per learner.
     */
    public static function learnerDirectory(): array
    {
        $lastActive = [1 => '1 day ago', 2 => '2 hours ago', 3 => '1 day ago', 4 => '3 days ago', 5 => '1 day ago', 6 => '4 days ago', 7 => '5 days ago', 8 => '3 days ago', 9 => '6 days ago', 10 => '1 week ago'];
        $rows = [];
        foreach (self::learners() as $learner) {
            $parts = preg_split('/\s+/', strtolower(preg_replace("/[^A-Za-z ]/", '', $learner['name'])));
            $rows[] = $learner + [
                'email' => $parts[0] . '.' . end($parts) . '@company.com',
                'status' => 'Active',
                'last_active' => $lastActive[$learner['id']] ?? '2 weeks ago',
            ];
        }
        return $rows;
    }

    public static function learnerProfiles(): array
    {
        $badgesByName = self::badgeCatalogByName();
        $badgePool = ['First Steps', 'Course Master', 'Quiz Champion', 'Seven Day Streak', 'Early Finisher', 'Perfect Score', 'Learning Explorer', 'Bookworm', 'Night Owl', 'Poll Pioneer'];
        $badgeDates = ['2026-08-12', '2026-08-18', '2026-08-22', '2026-09-05', '2026-09-18'];
        $achievements = self::achievements();
        $transactions = self::transactions();
        $profiles = [];
        foreach (self::learnerDirectory() as $learner) {
            $id = $learner['id'];
            $level = $learner['level'];
            $next = self::nextLevel($level);

            // Earned badges (up to five shown): Priya's match the reference;
            // other learners start further along the pool.
            $shown = min(5, $learner['badges']);
            $offset = $learner['name'] === 'Priya Natarajan' ? 0 : ($id * 3) % count($badgePool);
            $badges = [];
            for ($i = 0; $i < $shown; $i++) {
                $badge = $badgesByName[$badgePool[($offset + $i) % count($badgePool)]] ?? null;
                if ($badge) {
                    $badges[] = ['name' => $badge['name'], 'icon' => $badge['icon'], 'tone' => $badge['tone'], 'earned_at' => $badgeDates[$i]];
                }
            }

            // Achievement progress: the reference values for Priya, scaled
            // down for learners with fewer achievements.
            $ratio = $learner['name'] === 'Priya Natarajan' ? 1 : min(1, $learner['achievements'] / 6);
            $progress = array_map(static fn($a) => [
                'name' => $a['name'],
                'current' => min($a['target'], (int)floor($a['current'] * $ratio)),
                'target' => $a['target'],
            ], $achievements);

            $recent = [];
            for ($i = 0; $i < 4; $i++) {
                $t = $transactions[($learner['name'] === 'Priya Natarajan' ? $i : $id + $i) % count($transactions)];
                $recent[] = ['reward' => $t['reward'], 'source' => $t['source'], 'at' => $t['at']];
            }

            $profiles[$id] = [
                'id' => $id, 'name' => $learner['name'], 'initials' => $learner['initials'],
                'department' => $learner['department'], 'email' => $learner['email'], 'status' => $learner['status'],
                'xp' => $learner['xp'], 'rank' => $learner['rank'],
                'level' => ['number' => $level['number'], 'name' => $level['name'], 'min_xp' => $level['min_xp']],
                'next_level' => $next ? ['number' => $next['number'], 'name' => $next['name'], 'min_xp' => $next['min_xp']] : null,
                'streak' => $learner['streak'], 'longest_streak' => $learner['longest_streak'],
                'badges_earned' => $learner['badges'], 'badges_in_progress' => 3, 'badges' => $badges,
                'achievements_earned' => $learner['achievements'], 'achievements_in_progress' => 2, 'achievement_progress' => $progress,
                'transactions' => $recent,
            ];
        }
        return $profiles;
    }

    /** Summary cards above the Learners workspace (Phase 2 mock analytics). */
    public static function learnerSummary(): array
    {
        $learners = self::learners();
        $averageLevel = count($learners) ? array_sum(array_map(static fn($l) => $l['level']['number'], $learners)) / count($learners) : 0;
        return [
            ['key' => 'total_learners', 'value' => number_format(self::LEARNER_TOTAL), 'label' => 'Total learners', 'context' => 'All platform learners', 'icon' => 'users', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'active_learners', 'value' => '362', 'label' => 'Active learners', 'context' => 'Active in last 30 days', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'green', 'value_first' => true],
            ['key' => 'engagement_rate', 'value' => '84%', 'label' => 'Engagement rate', 'context' => 'Learners with activity', 'icon' => 'trophy', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'average_level', 'value' => number_format($averageLevel, 1), 'label' => 'Average level', 'context' => 'Across all learners (of ' . count(self::levels()) . ')', 'icon' => 'star', 'tone' => 'purple', 'value_first' => true],
        ];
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

    /** Terminology presets offered in Settings -> General -> Point terminology. */
    public static function terminologyPresets(): array
    {
        return [
            ['label' => 'XP', 'singular' => 'XP', 'plural' => 'XP', 'symbol' => ''],
            ['label' => 'Points', 'singular' => 'Point', 'plural' => 'Points', 'symbol' => 'pt'],
            ['label' => 'Coins', 'singular' => 'Coin', 'plural' => 'Coins', 'symbol' => ''],
            ['label' => 'Credits', 'singular' => 'Credit', 'plural' => 'Credits', 'symbol' => ''],
            ['label' => 'Stars', 'singular' => 'Star', 'plural' => 'Stars', 'symbol' => ''],
        ];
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

    /**
     * The full admin badge catalog (Badges page): the eight core badges
     * above plus the rest of the catalog. Kept separate from badges() so
     * learner-facing screens keep their smaller demo set.
     */
    public static function badgeCatalog(): array
    {
        $extra = [
            ['name' => 'Course Finisher', 'description' => 'Complete any course from start to finish.', 'icon' => 'flag', 'tone' => 'blue', 'category' => 'Learning', 'rarity' => 'Common', 'criteria' => 'Complete any course', 'xp_reward' => 100, 'status' => 'Active', 'earned_count' => 1240],
            ['name' => 'Quiz Master', 'description' => 'Pass quizzes with a high score.', 'icon' => 'brain', 'tone' => 'purple', 'category' => 'Engagement', 'rarity' => 'Rare', 'criteria' => 'Pass a quiz with a score of 80%+', 'xp_reward' => 200, 'status' => 'Active', 'earned_count' => 156],
            ['name' => 'Knowledge Seeker', 'description' => 'Go deep on the leadership track.', 'icon' => 'search', 'tone' => 'blue', 'category' => 'Learning', 'rarity' => 'Uncommon', 'criteria' => 'Complete "Leadership Fundamentals"', 'xp_reward' => 150, 'status' => 'Active', 'earned_count' => 214],
            ['name' => 'Early Bird', 'description' => 'Learn before the working day begins.', 'icon' => 'sunrise', 'tone' => 'orange', 'category' => 'Consistency', 'rarity' => 'Common', 'criteria' => 'Complete a learning activity before 8am', 'xp_reward' => 50, 'status' => 'Active', 'earned_count' => 301],
            ['name' => 'Night Owl', 'description' => 'Keep learning after hours.', 'icon' => 'moon', 'tone' => 'purple', 'category' => 'Consistency', 'rarity' => 'Common', 'criteria' => 'Complete a learning activity after 8pm', 'xp_reward' => 50, 'status' => 'Active', 'earned_count' => 188],
            ['name' => 'Bookworm', 'description' => 'Read your way through the library.', 'icon' => 'book-open', 'tone' => 'blue', 'category' => 'Learning', 'rarity' => 'Uncommon', 'criteria' => 'Complete 10 reading-based learning objects', 'xp_reward' => 150, 'status' => 'Active', 'earned_count' => 96],
            ['name' => 'Certified Pro', 'description' => 'Earn three certificates.', 'icon' => 'badge-check', 'tone' => 'green', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'Earn 3 certificates', 'xp_reward' => 300, 'status' => 'Active', 'earned_count' => 58],
            ['name' => 'Poll Pioneer', 'description' => 'Have your say in a poll.', 'icon' => 'vote', 'tone' => 'cyan', 'category' => 'Engagement', 'rarity' => 'Common', 'criteria' => 'Answer your first poll', 'xp_reward' => 25, 'status' => 'Active', 'earned_count' => 647],
            ['name' => 'Voice of the Learner', 'description' => 'Share feedback that shapes the catalogue.', 'icon' => 'message-square', 'tone' => 'cyan', 'category' => 'Engagement', 'rarity' => 'Uncommon', 'criteria' => 'Answer 10 polls', 'xp_reward' => 100, 'status' => 'Active', 'earned_count' => 72],
            ['name' => 'Marathon Learner', 'description' => 'Put in serious learning time.', 'icon' => 'timer', 'tone' => 'orange', 'category' => 'Consistency', 'rarity' => 'Epic', 'criteria' => 'Log 50 hours of learning activity', 'xp_reward' => 500, 'status' => 'Active', 'earned_count' => 14],
            ['name' => 'Thirty Day Streak', 'description' => 'Learn something every day for a month.', 'icon' => 'flame', 'tone' => 'orange', 'category' => 'Consistency', 'rarity' => 'Epic', 'criteria' => 'Maintain a 30-day learning streak', 'xp_reward' => 750, 'status' => 'Active', 'earned_count' => 9],
            ['name' => 'Comeback Learner', 'description' => 'Pick your learning back up after a break.', 'icon' => 'rotate-ccw', 'tone' => 'slate', 'category' => 'Consistency', 'rarity' => 'Common', 'criteria' => 'Return to learning after 30+ inactive days', 'xp_reward' => 50, 'status' => 'Active', 'earned_count' => 121],
            ['name' => 'Path Finisher', 'description' => 'Complete a full learning path.', 'icon' => 'route', 'tone' => 'green', 'category' => 'Learning', 'rarity' => 'Rare', 'criteria' => 'Complete any learning path', 'xp_reward' => 400, 'status' => 'Active', 'earned_count' => 37],
            ['name' => 'Top Ten', 'description' => 'Finish a month in the top ten.', 'icon' => 'medal', 'tone' => 'yellow', 'category' => 'Special', 'rarity' => 'Epic', 'criteria' => 'Finish a monthly leaderboard in the top 10', 'xp_reward' => 500, 'status' => 'Disabled', 'earned_count' => 20],
            ['name' => 'Welcome Aboard', 'description' => 'Log in for the very first time.', 'icon' => 'hand', 'tone' => 'green', 'category' => 'Onboarding', 'rarity' => 'Common', 'criteria' => 'First login', 'xp_reward' => 10, 'status' => 'Active', 'earned_count' => 3102],
            ['name' => 'Profile Complete', 'description' => 'Fill in every part of your profile.', 'icon' => 'user-check', 'tone' => 'slate', 'category' => 'Onboarding', 'rarity' => 'Common', 'criteria' => 'Complete all profile fields', 'xp_reward' => 25, 'status' => 'Active', 'earned_count' => 1876],
        ];
        $catalog = self::badges();
        foreach ($extra as $i => $badge) {
            $catalog[] = ['id' => count(self::badges()) + $i + 1] + $badge;
        }
        return $catalog;
    }

    /**
     * The controlled badge category list - the single source for the Badge
     * Catalog filter, the badge editor and (by convention) the mock badges.
     */
    public static function badgeCategories(): array
    {
        return ['Onboarding', 'Learning', 'Engagement', 'Consistency', 'Special'];
    }

    public static function badgeRarities(): array
    {
        return ['Common', 'Uncommon', 'Rare', 'Epic', 'Legendary'];
    }

    /**
     * "Criteria (linked rule)" options for the badge editor: manual award,
     * or one of the mock reward rules (a rule awards the badge in its THEN
     * step). Values are 'manual' or 'rule:<id>'.
     */
    public static function badgeCriteriaOptions(): array
    {
        $options = [['value' => 'manual', 'label' => 'Manual award only']];
        foreach (self::rules() as $rule) {
            $options[] = ['value' => 'rule:' . $rule['id'], 'label' => 'Rule: ' . $rule['name']];
        }
        return $options;
    }

    /**
     * One catalog badge in the shape the badge editor loads for Edit. The
     * linked rule is the mock rule that already rewards this badge, if any.
     */
    public static function badgeEditorConfig(array $badge): array
    {
        $criteria = 'manual';
        foreach (self::rules() as $rule) {
            if ($rule['reward_badge'] === $badge['name']) {
                $criteria = 'rule:' . $rule['id'];
                break;
            }
        }
        return [
            'id' => $badge['id'],
            'name' => $badge['name'],
            'description' => $badge['description'],
            'icon' => $badge['icon'],
            'tone' => $badge['tone'],
            'category' => $badge['category'],
            'rarity' => $badge['rarity'],
            'criteria' => $criteria,
            'criteria_text' => $badge['criteria'],
            'xp_reward' => $badge['xp_reward'],
            'max_obtainable' => $badge['max_obtainable'] ?? 1,
            'active' => $badge['status'] === 'Active',
        ];
    }

    /** badgeCatalog() keyed by badge name (achievements attach badges by name). */
    public static function badgeCatalogByName(): array
    {
        return array_column(self::badgeCatalog(), null, 'name');
    }

    /** Summary cards above the Badge Catalog (Phase 2 mock analytics). */
    public static function badgeSummary(): array
    {
        return [
            ['key' => 'total_badges', 'value' => (string)count(self::badgeCatalog()), 'label' => 'Total badges', 'context' => 'Across all categories', 'icon' => 'award', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'learners_with_badge', 'value' => number_format(3842), 'label' => 'Learners earned a badge', 'context' => '62% of active learners', 'icon' => 'users', 'tone' => 'green', 'value_first' => true],
            ['key' => 'most_earned_badge', 'value' => 'Seven Day Streak', 'label' => 'Most earned badge', 'context' => number_format(1240) . ' learners (32%)', 'icon' => 'trophy', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'badge_engagement', 'value' => '+26%', 'label' => 'Badge engagement', 'context' => 'vs. last 30 days', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'purple', 'value_first' => true],
        ];
    }

    /** Badge catalog decorated with the current learner's earned/progress state. */
    public static function learnerBadges(): array
    {
        // Badge id => date the current learner earned it (matches activity()).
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
     * resumable challenges, this week's streak, recent activity, the mini
     * leaderboard and recently earned badges. Sections whose module is off
     * in Settings -> Modules come back empty (null / []). All values derive
     * from the other mock sources - nothing here is display-only.
     */
    public static function learnerHub(): array
    {
        $modules = self::settingsDefaults()['modules'];
        $learner = self::currentLearner();
        $level = $learner['level'];
        $next = self::nextLevel($level);
        $progress = $next ? (int)min(100, round(($learner['xp'] - $level['min_xp']) * 100 / max(1, $next['min_xp'] - $level['min_xp']))) : 100;
        $month = date('Y-m');

        // Ranking (null when the learner isn't on the leaderboard).
        $ranked = self::leaderboard();
        $you = null;
        foreach ($ranked as $row) {
            if ($row['id'] === $learner['id']) {
                $you = $row;
            }
        }

        // Challenges: featured = the active one furthest along (earliest end
        // date first on ties); resumable = the first of those still in progress.
        $challenges = [];
        if (!empty($modules['challenges'])) {
            $ratio = static fn(array $c): float => $c['target'] ? min(1, $c['progress'] / $c['target']) : 0.0;
            $challenges = array_values(array_filter(self::challenges(), static fn($c) => $c['status'] === 'Active'));
            usort($challenges, static fn($a, $b) => [$ratio($b), $a['end_date']] <=> [$ratio($a), $b['end_date']]);
        }
        $resume = null;
        foreach ($challenges as $c) {
            if ($c['progress'] < $c['target']) {
                $resume = $c;
                break;
            }
        }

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
        $activity = self::activity();
        $achievementsThisMonth = count(array_filter($activity, static fn($a) => $a['kind'] === 'achievement' && strpos($a['at'], $month) === 0));

        return [
            'learner' => $learner,
            'level' => $level,
            'nextLevel' => $next,
            'levelProgress' => $progress,
            'rank' => $modules['leaderboards'] ? ($you['rank'] ?? null) : false,
            'rankedTotal' => count($ranked),
            'streak' => $streak,
            'badgeCount' => count($earned),
            'badgesThisMonth' => count(array_filter($earned, static fn($b) => strpos($b['earned_at'], $month) === 0)),
            'achievementCount' => !empty($modules['achievements']) ? $learner['achievements'] : null,
            'achievementsThisMonth' => $achievementsThisMonth,
            'featuredChallenge' => !empty($modules['challenges']) ? ($challenges[0] ?? null) : false,
            'resumeChallenge' => $resume,
            'activity' => array_slice($activity, 0, 5),
            // Up to 5 rows: ranks 1-5, or ranks 1-4 when the learner sits
            // below 5th (the view then adds their own row with their real rank).
            'leaders' => $modules['leaderboards'] ? array_slice($ranked, 0, $you && $you['rank'] > 5 ? 4 : 5) : [],
            'you' => $modules['leaderboards'] ? $you : null,
            'recentBadges' => array_slice($earned, 0, 4),
        ];
    }

    /** A badge counts as "recently earned" for this many days (learner Badges page). */
    const RECENT_BADGE_DAYS = 14;

    public static function isRecentlyEarned(?string $earnedAt): bool
    {
        return $earnedAt !== null && strtotime($earnedAt) >= strtotime('-' . self::RECENT_BADGE_DAYS . ' days', strtotime('today'));
    }

    /**
     * The learner Badges gallery: one view model per badge the learner can
     * see (earned, or still earnable - a disabled badge they never earned is
     * left out), shared by the grid and the list so both show identical data,
     * plus the filter counts. Display strings (XP with the configured point
     * terminology, dates) are formatted here, not in templates or JS.
     */
    public static function learnerBadgeGallery(): array
    {
        $rarityRank = array_flip(self::badgeRarities());
        $items = [];
        foreach (self::learnerBadges() as $badge) {
            if (!$badge['earned'] && !$badge['locked']) {
                continue;
            }
            $progress = null;
            if (!$badge['earned'] && $badge['progress']) {
                $target = max(1, (int)$badge['progress']['target']);
                $current = min($target, (int)$badge['progress']['current']);
                $progress = ['current' => $current, 'target' => $target, 'percent' => (int)round($current * 100 / $target)];
            }
            $earnedAt = $badge['earned'] ? $badge['earned_at'] : null;
            $items[] = [
                'id' => $badge['id'],
                'name' => $badge['name'],
                'description' => $badge['description'],
                'requirement' => $badge['criteria'],
                'icon' => $badge['icon'],
                'tone' => $badge['tone'],
                'rarity' => $badge['rarity'],
                'rarity_rank' => $rarityRank[$badge['rarity']] ?? 0,
                'xp' => (int)$badge['xp_reward'],
                'xp_label' => self::formatXp((int)$badge['xp_reward']),
                'earned' => $badge['earned'],
                'earned_at' => $earnedAt,
                'earned_long' => $earnedAt ? date('j M Y', strtotime($earnedAt)) : null,
                'earned_short' => $earnedAt ? date('M j, Y', strtotime($earnedAt)) : null,
                'recent' => self::isRecentlyEarned($earnedAt),
                'progress' => $progress,
            ];
        }
        $count = static fn(callable $test): int => count(array_filter($items, $test));
        return [
            'badges' => $items,
            'counts' => [
                'all' => count($items),
                'earned' => $count(static fn($b) => $b['earned']),
                'recent' => $count(static fn($b) => $b['recent']),
                'locked' => $count(static fn($b) => !$b['earned']),
            ],
            'recentDays' => self::RECENT_BADGE_DAYS,
        ];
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

    /** Learner population the achievement unlock percentages are based on (mock). */
    const ACHIEVEMENT_LEARNER_BASE = 3842;

    /** Max length of an achievement description. */
    const ACHIEVEMENT_DESCRIPTION_MAX = 255;

    /**
     * The admin achievement catalog (Achievements page): what each
     * achievement targets, its reward, the badge it attaches (by name, from
     * badgeCatalog(); null = none) and how many learners have unlocked it.
     * Aggregate only - per-learner progress (7 / 10, "unlocked by you")
     * belongs to the learner Achievements page, which keeps achievements().
     */
    public static function achievementCatalog(): array
    {
        $rows = [
            ['First Course Completed', 'Complete your first course.', 'book-open-check', 'green', 1, 'course', 'courses', 300, 'Course Finisher', 1204, 'Active'],
            ['Course Explorer', 'Complete 10 courses.', 'compass', 'blue', 10, 'course', 'courses', 500, 'Learning Explorer', 642, 'Active'],
            ['100 Learning Hours', 'Reach 100 hours of tracked learning.', 'hourglass', 'orange', 100, 'hour', 'hours', 750, 'Marathon Learner', 318, 'Active'],
            ['Perfect Quiz Score', 'Score 100% on 3 quizzes.', 'percent', 'pink', 3, 'quiz', 'quizzes', 400, 'Perfect Score', 276, 'Active'],
            ['Seven Day Streak', 'Learn for seven days in a row.', 'flame', 'orange', 7, 'day', 'days', 450, 'Seven Day Streak', 911, 'Active'],
            ['Reach Level 5', 'Progress to Level 5 — Master.', 'rocket', 'blue', 5, 'level', 'level', 1000, null, 184, 'Active'],
            ['Assessment Ace', 'Pass 5 course assessments.', 'clipboard-check', 'purple', 5, 'assessment', 'assessments', 350, 'Quiz Champion', 522, 'Active'],
            ['Badge Collector', 'Earn 5 different badges.', 'medal', 'yellow', 5, 'badge', 'badges', 400, null, 407, 'Active'],
            ['Learning Object Grinder', 'Complete 20 lessons, videos or SCORM objects.', 'layers', 'blue', 20, 'object', 'objects', 500, null, 733, 'Active'],
            ['Bookworm', 'Complete 10 reading-based learning objects.', 'library', 'green', 10, 'object', 'objects', 250, 'Bookworm', 356, 'Active'],
            ['Certified Three Times', 'Earn 3 certificates.', 'badge-check', 'green', 3, 'certificate', 'certificates', 600, 'Certified Pro', 149, 'Active'],
            ['Path Walker', 'Complete a full learning path.', 'route', 'purple', 1, 'path', 'paths', 800, 'Path Finisher', 97, 'Active'],
            ['Poll Voice', 'Answer 10 polls.', 'vote', 'cyan', 10, 'poll', 'polls', 150, 'Voice of the Learner', 281, 'Active'],
            ['Quiz Streak', 'Pass 5 gamification quizzes in a row.', 'zap', 'yellow', 5, 'quiz', 'quizzes', 300, 'Quiz Master', 88, 'Active'],
            ['Thirty Day Streak', 'Learn every day for a month.', 'calendar-check', 'orange', 30, 'day', 'days', 1200, 'Thirty Day Streak', 21, 'Active'],
            ['Early Riser', 'Complete 10 activities before 8am.', 'sunrise', 'orange', 10, 'activity', 'activities', 200, 'Early Bird', 132, 'Active'],
            ['Night Shift', 'Complete 10 activities after 8pm.', 'moon', 'purple', 10, 'activity', 'activities', 200, 'Night Owl', 118, 'Active'],
            ['Deep Diver', 'Spend 25 hours on a single course.', 'timer', 'slate', 25, 'hour', 'hours', 450, null, 64, 'Active'],
            ['Knowledge Seeker', 'Complete every leadership course.', 'graduation-cap', 'blue', 4, 'course', 'courses', 600, 'Knowledge Seeker', 173, 'Active'],
            ['Brain Trust', 'Score 90%+ on 10 assessments.', 'brain', 'pink', 10, 'assessment', 'assessments', 900, null, 42, 'Disabled'],
            ['First Steps', 'Log in and open your first course.', 'footprints', 'slate', 1, 'course', 'course', 50, 'First Steps', 1188, 'Active'],
            ['Explorer of Everything', 'Try learning in 8 different courses.', 'map', 'cyan', 8, 'course', 'courses', 700, null, 58, 'Disabled'],
            ['Rising Star', 'Reach Level 3 — Achiever.', 'star', 'yellow', 3, 'level', 'level', 400, null, 1036, 'Active'],
            ['Top Performer', 'Earn 10,000 XP in total.', 'trophy', 'yellow', 10000, 'XP', 'XP', 1000, 'Top Ten', 20, 'Disabled'],
        ];
        $catalog = [];
        foreach ($rows as $i => [$name, $description, $icon, $tone, $target, $unit, $unitPlural, $xp, $badge, $unlocked, $status]) {
            $catalog[] = [
                'id' => $i + 1, 'name' => $name, 'description' => $description, 'icon' => $icon, 'tone' => $tone,
                'target' => $target, 'target_unit' => $target === 1 ? $unit : $unitPlural,
                'xp_reward' => $xp, 'badge' => $badge, 'unlocked_count' => $unlocked,
                'unlocked_pct' => (int)round($unlocked / self::ACHIEVEMENT_LEARNER_BASE * 100),
                'status' => $status,
            ];
        }
        return $catalog;
    }

    /** Mock LMS courses, shared by the Rule Builder and the achievement editor. */
    public static function courseOptions(): array
    {
        return ['Leadership Fundamentals', 'Product Essentials', 'Compliance Essentials 2026', 'Customer Service Excellence', 'Data Privacy Basics', 'Onboarding Journey'];
    }

    /**
     * What an achievement can track ("Progress type" in the achievement
     * editor). `unit`/`unit_plural` name the target, `scope` picks the
     * contextual field (course, object, assessment, badge) and `target` is
     * 'count' or 'level' (a level picker from levels()). Admins only see
     * labels; the keys are internal.
     */
    public static function achievementProgressTypes(): array
    {
        $points = self::terminology()['plural'];
        return [
            'course_completion' => ['label' => 'Course completion', 'icon' => 'book-open', 'unit' => 'course', 'unit_plural' => 'courses', 'target' => 'count', 'scope' => 'course', 'help' => 'Number of courses required.'],
            'lo_completion' => ['label' => 'Learning object completion', 'icon' => 'layers', 'unit' => 'learning object', 'unit_plural' => 'learning objects', 'target' => 'count', 'scope' => 'object', 'help' => 'Number of learning objects required.'],
            'quiz_passed' => ['label' => 'Quiz / assessment passed', 'icon' => 'clipboard-check', 'unit' => 'quiz', 'unit_plural' => 'quizzes', 'target' => 'count', 'scope' => 'assessment', 'help' => 'Number of quizzes or assessments to pass.'],
            'perfect_quiz' => ['label' => 'Perfect quiz score', 'icon' => 'target', 'unit' => 'quiz', 'unit_plural' => 'quizzes', 'target' => 'count', 'scope' => null, 'help' => 'Number of 100% results required.'],
            'badge_earned' => ['label' => 'Badge earned', 'icon' => 'award', 'unit' => 'badge', 'unit_plural' => 'badges', 'target' => 'count', 'scope' => 'badge', 'help' => 'Number of badges to earn.'],
            'level_reached' => ['label' => 'Level reached', 'icon' => 'trending-up', 'unit' => 'level', 'unit_plural' => 'level', 'target' => 'level', 'scope' => null, 'help' => 'The level learners must reach.'],
            'learning_streak' => ['label' => 'Learning streak', 'icon' => 'flame', 'unit' => 'day', 'unit_plural' => 'days', 'target' => 'count', 'scope' => null, 'help' => 'Consecutive days of qualifying learning.'],
            'learning_hours' => ['label' => 'Learning hours', 'icon' => 'hourglass', 'unit' => 'hour', 'unit_plural' => 'hours', 'target' => 'count', 'scope' => null, 'help' => 'Hours of tracked learning time.'],
            'xp_earned' => ['label' => $points . ' earned', 'icon' => 'zap', 'unit' => $points, 'unit_plural' => $points, 'target' => 'count', 'scope' => null, 'help' => 'Lifetime ' . $points . ' a learner must accumulate.'],
            'certificate_earned' => ['label' => 'Certificate earned', 'icon' => 'badge-check', 'unit' => 'certificate', 'unit_plural' => 'certificates', 'target' => 'count', 'scope' => null, 'help' => 'Number of certificates to earn.'],
            'poll_answered' => ['label' => 'Poll answered', 'icon' => 'vote', 'unit' => 'poll', 'unit_plural' => 'polls', 'target' => 'count', 'scope' => null, 'help' => 'Number of polls to answer.'],
        ];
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

    /**
     * One catalog achievement in the shape the achievement editor loads for
     * Edit (progress type, target and scope included).
     */
    public static function achievementEditorConfig(array $achievement): array
    {
        // name => [progress type, extra requirement settings]
        $requirements = [
            'Reach Level 5' => ['level_reached', []], 'Rising Star' => ['level_reached', []],
            '100 Learning Hours' => ['learning_hours', []], 'Deep Diver' => ['learning_hours', []],
            'Perfect Quiz Score' => ['perfect_quiz', []],
            'Seven Day Streak' => ['learning_streak', []], 'Thirty Day Streak' => ['learning_streak', []],
            'Assessment Ace' => ['quiz_passed', ['scope' => 'course_tests']],
            'Quiz Streak' => ['quiz_passed', ['scope' => 'gamification']],
            'Brain Trust' => ['quiz_passed', ['scope' => 'course_tests', 'min_score' => 90]],
            'Badge Collector' => ['badge_earned', ['scope' => 'any']],
            'Learning Object Grinder' => ['lo_completion', ['scope' => 'any']],
            'Bookworm' => ['lo_completion', ['scope' => 'type', 'scope_value' => 'Document / reading']],
            'Early Riser' => ['lo_completion', ['scope' => 'any']], 'Night Shift' => ['lo_completion', ['scope' => 'any']],
            'Certified Three Times' => ['certificate_earned', []],
            'Path Walker' => ['course_completion', ['scope' => 'specific', 'scope_value' => 'Onboarding Journey']],
            'Knowledge Seeker' => ['course_completion', ['scope' => 'category', 'scope_value' => 'Leadership']],
            'Poll Voice' => ['poll_answered', []],
            'Top Performer' => ['xp_earned', []],
        ];
        [$type, $extra] = $requirements[$achievement['name']] ?? ['course_completion', ['scope' => 'all']];
        return array_merge([
            'id' => $achievement['id'],
            'name' => $achievement['name'],
            'description' => $achievement['description'],
            'icon' => $achievement['icon'],
            'tone' => $achievement['tone'],
            'type' => $type,
            'target' => $achievement['target'],
            'scope' => 'all',
            'scope_value' => '',
            'min_score' => null,
            'xp_reward' => $achievement['xp_reward'],
            'badge' => $achievement['badge'] ?? '',
            'active' => $achievement['status'] === 'Active',
        ], $extra);
    }

    /** Summary cards above the achievement catalog (Phase 2 mock analytics). */
    public static function achievementSummary(): array
    {
        $catalog = self::achievementCatalog();
        usort($catalog, static fn($a, $b) => $b['unlocked_count'] <=> $a['unlocked_count']);
        $top = $catalog[0];
        return [
            ['key' => 'total_achievements', 'value' => (string)count($catalog), 'label' => 'Total achievements', 'context' => 'Across all categories', 'icon' => 'trophy', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'learners_with_achievements', 'value' => number_format(self::ACHIEVEMENT_LEARNER_BASE), 'label' => 'Learners with achievements', 'context' => '62% of active learners', 'icon' => 'users', 'tone' => 'green', 'value_first' => true],
            ['key' => 'most_common_achievement', 'value' => $top['name'], 'label' => 'Most common achievement', 'context' => number_format($top['unlocked_count']) . ' learners (' . $top['unlocked_pct'] . '%)', 'icon' => 'target', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'achievement_rate', 'value' => '+26%', 'label' => 'Achievement rate', 'context' => 'vs. last 30 days', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'purple', 'value_first' => false],
        ];
    }

    /**
     * The current learner's challenges. Besides the challenge itself each row
     * carries the learner's own state: `joined`, `progress` toward `target`,
     * `completed_at` (when they completed it), `early_join` (an upcoming
     * challenge that already accepts registrations) and `eligibility` (the
     * audience label of a restricted challenge, null when open to everyone).
     */
    public static function challenges(): array
    {
        return [
            ['id' => 1, 'title' => 'First Course Finisher', 'description' => 'Be the first eligible learner to complete "Leadership Fundamentals".', 'type' => 'First to Complete', 'status' => 'Completed', 'start_date' => '2026-08-01', 'end_date' => '2026-08-31', 'max_winners' => 1, 'reward_xp' => 500, 'reward_badge' => 'Course Master', 'participants' => 34, 'progress' => 1, 'target' => 1, 'unit' => 'courses', 'winner' => ['name' => 'Priya Natarajan', 'at' => '2026-08-06'], 'joined' => true, 'completed_at' => '2026-08-09', 'early_join' => false, 'eligibility' => null],
            ['id' => 2, 'title' => '7 Day Learning Streak', 'description' => 'Perform a qualifying learning activity for 7 consecutive days.', 'type' => 'Streak', 'status' => 'Active', 'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'max_winners' => 0, 'reward_xp' => 300, 'reward_badge' => 'Seven Day Streak', 'participants' => 58, 'progress' => 7, 'target' => 7, 'unit' => 'days', 'winner' => null, 'joined' => true, 'completed_at' => null, 'early_join' => false, 'eligibility' => null],
            ['id' => 3, 'title' => 'First Perfect Quiz Score', 'description' => 'First learner to score 100% on the "Product Essentials" assessment.', 'type' => 'Score', 'status' => 'Active', 'start_date' => '2026-09-10', 'end_date' => '2026-10-10', 'max_winners' => 1, 'reward_xp' => 250, 'reward_badge' => 'Perfect Score', 'participants' => 21, 'progress' => 0, 'target' => 1, 'unit' => 'quizzes', 'winner' => null, 'joined' => false, 'completed_at' => null, 'early_join' => false, 'eligibility' => null],
            ['id' => 4, 'title' => 'Course Sprint: Onboarding', 'description' => 'Complete the Onboarding course before the deadline.', 'type' => 'Score', 'status' => 'Upcoming', 'start_date' => '2026-10-01', 'end_date' => '2026-10-14', 'max_winners' => 0, 'reward_xp' => 200, 'reward_badge' => null, 'participants' => 0, 'progress' => 0, 'target' => 1, 'unit' => 'courses', 'winner' => null, 'joined' => false, 'completed_at' => null, 'early_join' => false, 'eligibility' => 'Customer Success team'],
            ['id' => 5, 'title' => 'Learning Explorer', 'description' => 'Complete learning activity across 8 different courses.', 'type' => 'Milestone', 'status' => 'Active', 'start_date' => '2026-09-01', 'end_date' => '2026-11-30', 'max_winners' => 0, 'reward_xp' => 400, 'reward_badge' => 'Learning Explorer', 'participants' => 46, 'progress' => 5, 'target' => 8, 'unit' => 'courses', 'winner' => null, 'joined' => true, 'completed_at' => null, 'early_join' => false, 'eligibility' => null],
            ['id' => 6, 'title' => 'Q2 Compliance Sprint', 'description' => 'Complete all mandatory compliance courses this quarter.', 'type' => 'Milestone', 'status' => 'Completed', 'start_date' => '2026-04-01', 'end_date' => '2026-06-30', 'max_winners' => 0, 'reward_xp' => 350, 'reward_badge' => null, 'participants' => 120, 'progress' => 4, 'target' => 4, 'unit' => 'courses', 'winner' => null, 'joined' => true, 'completed_at' => '2026-06-18', 'early_join' => false, 'eligibility' => null],
            ['id' => 7, 'title' => 'Year-End Quiz Challenge', 'description' => 'Pass three product quizzes before the end of the year.', 'type' => 'Milestone', 'status' => 'Upcoming', 'start_date' => '2026-11-01', 'end_date' => '2026-12-31', 'max_winners' => 0, 'reward_xp' => 450, 'reward_badge' => null, 'participants' => 12, 'progress' => 0, 'target' => 3, 'unit' => 'quizzes', 'winner' => null, 'joined' => false, 'completed_at' => null, 'early_join' => true, 'eligibility' => null],
        ];
    }

    /** Cards shown per Upcoming / Completed section before "View All". */
    const CHALLENGE_PREVIEW_LIMIT = 3;

    /**
     * The learner Challenges page: one view model per challenge, grouped
     * into Active, Upcoming and Completed sections. Progress, reward labels
     * (configured point terminology), dates, the type icon and the card's
     * action are all worked out here - templates and JS only display them.
     *
     * Action per join state: joined + active -> View Progress; not joined and
     * joinable (active and open, or upcoming with early registration) -> Join
     * Challenge; anything else (upcoming and not open yet, completed, ended)
     * -> View Details. Completed lists only challenges the learner completed.
     *
     * @param array|null $challenges Rows shaped like challenges() (defaults to them).
     */
    public static function learnerChallengeBoard(?array $challenges = null): array
    {
        $today = date('Y-m-d');
        $singular = ['courses' => 'course', 'days' => 'day', 'quizzes' => 'quiz'];
        $date = static fn(?string $d): ?string => $d ? date('M j, Y', strtotime($d)) : null;
        $sections = ['active' => [], 'upcoming' => [], 'completed' => []];

        foreach ($challenges ?? self::challenges() as $c) {
            $target = max(1, (int)$c['target']);
            $current = max(0, min($target, (int)$c['progress']));
            $percent = (int)round($current * 100 / $target);
            $unit = $target === 1 ? ($singular[$c['unit']] ?? $c['unit']) : $c['unit'];
            [$icon, $tone] = self::challengeTypeIcon($c['type'], $c['unit']);
            $joined = !empty($c['joined']);
            $ended = $c['status'] === 'Completed' || $c['end_date'] < $today;
            $section = $c['status'] === 'Upcoming' ? 'upcoming' : ($ended ? 'completed' : 'active');
            if ($section === 'completed' && !($joined && $current >= $target)) {
                continue; // ended without the learner completing it
            }

            if ($section === 'active') {
                $action = $joined ? 'progress' : (empty($c['winner']) ? 'join' : 'details');
            } elseif ($section === 'upcoming') {
                $action = !$joined && !empty($c['early_join']) ? 'join' : 'details';
            } else {
                $action = 'details';
            }
            $participants = (int)$c['participants'];

            $sections[$section][] = [
                'id' => (int)$c['id'],
                'title' => $c['title'],
                'description' => $c['description'],
                'type' => $c['type'],
                'icon' => $icon,
                'tone' => $tone,
                'section' => $section,
                'status_label' => ['active' => 'Active', 'upcoming' => 'Upcoming', 'completed' => 'Completed'][$section],
                'joined' => $joined,
                'current' => $current,
                'target' => $target,
                'percent' => $percent,
                'progress_label' => $current . ' / ' . $target . ' ' . $unit,
                'goal_label' => $target . ' ' . $unit,
                'reward_xp' => (int)$c['reward_xp'],
                'reward_label' => '+' . self::formatXp((int)$c['reward_xp']),
                'reward_badge' => $c['reward_badge'] ?: null,
                'start_date' => $c['start_date'],
                'end_date' => $c['end_date'],
                'completed_at' => $c['completed_at'] ?? null,
                'window_label' => $date($c['start_date']) . ' – ' . $date($c['end_date']),
                'date_label' => $section === 'active' ? 'Ends ' . $date($c['end_date'])
                    : ($section === 'upcoming' ? 'Starts ' . $date($c['start_date'])
                        : (!empty($c['completed_at']) ? 'Completed ' . $date($c['completed_at']) : 'Ended ' . $date($c['end_date']))),
                'completed_label' => $date($c['completed_at'] ?? null),
                'participants' => $participants,
                'participants_label' => $participants ? number_format($participants) . ' joined' : 'No one has joined yet',
                'eligibility' => $c['eligibility'] ?? null,
                'winner' => $c['winner']['name'] ?? null,
                'action' => $action,
                'action_label' => ['join' => 'Join Challenge', 'progress' => 'View Progress', 'details' => 'View Details'][$action],
            ];
        }

        // Soonest deadline / start first; most recently completed first.
        usort($sections['active'], static fn($a, $b) => [$a['end_date'], $a['id']] <=> [$b['end_date'], $b['id']]);
        usort($sections['upcoming'], static fn($a, $b) => [$a['start_date'], $a['id']] <=> [$b['start_date'], $b['id']]);
        usort($sections['completed'], static fn($a, $b) => [$b['completed_at'] ?? $b['end_date'], $b['id']] <=> [$a['completed_at'] ?? $a['end_date'], $a['id']]);

        return ['sections' => $sections, 'previewLimit' => self::CHALLENGE_PREVIEW_LIMIT];
    }

    /** Pastel icon for a challenge type (course milestones get a book). */
    public static function challengeTypeIcon(string $type, string $unit = ''): array
    {
        switch ($type) {
            case 'Streak':
                return ['flame', 'orange'];
            case 'Score':
                return ['target', 'pink'];
            case 'First to Complete':
                return ['trophy', 'amber'];
            case 'Milestone':
                return $unit === 'courses' ? ['book-open', 'blue'] : ['layers', 'cyan'];
        }
        return ['flag', 'green'];
    }

    /** Unique learners across all challenges (mock). */
    const CHALLENGE_PARTICIPANTS = 1428;

    /**
     * The admin challenge catalog (Challenges page): type, requirement,
     * reward, winner policy, window, participant count and status. Individual
     * challenges only. Learner screens keep challenges() and its progress.
     */
    public static function challengeCatalog(): array
    {
        $rows = [
            ['First Course Finisher', 'Be the first to complete Cybersecurity Essentials.', 'trophy', 'blue', 'First to complete', 'Complete Cybersecurity Essentials', 1500, 1, '2026-09-01', '2026-09-30', 3, 'Active', 'Course Master'],
            ['Seven Day Learning Streak', 'Learn something for seven consecutive days.', 'flame', 'orange', 'Streak', '7 consecutive days', 750, 0, '2026-09-01', '2026-10-31', 184, 'Active', 'Seven Day Streak'],
            ['Course Marathon', 'Complete five courses before the end of the quarter.', 'flag', 'red', 'Milestone', 'Complete 5 courses', 1500, 0, '2026-09-01', '2026-12-31', 96, 'Active', null],
            ['Perfect Score — Data Protection', 'Score 100% on the Data Protection Essentials quiz.', 'star', 'purple', 'Score', 'Score 100% on quiz', 500, 0, '2026-09-05', '2026-10-05', 41, 'Active', 'Perfect Score'],
            ['AML Sprint — First Finisher', 'First learner to complete Anti-Money Laundering.', 'rocket', 'blue', 'First to complete', 'Complete Anti-Money Laundering', 1000, 1, '2026-08-20', '2026-09-10', 27, 'Completed', null],
            ['Q4 Safety Refresher', 'Complete Workplace Safety during the Q4 refresh period.', 'shield', 'blue', 'Milestone', 'Complete Workplace Safety', 600, 0, '2026-10-01', '2026-10-31', 0, 'Scheduled', null],
            ['Leadership Fundamentals Race', 'First three learners to complete Leadership Fundamentals.', 'medal', 'yellow', 'First to complete', 'Complete Leadership Fundamentals', 800, 3, '2026-09-15', '2026-10-15', 58, 'Active', null],
            ['Thirty Day Habit', 'Learn something every day for thirty days.', 'calendar-check', 'green', 'Streak', '30 consecutive days', 1200, 0, '2026-09-01', '2026-11-30', 212, 'Active', 'Thirty Day Streak'],
            ['Product Quiz Ace', 'Score 90% or more on the Product Essentials quiz.', 'target', 'pink', 'Score', 'Score 90%+ on quiz', 400, 0, '2026-07-01', '2026-07-31', 133, 'Completed', null],
            ['Compliance Month', 'Complete all four mandatory compliance courses.', 'clipboard-check', 'cyan', 'Milestone', 'Complete 4 courses', 900, 0, '2026-11-01', '2026-11-30', 0, 'Disabled', null],
            ['Onboarding Dash', 'First five new starters to finish the Onboarding Journey.', 'zap', 'yellow', 'First to complete', 'Complete Onboarding Journey', 300, 5, '2026-09-01', '2026-10-31', 64, 'Active', 'Welcome Aboard'],
            ['Weekend Warrior', 'Learn on four consecutive weekends.', 'sun', 'orange', 'Streak', '4 consecutive weekends', 350, 0, '2026-08-01', '2026-09-30', 19, 'Active', null],
        ];
        $catalog = [];
        foreach ($rows as $i => [$title, $description, $icon, $tone, $type, $requirement, $xp, $maxWinners, $start, $end, $participants, $status, $badge]) {
            $catalog[] = [
                'id' => $i + 1, 'title' => $title, 'description' => $description, 'icon' => $icon, 'tone' => $tone,
                'type' => $type, 'requirement' => $requirement, 'reward_xp' => $xp, 'reward_badge' => $badge,
                'max_winners' => $maxWinners, 'winners_label' => $maxWinners ? 'First ' . $maxWinners : 'Unlimited',
                'start_date' => $start, 'end_date' => $end, 'participants' => $participants, 'status' => $status,
            ];
        }
        return $catalog;
    }

    /** Filter options for the Challenges page (also the catalog's vocabulary). */
    public static function challengeTypes(): array
    {
        return ['First to complete', 'Streak', 'Milestone', 'Score'];
    }

    public static function challengeStatuses(): array
    {
        return ['Active', 'Scheduled', 'Completed', 'Disabled'];
    }

    /** Summary cards above the challenge catalog (Phase 2 mock analytics). */
    public static function challengeSummary(): array
    {
        $catalog = self::challengeCatalog();
        $total = count($catalog);
        $active = count(array_filter($catalog, static fn($c) => $c['status'] === 'Active'));
        return [
            ['key' => 'total_challenges', 'value' => (string)$total, 'label' => 'Total challenges', 'context' => 'Across all categories', 'icon' => 'trophy', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'active_challenges', 'value' => (string)$active, 'label' => 'Active challenges', 'context' => ($total ? (int)round($active / $total * 100) : 0) . '% of all challenges', 'icon' => 'circle-play', 'tone' => 'green', 'value_first' => true],
            ['key' => 'total_participants', 'value' => number_format(self::CHALLENGE_PARTICIPANTS), 'label' => 'Total participants', 'context' => 'Unique learners', 'icon' => 'users', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'completion_rate', 'value' => '62%', 'label' => 'Challenge completion rate', 'context' => '+18% vs. last 30 days', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'purple', 'value_first' => true],
        ];
    }

    const CHALLENGE_DESCRIPTION_MAX = 255;

    /**
     * Everything the 7-step Challenge Builder needs, in one place: challenge
     * types, trigger events (reusing the Rule Builder's event catalogue),
     * condition fields per trigger, operators, option sources for fields
     * that map to LMS entities (courses, categories, departments), badges,
     * eligibility options and the blank-challenge defaults. Codes are the
     * internal values; admins only see labels. Phase 2 mock data - the real
     * backend will supply the same shape later.
     */
    public static function challengeBuilderDefinition(): array
    {
        $rb = self::ruleBuilderDefinition();

        // Which condition fields make sense for each trigger.
        $eventFields = [
            'course.completed' => ['course', 'completion_status', 'course_category', 'department'],
            'course.enrolled' => ['course', 'course_category', 'department'],
            'learning_object.completed' => ['course', 'course_category', 'department'],
            'quiz.passed' => ['course', 'score', 'attempt', 'department'],
            'quiz.perfect' => ['course', 'attempt', 'department'],
            'test.completed' => ['course', 'score', 'attempt', 'department'],
            'certificate.earned' => ['course', 'course_category', 'department'],
            'user.login' => ['department'],
            'poll.completed' => ['department'],
            'streak.day' => ['consecutive_days', 'department'],
        ];
        $events = [];
        foreach ($rb['events'] as $event) {
            if (!isset($eventFields[$event['code']])) {
                continue;
            }
            $phrase = $event['phrase']; // "a learner completes a course"
            $events[] = [
                'code' => $event['code'],
                'label' => $event['label'],
                'icon' => $event['icon'],
                'summary' => 'The challenge will track progress whenever ' . $phrase . '.',
                'action' => ucfirst(preg_replace('/^a learner /', 'learner ', $phrase)),
                'step' => ucfirst($phrase) . '.',
                'fields' => $eventFields[$event['code']],
            ];
        }

        // `source` names an entry in `sources` (LMS entities later); `help`
        // is keyed by operator ({value} is replaced), with a generic
        // number/select sentence built client-side as the fallback.
        $fields = [
            'course' => ['label' => 'Course', 'icon' => 'book-open', 'tone' => 'blue', 'noun' => 'the course', 'type' => 'select', 'source' => 'courses', 'placeholder' => 'Select a course…', 'operators' => ['equals', 'not_equals'],
                'help' => ['equals' => 'Only count progress from this specific course.', 'not_equals' => 'Ignore progress from this course.']],
            'completion_status' => ['label' => 'Completion status', 'icon' => 'circle-check', 'tone' => 'purple', 'noun' => 'the completion status', 'type' => 'select', 'source' => 'completion_statuses', 'placeholder' => 'Select a status…', 'operators' => ['equals'],
                'help' => ['equals' => 'The course must be {value} (not just in progress).']],
            'course_category' => ['label' => 'Course category', 'icon' => 'folder', 'tone' => 'amber', 'noun' => 'the course category', 'type' => 'select', 'source' => 'course_categories', 'placeholder' => 'Select a category…', 'operators' => ['equals', 'not_equals'],
                'help' => ['equals' => 'Only count progress from courses in this category.', 'not_equals' => 'Ignore progress from courses in this category.']],
            'score' => ['label' => 'Score', 'icon' => 'percent', 'tone' => 'green', 'noun' => 'the score', 'type' => 'number', 'unit' => '%', 'min' => 0, 'max' => 100, 'operators' => ['gte', 'gt', 'equals', 'lte', 'lt']],
            'attempt' => ['label' => 'Attempt number', 'icon' => 'repeat', 'tone' => 'slate', 'noun' => 'the attempt number', 'type' => 'number', 'min' => 1, 'operators' => ['equals', 'lte', 'lt', 'gte', 'gt']],
            'department' => ['label' => 'Department', 'icon' => 'building-2', 'tone' => 'cyan', 'noun' => "the learner's department", 'type' => 'select', 'source' => 'departments', 'placeholder' => 'Select a department…', 'operators' => ['equals', 'not_equals'],
                'help' => ['equals' => 'Only count learners in this department.', 'not_equals' => 'Exclude learners in this department.']],
            'consecutive_days' => ['label' => 'Consecutive days', 'icon' => 'flame', 'tone' => 'orange', 'noun' => 'the streak', 'type' => 'number', 'unit' => 'days', 'min' => 1, 'operators' => ['gte', 'equals']],
        ];

        $badges = [];
        foreach (self::badgeCatalog() as $badge) {
            if (($badge['status'] ?? 'Active') === 'Active') {
                $badges[] = ['name' => $badge['name'], 'icon' => $badge['icon'], 'tone' => $badge['tone'], 'description' => $badge['description'], 'category' => $badge['category'], 'rarity' => $badge['rarity']];
            }
        }
        usort($badges, static fn($a, $b) => strcmp($a['name'], $b['name']));

        $today = date('Y-m-d');
        return [
            'point_label' => $rb['point_label'],
            'today' => $today,
            'description_max' => self::CHALLENGE_DESCRIPTION_MAX,
            'types' => [
                ['value' => 'First to complete', 'label' => 'First to Complete', 'icon' => 'trophy', 'help' => 'Reward the first learners to complete the target activity.'],
                ['value' => 'Streak', 'label' => 'Streak', 'icon' => 'flame', 'help' => 'Reward learners who stay active for a run of consecutive days.'],
                ['value' => 'Milestone', 'label' => 'Milestone', 'icon' => 'flag', 'help' => 'Reward every learner who reaches the target during the challenge period.'],
                ['value' => 'Score', 'label' => 'Score', 'icon' => 'target', 'help' => 'Reward learners who reach a target score on an assessment.'],
            ],
            'events' => $events,
            'fields' => $fields,
            'operators' => $rb['operators'],
            'sources' => [
                'courses' => self::challengeCourseOptions(),
                'course_categories' => self::achievementScopeOptions()['course_categories'],
                'completion_statuses' => ['Completed', 'Passed'],
                'departments' => ['Sales', 'Engineering', 'Customer Success', 'Human Resources', 'Finance', 'Operations'],
            ],
            'badges' => $badges,
            // Only "All learners" today; specific learners, groups and org
            // units are planned (see the notice on the Eligibility step).
            'eligibility' => [
                ['value' => 'all', 'label' => 'All learners', 'icon' => 'users', 'help' => 'All active learners can participate.'],
            ],
            'defaults' => [
                'type' => 'First to complete', 'title' => '', 'icon' => 'trophy', 'description' => '',
                'trigger' => 'course.completed', 'conditions' => [],
                'xp' => 500, 'badge' => '', 'max_winners' => 1,
                'eligibility' => 'all', 'opt_in' => false,
                'start_date' => $today, 'end_date' => date('Y-m-d', strtotime($today . ' +30 days')),
            ],
        ];
    }

    /** Courses a challenge condition can target: the shared mock courses plus those the challenge catalog names. */
    public static function challengeCourseOptions(): array
    {
        $courses = array_merge(self::courseOptions(), ['Cybersecurity Essentials', 'Anti-Money Laundering', 'Workplace Safety', 'Data Protection Essentials', 'Onboarding Journey']);
        $courses = array_values(array_unique($courses));
        sort($courses);
        return $courses;
    }

    /**
     * One catalog challenge in the Challenge Builder's state shape, for Edit
     * and Duplicate. The trigger and conditions are derived from the
     * catalog's type and requirement text (mock data only).
     */
    public static function challengeBuilderConfig(array $challenge): array
    {
        $requirement = $challenge['requirement'];
        $conditions = [];
        if ($challenge['type'] === 'Streak') {
            $trigger = 'streak.day';
            if (preg_match('/^(\d+) consecutive days$/', $requirement, $m)) {
                $conditions[] = ['field' => 'consecutive_days', 'operator' => 'gte', 'value' => $m[1]];
            }
        } elseif ($challenge['type'] === 'Score') {
            $trigger = 'quiz.passed';
            if (preg_match('/(\d+)%/', $requirement, $m)) {
                $conditions[] = ['field' => 'score', 'operator' => 'gte', 'value' => $m[1]];
            }
        } else {
            $trigger = 'course.completed';
            $course = preg_replace('/^Complete /', '', $requirement);
            if (in_array($course, self::challengeCourseOptions(), true)) {
                $conditions[] = ['field' => 'course', 'operator' => 'equals', 'value' => $course];
                $conditions[] = ['field' => 'completion_status', 'operator' => 'equals', 'value' => 'Completed'];
            }
        }
        $badges = self::badgeCatalogByName();
        return [
            'id' => $challenge['id'],
            'type' => $challenge['type'],
            'title' => $challenge['title'],
            'icon' => $challenge['icon'],
            'description' => $challenge['description'],
            'trigger' => $trigger,
            'conditions' => $conditions,
            'xp' => $challenge['reward_xp'],
            'badge' => $challenge['reward_badge'] && isset($badges[$challenge['reward_badge']]) ? $challenge['reward_badge'] : '',
            'max_winners' => $challenge['max_winners'],
            'eligibility' => 'all',
            'opt_in' => $challenge['type'] === 'First to complete',
            'start_date' => $challenge['start_date'],
            'end_date' => $challenge['end_date'],
        ];
    }

    /**
     * The 8 rules shown on the Reward Rules admin page, in the normalized
     * event-style terminology (`course.completed`, not "Course Completed")
     * used by the approved visual reference. Still Phase 2 mock UI only -
     * no RuleEngine reads this naming yet.
     */
    public static function rules(): array
    {
        return [
            ['id' => 1, 'name' => 'Course Completion Reward', 'description' => 'Award XP when a learner completes a course', 'trigger' => 'course.completed', 'conditions' => null, 'xp' => 500, 'reward_badge' => 'Course Finisher', 'reward_badge_color' => 'blue', 'frequency' => 'Once per learner per course', 'frequency_code' => 'once_per_course', 'condition_rules' => [], 'max_per_learner' => null, 'cooldown_hours' => 0, 'times_triggered' => 1482, 'status' => 'Active', 'last_triggered' => '2026-09-16 07:02'],
            ['id' => 2, 'name' => 'Daily Login', 'description' => 'Reward XP for daily platform login', 'trigger' => 'user.login', 'conditions' => null, 'xp' => 25, 'reward_badge' => null, 'reward_badge_color' => null, 'frequency' => 'Once per day', 'frequency_code' => 'once_per_day', 'condition_rules' => [], 'max_per_learner' => null, 'cooldown_hours' => 0, 'times_triggered' => 9204, 'status' => 'Active', 'last_triggered' => '2026-09-16 06:58'],
            ['id' => 3, 'name' => 'Quiz Pass (80%+)', 'description' => 'Award XP and badge when quiz passed', 'trigger' => 'quiz.passed', 'conditions' => 'Score >= 80%', 'xp' => 200, 'reward_badge' => 'Quiz Master', 'reward_badge_color' => 'purple', 'frequency' => 'Repeatable', 'frequency_code' => 'repeatable', 'condition_rules' => [['field' => 'score', 'operator' => 'gte', 'value' => '80']], 'max_per_learner' => 10, 'cooldown_hours' => 24, 'times_triggered' => 2310, 'status' => 'Active', 'last_triggered' => '2026-09-15 18:41'],
            ['id' => 4, 'name' => 'Perfect Quiz Bonus', 'description' => 'Extra reward for perfect quiz score', 'trigger' => 'quiz.perfect', 'conditions' => null, 'xp' => 100, 'reward_badge' => 'Perfect Score', 'reward_badge_color' => 'amber', 'frequency' => 'Repeatable', 'frequency_code' => 'repeatable', 'condition_rules' => [], 'max_per_learner' => null, 'cooldown_hours' => 0, 'times_triggered' => 318, 'status' => 'Active', 'last_triggered' => '2026-09-15 16:20'],
            ['id' => 5, 'name' => 'Leadership Track Bonus', 'description' => 'Reward for completing leadership courses', 'trigger' => 'course.completed', 'conditions' => 'Course is Leadership Fundamentals', 'xp' => 500, 'reward_badge' => 'Knowledge Seeker', 'reward_badge_color' => 'violet', 'frequency' => 'Once per learner', 'frequency_code' => 'once', 'condition_rules' => [['field' => 'course', 'operator' => 'equals', 'value' => 'Leadership Fundamentals']], 'max_per_learner' => null, 'cooldown_hours' => 0, 'times_triggered' => 214, 'status' => 'Active', 'last_triggered' => '2026-09-14 11:07'],
            ['id' => 6, 'name' => 'Certificate Earned', 'description' => 'Award XP when a certificate is issued', 'trigger' => 'certificate.earned', 'conditions' => null, 'xp' => 300, 'reward_badge' => null, 'reward_badge_color' => null, 'frequency' => 'Once per learner per course', 'frequency_code' => 'once_per_course', 'condition_rules' => [], 'max_per_learner' => null, 'cooldown_hours' => 0, 'times_triggered' => 640, 'status' => 'Active', 'last_triggered' => '2026-09-16 05:12'],
            ['id' => 7, 'name' => 'Poll Participation', 'description' => 'Reward XP for participating in a poll', 'trigger' => 'poll.completed', 'conditions' => null, 'xp' => 50, 'reward_badge' => null, 'reward_badge_color' => null, 'frequency' => 'Once per learner', 'frequency_code' => 'once', 'condition_rules' => [], 'max_per_learner' => null, 'cooldown_hours' => 0, 'times_triggered' => 1120, 'status' => 'Active', 'last_triggered' => '2026-09-16 06:44'],
            ['id' => 8, 'name' => 'Streak Milestone', 'description' => 'Reward for consecutive learning days', 'trigger' => 'streak.day', 'conditions' => 'Consecutive days >= 7', 'xp' => 450, 'reward_badge' => 'Seven Day Streak', 'reward_badge_color' => 'green', 'frequency' => 'Once per achievement', 'frequency_code' => 'once_per_achievement', 'condition_rules' => [['field' => 'consecutive_days', 'operator' => 'gte', 'value' => '7']], 'max_per_learner' => null, 'cooldown_hours' => 0, 'times_triggered' => 87, 'status' => 'Disabled', 'last_triggered' => '2026-09-09 08:15'],
        ];
    }

    /** The abuse-protection frequency policies shown below the Reward Rules table. */
    public static function ruleFrequencyPolicies(): array
    {
        return [
            ['code' => 'once', 'description' => 'Once per learner', 'icon' => 'user', 'color' => 'blue'],
            ['code' => 'once_per_course', 'description' => 'Once per learner per course', 'icon' => 'book-open', 'color' => 'purple'],
            ['code' => 'once_per_day', 'description' => 'Once per day', 'icon' => 'calendar', 'color' => 'green'],
            ['code' => 'once_per_achievement', 'description' => 'Once per achievement', 'icon' => 'trophy', 'color' => 'amber'],
            ['code' => 'repeatable', 'description' => 'Repeatable', 'icon' => 'repeat-2', 'color' => 'cyan'],
            ['code' => 'cooldown / max_per_learner', 'description' => 'Optional cooldown hours and a lifetime cap per learner', 'icon' => 'clock', 'color' => 'pink'],
        ];
    }

    /**
     * Everything the Rule Builder modal needs, in one place: the friendly
     * event catalogue (with the helper text and natural-language phrase the
     * preview uses), condition fields with the value control and operators
     * that suit each one, reward types, frequency policies and badges.
     * Codes (course.completed, gte, once_per_course, ...) are the internal
     * values; admins only ever see the labels. The Challenge Builder reuses
     * the event catalogue (see challengeBuilderDefinition()).
     */
    public static function ruleBuilderDefinition(): array
    {
        $terminology = self::terminology();

        // Some mock rules reward badges that aren't in the mock badge
        // catalogue yet, so merge them in; otherwise editing those rules
        // would show an empty badge picker.
        $badgeNames = array_column(array_filter(self::badges(), static fn($b) => $b['status'] === 'Active'), 'name');
        foreach (self::rules() as $rule) {
            if ($rule['reward_badge']) {
                $badgeNames[] = $rule['reward_badge'];
            }
        }
        $badgeNames = array_values(array_unique($badgeNames));
        sort($badgeNames);

        $frequencyLimits = [
            'once' => ['max' => false, 'cooldown' => false],
            'once_per_course' => ['max' => true, 'cooldown' => false],
            'once_per_day' => ['max' => true, 'cooldown' => false],
            'once_per_achievement' => ['max' => true, 'cooldown' => false],
            'repeatable' => ['max' => true, 'cooldown' => true],
        ];
        $frequencies = [];
        foreach (self::ruleFrequencyPolicies() as $policy) {
            if (isset($frequencyLimits[$policy['code']])) {
                $frequencies[] = ['code' => $policy['code'], 'label' => $policy['description'], 'limits' => $frequencyLimits[$policy['code']]];
            }
        }

        return [
            'point_label' => $terminology['plural'],
            'events' => [
                ['code' => 'course.completed', 'label' => 'Course Completed', 'icon' => 'book-open', 'description' => 'Triggered when a learner completes a course.', 'phrase' => 'a learner completes a course'],
                ['code' => 'course.enrolled', 'label' => 'Course Enrolled', 'icon' => 'user-plus', 'description' => 'Triggered when a learner is enrolled in a course.', 'phrase' => 'a learner is enrolled in a course'],
                ['code' => 'learning_object.completed', 'label' => 'Learning Object Completed', 'icon' => 'file-check', 'description' => 'Triggered when a learner completes a learning object inside a course.', 'phrase' => 'a learner completes a learning object'],
                ['code' => 'quiz.passed', 'label' => 'Quiz Passed', 'icon' => 'badge-check', 'description' => 'Triggered when a learner successfully passes a quiz.', 'phrase' => 'a learner passes a quiz'],
                ['code' => 'quiz.perfect', 'label' => 'Perfect Quiz Score', 'icon' => 'target', 'description' => 'Triggered when a learner scores 100% on a quiz.', 'phrase' => 'a learner scores 100% on a quiz'],
                ['code' => 'test.completed', 'label' => 'Test Completed', 'icon' => 'clipboard-check', 'description' => 'Triggered when a learner finishes a course test, whether they pass or not.', 'phrase' => 'a learner completes a test'],
                ['code' => 'certificate.earned', 'label' => 'Certificate Earned', 'icon' => 'award', 'description' => 'Triggered when a learner earns a certificate.', 'phrase' => 'a learner earns a certificate'],
                ['code' => 'user.login', 'label' => 'User Login', 'icon' => 'log-in', 'description' => 'Triggered when a learner logs into the LMS.', 'phrase' => 'a learner logs into the LMS'],
                ['code' => 'poll.completed', 'label' => 'Poll Completed', 'icon' => 'vote', 'description' => 'Triggered when a learner answers a poll.', 'phrase' => 'a learner answers a poll'],
                ['code' => 'streak.day', 'label' => 'Learning Streak Day', 'icon' => 'flame', 'description' => 'Triggered on each day a learner records qualifying learning activity.', 'phrase' => 'a learner records a learning day'],
            ],
            // type: select | number | text. `noun` is how the preview names the field.
            'fields' => [
                ['key' => 'course', 'label' => 'Course', 'icon' => 'book-open', 'noun' => 'the course', 'type' => 'select', 'options' => self::courseOptions(), 'operators' => ['equals', 'not_equals']],
                ['key' => 'score', 'label' => 'Score', 'icon' => 'percent', 'noun' => 'the score', 'type' => 'number', 'unit' => '%', 'min' => 0, 'max' => 100, 'operators' => ['gte', 'gt', 'equals', 'lte', 'lt']],
                ['key' => 'attempt', 'label' => 'Attempt number', 'icon' => 'repeat', 'noun' => 'the attempt number', 'type' => 'number', 'min' => 1, 'operators' => ['equals', 'lte', 'lt', 'gte', 'gt']],
                ['key' => 'department', 'label' => 'Department', 'icon' => 'building-2', 'noun' => "the learner's department", 'type' => 'select', 'options' => ['Sales', 'Engineering', 'Customer Success', 'Human Resources', 'Finance', 'Operations'], 'operators' => ['equals', 'not_equals']],
                ['key' => 'user_status', 'label' => 'Learner status', 'icon' => 'user-check', 'noun' => "the learner's status", 'type' => 'select', 'options' => ['Active', 'New starter', 'Returning learner'], 'operators' => ['equals', 'not_equals']],
                ['key' => 'consecutive_days', 'label' => 'Consecutive days', 'icon' => 'flame', 'noun' => 'the streak', 'type' => 'number', 'unit' => 'days', 'min' => 1, 'operators' => ['gte', 'equals']],
                ['key' => 'course_title', 'label' => 'Course title', 'icon' => 'type', 'noun' => 'the course title', 'type' => 'text', 'operators' => ['contains', 'equals', 'not_equals']],
            ],
            // `phrase` is the preview wording ("the score is at least 80%").
            'operators' => [
                'equals' => ['label' => 'equals', 'phrase' => 'equals'],
                'not_equals' => ['label' => 'does not equal', 'phrase' => 'does not equal'],
                'gt' => ['label' => 'greater than', 'phrase' => 'is greater than'],
                'gte' => ['label' => 'greater than or equal', 'phrase' => 'is at least'],
                'lt' => ['label' => 'less than', 'phrase' => 'is less than'],
                'lte' => ['label' => 'less than or equal', 'phrase' => 'is at most'],
                'contains' => ['label' => 'contains', 'phrase' => 'contains'],
            ],
            'reward_types' => [
                ['code' => 'xp', 'label' => $terminology['plural'] . ' amount', 'icon' => 'star'],
                ['code' => 'badge', 'label' => 'Badge', 'icon' => 'trophy'],
            ],
            'frequencies' => $frequencies,
            'badges' => $badgeNames,
            'defaults' => [
                'name' => 'New reward rule',
                'event' => 'course.completed',
                'conditions' => [],
                'rewards' => [['type' => 'xp', 'amount' => 50]],
                'frequency' => 'once_per_course',
                'max_per_learner' => null,
                'cooldown_hours' => 0,
            ],
        ];
    }

    /** One mock rule in the shape the Rule Builder loads for Edit. */
    public static function ruleBuilderConfig(array $rule): array
    {
        $rewards = [['type' => 'xp', 'amount' => $rule['xp']]];
        if ($rule['reward_badge']) {
            $rewards[] = ['type' => 'badge', 'badge' => $rule['reward_badge']];
        }
        return [
            'name' => $rule['name'],
            'event' => $rule['trigger'],
            'conditions' => $rule['condition_rules'],
            'rewards' => $rewards,
            'frequency' => $rule['frequency_code'],
            'max_per_learner' => $rule['max_per_learner'],
            'cooldown_hours' => $rule['cooldown_hours'],
        ];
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

    /**
     * Admin Activity / Transactions ledger: transactions() (the approved
     * reference rows, newest first) followed by older, deterministically
     * generated history so search, filters, sorting and paging have data to
     * work on. Each row gains the learner's initials and department and a
     * reward_type (XP / Badge / Achievement) derived from the reward.
     */
    public static function transactionLedger(): array
    {
        $rows = self::transactions();
        $templates = [
            ['+500 XP', 500, 'Course Completed', 'Leadership Fundamentals completion bonus'],
            ['+150 XP', 150, 'Quiz Passed', 'High score quiz bonus'],
            ['+10 XP', 10, 'Daily Login', 'Daily login XP'],
            ['Badge: Seven Day Streak', null, 'Streak Milestone', 'Seven day streak reward'],
            ['+200 XP', 200, 'Certificate Issued', 'Certificate earned bonus'],
            ['Achievement: Pass 5 Assessments', null, 'Quiz Passed', 'Assessment milestone'],
            ['+300 XP', 300, 'Streak Milestone', 'Seven day streak reward'],
            ['Badge: Quiz Master', null, 'Quiz Passed', 'High score quiz bonus'],
            ['+50 XP', 50, 'Learning Object Completed', 'Learning object completion XP'],
            ['-100 XP', -100, 'Admin Adjustment', '(manual)'],
        ];
        $learners = self::learners();
        $time = strtotime('2026-09-10 17:20');
        for ($i = 0; $i < 32; $i++) {
            [$reward, $amount, $source, $rule] = $templates[($i * 7) % count($templates)];
            $learner = $learners[($i * 3 + 1) % count($learners)];
            $status = $amount !== null && $amount < 0 ? 'Reversed' : ($i % 9 === 4 ? 'Skipped' : 'Granted');
            $time -= 3600 * (13 + ($i * 5) % 29);
            $rows[] = [
                'learner' => $learner['name'], 'reward' => $reward, 'amount' => $amount, 'source' => $source, 'rule' => $rule,
                'tenant' => 'Default', 'status' => $status, 'at' => date('Y-m-d H:i', $time),
                'id' => count($rows) + 1,
                'evaluated_conditions' => ['Trigger matched: ' . $source, $rule === '(manual)' ? 'Manual adjustment by an administrator' : 'Rule "' . $rule . '" active', $status === 'Skipped' ? 'Frequency limit reached - not awarded' : 'No duplicate-award conflict'],
            ];
        }
        $byName = array_column($learners, null, 'name');
        foreach ($rows as &$row) {
            $learner = $byName[$row['learner']] ?? null;
            $row['initials'] = $learner['initials'] ?? strtoupper(substr($row['learner'], 0, 2));
            $row['department'] = $learner['department'] ?? '';
            $row['learner_id'] = $learner['id'] ?? null;
            $row['reward_type'] = $row['amount'] !== null ? 'XP' : (str_starts_with($row['reward'], 'Achievement') ? 'Achievement' : 'Badge');
        }
        unset($row);
        return $rows;
    }

    /**
     * The current learner's gamification event history (Phase 2 mock data,
     * shaped like the activity / reward ledger the backend will supply):
     * id (insert order), type, title, detail, xp awarded by the event
     * (null when it awarded none) and when it happened. Types: course,
     * quiz, poll, login, badge, achievement, level, challenge. The eight
     * latest events are hand-written; older history is generated
     * deterministically from the other mock sources.
     */
    private static function activityEvents(): array
    {
        $recent = [
            ['course', 'Course completed', 'Leadership Fundamentals', 500, '2026-09-19 09:14'],
            ['badge', 'Badge unlocked', 'Course Master', null, '2026-09-19 09:14'],
            ['challenge', 'Challenge progress', '7 Day Learning Streak · 7 / 7 days', null, '2026-09-18 20:00'],
            ['level', 'Level up!', 'You reached Level 4 — Expert', null, '2026-09-12 18:44'],
            ['achievement', 'Achievement unlocked', 'Pass 5 Assessments', 350, '2026-09-10 10:30'],
            ['quiz', 'Quiz passed', 'Product Essentials Sprint (96%)', 150, '2026-09-08 15:12'],
            ['poll', 'Poll participated', 'Which learning format do you enjoy most?', 25, '2026-09-08 11:08'],
            ['login', 'Daily login', 'Daily login reward', 10, '2026-09-08 08:03'],
            ['badge', 'Badge unlocked', 'Seven Day Streak', null, '2026-09-01 07:40'],
        ];
        // Older history: a repeating mix of event types, a few days apart.
        $courses = ['Data Protection Essentials', 'Cybersecurity Essentials', 'Anti-Money Laundering', 'Workplace Safety', 'Customer Care Basics', 'Onboarding Journey'];
        $quizzes = ['Phishing Spotter', 'Data Privacy Myths', 'Leadership Styles', 'Onboarding Trivia'];
        $polls = ['How do you prefer to learn?', 'Did the compliance refresh feel relevant to your role?', 'How many gamification quizzes have you enjoyed so far?'];
        $badges = ['First Steps', 'Quiz Champion', 'Perfect Score'];
        $achievements = ['Complete Your First Course', 'Earn 5 Badges', 'Maintain a 7-Day Streak'];
        $pattern = ['course', 'login', 'quiz', 'login', 'poll', 'badge', 'course', 'challenge', 'login', 'achievement', 'quiz', 'level'];
        $older = [];
        $time = strtotime('2026-08-28 14:15');
        for ($i = 0; count($recent) + count($older) < 56; $i++) {
            $type = $pattern[$i % count($pattern)];
            $n = intdiv($i, count($pattern));
            $older[] = match ($type) {
                'course' => ['course', 'Course completed', $courses[($i / 6 + $n) % count($courses)], [250, 300, 200][$n % 3], date('Y-m-d H:i', $time)],
                'login' => ['login', 'Daily login', 'Daily login reward', 10, date('Y-m-d H:i', $time)],
                'quiz' => ['quiz', 'Quiz passed', $quizzes[($i + $n) % count($quizzes)] . ' (' . [80, 90, 100, 85][$i % 4] . '%)', [100, 150, 90, 60][($i + $n) % 4], date('Y-m-d H:i', $time)],
                'poll' => ['poll', 'Poll participated', $polls[$n % count($polls)], 25, date('Y-m-d H:i', $time)],
                'badge' => ['badge', 'Badge unlocked', $badges[$n % count($badges)], null, date('Y-m-d H:i', $time)],
                'challenge' => ['challenge', $n % 2 ? 'Challenge joined' : 'Challenge completed', $n % 2 ? 'Learning Explorer' : 'Q2 Compliance Sprint', $n % 2 ? null : 350, date('Y-m-d H:i', $time)],
                'achievement' => ['achievement', 'Achievement unlocked', $achievements[$n % count($achievements)], [100, 400, 300][$n % 3], date('Y-m-d H:i', $time)],
                'level' => ['level', 'Level up!', 'You reached Level ' . max(1, 3 - $n) . ' — ' . ['Practitioner', 'Explorer', 'Beginner'][$n % 3], null, date('Y-m-d H:i', $time)],
            };
            $time -= 3600 * (29 + ($i * 7) % 41);
        }
        // Ids follow insert order (oldest first).
        $rows = array_reverse(array_merge($recent, $older));
        $events = [];
        foreach ($rows as $i => [$type, $title, $detail, $xp, $at]) {
            $events[] = ['id' => $i + 1, 'type' => $type, 'title' => $title, 'detail' => $detail, 'xp' => $xp, 'at' => $at];
        }
        return $events;
    }

    /** Learner Activity filters: key => [label, the event types it shows ('xp' = any event that awarded XP)]. */
    const ACTIVITY_FILTERS = [
        'all' => ['All', null], 'xp' => ['XP', 'xp'], 'badges' => ['Badges', ['badge']], 'achievements' => ['Achievements', ['achievement']],
        'levels' => ['Levels', ['level']], 'challenges' => ['Challenges', ['challenge']], 'quizzes' => ['Quizzes', ['quiz']], 'polls' => ['Polls', ['poll']],
    ];
    const ACTIVITY_PAGE_SIZE = 10;
    const ACTIVITY_MAX_LIMIT = 500;

    /**
     * The learner Activity page, filtered, searched and paged here (server
     * side). Newest first, ties broken by id (created_at DESC, id DESC).
     * $query: filter (see ACTIVITY_FILTERS - by event type, never by text),
     * q (search in the title and the course / badge / achievement /
     * challenge / quiz / poll name) and limit (how many rows are loaded:
     * a multiple of the page size, raised by "Load more").
     */
    public static function learnerActivity(array $query = [], ?array $events = null): array
    {
        $events ??= self::activityEvents();
        usort($events, static fn($a, $b) => [$b['at'], $b['id']] <=> [$a['at'], $a['id']]);
        $filter = isset(self::ACTIVITY_FILTERS[$query['filter'] ?? '']) ? $query['filter'] : 'all';
        $types = self::ACTIVITY_FILTERS[$filter][1];
        $search = trim(mb_substr((string)($query['q'] ?? ''), 0, 100));
        $limit = (int)($query['limit'] ?? self::ACTIVITY_PAGE_SIZE);
        $limit = max(self::ACTIVITY_PAGE_SIZE, min(self::ACTIVITY_MAX_LIMIT, (int)ceil($limit / self::ACTIVITY_PAGE_SIZE) * self::ACTIVITY_PAGE_SIZE));

        $matches = array_values(array_filter($events, static function ($e) use ($types, $search) {
            if ($types === 'xp' && !($e['xp'] > 0)) {
                return false;
            }
            if (is_array($types) && !in_array($e['type'], $types, true)) {
                return false;
            }
            return $search === '' || mb_stripos($e['title'] . ' ' . $e['detail'], $search) !== false;
        }));

        $icons = [
            'course' => ['book-open', 'green'], 'quiz' => ['circle-help', 'cyan'], 'poll' => ['chart-no-axes-column', 'violet'],
            'login' => ['zap', 'green'], 'badge' => ['medal', 'purple'], 'achievement' => ['trophy', 'orange'],
            'level' => ['crown', 'yellow'], 'challenge' => ['flag', 'blue'],
        ];
        $rows = [];
        foreach (array_slice($matches, 0, $limit) as $e) {
            $ts = strtotime($e['at']);
            [$icon, $tone] = $icons[$e['type']] ?? ['sparkles', 'slate'];
            $rows[] = [
                'id' => $e['id'], 'type' => $e['type'], 'icon' => $icon, 'tone' => $tone,
                'title' => $e['title'], 'detail' => $e['detail'],
                'xp_label' => $e['xp'] > 0 ? '+' . self::formatXp((int)$e['xp']) : null,
                'iso' => date('c', $ts), 'date_label' => date('M j, Y', $ts), 'time_label' => date('g:i A', $ts),
            ];
        }
        return [
            'filters' => array_map(static fn($f) => $f[0], self::ACTIVITY_FILTERS),
            'filter' => $filter,
            'search' => $search,
            'rows' => $rows,
            'total' => count($matches),
            'allTotal' => count($events),
            'limit' => $limit,
            'nextLimit' => count($matches) > $limit ? $limit + self::ACTIVITY_PAGE_SIZE : null,
        ];
    }

    /**
     * Recent activity for the Hub, in the Hub's row shape: kind (reward
     * events count as 'xp'), a title and detail. Same events as the
     * Activity page, newest first.
     */
    public static function activity(): array
    {
        $events = self::activityEvents();
        usort($events, static fn($a, $b) => [$b['at'], $b['id']] <=> [$a['at'], $a['id']]);
        $rewards = ['course', 'quiz', 'poll', 'login'];
        return array_map(static function ($e) use ($rewards) {
            $reward = in_array($e['type'], $rewards, true);
            return [
                'id' => $e['id'],
                'kind' => $reward ? 'xp' : $e['type'],
                'title' => $reward ? '+' . self::formatXp((int)$e['xp']) : $e['title'],
                'detail' => $reward ? ($e['type'] === 'login' ? $e['title'] : $e['title'] . ': ' . $e['detail']) : $e['detail'],
                'xp' => $e['xp'],
                'at' => $e['at'],
            ];
        }, $events);
    }

    public static function leaderboard(): array
    {
        return self::learners();
    }

    /** Learner Leaderboard filters: period => [label, learner XP field]. */
    const LEADERBOARD_PERIODS = ['all' => ['All time', 'xp'], 'month' => ['This month', 'xp_month'], 'week' => ['This week', 'xp_week']];
    const LEADERBOARD_PER_PAGE = 10;

    /**
     * The learner Leaderboard, filtered, ranked and paged here (server side)
     * so the page only renders the rows it shows. $query: period (all /
     * month / week), scope (global / department - the viewer's own
     * department), q (learner name search) and page. Invalid values fall
     * back to the defaults.
     *
     * Ranks come from the period + scope board (competition ranking: equal
     * XP shares a rank); the search only narrows the rows, so a learner keeps
     * their real rank. The viewer is matched by id; when they are on the
     * board but not on the current page (and no search is active) their row
     * is returned as `pinned`. The admin leaderboard settings apply: hidden
     * department column, anonymized names (except the viewer's own).
     */
    public static function learnerLeaderboard(array $query = [], ?int $viewerId = null, ?array $learners = null): array
    {
        $viewerId ??= self::CURRENT_LEARNER_ID;
        $config = self::leaderboardConfig();
        $learners ??= self::leaderboard();
        $period = isset(self::LEADERBOARD_PERIODS[$query['period'] ?? '']) ? $query['period'] : 'all';
        $field = self::LEADERBOARD_PERIODS[$period][1];
        $viewer = null;
        foreach ($learners as $l) {
            if ((int)$l['id'] === $viewerId) {
                $viewer = $l;
            }
        }
        $scopes = ['global' => 'Global'];
        if ($viewer && $config['show_department'] && $viewer['department'] !== '') {
            $scopes['department'] = 'My department';
        }
        $scope = isset($scopes[$query['scope'] ?? '']) ? $query['scope'] : 'global';
        $search = trim(mb_substr((string)($query['q'] ?? ''), 0, 100));

        $board = array_values(array_filter($learners, static fn($l) => $scope === 'global' || $l['department'] === $viewer['department']));
        usort($board, static fn($a, $b) => [$b[$field], $a['name']] <=> [$a[$field], $b['name']]);
        $rows = [];
        foreach ($board as $i => $l) {
            $xp = (int)$l[$field];
            $rank = $i > 0 && $xp === $rows[$i - 1]['xp'] ? $rows[$i - 1]['rank'] : $i + 1;
            $isYou = (int)$l['id'] === $viewerId;
            $parts = preg_split('/\s+/', trim($l['name']));
            $streak = (int)$l['streak'];
            $rows[] = [
                'id' => (int)$l['id'],
                'rank' => $rank,
                'name' => $config['anonymize'] && !$isYou ? mb_substr($parts[0], 0, 1) . '. ' . mb_substr(end($parts), 0, 1) . '.' : $l['name'],
                'search_name' => $l['name'],
                'initials' => $l['initials'],
                'avatar' => $l['avatar'] ?? null,
                'department' => $l['department'],
                'level' => (int)$l['level']['number'],
                'xp' => $xp,
                'xp_label' => self::formatXp($xp),
                'badges' => (int)$l['badges'],
                'streak' => $streak,
                'streak_label' => $streak . ($streak === 1 ? ' day' : ' days'),
                'is_you' => $isYou,
            ];
        }

        $matches = $search === '' ? $rows : array_values(array_filter($rows, static fn($r) => mb_stripos($r['search_name'], $search) !== false));
        $total = count($matches);
        $perPage = self::LEADERBOARD_PER_PAGE;
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min($pages, max(1, (int)($query['page'] ?? 1)));
        $pageRows = array_slice($matches, ($page - 1) * $perPage, $perPage);
        $you = null;
        foreach ($rows as $r) {
            if ($r['is_you']) {
                $you = $r;
            }
        }
        $onPage = in_array(true, array_column($pageRows, 'is_you'), true);

        return [
            'period' => $period,
            'periods' => array_map(static fn($p) => $p[0], self::LEADERBOARD_PERIODS),
            'scope' => $scope,
            'scopes' => $scopes,
            'search' => $search,
            'rows' => $pageRows,
            'pinned' => $you && !$onPage && $search === '' ? $you : null,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'from' => $total ? ($page - 1) * $perPage + 1 : 0,
            'to' => ($page - 1) * $perPage + count($pageRows),
            'showDepartment' => (bool)$config['show_department'],
            'departmentName' => $viewer['department'] ?? null,
        ];
    }

    /**
     * Admin Leaderboards page: the standings preview (124 mock learners,
     * ranked by XP). The first ten match the approved reference; the rest
     * are generated deterministically. Levels come from levelForXp() so they
     * agree with the level ladder. The learner screens keep leaderboard().
     */
    public static function leaderboardStandings(): array
    {
        $top = [
            ['Sarah Johnson', 'Risk & Compliance', 12450, 19, 24],
            ['Michael Lee', 'Technology', 11820, 17, 12],
            ['David Cole', 'Operations', 10750, 16, 9],
            ['Priya Nair', 'Retail Banking', 9320, 14, 18],
            ['Tunde Bakare', 'Customer Care', 8710, 13, 6],
            ['Elena García', 'Operations', 8140, 12, 4],
            ['James O\'Neill', 'Technology', 7460, 12, 11],
            ['Amara Okafor', 'Retail Banking', 6980, 11, 3],
            ['Chen Wei', 'Risk & Compliance', 6120, 10, 7],
            ['Fatima Zahra', 'Customer Care', 5240, 10, 2],
        ];
        $first = ['Adaeze', 'Ben', 'Carla', 'Daniel', 'Efe', 'Fiona', 'George', 'Hannah', 'Ibrahim', 'Julia', 'Kwame', 'Laura', 'Mohammed', 'Nina', 'Oscar', 'Paula', 'Rafael', 'Sofia', 'Tomás', 'Uche', 'Victoria', 'Wale', 'Yasmin', 'Zoe'];
        $last = ['Adeyemi', 'Brown', 'Costa', 'Dubois', 'Eze', 'Fernandes', 'Gupta', 'Hughes', 'Ibe', 'Jensen', 'Khan', 'Lopez', 'Mensah', 'Novak', 'Obi', 'Patel', 'Quinn', 'Rossi', 'Silva', 'Taylor', 'Usman', 'Vargas', 'Walker'];
        $departments = self::leaderboardDepartments();
        for ($i = 0; count($top) < 124; $i++) {
            $top[] = [
                $first[$i % count($first)] . ' ' . $last[($i * 5 + 3) % count($last)],
                $departments[($i * 3 + 1) % count($departments)],
                5100 - $i * 40 - ($i * 7) % 25,
                max(1, 9 - intdiv($i, 14)),
                ($i * 7) % 17,
            ];
        }
        $rows = [];
        foreach ($top as $i => [$name, $department, $xp, $badges, $streak]) {
            $parts = preg_split('/\s+/', $name);
            $initials = strtoupper(mb_substr($parts[0], 0, 1) . mb_substr(end($parts), 0, 1));
            $rows[] = [
                'rank' => $i + 1, 'name' => $name, 'initials' => $initials,
                'anonymous' => mb_substr($parts[0], 0, 1) . '. ' . mb_substr(end($parts), 0, 1) . '.',
                'department' => $department, 'level' => self::levelForXp($xp)['number'],
                'xp' => $xp, 'badges' => $badges, 'streak' => $streak,
            ];
        }
        return $rows;
    }

    public static function leaderboardDepartments(): array
    {
        return ['Risk & Compliance', 'Technology', 'Operations', 'Retail Banking', 'Customer Care'];
    }

    /** Leaderboard configuration (defaults) and the option lists for its selects. */
    public static function leaderboardConfig(): array
    {
        return [
            'enabled' => true,
            'show_department' => true,
            'anonymize' => false,
            'period' => 'all_time',
            'scope' => 'global',
            'periods' => ['all_time' => 'All Time', 'this_month' => 'This Month', 'last_30_days' => 'Last 30 Days', 'this_quarter' => 'This Quarter', 'this_year' => 'This Year'],
            'scopes' => ['global' => 'Global', 'department' => 'Department', 'org_unit' => 'Organizational Unit'],
        ];
    }

    public static function streakWeek(): array
    {
        // true = qualifying activity logged that day, most recent day last.
        return [true, true, true, true, true, true, true];
    }

    /** Poll types: stored code => admin / learner label. */
    const POLL_TYPES = ['single_choice' => 'Single choice', 'multiple_choice' => 'Multiple answers', 'rating_scale' => 'Rating scale'];
    const POLL_RATING_MAX = 5;

    /**
     * The one poll source for the admin catalog and the learner Polls page
     * (Phase 2 mock data, shaped as the backend will supply it).
     *
     * - type: single_choice / multiple_choice / rating_scale. Legacy rows may
     *   have no type - see pollType().
     * - Choice polls: options => [label => votes]. participants = learners
     *   who responded (for multiple_choice it differs from the vote total,
     *   since one response can pick several options; max_selections caps a
     *   response, null = no cap).
     * - Rating polls: rating => min / max / low_label / high_label / counts
     *   (responses per score). No options are stored.
     * - my_vote: the current learner's response (null = not voted): option
     *   indexes for choice polls, the score for rating polls. It is already
     *   included in the counts.
     */
    private static function pollDefinitions(): array
    {
        return [
            ['id' => 1, 'question' => 'Which topic should we add to the Q4 curriculum?', 'description' => 'Your vote shapes next quarter\'s course catalogue.', 'type' => 'single_choice',
                'status' => 'Active', 'xp_reward' => 50, 'start_date' => '2026-09-10', 'end_date' => '2026-09-30', 'anonymous' => false, 'show_results' => false,
                'options' => ['Generative AI at work' => 410, 'Advanced Excel modelling' => 230, 'Conflict resolution' => 170, 'Fraud detection patterns' => 190], 'my_vote' => null],
            ['id' => 2, 'question' => 'Which learning format do you enjoy most?', 'description' => 'Help us plan next quarter\'s content mix.', 'type' => 'single_choice',
                'status' => 'Active', 'xp_reward' => 25, 'start_date' => '2026-09-15', 'end_date' => '2026-10-02', 'anonymous' => false, 'show_results' => true,
                'options' => ['Short video lessons' => 128, 'Interactive scenarios' => 96, 'Live classroom sessions' => 54, 'Written guides & articles' => 41], 'my_vote' => null],
            ['id' => 3, 'question' => 'How do you prefer to learn?', 'description' => 'Helps us balance video, reading and live sessions.', 'type' => 'multiple_choice', 'max_selections' => 2,
                'status' => 'Active', 'xp_reward' => 50, 'start_date' => '2026-09-01', 'end_date' => '2026-10-12', 'anonymous' => false, 'show_results' => true,
                'options' => ['Short videos' => 358, 'Written guides' => 140, 'Live workshops' => 204], 'participants' => 486, 'my_vote' => null],
            ['id' => 4, 'question' => 'How would you rate the relevance of the latest compliance training?', 'description' => 'Share your experience to help us improve future training.', 'type' => 'rating_scale',
                'status' => 'Active', 'xp_reward' => 25, 'start_date' => '2026-09-14', 'end_date' => '2026-10-05', 'anonymous' => true, 'show_results' => true,
                'rating' => ['min' => 1, 'max' => 5, 'low_label' => 'Very poor', 'high_label' => 'Excellent', 'counts' => [1 => 3, 2 => 7, 3 => 21, 4 => 46, 5 => 54]], 'my_vote' => null],
            ['id' => 9, 'question' => 'Should we run more lunchtime live sessions?', 'description' => 'Short, optional sessions over lunch.', 'type' => 'single_choice',
                'status' => 'Active', 'xp_reward' => 20, 'start_date' => '2026-09-18', 'end_date' => '2026-10-08', 'anonymous' => false, 'show_results' => true,
                'options' => ['Yes, weekly' => 88, 'Now and then' => 41, 'No thanks' => 17], 'my_vote' => [0]],
            ['id' => 5, 'question' => 'Did the compliance refresh feel relevant to your role?', 'description' => 'Closed — results published to programme owners.', 'type' => 'single_choice',
                'status' => 'Completed', 'xp_reward' => 50, 'start_date' => '2026-08-01', 'end_date' => '2026-09-01', 'anonymous' => true, 'show_results' => true,
                'options' => ['Very relevant' => 286, 'Somewhat relevant' => 175, 'Not relevant' => 40], 'my_vote' => [0]],
            // Legacy rows (no stored type): mapped by pollType().
            ['id' => 6, 'question' => 'How many gamification quizzes have you enjoyed so far?', 'description' => '',
                'status' => 'Closed', 'xp_reward' => 15, 'start_date' => '2026-07-15', 'end_date' => '2026-08-15', 'anonymous' => true, 'multiple' => false, 'show_results' => true,
                'options' => ['None yet' => 40, '1-3' => 152, '4+' => 61], 'my_vote' => [1]],
            ['id' => 7, 'question' => 'Which badge are you most proud of?', 'description' => 'Closed poll from last month.',
                'status' => 'Closed', 'xp_reward' => 10, 'start_date' => '2026-08-20', 'end_date' => '2026-09-10', 'anonymous' => false, 'multiple' => true, 'show_results' => false,
                'options' => ['Course Master' => 61, 'Seven Day Streak' => 74, 'Learning Explorer' => 22], 'participants' => 120, 'my_vote' => null],
            ['id' => 8, 'question' => 'Which skills should the 2027 academy focus on?', 'description' => 'Opens next month — pick up to three.', 'type' => 'multiple_choice', 'max_selections' => 3,
                'status' => 'Scheduled', 'xp_reward' => 30, 'start_date' => '2026-10-05', 'end_date' => '2026-10-31', 'anonymous' => false, 'show_results' => true,
                'options' => ['Data literacy' => 0, 'Customer empathy' => 0, 'Leadership' => 0, 'Automation' => 0], 'participants' => 0, 'my_vote' => null],
        ];
    }

    /**
     * A poll's type. Legacy rows stored no type, only the old "Allow
     * multiple selections" flag: multiple => multiple_choice, otherwise
     * single_choice. Unknown values also fall back to single_choice.
     */
    public static function pollType(array $poll): string
    {
        $type = $poll['type'] ?? null;
        if (isset(self::POLL_TYPES[$type])) {
            return $type;
        }
        return !empty($poll['multiple']) ? 'multiple_choice' : 'single_choice';
    }

    /** Learners who responded to a poll. */
    public static function pollParticipants(array $poll): int
    {
        return match (self::pollType($poll)) {
            'rating_scale' => array_sum($poll['rating']['counts']),
            'multiple_choice' => (int)($poll['participants'] ?? array_sum($poll['options'])),
            default => array_sum($poll['options']),
        };
    }

    /**
     * Poll results, one calculation for every screen:
     * - single_choice: each option's share of the responses;
     * - multiple_choice: the share of participants who picked the option
     *   (one response can pick several, so the shares can total over 100%);
     * - rating_scale: the share of responses per score, highest first, plus
     *   the average score.
     * Returns rows of [label, votes, pct] (+ score for ratings), the
     * participant count and, for ratings, the average (null when empty).
     */
    public static function pollResults(array $poll): array
    {
        $type = self::pollType($poll);
        $participants = self::pollParticipants($poll);
        $pct = static fn(int $votes): int => $participants ? (int)round($votes / $participants * 100) : 0;
        $rows = [];
        $average = null;
        if ($type === 'rating_scale') {
            $sum = 0;
            for ($score = $poll['rating']['max']; $score >= $poll['rating']['min']; $score--) {
                $votes = (int)($poll['rating']['counts'][$score] ?? 0);
                $sum += $score * $votes;
                $rows[] = ['label' => $score . ($score === 1 ? ' star' : ' stars'), 'score' => $score, 'votes' => $votes, 'pct' => $pct($votes)];
            }
            $average = $participants ? round($sum / $participants, 1) : null;
        } else {
            foreach ($poll['options'] as $label => $votes) {
                $rows[] = ['label' => (string)$label, 'votes' => (int)$votes, 'pct' => $pct((int)$votes)];
            }
        }
        return ['type' => $type, 'rows' => $rows, 'participants' => $participants, 'average' => $average];
    }

    /**
     * Admin Polls page: the poll catalog. Each row carries its normalized
     * type and settings (what Edit loads), its options (choice polls) or
     * rating config, and results from pollResults(). `votes` is the number
     * of participants.
     */
    public static function pollCatalog(): array
    {
        $catalog = [];
        foreach (self::pollDefinitions() as $poll) {
            $type = self::pollType($poll);
            $results = self::pollResults($poll);
            $catalog[] = [
                'id' => $poll['id'], 'question' => $poll['question'], 'description' => $poll['description'],
                'type' => $type, 'type_label' => self::POLL_TYPES[$type], 'status' => $poll['status'],
                'xp_reward' => $poll['xp_reward'], 'start_date' => $poll['start_date'], 'end_date' => $poll['end_date'],
                'anonymous' => $poll['anonymous'], 'show_results' => $poll['show_results'],
                'max_selections' => $type === 'multiple_choice' ? ($poll['max_selections'] ?? null) : null,
                'options' => $type === 'rating_scale' ? [] : array_map(static fn($label) => ['label' => (string)$label], array_keys($poll['options'])),
                'rating' => $type === 'rating_scale' ? array_diff_key($poll['rating'], ['counts' => 1]) : null,
                'votes' => $results['participants'], 'results' => $results['rows'], 'average' => $results['average'],
            ];
        }
        return $catalog;
    }

    /**
     * The learner Polls page: one view model per poll (active, upcoming or
     * closed - from the status the admin sets), with the learner's own vote
     * and display strings formatted here. Results are only included when
     * the poll shows them to learners; `tally` (raw counts) lets the page
     * add the learner's vote after submitting.
     */
    public static function learnerPolls(): array
    {
        $icons = ['single_choice' => ['circle-dot', 'blue'], 'multiple_choice' => ['list-checks', 'green'], 'rating_scale' => ['star', 'amber']];
        $date = static fn(string $d): string => date('j M Y', strtotime($d));
        $items = [];
        foreach (self::pollDefinitions() as $poll) {
            $type = self::pollType($poll);
            $state = $poll['status'] === 'Active' ? 'active' : ($poll['status'] === 'Scheduled' ? 'upcoming' : 'closed');
            $participants = self::pollParticipants($poll);
            $max = $type === 'multiple_choice' && !empty($poll['max_selections']) ? (int)$poll['max_selections'] : null;
            $results = $poll['show_results'] ? self::pollResults($poll) : null;
            $items[] = [
                'id' => $poll['id'],
                'question' => $poll['question'],
                'description' => $poll['description'],
                'type' => $type,
                'type_label' => self::POLL_TYPES[$type],
                'icon' => $state === 'closed' ? 'chart-pie' : $icons[$type][0],
                'tone' => $state === 'closed' ? 'violet' : $icons[$type][1],
                'state' => $state,
                'xp_reward' => (int)$poll['xp_reward'],
                'reward_label' => '+' . self::formatXp((int)$poll['xp_reward']),
                'start_date' => $poll['start_date'],
                'end_date' => $poll['end_date'],
                'date_label' => ['active' => 'Closes ', 'upcoming' => 'Opens ', 'closed' => 'Closed '][$state] . $date($state === 'upcoming' ? $poll['start_date'] : $poll['end_date']),
                'participants' => $participants,
                'anonymous' => (bool)$poll['anonymous'],
                'show_results' => (bool)$poll['show_results'],
                'options' => $type === 'rating_scale' ? [] : array_map('strval', array_keys($poll['options'])),
                'max_selections' => $max,
                'hint' => match ($type) {
                    'single_choice' => 'Select one option.',
                    'multiple_choice' => $max ? 'Select up to ' . $max . '.' : 'Select all that apply.',
                    'rating_scale' => 'Rate from ' . $poll['rating']['min'] . ' to ' . $poll['rating']['max'] . '.',
                },
                'rating' => $type === 'rating_scale' ? array_diff_key($poll['rating'], ['counts' => 1]) : null,
                'my_vote' => $poll['my_vote'],
                'results' => $results,
                'tally' => $poll['show_results'] ? ($type === 'rating_scale' ? $poll['rating']['counts'] : array_values($poll['options'])) : null,
            ];
        }
        return ['polls' => $items];
    }

    public static function pollStatuses(): array
    {
        return ['Active', 'Completed', 'Closed', 'Scheduled'];
    }

    /** Toolbar option lists for the Polls page (values are internal codes). */
    public static function pollFilters(): array
    {
        return [
            'periods' => ['' => 'All time', 'active_now' => 'Active now', 'last_30' => 'Last 30 days', 'last_90' => 'Last 90 days', 'this_year' => 'This year'],
            'sorts' => ['newest' => 'Newest', 'oldest' => 'Oldest', 'votes' => 'Most responses', 'reward' => 'Highest reward', 'status' => 'Status'],
        ];
    }

    /**
     * Hand-written questions for the first gamification quizzes (the other
     * catalog quizzes are built from quizQuestionBank()).
     */
    private static function quizQuestionSets(): array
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

    /** Unique learners across all gamification quizzes (mock). */
    const QUIZ_PARTICIPANTS = 1428;

    /**
     * Admin Quizzes page: the quiz catalog with question count, pass score,
     * allowed attempts, time limit (minutes, null = unlimited), rewards,
     * participation, status, availability window (start / end date) and
     * the structured questions (see quizQuestions()). The learner Quizzes
     * page reads the same catalog (learnerQuizzes()).
     */
    public static function quizCatalog(): array
    {
        $rows = [
            ['Phishing Spotter', 'A five-question refresher on recognising phishing attempts.', 5, 80, 3, 5, 250, 100, 214, 78, 'Active', '2026-09-20', '2026-09-20', '2026-09-30'],
            ['Data Protection Quick Check', 'Three questions on handling personal data correctly.', 3, 70, 2, 3, 150, 50, 189, 82, 'Active', '2026-09-14', '2026-09-14', '2026-10-10'],
            ['Product Essentials Sprint', 'Five quick questions on our core product areas.', 5, 70, 2, 4, 100, 50, 142, 76, 'Active', '2026-09-05', '2026-09-05', '2026-10-20'],
            ['Onboarding Trivia', 'A light welcome quiz for new starters.', 3, 60, 1, 3, 60, 30, 89, 82, 'Active', '2026-08-28', '2026-08-28', '2026-10-31'],
            ['Compliance Refresher', 'Key policy and compliance knowledge.', 4, 75, 3, 5, 80, 40, 96, 74, 'Scheduled', '2026-08-20', '2026-10-05', '2026-11-05'],
            ['Security Awareness Basics', 'Test your knowledge on staying secure.', 5, 80, 1, 5, 120, 60, 0, 0, 'Closed', '2026-08-12', '2026-08-12', '2026-09-12'],
            ['Customer Service Scenarios', 'Choose the best response in five customer situations.', 5, 70, 3, null, 120, 0, 176, 80, 'Active', '2026-07-30', '2026-07-30', '2026-12-31'],
            ['AML Red Flags', 'Spot the warning signs of money laundering.', 4, 80, 2, 4, 150, 50, 131, 71, 'Active', '2026-07-18', '2026-07-18', '2026-10-18'],
            ['Leadership Styles', 'Which leadership approach fits each situation?', 4, 60, 3, 5, 90, 40, 118, 84, 'Active', '2026-07-02', '2026-07-02', '2026-10-02'],
            ['Data Privacy Myths', 'True or false: common data privacy misconceptions.', 6, 70, 2, 6, 100, 50, 157, 79, 'Active', '2026-06-20', '2026-06-20', '2026-10-25'],
            ['Workplace Safety Warm-up', 'Questions are still being written.', 3, 70, 2, 3, 60, 30, 0, 0, 'Draft', '2026-05-30', '2026-05-30', '2026-07-30'],
            ['Q2 Product Launch Quiz', 'Test what you learned at the Q2 launch.', 5, 70, 1, 5, 120, 60, 98, 77, 'Closed', '2026-04-15', '2026-04-15', '2026-05-15'],
        ];
        $catalog = [];
        foreach ($rows as $i => [$title, $description, $questionCount, $pass, $attempts, $time, $xp, $perfect, $participants, $average, $status, $created, $start, $end]) {
            $questions = self::quizQuestions($title);
            $catalog[] = [
                'id' => $i + 1, 'title' => $title, 'description' => $description,
                'question_count' => $questions ? count($questions) : $questionCount, 'questions' => $questions,
                'pass_score' => $pass, 'attempts_allowed' => $attempts, 'time_limit' => $time,
                'xp_reward' => $xp, 'perfect_bonus' => $perfect,
                'participants' => $participants, 'average_score' => $average,
                'status' => $status, 'created_at' => $created,
                'start_date' => $start, 'end_date' => $end, 'category' => null,
                'badge' => '', 'leaderboard' => $status !== 'Draft',
            ];
        }
        return $catalog;
    }

    /**
     * Mock question banks for the admin quiz catalog, keyed by quiz title.
     * Each question is [prompt, options] with the correct option listed
     * first; quizQuestions() rotates the options so the answer moves around.
     * Quizzes that also exist in quizQuestionSets() reuse those questions.
     */
    private static function quizQuestionBank(): array
    {
        return [
            'Phishing Spotter' => [
                ['What is the most common sign of a phishing email?', ['An urgent request to act immediately', 'A message from a colleague', 'A company newsletter', 'A calendar invite']],
                ['What should you do with a suspicious link?', ['Hover to check the address before clicking', 'Click it to see where it goes', 'Forward it to colleagues', 'Reply asking if it is safe']],
                ['Where should you report a suspected phishing email?', ['The IT security team', 'Your manager only', 'The sender', 'Nobody']],
                ['Which sender address is most suspicious?', ['support@yourbank-secure-login.com', 'support@yourbank.com', 'it@company.com', 'hr@company.com']],
                ['A caller asks for your password to "fix an issue". What do you do?', ['Refuse and report the call', 'Share it if they sound official', 'Share only part of it', 'Email it instead']],
            ],
            'Data Protection Quick Check' => [
                ['Which of these is personal data?', ['An employee\'s home address', 'A product price list', 'The office opening hours', 'A public press release']],
                ['How should you send a file containing customer data?', ['Through an approved encrypted channel', 'From your personal email', 'On a USB stick in the post', 'Via a public file-sharing link']],
                ['You sent personal data to the wrong person. What now?', ['Report it to the data protection team straight away', 'Ignore it', 'Ask them to delete it and tell no one', 'Wait to see if they complain']],
            ],
            'Compliance Refresher' => [
                ['How often must mandatory compliance training be completed?', ['Every year', 'Once only', 'Every five years', 'Only when promoted']],
                ['Who should you contact about a potential conflict of interest?', ['Your compliance officer', 'A friend', 'Nobody', 'The customer']],
                ['Can you accept a gift from a supplier during a tender?', ['No', 'Yes, if it is small', 'Yes, if nobody sees', 'Only cash gifts']],
                ['Where can you find the company\'s code of conduct?', ['On the intranet policy page', 'Only from HR on request', 'It is not written down']],
            ],
            'Security Awareness Basics' => [
                ['What makes a strong password?', ['A long passphrase with mixed characters', 'Your pet\'s name', 'The same password everywhere', '12345678']],
                ['What should you do when leaving your desk?', ['Lock your screen', 'Leave it open', 'Turn off the monitor only', 'Nothing']],
                ['What is multi-factor authentication?', ['A second check in addition to your password', 'Using two passwords', 'A longer password', 'A password manager']],
                ['Public Wi-Fi is safest when you…', ['Use the company VPN', 'Turn off your firewall', 'Share your hotspot', 'Disable updates']],
                ['Which of these should you never plug into your laptop?', ['An unknown USB stick found in the car park', 'Your company-issued mouse', 'Your charger', 'An approved headset']],
            ],
            'Customer Service Scenarios' => [
                ['A customer is upset about a delay. What do you do first?', ['Acknowledge their frustration', 'Explain it is not your fault', 'Transfer the call', 'Offer a refund immediately']],
                ['A customer asks something you don\'t know. What do you do?', ['Say you will find out and follow up', 'Guess', 'Say it is not possible', 'End the call']],
                ['What is the best way to close a support conversation?', ['Confirm the issue is resolved', 'Hang up quickly', 'Ask them to call back', 'Offer a discount']],
                ['A customer complains on social media. What do you do?', ['Respond politely and move to a private channel', 'Ignore it', 'Argue publicly', 'Delete the comment']],
                ['Which phrase shows empathy?', ['"I understand how frustrating this is."', '"That\'s our policy."', '"Calm down."', '"You should have read the terms."']],
            ],
            'AML Red Flags' => [
                ['Which is a common money-laundering red flag?', ['Many cash deposits just below the reporting limit', 'A regular monthly salary', 'A single utility bill payment', 'A mortgage payment']],
                ['What should you do if you suspect money laundering?', ['Report it to the MLRO', 'Warn the customer', 'Close the account yourself', 'Ignore it']],
                ['Telling a customer they are under investigation is called…', ['Tipping off', 'Due diligence', 'Onboarding', 'Reconciliation']],
                ['Enhanced due diligence is required for…', ['Politically exposed persons', 'All new staff', 'Every small payment', 'Internal transfers']],
            ],
            'Leadership Styles' => [
                ['A new team member needs lots of guidance. Which style fits?', ['Directing', 'Delegating', 'Laissez-faire', 'Absent']],
                ['An experienced team owns a project end to end. Which style fits?', ['Delegating', 'Micromanaging', 'Directing', 'Autocratic']],
                ['What is the main aim of coaching?', ['Helping people find their own solutions', 'Giving instructions', 'Checking every task', 'Assigning blame']],
                ['Which habit builds trust in a team?', ['Following through on commitments', 'Changing priorities daily', 'Keeping decisions private', 'Avoiding feedback']],
            ],
            'Data Privacy Myths' => [
                ['"Personal data is only names and addresses."', ['False', 'True']],
                ['"Encrypted data can never be personal data."', ['False', 'True']],
                ['"Customers can ask to see the data we hold about them."', ['True', 'False']],
                ['"It is fine to keep personal data forever, just in case."', ['False', 'True']],
                ['"A work email address can be personal data."', ['True', 'False']],
                ['"Deleting a file from your desktop removes it from backups."', ['False', 'True']],
            ],
            'Workplace Safety Warm-up' => [
                ['What should you do if you see a trip hazard?', ['Remove or report it straight away', 'Step over it', 'Leave it for facilities', 'Take a photo']],
                ['Where is your nearest fire assembly point listed?', ['On the evacuation notice by each exit', 'In the staff handbook only', 'Nowhere']],
                ['When should you use a fire extinguisher?', ['Only if trained and it is safe to do so', 'Always', 'Never', 'Only at night']],
            ],
            'Q2 Product Launch Quiz' => [
                ['Which feature headlined the Q2 launch?', ['Real-time collaboration', 'A new logo', 'Dark mode', 'A price rise']],
                ['Who is the new product line designed for?', ['Small and medium businesses', 'Only enterprise customers', 'Students', 'Nobody yet']],
                ['When does the new pricing take effect?', ['From the next billing cycle', 'Immediately for everyone', 'Next year', 'It does not change']],
                ['Which team helps customers with migration?', ['Customer Success', 'Finance', 'Legal', 'Facilities']],
                ['What does the new analytics dashboard show?', ['Team engagement trends', 'Payroll data', 'Server logs', 'Nothing yet']],
            ],
        ];
    }

    /** One catalog quiz's questions as ['id', 'prompt', 'options', 'correct' (index)]. */
    private static function quizQuestions(string $title): array
    {
        $existing = array_column(self::quizQuestionSets(), 'questions', 'title');
        if (isset($existing[$title])) {
            return $existing[$title];
        }
        $questions = [];
        foreach (self::quizQuestionBank()[$title] ?? [] as $i => [$prompt, $options]) {
            $n = count($options);
            $shift = ($i + 1) % $n; // rotate so the correct answer isn't always first
            $questions[] = [
                'id' => $i + 1, 'prompt' => $prompt,
                'options' => array_merge(array_slice($options, $shift), array_slice($options, 0, $shift)),
                'correct' => ($n - $shift) % $n,
            ];
        }
        return $questions;
    }

    /**
     * The current learner's finished quiz attempts, by quiz id: score (%),
     * completion date and time taken (seconds, null = not tracked). Phase 2
     * mock data in the shape the attempt repository will supply.
     */
    private static function quizAttempts(): array
    {
        return [
            2 => [['score' => 33, 'completed_at' => '2026-09-21', 'time_taken' => 150]],
            3 => [['score' => 80, 'completed_at' => '2026-09-14', 'time_taken' => 252]],
            8 => [['score' => 50, 'completed_at' => '2026-09-02', 'time_taken' => 201], ['score' => 75, 'completed_at' => '2026-09-09', 'time_taken' => 188]],
            9 => [['score' => 100, 'completed_at' => '2026-09-03', 'time_taken' => 176]],
            12 => [['score' => 80, 'completed_at' => '2026-04-20', 'time_taken' => null]],
        ];
    }

    /**
     * XP a finished attempt earns: the quiz reward for a pass, plus the
     * perfect-score bonus for 100%. A quiz pays out once - for the learner's
     * best passing attempt (see learnerQuizzes()).
     */
    public static function quizAttemptXp(array $quiz, int $score): int
    {
        if ($score < $quiz['pass_score']) {
            return 0;
        }
        return (int)$quiz['xp_reward'] + ($score >= 100 ? (int)$quiz['perfect_bonus'] : 0);
    }

    /**
     * The learner Quizzes page: one view model per published quiz (drafts
     * are hidden) with its state for this learner, worked out here:
     *   upcoming   - scheduled / not started yet (no action);
     *   available  - open, not attempted (Start Quiz);
     *   retry      - open, not passed, attempts left (Retry Quiz);
     *   passed     - passed (View Results);
     *   exhausted  - every allowed attempt used without a pass (View Results);
     *   closed     - closed before the learner attempted it (no action).
     * A closed quiz the learner attempted keeps its passed / exhausted-style
     * result. `group` feeds the Active / Completed filter. Only open quizzes
     * the learner can still take carry their questions for the runner.
     *
     * @param array|null $attempts quiz id => attempts (defaults to quizAttempts()).
     * @param array|null $catalog quizzes shaped like quizCatalog() (defaults to it).
     */
    public static function learnerQuizzes(?array $attempts = null, ?array $catalog = null): array
    {
        $today = date('Y-m-d');
        $attempts ??= self::quizAttempts();
        $date = static fn(?string $d): ?string => $d ? date('j M Y', strtotime($d)) : null;
        $tones = ['blue', 'violet', 'cyan', 'pink', 'amber', 'green'];
        $items = [];
        foreach ($catalog ?? self::quizCatalog() as $q) {
            if ($q['status'] === 'Draft') {
                continue;
            }
            $mine = $attempts[$q['id']] ?? [];
            usort($mine, static fn($a, $b) => strcmp($a['completed_at'], $b['completed_at']));
            $used = count($mine);
            $allowed = max(1, (int)$q['attempts_allowed']);
            $best = $mine ? max(array_column($mine, 'score')) : null;
            $passed = $best !== null && $best >= $q['pass_score'];
            $open = $q['status'] === 'Active' && $q['start_date'] <= $today && (!$q['end_date'] || $q['end_date'] >= $today);
            $notStarted = $q['status'] === 'Scheduled' || ($q['status'] === 'Active' && $q['start_date'] > $today);

            if ($passed) {
                $state = 'passed';
            } elseif ($used && ($used >= $allowed || !$open)) {
                $state = 'exhausted';
            } elseif ($notStarted) {
                $state = 'upcoming';
            } elseif (!$open) {
                $state = 'closed';
            } else {
                $state = $used ? 'retry' : 'available';
            }
            $group = in_array($state, ['available', 'retry'], true) ? 'active' : (in_array($state, ['passed', 'exhausted'], true) ? 'completed' : 'other');

            // The attempt that counts: the best, earliest on ties.
            $bestAttempt = null;
            foreach ($mine as $a) {
                if (!$bestAttempt || $a['score'] > $bestAttempt['score']) {
                    $bestAttempt = $a;
                }
            }
            $earned = $passed ? self::quizAttemptXp($q, $bestAttempt['score']) : 0;
            $last = $mine ? end($mine) : null;

            $items[] = [
                'id' => $q['id'],
                'title' => $q['title'],
                'description' => $q['description'],
                'category' => $q['category'] ?? null,
                'state' => $state,
                'group' => $group,
                'icon' => ['passed' => 'circle-check', 'exhausted' => 'circle-x', 'upcoming' => 'clock', 'closed' => 'lock'][$state] ?? 'circle-help',
                'tone' => ['passed' => 'green', 'exhausted' => 'red', 'upcoming' => 'slate', 'closed' => 'slate'][$state] ?? $tones[$q['id'] % count($tones)],
                'question_count' => (int)$q['question_count'],
                'pass_score' => (int)$q['pass_score'],
                'time_limit' => $q['time_limit'] !== null ? (int)$q['time_limit'] : null,
                'attempts_allowed' => $allowed,
                'attempts_used' => $used,
                'attempts_left' => max(0, $allowed - $used),
                'xp_reward' => (int)$q['xp_reward'],
                'reward_label' => '+' . self::formatXp((int)$q['xp_reward']),
                'perfect_bonus' => (int)$q['perfect_bonus'],
                'perfect_label' => (int)$q['perfect_bonus'] > 0 ? '+' . self::formatXp((int)$q['perfect_bonus']) . ' perfect bonus' : null,
                'participants' => (int)$q['participants'],
                'start_date' => $q['start_date'],
                'end_date' => $q['end_date'],
                'date_label' => match ($state) {
                    'upcoming' => 'Opens ' . $date($q['start_date']),
                    'passed' => 'Completed ' . $date($bestAttempt['completed_at']),
                    'exhausted' => 'Last attempt ' . $date($last['completed_at']),
                    'closed' => 'Closed ' . $date($q['end_date']),
                    default => $q['end_date'] ? 'Closes ' . $date($q['end_date']) : null,
                },
                'best_score' => $best,
                'time_taken' => $bestAttempt['time_taken'] ?? null,
                'xp_earned' => $earned,
                'earned_label' => $earned ? '+' . self::formatXp($earned) . ' earned' : null,
                'attempts' => array_map(static fn($a) => ['score' => (int)$a['score'], 'date' => $date($a['completed_at']), 'time_taken' => $a['time_taken'], 'passed' => $a['score'] >= $q['pass_score']], $mine),
                'questions' => in_array($state, ['available', 'retry'], true) ? $q['questions'] : null,
            ];
        }
        $categories = array_values(array_unique(array_filter(array_column($items, 'category'))));
        sort($categories);
        return ['quizzes' => $items, 'categories' => $categories];
    }

    /**
     * Per-learner participation for the admin Reports: challenge
     * participation (admin challenge catalog), quiz results (quiz catalog)
     * and poll participation (poll definitions), for every learner in
     * learners(). Phase 2 mock data, generated deterministically; the
     * current learner (CURRENT_LEARNER_ID) keeps the real records the
     * learner pages show (quiz attempts, poll votes). The backend will
     * supply the same shape from the participation / attempt / response
     * tables.
     */
    public static function reportParticipation(): array
    {
        $today = date('Y-m-d');
        $clamp = static fn(string $date, string $min, ?string $max): string => max($min, min($date, $max ?: $today, $today));
        $plus = static fn(string $date, int $days): string => date('Y-m-d', strtotime($date . ' +' . $days . ' days'));
        $hash = static fn(string $key): int => (int)sprintf('%u', crc32($key));
        $learners = self::learners();
        $challenges = [];
        $quizzes = [];
        $polls = [];

        foreach (self::challengeCatalog() as $c) {
            if (!in_array($c['status'], ['Active', 'Completed'], true)) {
                continue;
            }
            $target = preg_match('/\d+/', $c['requirement'], $m) ? max(1, (int)$m[0]) : 1;
            foreach ($learners as $l) {
                $h = $hash('c' . $l['id'] . '-' . $c['id']);
                if ($h % 3 === 0) {
                    continue;
                }
                $joined = $clamp($plus($c['start_date'], $h % 6), $c['start_date'], $c['end_date']);
                $progress = min($target, $h % ($target + 2));
                $completedAt = $progress >= $target ? $clamp($plus($joined, 1 + $h % 9), $joined, $c['end_date']) : null;
                $status = $completedAt ? 'Completed' : ($c['status'] === 'Completed' ? 'Expired' : ($progress > 0 ? 'In progress' : 'Joined'));
                $challenges[] = [
                    'learner_id' => $l['id'], 'challenge_id' => $c['id'], 'joined_at' => $joined, 'progress' => $progress, 'target' => $target,
                    'status' => $status, 'completed_at' => $completedAt, 'xp' => $completedAt ? (int)$c['reward_xp'] : 0,
                ];
            }
        }

        $mine = array_column(self::learnerQuizzes()['quizzes'], null, 'id');
        foreach (self::quizCatalog() as $q) {
            if (!in_array($q['status'], ['Active', 'Closed'], true)) {
                continue;
            }
            foreach ($learners as $l) {
                if ($l['id'] === self::CURRENT_LEARNER_ID) {
                    $own = $mine[$q['id']] ?? null;
                    if (!$own || !$own['attempts']) {
                        continue;
                    }
                    $raw = self::quizAttempts()[$q['id']];
                    $quizzes[] = [
                        'learner_id' => $l['id'], 'quiz_id' => $q['id'], 'attempts' => count($raw), 'best' => (int)$own['best_score'],
                        'passed' => $own['best_score'] >= $q['pass_score'], 'xp' => (int)$own['xp_earned'], 'last_at' => max(array_column($raw, 'completed_at')),
                    ];
                    continue;
                }
                $h = $hash('q' . $l['id'] . '-' . $q['id']);
                if ($h % 4 === 0 || $q['participants'] === 0) {
                    continue;
                }
                $best = min(100, 40 + ($h >> 3) % 61);
                $quizzes[] = [
                    'learner_id' => $l['id'], 'quiz_id' => $q['id'], 'attempts' => 1 + $h % max(1, (int)$q['attempts_allowed']), 'best' => $best,
                    'passed' => $best >= $q['pass_score'], 'xp' => self::quizAttemptXp($q, $best),
                    'last_at' => $clamp($plus($q['start_date'], ($h >> 5) % 25), $q['start_date'], $q['end_date']),
                ];
            }
        }

        foreach (self::pollDefinitions() as $p) {
            if ($p['status'] === 'Scheduled') {
                continue;
            }
            foreach ($learners as $l) {
                $h = $hash('p' . $l['id'] . '-' . $p['id']);
                $voted = $l['id'] === self::CURRENT_LEARNER_ID ? $p['my_vote'] !== null : $h % 3 !== 0;
                if (!$voted) {
                    continue;
                }
                $polls[] = [
                    'learner_id' => $l['id'], 'poll_id' => $p['id'], 'anonymous' => (bool)$p['anonymous'], 'xp' => (int)$p['xp_reward'],
                    'submitted_at' => $clamp($plus($p['start_date'], $h % 10), $p['start_date'], $p['end_date']),
                ];
            }
        }
        return ['challenges' => $challenges, 'quizzes' => $quizzes, 'polls' => $polls];
    }

    public static function quizStatuses(): array
    {
        return ['Active', 'Scheduled', 'Closed', 'Draft'];
    }

    /** Toolbar option lists for the Quizzes page (values are internal codes). */
    public static function quizFilters(): array
    {
        return [
            'periods' => ['' => 'All time', 'last_7' => 'Last 7 days', 'last_30' => 'Last 30 days', 'last_90' => 'Last 90 days', 'this_year' => 'This year'],
            'sorts' => ['newest' => 'Newest', 'oldest' => 'Oldest', 'name' => 'Name', 'participants' => 'Participants', 'score' => 'Average score'],
        ];
    }

    /** Summary cards above the quiz catalog (Phase 2 mock analytics). */
    public static function quizSummary(): array
    {
        $catalog = self::quizCatalog();
        $total = count($catalog);
        $active = count(array_filter($catalog, static fn($q) => $q['status'] === 'Active'));
        return [
            ['key' => 'total_quizzes', 'value' => (string)$total, 'label' => 'Total quizzes', 'context' => 'All gamification quizzes', 'icon' => 'trophy', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'active_quizzes', 'value' => (string)$active, 'label' => 'Active quizzes', 'context' => ($total ? (int)round($active / $total * 100) : 0) . '% of all quizzes', 'icon' => 'circle-play', 'tone' => 'green', 'value_first' => true],
            ['key' => 'total_participants', 'value' => number_format(self::QUIZ_PARTICIPANTS), 'label' => 'Total participants', 'context' => 'Unique learners', 'icon' => 'users', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'average_score', 'value' => '78%', 'label' => 'Average score', 'context' => 'Across all quizzes', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'purple', 'value_first' => true],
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
            ['key' => 'active_challenges', 'label' => 'Active Challenges', 'value' => 3, 'value_type' => 'number', 'icon' => 'flag', 'color' => 'red', 'trend' => 0, 'context' => 'vs last 30 days'],
            ['key' => 'challenge_completions', 'label' => 'Challenge Completions', 'value' => 68, 'value_type' => 'percent', 'icon' => 'target', 'color' => 'violet', 'trend' => 8, 'context' => 'vs last 30 days'],
            ['key' => 'poll_participation', 'label' => 'Poll Participation', 'value' => 647, 'value_type' => 'number', 'icon' => 'bar-chart-2', 'color' => 'cyan', 'trend' => 22, 'context' => 'vs last 30 days'],
            ['key' => 'quiz_participation', 'label' => 'Quiz Participation', 'value' => 512, 'value_type' => 'number', 'icon' => 'file-text', 'color' => 'pink', 'trend' => 19, 'context' => 'vs last 30 days'],
        ];
    }

    /**
     * XP-awarded chart data for all four period filters. Each period has
     * its own labels, ISO dates (for tooltip titles) and raw XP values,
     * plus a `unit_label` subtitle appropriate to that period's grouping.
     * Values are raw integers - gamification-charts.js formats them
     * (e.g. 120000 -> "120K XP") and computes the Y axis, never hardcoded.
     */
    public static function overviewXpChartData(): array
    {
        return [
            'week' => [
                'label' => 'This week',
                'title' => 'XP awarded this week',
                'unit_label' => 'Thousands of points per day',
                'points' => [
                    ['label' => 'Mon', 'date' => '2026-09-15', 'value' => 45000],
                    ['label' => 'Tue', 'date' => '2026-09-16', 'value' => 65000],
                    ['label' => 'Wed', 'date' => '2026-09-17', 'value' => 95000],
                    ['label' => 'Thu', 'date' => '2026-09-18', 'value' => 120000],
                    ['label' => 'Fri', 'date' => '2026-09-19', 'value' => 100000],
                    ['label' => 'Sat', 'date' => '2026-09-20', 'value' => 148000],
                    ['label' => 'Sun', 'date' => '2026-09-21', 'value' => 190000],
                ],
            ],
            'last_week' => [
                'label' => 'Last week',
                'title' => 'XP awarded last week',
                'unit_label' => 'Thousands of points per day',
                'points' => [
                    ['label' => 'Mon', 'date' => '2026-09-08', 'value' => 38000],
                    ['label' => 'Tue', 'date' => '2026-09-09', 'value' => 52000],
                    ['label' => 'Wed', 'date' => '2026-09-10', 'value' => 71000],
                    ['label' => 'Thu', 'date' => '2026-09-11', 'value' => 64000],
                    ['label' => 'Fri', 'date' => '2026-09-12', 'value' => 88000],
                    ['label' => 'Sat', 'date' => '2026-09-13', 'value' => 133000],
                    ['label' => 'Sun', 'date' => '2026-09-14', 'value' => 121000],
                ],
            ],
            '30_days' => [
                'label' => 'Last 30 days',
                'title' => 'XP awarded in the last 30 days',
                'unit_label' => 'Thousands of points per 3-day period',
                'points' => [
                    ['label' => 'Sep 1-3', 'date' => '2026-09-01', 'value' => 210000],
                    ['label' => 'Sep 4-6', 'date' => '2026-09-04', 'value' => 245000],
                    ['label' => 'Sep 7-9', 'date' => '2026-09-07', 'value' => 198000],
                    ['label' => 'Sep 10-12', 'date' => '2026-09-10', 'value' => 267000],
                    ['label' => 'Sep 13-15', 'date' => '2026-09-13', 'value' => 289000],
                    ['label' => 'Sep 16-18', 'date' => '2026-09-16', 'value' => 305000],
                    ['label' => 'Sep 19-21', 'date' => '2026-09-19', 'value' => 340000],
                    ['label' => 'Sep 22-24', 'date' => '2026-09-22', 'value' => 318000],
                    ['label' => 'Sep 25-27', 'date' => '2026-09-25', 'value' => 356000],
                    ['label' => 'Sep 28-30', 'date' => '2026-09-28', 'value' => 372000],
                ],
            ],
            'month' => [
                'label' => 'This month',
                'title' => 'XP awarded this month',
                'unit_label' => 'Thousands of points per week',
                'points' => [
                    ['label' => 'Week 1', 'date' => '2026-09-01', 'value' => 620000],
                    ['label' => 'Week 2', 'date' => '2026-09-08', 'value' => 745000],
                    ['label' => 'Week 3', 'date' => '2026-09-15', 'value' => 810000],
                    ['label' => 'Week 4', 'date' => '2026-09-22', 'value' => 690000],
                ],
            ],
        ];
    }

    /** Compact colored chips for the Overview's "Most earned badges" card. */
    public static function overviewMostEarnedBadges(): array
    {
        return [
            ['name' => 'First Step', 'icon' => 'footprints', 'color' => 'amber'],
            ['name' => 'Course Finisher', 'icon' => 'graduation-cap', 'color' => 'green'],
            ['name' => 'Fast Learner', 'icon' => 'zap', 'color' => 'pink'],
            ['name' => 'Knowledge Seeker', 'icon' => 'search', 'color' => 'blue'],
            ['name' => 'Quiz Master', 'icon' => 'star', 'color' => 'violet'],
        ];
    }

    /**
     * The Overview's "Recent gamification activity" table. `event_color`
     * keys into the `.gmf-event-chip--*` variants; `result_tone` is
     * positive/neutral/reversed for the result cell's styling.
     */
    public static function overviewRecentActivity(): array
    {
        return [
            ['event' => 'course.completed', 'event_color' => 'blue', 'learner' => 'Alex Morgan', 'initials' => 'AM', 'avatar_color' => 'purple', 'context' => 'Data Protection Essentials', 'result' => '+250 XP granted', 'result_tone' => 'positive', 'when' => '16 Sep 2026 07:08'],
            ['event' => 'user.login', 'event_color' => 'purple', 'learner' => 'Michael Lee', 'initials' => 'ML', 'avatar_color' => 'blue', 'context' => 'Web · Chrome', 'result' => '+25 XP granted', 'result_tone' => 'positive', 'when' => '16 Sep 2026 06:58'],
            ['event' => 'user.login', 'event_color' => 'purple', 'learner' => 'Michael Lee', 'initials' => 'ML', 'avatar_color' => 'blue', 'context' => 'Mobile app', 'result' => 'Skipped — once per day', 'result_tone' => 'neutral', 'when' => '16 Sep 2026 09:14'],
            ['event' => 'quiz.passed', 'event_color' => 'green', 'learner' => 'Priya Nair', 'initials' => 'PN', 'avatar_color' => 'pink', 'context' => 'Phishing Spotter · 92%', 'result' => '+200 XP, badge Quiz Master', 'result_tone' => 'positive', 'when' => '15 Sep 2026 18:41'],
            ['event' => 'certificate.earned', 'event_color' => 'amber', 'learner' => 'Chen Wei', 'initials' => 'CW', 'avatar_color' => 'green', 'context' => 'Workplace Safety', 'result' => '+300 XP (later reversed)', 'result_tone' => 'reversed', 'when' => '13 Sep 2026 15:22'],
        ];
    }

    public static function settingsDefaults(): array
    {
        return [
            'enable_gamification' => true,
            'terminology' => self::terminology(),
            'terminology_presets' => self::terminologyPresets(),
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
