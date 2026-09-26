<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
// Learner section navigation: the shared gmf_section_nav() (underline-tab
// rail / mobile section selector). Sections whose module is switched off in
// Settings -> Modules are left out.
$gmfModules = \Plugin\Gamification\Support\GamificationMockData::settingsDefaults()['modules'];
$gmfLearnerNav = [
    'hub' => ['Hub', 'house'],
    'achievements' => ['Achievements', 'target', 'achievements'],
    'badges' => ['Badges', 'award'],
    'challenges' => ['Challenges', 'flag', 'challenges'],
    'leaderboard' => ['Leaderboard', 'trophy', 'leaderboards'],
    'polls' => ['Polls', 'vote', 'polls'],
    'quizzes' => ['Quizzes', 'circle-help', 'quizzes'],
    'activity' => ['Activity', 'history'],
];
$gmfLearnerNav = array_filter($gmfLearnerNav, static fn(array $item): bool => !isset($item[2]) || !empty($gmfModules[$item[2]]));
gmf_section_nav($gmfLearnerNav, $active ?? 'hub', 'lms/gamification', 'LMS Gamification', 'tabs');
