<?php
use Plugin\TalentMarketplace\Support\Text;

$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
echo getContentHeader(Text::t('Team of {name}', ['{name}' => $managerName]), [
    ['label' => Text::t('Users')],
    ['label' => Text::t('Manager tools'), 'url' => 'index.php?r=adm/managertools/show'],
    ['label' => $managerName],
]);
$messages = [
    'saved' => Text::t('The team was saved.'),
    'refused' => Text::t('The team could not be saved. You may not choose people outside the part of the company you manage.'),
    'added' => Text::t('The person is now a manager. Choose their team below.'),
];
$kinds = [
    'org' => ['ti-sitemap', Text::t('Organization chart')],
    'group' => ['ti-users-group', Text::t('Groups')],
    'role' => ['ti-id-badge-2', Text::t('Roles')],
    'user' => ['ti-user', Text::t('Individual users')],
    'level' => ['ti-shield', Text::t('Levels')],
];
?>
<div class="mgt tm-page">
    <div class="mgt-toolbar">
        <a class="forma-button forma-button-v1" href="index.php?r=adm/managertools/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e(Text::t('Back to managers')); ?></a>
        <?php if ($canManage) { ?><a class="forma-button" href="<?php echo $e($selectorUrl); ?>"><?php echo $e(Text::t('Add users')); ?></a><?php } ?>
    </div>
    <?php if (isset($messages[$msg])) { ?><div class="mgt-flash <?php echo $msg === 'refused' ? 'is-error' : ''; ?>" role="status"><?php echo $e($messages[$msg]); ?></div><?php } ?>

    <h3 class="mgt-title"><?php echo $e(Text::t('The team today')); ?> <small class="mgt-count">(<?php echo (int)$total; ?>)</small></h3>
    <?php if (!$people) { ?>
        <div class="mgt-card"><p class="mgt-empty"><?php echo $e(Text::t('Nobody yet.')); ?></p></div>
    <?php } else { ?>
        <?php
        $sortIcon = '<svg class="tm-sort-icon" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 9l4-4 4 4M8 15l4 4 4-4"/></svg>';
        $searchIcon = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>';
        ?>
        <div class="tm-listbar">
            <div class="tm-searchbox tm-searchbox--right">
                <?php echo $searchIcon; ?>
                <input type="search" id="mgt-team-search" placeholder="<?php echo $e(Text::t('Search users...')); ?>" aria-label="<?php echo $e(Text::t('Search users...')); ?>" autocomplete="off">
            </div>
        </div>
        <div class="tm-table-wrap"><table class="tm-table tm-paged tm-sortable" id="mgt-team" data-search="mgt-team-search"<?php echo Text::pagerAttrs('Showing {from} - {to} of {total} users.'); ?>>
            <thead><tr>
                <th data-sort="text"><?php echo $e(Text::t('User')); ?> <?php echo $sortIcon; ?></th>
                <th data-sort="text"><?php echo $e(Text::t('Username')); ?> <?php echo $sortIcon; ?></th>
                <th data-sort="num"><?php echo $e(Text::t('Other managers')); ?> <?php echo $sortIcon; ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($people as $p) { ?>
                <tr>
                    <td data-value="<?php echo $e(mb_strtolower($p['name'], 'UTF-8')); ?>"><strong><?php echo $e($p['name']); ?></strong></td>
                    <td data-value="<?php echo $e(mb_strtolower($p['userid'], 'UTF-8')); ?>"><?php echo $e($p['userid']); ?></td>
                    <td data-value="<?php echo (int)$p['otherManagers']; ?>"><?php echo $p['otherManagers'] ? (int)$p['otherManagers'] : '-'; ?></td>
                </tr>
            <?php } ?>
            </tbody>
        </table></div>
        <?php if ($total > count($people)) { ?><p class="mgt-note"><?php echo $e(Text::t('The first {shown} of {total} are listed.', ['{shown}' => count($people), '{total}' => (int)$total])); ?></p><?php } ?>
    <?php } ?>

    <?php
    $chosen = [];
    foreach (['org', 'group', 'role', 'level'] as $kind) {
        foreach ($labels[$kind] as $c) { $chosen[] = [$kinds[$kind][1], $c['label'], $c['note'] !== '' ? Text::t($c['note']) : '']; }
    }
    if (!empty($labels['otherCompany'])) { $chosen[] = [Text::t('Other company'), Text::t('{n} people', ['{n}' => (int)$labels['otherCompany']]), Text::t('Registered under another company of this LMS: companies never see each other\'s people, so they are not in the team.')]; }
    if ($chosen) { ?>
        <h3 class="mgt-title"><?php echo $e(Text::t('Chosen for the team')); ?></h3>
        <div class="tm-table-wrap"><table class="tm-table">
            <thead><tr><th><?php echo $e(Text::t('Type')); ?></th><th><?php echo $e(Text::t('Name')); ?></th><th><?php echo $e(Text::t('Note')); ?></th></tr></thead>
            <tbody>
            <?php foreach ($chosen as [$type, $name, $note]) { ?>
                <tr><td><?php echo $e($type); ?></td><td><strong><?php echo $e($name); ?></strong></td><td><?php echo $note !== '' ? $e($note) : '-'; ?></td></tr>
            <?php } ?>
            </tbody>
        </table></div>
    <?php } ?>

    <?php if ($canManage) { ?>
        <form method="post" action="index.php?r=adm/managertools/removemanager" onsubmit="return confirm('<?php echo $e(Text::t('Remove this manager and their team? The people themselves are not changed.')); ?>');">
            <?php echo $csrf; ?>
            <input type="hidden" name="manager" value="<?php echo (int)$managerId; ?>">
            <button type="submit" class="forma-button forma-button-v1"><?php echo $e(Text::t('Remove this manager')); ?></button>
        </form>
    <?php } ?>
</div>
