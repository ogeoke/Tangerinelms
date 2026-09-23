<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfNavItems = [
    'overview' => 'Overview',
    'rules' => 'Rules', 'xppoints' => 'XP & Points', 'levels' => 'Levels', 'badges' => 'Badges', 'achievements' => 'Achievements',
    'challenges' => 'Challenges', 'leaderboards' => 'Leaderboards', 'polls' => 'Polls', 'quizzes' => 'Quizzes',
    'learners' => 'Learners',
    'activity' => 'Activity / Transactions', 'eventlog' => 'Event Log',
    'settings' => 'Settings',
];
$gmfActiveKey = $active ?? 'overview';
?>
<nav class="gmf-pillnav" aria-label="LMS Gamification administration">
    <?php foreach ($gmfNavItems as $key => $label): ?>
        <a class="<?= $gmfActiveKey === $key ? 'is-active' : '' ?>" href="index.php?r=adm/gamification/<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></a>
    <?php endforeach; ?>
</nav>
