<?php
use Plugin\TalentMarketplace\Support\Text;

$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
echo getContentHeader(Text::t('Manager tools'), [['label' => Text::t('Users')], ['label' => Text::t('Manager tools')]]);
$messages = [
    'removed' => Text::t('The manager was removed, with their team.'),
    'notadded' => Text::t('That person could not be made a manager.'),
    'unknown' => Text::t('That person is not a manager.'),
];
?>
<div class="mgt">
    <?php if (isset($messages[$msg])) { ?><div class="mgt-flash" role="status"><?php echo $e($messages[$msg]); ?></div><?php } ?>
    <p class="mgt-note"><?php echo $e(Text::t('A manager sees only the people assigned to them, in the learner area under "My team": the team skills, each person\'s page and the role match. You choose the people with the same selector used everywhere in the LMS: users, groups, the organization chart, roles and levels.')); ?></p>

    <div class="mgt-card mgt-table-wrap">
        <h3><?php echo $e(Text::t('Managers')); ?></h3>
        <?php if (!$managers) { ?>
            <p class="mgt-empty"><?php echo $e(Text::t('No manager yet. Add the first one below.')); ?></p>
        <?php } else { ?>
            <table class="mgt-table">
                <thead><tr><th><?php echo $e(Text::t('Manager')); ?></th><th><?php echo $e(Text::t('People in the team')); ?></th><th><?php echo $e(Text::t('Chosen')); ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($managers as $m) { ?>
                    <tr>
                        <td><strong><?php echo $e($m['name']); ?></strong><br><small><?php echo $e($m['userid']); ?></small></td>
                        <td><?php echo (int)$m['people']; ?></td>
                        <td><?php echo $m['chosen'] ? $e(Text::t('{n} choices', ['{n}' => (int)$m['chosen']])) : $e(Text::t('Nothing yet')); ?></td>
                        <td><a class="forma-button forma-button-v1" href="index.php?r=adm/managertools/team&amp;manager=<?php echo (int)$m['id']; ?>"><?php echo $e($canManage ? Text::t('Choose the team') : Text::t('See the team')); ?></a></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </div>

    <?php if ($canManage) { ?>
        <div class="mgt-card">
            <h3><?php echo $e(Text::t('Add a manager')); ?></h3>
            <form method="get" action="index.php" class="mgt-search">
                <input type="hidden" name="r" value="adm/managertools/show">
                <input type="search" name="q" class="form-control" value="<?php echo $e($word); ?>" placeholder="<?php echo $e(Text::t('Search by name, username or e-mail')); ?>" aria-label="<?php echo $e(Text::t('Search people')); ?>">
                <button type="submit" class="forma-button"><?php echo $e(Text::t('Search')); ?></button>
            </form>
            <?php if ($word !== '' && !$found) { ?><p class="mgt-empty"><?php echo $e(Text::t('Nobody found. Type at least two letters.')); ?></p><?php } ?>
            <?php foreach ($found as $p) { ?>
                <form method="post" action="index.php?r=adm/managertools/addmanager" class="mgt-found">
                    <?php echo $csrf; ?>
                    <input type="hidden" name="user" value="<?php echo (int)$p['idst']; ?>">
                    <span><strong><?php echo $e($p['name']); ?></strong> <small><?php echo $e($p['userid']); ?> <?php echo $e($p['email']); ?></small></span>
                    <button type="submit" class="forma-button forma-button-v1"><?php echo $e(Text::t('Make manager')); ?></button>
                </form>
            <?php } ?>
        </div>
    <?php } ?>
</div>
