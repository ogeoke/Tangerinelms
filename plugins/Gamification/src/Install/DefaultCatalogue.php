<?php

namespace Plugin\Gamification\Install;

/**
 * The approved default Gamification configuration (Docs/gamification-default-
 * seeder-proposal.md, Revision 2): the single source the seeder, its tests and
 * the documentation use. Every record is plain admin-form input and is
 * validated by the matching catalog service before it is stored; nothing here
 * is learner data.
 *
 *   7 XP rules (6 enabled), levels 6-8 on top of the existing 5-level ladder
 *   (8 levels), 13 badges, 11 achievements, 4 challenge templates (disabled).
 *
 * Records are listed in learner-journey order and inserted in that order.
 * Cross-references use the stable keys (B1..B13, L3) and are resolved to the
 * ids of the same tenant at insert time.
 */
final class DefaultCatalogue
{
    /** Bumped when the catalogue changes; recorded in the done marker. */
    public const VERSION = '1';

    /**
     * The existing 5-level default ladder (schema.sql seed and
     * LevelCatalogService::DEFAULT_LADDER): a tenant whose levels are exactly
     * these is treated as untouched and gets levels 6-8.
     */
    public const BASE_LADDER = [
        ['name' => 'Beginner', 'min_xp' => 0],
        ['name' => 'Explorer', 'min_xp' => 500],
        ['name' => 'Achiever', 'min_xp' => 1500],
        ['name' => 'Expert', 'min_xp' => 3500],
        ['name' => 'Master', 'min_xp' => 7500],
    ];

    /** Levels 6-8 (approved D3). Level 3 (Achiever) is A10's target, key L3. */
    public const LEVELS = [
        'L6' => ['name' => 'Mentor', 'description' => 'A role model for continuous learning.', 'min_xp' => 12000, 'icon' => 'graduation-cap', 'tone' => 'green'],
        'L7' => ['name' => 'Champion', 'description' => 'Sustained excellence over the long term.', 'min_xp' => 18000, 'icon' => 'medal', 'tone' => 'cyan'],
        'L8' => ['name' => 'Luminary', 'description' => 'Among the most accomplished learners in the organisation.', 'min_xp' => 25000, 'icon' => 'sparkles', 'tone' => 'pink'],
    ];

    /** XP rules: RuleCatalogService::validate() input, plus the enabled flag. */
    public const RULES = [
        'R1' => ['enabled' => true, 'input' => ['name' => 'Daily Sign-In', 'description' => 'A small reward for signing in, at most once per calendar day.', 'event' => 'user.login', 'conditions' => [], 'rewards' => [['type' => 'xp', 'amount' => '5']], 'frequency' => 'once_per_day']],
        'R2' => ['enabled' => true, 'input' => ['name' => 'Course Completed', 'description' => 'Rewards completing a course, once per course.', 'event' => 'course.completed', 'conditions' => [], 'rewards' => [['type' => 'xp', 'amount' => '100']], 'frequency' => 'once_per_course']],
        'R3' => ['enabled' => true, 'input' => ['name' => 'Learning Object Completed', 'description' => 'Rewards steady progress: each learning object pays once.', 'event' => 'lo.completed', 'conditions' => [], 'rewards' => [['type' => 'xp', 'amount' => '10']], 'frequency' => 'once_per_source']],
        'R4' => ['enabled' => true, 'input' => ['name' => 'Course Test Passed', 'description' => 'Rewards the first pass of each course test.', 'event' => 'test.passed', 'conditions' => [], 'rewards' => [['type' => 'xp', 'amount' => '50']], 'frequency' => 'once_per_source']],
        'R5' => ['enabled' => true, 'input' => ['name' => 'Perfect Course Test', 'description' => 'A bonus for a 100% score on a percentage course test, once per test.', 'event' => 'test.passed', 'conditions' => [['field' => 'score', 'operator' => 'gte', 'value' => '100']], 'rewards' => [['type' => 'xp', 'amount' => '25']], 'frequency' => 'once_per_source']],
        'R6' => ['enabled' => true, 'input' => ['name' => 'Certificate Earned', 'description' => 'Rewards each certificate issued for a course or course path, once per issue.', 'event' => 'certificate.earned', 'conditions' => [], 'rewards' => [['type' => 'xp', 'amount' => '75']], 'frequency' => 'repeatable']],
        'R7' => ['enabled' => false, 'input' => ['name' => 'Competency Earned', 'description' => 'Rewards each competency assigned to a learner. Disabled by default: competencies are assigned by administrators.', 'event' => 'competency.earned', 'conditions' => [], 'rewards' => [['type' => 'xp', 'amount' => '50']], 'frequency' => 'once_per_source']],
    ];

    /** Badges: BadgeCatalogService::validate() input (criteria 'manual': earned through an achievement or awarded by an admin). */
    public const BADGES = [
        'B1' => ['name' => 'First Steps', 'description' => 'Completed your first course.', 'icon' => 'footprints', 'category' => 'Onboarding', 'rarity' => 'Common', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B2' => ['name' => 'Course Finisher', 'description' => 'Completed five courses.', 'icon' => 'book-check', 'category' => 'Learning', 'rarity' => 'Uncommon', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B3' => ['name' => 'Dedicated Learner', 'description' => 'Completed fifteen courses.', 'icon' => 'library', 'category' => 'Learning', 'rarity' => 'Rare', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B4' => ['name' => 'Knowledge Builder', 'description' => 'Completed 25 learning objects.', 'icon' => 'layers', 'category' => 'Learning', 'rarity' => 'Uncommon', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B5' => ['name' => 'Assessment Ace', 'description' => 'Passed five quizzes or course tests.', 'icon' => 'clipboard-check', 'category' => 'Learning', 'rarity' => 'Uncommon', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B6' => ['name' => 'Flawless', 'description' => 'Scored 100% on a Gamification quiz.', 'icon' => 'target', 'category' => 'Learning', 'rarity' => 'Rare', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B7' => ['name' => 'Certified Professional', 'description' => 'Earned three certificates.', 'icon' => 'badge-check', 'category' => 'Learning', 'rarity' => 'Rare', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B8' => ['name' => 'Consistent Learner', 'description' => 'Learned on seven days in a row.', 'icon' => 'flame', 'category' => 'Consistency', 'rarity' => 'Uncommon', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B9' => ['name' => 'Unstoppable', 'description' => 'Learned on thirty days in a row.', 'icon' => 'zap', 'category' => 'Consistency', 'rarity' => 'Epic', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B10' => ['name' => 'Rising Star', 'description' => 'Reached the Achiever level.', 'icon' => 'star', 'category' => 'Engagement', 'rarity' => 'Rare', 'xp_reward' => '0', 'max_obtainable' => '1'],
        'B11' => ['name' => 'Team Mentor', 'description' => 'Recognised for helping colleagues learn.', 'icon' => 'users', 'category' => 'Special', 'rarity' => 'Epic', 'xp_reward' => '100', 'max_obtainable' => '5'],
        'B12' => ['name' => 'Compliance Champion', 'description' => 'Recognised for exemplary completion of mandatory training.', 'icon' => 'shield-check', 'category' => 'Special', 'rarity' => 'Rare', 'xp_reward' => '100', 'max_obtainable' => '1'],
        'B13' => ['name' => 'Excellence Award', 'description' => 'Exceptional contribution to learning in the organisation.', 'icon' => 'gem', 'category' => 'Special', 'rarity' => 'Legendary', 'xp_reward' => '250', 'max_obtainable' => '3'],
    ];

    /**
     * Achievements: AchievementCatalogService::validate() input. 'badge' is a
     * badge key (B..), 'level' a level key (L3) - resolved to ids at insert.
     */
    public const ACHIEVEMENTS = [
        'A1' => ['name' => 'First Course Completed', 'description' => 'Complete your first course.', 'icon' => 'book-open', 'type' => 'course_completion', 'target' => '1', 'course_scope' => 'all', 'xp_reward' => '50', 'badge' => 'B1'],
        'A2' => ['name' => 'Course Finisher', 'description' => 'Complete five courses.', 'icon' => 'book-check', 'type' => 'course_completion', 'target' => '5', 'course_scope' => 'all', 'xp_reward' => '150', 'badge' => 'B2'],
        'A3' => ['name' => 'Dedicated Learner', 'description' => 'Complete fifteen courses.', 'icon' => 'library', 'type' => 'course_completion', 'target' => '15', 'course_scope' => 'all', 'xp_reward' => '400', 'badge' => 'B3'],
        'A4' => ['name' => 'Knowledge Builder', 'description' => 'Complete 25 learning objects.', 'icon' => 'layers', 'type' => 'lo_completion', 'target' => '25', 'object_scope' => 'any', 'xp_reward' => '100', 'badge' => 'B4'],
        'A5' => ['name' => 'Assessment Ace', 'description' => 'Pass five quizzes or course tests.', 'icon' => 'clipboard-check', 'type' => 'quiz_passed', 'target' => '5', 'assessment_scope' => 'any', 'xp_reward' => '150', 'badge' => 'B5'],
        'A6' => ['name' => 'Flawless Performance', 'description' => 'Score 100% on a Gamification quiz.', 'icon' => 'target', 'type' => 'perfect_quiz', 'target' => '1', 'xp_reward' => '100', 'badge' => 'B6'],
        'A7' => ['name' => 'Certified Professional', 'description' => 'Earn three certificates.', 'icon' => 'badge-check', 'type' => 'certificate_earned', 'target' => '3', 'xp_reward' => '200', 'badge' => 'B7'],
        'A8' => ['name' => 'One-Week Streak', 'description' => 'Learn on seven consecutive days.', 'icon' => 'flame', 'type' => 'learning_streak', 'target' => '7', 'xp_reward' => '100', 'badge' => 'B8'],
        'A9' => ['name' => 'One-Month Streak', 'description' => 'Learn on thirty consecutive days.', 'icon' => 'calendar-check', 'type' => 'learning_streak', 'target' => '30', 'xp_reward' => '400', 'badge' => 'B9'],
        'A10' => ['name' => 'Rising Star', 'description' => 'Reach the Achiever level.', 'icon' => 'trending-up', 'type' => 'level_reached', 'level' => 'L3', 'xp_reward' => '0', 'badge' => 'B10'],
        'A11' => ['name' => 'Badge Collector', 'description' => 'Earn five different badges.', 'icon' => 'award', 'type' => 'badge_earned', 'target' => '5', 'badge_scope' => 'any', 'xp_reward' => '150', 'badge' => ''],
    ];

    /**
     * Challenge templates: ChallengeCatalogService::validate() input without
     * dates ('days' = window length from the seeding day). Stored disabled.
     */
    public const CHALLENGES = [
        'C1' => ['days' => 30, 'input' => ['type' => 'milestone', 'title' => 'Monthly Course Sprint', 'icon' => 'flag', 'description' => 'Complete three courses within the challenge period.', 'trigger' => 'course.completed', 'conditions' => [], 'target' => '3', 'xp' => '150', 'badge' => '', 'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '0']],
        'C2' => ['days' => 30, 'input' => ['type' => 'streak', 'title' => 'Seven-Day Learning Streak', 'icon' => 'flame', 'description' => 'Complete at least one learning object on seven consecutive days.', 'trigger' => 'lo.completed', 'conditions' => [], 'target' => '7', 'xp' => '100', 'badge' => '', 'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '0']],
        'C3' => ['days' => 60, 'input' => ['type' => 'score', 'title' => 'Assessment Excellence', 'icon' => 'target', 'description' => 'Pass three course tests with a score of 90% or higher.', 'trigger' => 'test.passed', 'conditions' => [['field' => 'score', 'operator' => 'gte', 'value' => '90']], 'target' => '3', 'xp' => '150', 'badge' => '', 'max_winners' => '0', 'eligibility' => 'all', 'opt_in' => '0']],
        'C4' => ['days' => 30, 'input' => ['type' => 'first_to_complete', 'title' => 'First to Certify', 'icon' => 'trophy', 'description' => 'Be among the first ten learners to earn a certificate.', 'trigger' => 'certificate.earned', 'conditions' => [], 'target' => '1', 'xp' => '200', 'badge' => '', 'max_winners' => '10', 'eligibility' => 'all', 'opt_in' => '0']],
    ];

    /** Record counts a completed seed creates (levels: the full 8-level ladder after it). */
    public static function counts(): array
    {
        return ['rules' => count(self::RULES), 'levels' => count(self::BASE_LADDER) + count(self::LEVELS), 'badges' => count(self::BADGES), 'achievements' => count(self::ACHIEVEMENTS), 'challenges' => count(self::CHALLENGES)];
    }
}
