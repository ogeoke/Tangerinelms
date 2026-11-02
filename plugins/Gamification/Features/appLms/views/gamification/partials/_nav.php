<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Learner section navigation: the shared gmf_section_nav() (underline-tab
// rail / mobile section selector). Sections whose module is switched off in
// the tenant's Settings -> Modules are left out.
$gmfSettings = \Plugin\Gamification\Services\SettingsService::current();
$gmfModules = [];
foreach (['achievements', 'challenges', 'leaderboards', 'polls', 'quizzes'] as $gmfModule) {
    $gmfModules[$gmfModule] = (bool)$gmfSettings->get('module_' . $gmfModule);
}
$gmfLearnerNav = [
    'hub' => ['Hub', 'house'],
    'achievements' => ['Achievements', 'target', 'achievements'],
    'badges' => ['Badges', 'award'],
    'challenges' => ['Challenges', 'flag', 'challenges'],
    'leaderboard' => ['Leaderboard', 'trophy', 'leaderboards'],
    'polls' => ['Polls', 'vote', 'polls'],
    'quizzes' => ['Quizzes', 'circle-help', 'quizzes'],
    'rewards' => ['Rewards', 'gift'],
    'guide' => ['How it works', 'circle-help'],
    'activity' => ['Activity', 'history'],
];
$gmfLearnerNav = array_filter($gmfLearnerNav, static fn(array $item): bool => !isset($item[2]) || !empty($gmfModules[$item[2]]));
gmf_section_nav($gmfLearnerNav, $active ?? 'hub', 'lms/gamification', 'Gamification', 'tabs');
