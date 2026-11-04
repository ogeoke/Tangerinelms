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
<div class="mgt">
    <p><a class="forma-button forma-button-v1" href="index.php?r=adm/managertools/show"><i class="ti ti-arrow-left" aria-hidden="true"></i> <?php echo $e(Text::t('Back to managers')); ?></a></p>
    <?php if (isset($messages[$msg])) { ?><div class="mgt-flash <?php echo $msg === 'refused' ? 'is-error' : ''; ?>" role="status"><?php echo $e($messages[$msg]); ?></div><?php } ?>

    <div class="mgt-card">
        <div class="mgt-head">
            <div>
                <h3><?php echo $e($managerName); ?></h3>
                <p class="mgt-note"><?php echo $e(Text::t('{n} people in the team today', ['{n}' => (int)$total])); ?></p>
            </div>
            <?php if ($canManage) { ?><a class="forma-button" href="<?php echo $e($selectorUrl); ?>"><?php echo $e(Text::t('Add users')); ?></a><?php } ?>
        </div>
        <p class="mgt-note"><?php echo $e(Text::t('The team is everything chosen below. It updates by itself when people join or leave a chosen department, group or role. A person chosen twice counts once, and a manager is never in their own team.')); ?></p>

        <?php $anything = false; foreach ($kinds as $kind => [$icon, $title]) { if (!$labels[$kind]) { continue; } $anything = true; ?>
            <div class="mgt-kind"><i class="ti <?php echo $e($icon); ?>" aria-hidden="true"></i> <?php echo $e($title); ?></div>
            <div class="mgt-chips">
                <?php foreach ($labels[$kind] as $c) { ?><span class="mgt-chip"><?php echo $e($c['label']); ?><?php echo $c['note'] !== '' ? ' <small>' . $e($c['note']) . '</small>' : ''; ?></span><?php } ?>
            </div>
        <?php } ?>
        <?php if (!empty($labels['otherCompany'])) { $anything = true; ?>
            <p class="mgt-note"><i class="ti ti-alert-circle" aria-hidden="true"></i> <?php echo $e(Text::t('{n} chosen people belong to another company, so they are not in this team.', ['{n}' => (int)$labels['otherCompany']])); ?></p>
        <?php } ?>
        <?php if (!$anything) { ?><p class="mgt-empty"><?php echo $e(Text::t('Nothing is chosen yet.')); ?></p><?php } ?>
    </div>

    <h3 class="mgt-title"><?php echo $e(Text::t('The team today')); ?></h3>
    <?php if (!$people) { ?>
        <div class="mgt-card"><p class="mgt-empty"><?php echo $e(Text::t('Nobody yet.')); ?></p></div>
    <?php } else { ?>
        <div class="mgt-box">
            <table class="mgt-table">
                <thead><tr><th><?php echo $e(Text::t('Person')); ?></th><th><?php echo $e(Text::t('Username')); ?></th><th><?php echo $e(Text::t('Other managers')); ?></th></tr></thead>
                <tbody>
                <?php foreach ($people as $p) { ?>
                    <tr><td><?php echo $e($p['name']); ?></td><td><?php echo $e($p['userid']); ?></td><td><?php echo $p['otherManagers'] ? (int)$p['otherManagers'] : '-'; ?></td></tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
        <?php if ($total > count($people)) { ?><p class="mgt-note"><?php echo $e(Text::t('The first {shown} of {total} are listed.', ['{shown}' => count($people), '{total}' => (int)$total])); ?></p><?php } ?>
        <?php if ($sharedWithOthers) { ?><p class="mgt-note"><?php echo $e(Text::t('{n} of these people also have another manager.', ['{n}' => (int)$sharedWithOthers])); ?></p><?php } ?>
    <?php } ?>

    <?php if ($canManage) { ?>
        <form method="post" action="index.php?r=adm/managertools/removemanager" onsubmit="return confirm('<?php echo $e(Text::t('Remove this manager and their team? The people themselves are not changed.')); ?>');">
            <?php echo $csrf; ?>
            <input type="hidden" name="manager" value="<?php echo (int)$managerId; ?>">
            <button type="submit" class="forma-button forma-button-v1"><?php echo $e(Text::t('Remove this manager')); ?></button>
        </form>
    <?php } ?>
</div>
