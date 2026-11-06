<?php
use Plugin\ManagerTools\Skills\SkillsService as S;
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$label = [S::MET => $t('Met'), S::SELF => $t('Met (self)'), S::CLOSE => $t('1 short'), S::GAP => $t('Gap'), S::UNKNOWN => $t('No data')];
echo getContentHeader($t('My team'), [['label' => $t('My team'), 'url' => '#']], $t('The skills of your team against what each role needs.'));
$mgtTab = 'team';
include __DIR__ . '/_nav.php';
$rows = $matrix['rows'];
$cols = $matrix['columns'];
$sum = $matrix['summary'];
$tot = $sum['totals'];
?>
<div class="mgt tm-page">
    <?php if (!$rows) { ?>
        <div class="mgt-card mgt-empty-state"><h3><?php echo $e($t('Your team has nobody yet')); ?></h3><p><?php echo $e($t('Ask an administrator to choose the people you manage. People who join a chosen department, group or role will appear by themselves.')); ?></p></div>
    <?php } else { ?>
        <div class="mgt-stats">
            <div class="mgt-stat"><div class="v"><?php echo (int)$sum['people']; ?></div><div class="l"><?php echo $e($t('People')); ?></div></div>
            <div class="mgt-stat"><div class="v"><?php echo (int)$sum['with_attention']; ?></div><div class="l"><?php echo $e($t('Need attention')); ?></div></div>
            <div class="mgt-stat"><div class="v"><?php echo (int)(($tot[S::MET] ?? 0) + ($tot[S::SELF] ?? 0)); ?></div><div class="l"><?php echo $e($t('Skills met')); ?></div></div>
            <div class="mgt-stat"><div class="v"><?php echo (int)(($tot[S::GAP] ?? 0) + ($tot[S::CLOSE] ?? 0)); ?></div><div class="l"><?php echo $e($t('Gaps')); ?></div></div>
        </div>

        <?php if ($matrix['setup']['people_without_role'] || $matrix['setup']['roles_without_requirements']) { ?>
            <div class="mgt-flash is-info" role="note">
                <?php if ($matrix['setup']['people_without_role']) { ?><div><?php echo $e($t('{n} people have no company role, so there is nothing to compare them with.', ['{n}' => (int)$matrix['setup']['people_without_role']])); ?></div><?php } ?>
                <?php if ($matrix['setup']['roles_without_requirements']) { ?><div><?php echo $e($t('These roles do not ask for any skill yet: {roles}. An administrator can add them under Competences > Company roles.', ['{roles}' => implode(', ', $matrix['setup']['roles_without_requirements'])])); ?></div><?php } ?>
            </div>
        <?php } ?>

        <div class="mgt-legend" aria-label="<?php echo $e($t('Legend')); ?>">
            <span class="mgt-pill st-met"><?php echo $e($t('Meets the role')); ?></span>
            <span class="mgt-pill st-self"><?php echo $e($t('Declared by the person, not verified')); ?></span>
            <span class="mgt-pill st-close"><?php echo $e($t('Close: {p}% of the level or more', ['{p}' => (int)$close])); ?></span>
            <span class="mgt-pill st-gap"><?php echo $e($t('Gap')); ?></span>
            <span class="mgt-pill st-unknown"><?php echo $e($t('No data yet')); ?></span>
        </div>

        <?php if (!$cols) { ?>
            <div class="mgt-card mgt-empty-state"><p><?php echo $e($t('Nobody in your team has a company role with skills yet, so there is nothing to show in the matrix.')); ?></p></div>
        <?php } else { ?>
            <div class="mgt-desktop">
            <div class="tm-listbar">
                <div class="tm-searchbox tm-searchbox--right">
                    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input type="search" id="mgt-matrix-search" placeholder="<?php echo $e($t('Search users...')); ?>" aria-label="<?php echo $e($t('Search users...')); ?>" autocomplete="off">
                </div>
            </div>
            <div class="tm-table-wrap">
                <table class="mgt-matrix tm-paged" id="mgt-matrix" data-search="mgt-matrix-search"<?php echo Text::pagerAttrs('Showing {from} - {to} of {total} users.'); ?>>
                    <thead>
                    <tr>
                        <th class="who"><?php echo $e($t('Person')); ?></th>
                        <?php foreach ($cols as $c) { ?><th title="<?php echo $e($t('{n} of your team need this skill', ['{n}' => (int)$c['needed_by']])); ?>"><span><?php echo $e($c['name']); ?></span></th><?php } ?>
                        <th class="num"><?php echo $e($t('To work on')); ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $r) { ?>
                        <tr>
                            <td class="who">
                                <a href="index.php?r=lms/managertools/employee&amp;id=<?php echo (int)$r['id']; ?>" class="mgt-person"><span class="mgt-av"><?php echo $e($r['initials']); ?></span><span><strong><?php echo $e($r['name']); ?></strong><small><?php echo $e($r['roles'] ? implode(', ', $r['roles']) : $t('No company role')); ?></small></span></a>
                            </td>
                            <?php foreach ($cols as $c) { $st = $r['cells'][$c['id']] ?? null; ?>
                                <td><?php if ($st === null) { ?><span class="mgt-dash">-</span><?php } else { ?><a class="mgt-cell st-<?php echo $e($st); ?>" href="index.php?r=lms/managertools/employee&amp;id=<?php echo (int)$r['id']; ?>&amp;skill=<?php echo (int)$c['id']; ?>"><?php echo $e($label[$st]); ?></a><?php } ?></td>
                            <?php } ?>
                            <td class="num"><?php echo (int)$r['attention']; ?></td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            </div>
            <?php if ($matrix['hidden_columns']) { ?><p class="mgt-note"><?php echo $e($t('{n} more skills are not shown: the ones most people lack come first.', ['{n}' => (int)$matrix['hidden_columns']])); ?></p><?php } ?>

            <div class="mgt-mobile">
                <?php foreach ($rows as $r) { ?>
                    <a class="mgt-card mgt-person-card" href="index.php?r=lms/managertools/employee&amp;id=<?php echo (int)$r['id']; ?>">
                        <span class="mgt-person"><span class="mgt-av"><?php echo $e($r['initials']); ?></span><span><strong><?php echo $e($r['name']); ?></strong><small><?php echo $e($r['roles'] ? implode(', ', $r['roles']) : $t('No company role')); ?></small></span></span>
                        <span class="mgt-person-counts">
                            <?php foreach ([S::GAP, S::CLOSE, S::UNKNOWN, S::MET] as $st) { $n = ($r['counts'][$st] ?? 0) + ($st === S::MET ? ($r['counts'][S::SELF] ?? 0) : 0); if ($n) { ?><span class="mgt-pill st-<?php echo $e($st); ?>"><?php echo (int)$n; ?> <?php echo $e($label[$st]); ?></span><?php } } ?>
                        </span>
                    </a>
                <?php } ?>
            </div>
        <?php } ?>
    <?php } ?>
    <p class="mgt-note"><i class="ti ti-lock" aria-hidden="true"></i> <?php echo $e($t('You see only the people assigned to you. Opening a person\'s page is recorded in the audit log.')); ?></p>
</div>
