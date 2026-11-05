<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Admin section navigation, included once by _page-open.php for every admin
// page: the shared gmf_section_nav() (pill rail / mobile section selector).
$gmfNavItems = [
    'overview' => ['Overview', 'house'],
    'rules' => ['Rules', 'file-text'],
    'levels' => ['Levels', 'chart-no-axes-column-increasing'],
    'badges' => ['Badges', 'award'],
    'achievements' => ['Achievements', 'target'],
    'challenges' => ['Challenges', 'flag'],
    'leaderboards' => ['Leaderboards', 'trophy'],
    'rewards' => ['Rewards', 'gift'],
    'redemptions' => ['Redemptions', 'package-check'],
    'polls' => ['Polls', 'vote'],
    'quizzes' => ['Quizzes', 'circle-help'],
    'learners' => ['Learners', 'users'],
    'activity' => ['Activity / Transactions', 'arrow-left-right'],
    'reports' => ['Reports', 'file-chart-column'],
    'eventlog' => ['Event Log', 'history'],
    'settings' => ['Settings', 'settings'],
];
gmf_section_nav($gmfNavItems, $active ?? 'overview', 'adm/gamification', 'Gamification administration', 'pills');
