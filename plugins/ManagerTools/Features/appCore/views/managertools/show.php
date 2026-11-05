<?php
use Plugin\TalentMarketplace\Support\Text;

$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$sortIcon = '<svg class="tm-sort-icon" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 9l4-4 4 4M8 15l4 4 4-4"/></svg>';
$searchIcon = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>';
echo getContentHeader(Text::t('Manager tools'), [['label' => Text::t('Users')], ['label' => Text::t('Manager tools')]]);
$messages = [
    'removed' => Text::t('The manager was removed, with their team.'),
    'notadded' => Text::t('That person could not be made a manager.'),
    'unknown' => Text::t('That person is not a manager.'),
];
?>
<div class="mgt tm-page">
    <?php if (isset($messages[$msg])) { ?><div class="mgt-flash" role="status"><?php echo $e($messages[$msg]); ?></div><?php } ?>
    <p class="mgt-note"><?php echo $e(Text::t('A manager sees only the people assigned to them, in the learner area under "My team": the team skills, each person\'s page and the role match. You choose the people with the same selector used everywhere in the LMS: users, groups, the organization chart, roles and levels.')); ?></p>

    <?php if ($canManage) { ?>
        <div class="mgt-card">
            <h3><?php echo $e(Text::t('Add a manager')); ?></h3>
            <?php if ($administrators) { ?>
                <form method="post" action="index.php?r=adm/managertools/addmanager" class="mgt-search">
                    <?php echo $csrf; ?>
                    <div class="grow">
                        <label for="mgt-admin"><?php echo $e(Text::t('Administrator')); ?></label>
                        <select id="mgt-admin" name="user" class="form-control">
                            <?php foreach ($administrators as $a) { ?><option value="<?php echo (int)$a['idst']; ?>"><?php echo $e($a['name']); ?> (<?php echo $e($a['userid']); ?>)</option><?php } ?>
                        </select>
                    </div>
                    <button type="submit" class="forma-button"><?php echo $e(Text::t('Make manager')); ?></button>
                </form>
            <?php } ?>
            <form method="get" action="index.php" class="mgt-search">
                <input type="hidden" name="r" value="adm/managertools/show">
                <div class="grow">
                    <label for="mgt-q"><?php echo $e($administrators ? Text::t('Or anyone else (a team lead who is not an administrator)') : Text::t('Search a person')); ?></label>
                    <input type="search" id="mgt-q" name="q" class="form-control" value="<?php echo $e($word); ?>" placeholder="<?php echo $e(Text::t('Search by name, username or e-mail')); ?>">
                </div>
                <button type="submit" class="forma-button forma-button-v1"><?php echo $e(Text::t('Search')); ?></button>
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

    <h3 class="mgt-title"><?php echo $e(Text::t('Managers')); ?></h3>
    <?php if (!$managers) { ?>
        <div class="mgt-card"><p class="mgt-empty"><?php echo $e(Text::t('No manager yet. Add the first one above.')); ?></p></div>
    <?php } else { ?>
        <div class="tm-listbar">
            <div class="tm-searchbox tm-searchbox--right">
                <?php echo $searchIcon; ?>
                <input type="search" id="mgt-managers-search" placeholder="<?php echo $e(Text::t('Search managers...')); ?>" aria-label="<?php echo $e(Text::t('Search managers...')); ?>" autocomplete="off">
            </div>
        </div>
        <div class="tm-table-wrap"><table class="tm-table tm-paged tm-sortable" id="mgt-managers" data-search="mgt-managers-search"<?php echo Text::pagerAttrs('Showing {from} - {to} of {total} managers.'); ?>>
            <thead><tr>
                <th data-sort="text"><?php echo $e(Text::t('Manager')); ?> <?php echo $sortIcon; ?></th>
                <th data-sort="num"><?php echo $e(Text::t('Users')); ?> <?php echo $sortIcon; ?></th>
                <th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($managers as $m) { ?>
                <tr>
                    <td data-value="<?php echo $e(mb_strtolower($m['name'], 'UTF-8')); ?>"><strong><?php echo $e($m['name']); ?></strong><span class="tm-sub"><?php echo $e($m['userid']); ?></span></td>
                    <td data-value="<?php echo (int)$m['people']; ?>"><?php echo (int)$m['people']; ?></td>
                    <td class="mgt-right"><a class="forma-button forma-button-v1" href="index.php?r=adm/managertools/team&amp;manager=<?php echo (int)$m['id']; ?>"><?php echo $e($canManage ? Text::t('Manage users') : Text::t('View users')); ?></a></td>
                </tr>
            <?php } ?>
            </tbody>
        </table></div>
    <?php } ?>
</div>
