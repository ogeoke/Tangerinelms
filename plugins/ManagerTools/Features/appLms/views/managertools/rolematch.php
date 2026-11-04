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
echo getContentHeader($t('My team'), [['label' => $t('My team'), 'url' => 'index.php?r=lms/managertools/show'], ['label' => $t('Role match'), 'url' => '#']], $t('Who in your team could take on a role.'));
$mgtTab = 'role';
include __DIR__ . '/_nav.php';
?>
<div class="mgt">
    <form method="get" action="index.php" class="mgt-card mgt-search">
        <input type="hidden" name="r" value="lms/managertools/rolematch">
        <div class="grow">
            <label for="mgt-role"><?php echo $e($t('Role to fill')); ?></label>
            <select id="mgt-role" name="role" class="form-control">
                <option value="0"><?php echo $e($t('Choose a role')); ?></option>
                <?php foreach ($roles as $r) { ?><option value="<?php echo (int)$r['id']; ?>" <?php echo (int)$roleId === (int)$r['id'] ? 'selected' : ''; ?>><?php echo $e($r['name']); ?></option><?php } ?>
            </select>
        </div>
        <button type="submit" class="forma-button"><?php echo $e($t('Show who matches')); ?></button>
    </form>

    <?php if (!$roles) { ?>
        <div class="mgt-card mgt-empty-state"><p><?php echo $e($t('There is no company role yet. An administrator creates them under Competences > Company roles.')); ?></p></div>
    <?php } elseif ($roleId > 0 && $result === null) { ?>
        <div class="mgt-flash is-error" role="status"><?php echo $e($t('That role was not found.')); ?></div>
    <?php } elseif ($result !== null) { ?>
        <?php if (!$result['requirements']) { ?>
            <div class="mgt-flash is-info"><?php echo $e($t('The role {role} does not ask for any skill yet, so a match cannot be worked out.', ['{role}' => $result['role']['name']])); ?></div>
        <?php } else { ?>
            <p class="mgt-note"><?php echo $e($t('{role} needs {n} skills: {list}. People are ranked by what is confirmed; people with little recorded are not marked down for it, they have a wider range.', ['{role}' => $result['role']['name'], '{n}' => count($result['requirements']), '{list}' => implode(', ', array_column($result['requirements'], 'name'))])); ?></p>
            <?php if (!$result['rows']) { ?><div class="mgt-card mgt-empty-state"><p><?php echo $e($t('Your team has nobody yet.')); ?></p></div><?php } ?>
            <?php foreach ($result['rows'] as $r) { $lo = (int)($r['confirmed'] ?? 0); $hi = (int)($r['potential'] ?? 0); ?>
                <div class="mgt-card mgt-match">
                    <div class="mgt-rank"><?php echo (int)$r['rank']; ?></div>
                    <div class="mgt-match-body">
                        <div class="mgt-match-top">
                            <a href="index.php?r=lms/managertools/employee&amp;id=<?php echo (int)$r['id']; ?>" class="mgt-person"><span class="mgt-av"><?php echo $e($r['initials']); ?></span><span><strong><?php echo $e($r['name']); ?></strong><?php echo $r['holds_role'] ? '<small>' . $e($t('Holds this role already')) . '</small>' : ''; ?></span></a>
                            <strong class="mgt-range"><?php echo $e($t('Match {lo}-{hi}%', ['{lo}' => $lo, '{hi}' => $hi])); ?></strong>
                        </div>
                        <div class="mgt-range-bar" title="<?php echo $e($t('Confirmed {lo}%, possible up to {hi}%', ['{lo}' => $lo, '{hi}' => $hi])); ?>"><span class="possible" style="width:<?php echo $hi; ?>%"></span><span class="confirmed" style="width:<?php echo $lo; ?>%"></span></div>
                        <div class="mgt-chips">
                            <?php foreach ($r['requirements'] as $q) { ?><span class="mgt-pill st-<?php echo $e($q['state']); ?>"><?php echo $e($q['name']); ?>: <?php echo $e($label[$q['state']]); ?></span><?php } ?>
                        </div>
                        <p class="mgt-text"><?php echo $e($r['text']); ?></p>
                        <a class="forma-button forma-button-v1" href="index.php?r=lms/managertools/employee&amp;id=<?php echo (int)$r['id']; ?>"><?php echo $e($t('Open page')); ?></a>
                    </div>
                </div>
            <?php } ?>
        <?php } ?>
    <?php } ?>
    <p class="mgt-note"><i class="ti ti-info-circle" aria-hidden="true"></i> <?php echo $e($t('A match is a guide for a conversation, not a decision. You see only the people assigned to you.')); ?></p>
</div>
