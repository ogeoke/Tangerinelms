<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfLearnerNav = [
    'hub' => 'Hub', 'achievements' => 'Achievements', 'badges' => 'Badges', 'challenges' => 'Challenges',
    'leaderboard' => 'Leaderboard', 'polls' => 'Polls', 'quizzes' => 'Quizzes', 'activity' => 'Activity',
];
$gmfActiveKey = $active ?? 'hub';
?>
<nav class="gmf-tabs" aria-label="LMS Gamification">
    <?php foreach ($gmfLearnerNav as $key => $label): ?>
        <a class="<?= $gmfActiveKey === $key ? 'is-active' : '' ?>" href="index.php?r=lms/gamification/<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></a>
    <?php endforeach; ?>
</nav>
