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
$p = $page['person'];
echo getContentHeader($p['name'], [['label' => $t('My team'), 'url' => 'index.php?r=lms/managertools/show'], ['label' => $p['name'], 'url' => '#']]);
$hours = $page['hours']['seconds'];
$hoursText = floor($hours / 3600) . ' h' . ($hours % 3600 >= 60 ? ' ' . floor(($hours % 3600) / 60) . ' min' : '');
$sum = $page['skills_summary'];
$messages = ['sent' => $t('The recommendation was sent.'), 'notsent' => $t('Nothing was recommended. The person may already be enrolled, or the course is not available.')];
$statusLabel = ['pending' => $t('Sent, not started'), 'accepted' => $t('Accepted'), 'rejected' => $t('Not interested')];
$bar = static function (array $s): int {
    if ($s['state'] === S::MET) {
        return 100;
    }
    if ($s['state'] === S::UNKNOWN || $s['have'] === null) {
        return 0;
    }
    if ($s['evidence'] === 'self') {
        return (int)round(max(0, min(1, (float)$s['have'])) * 100);
    }

    return $s['need'] ? (int)round(max(0, min(1, (float)$s['have'] / (float)$s['need'])) * 100) : 0;
};
?>
<div class="mgt">
    <?php if (isset($messages[$msg])) { ?><div class="mgt-flash <?php echo $msg === 'notsent' ? 'is-error' : ''; ?>" role="status"><?php echo $e($messages[$msg]); ?></div><?php } ?>

    <div class="mgt-card mgt-head">
        <span class="mgt-av mgt-av-lg"><?php echo $e($p['initials']); ?></span>
        <div class="mgt-head-text">
            <h2><?php echo $e($p['name']); ?></h2>
            <p class="mgt-note"><?php echo $e($page['roles'] ? implode(', ', $page['roles']) : $t('No company role')); ?><?php echo $page['managers'] ? ' · ' . $e($t('Managed by {names}', ['{names}' => implode(', ', $page['managers'])])) : ''; ?></p>
        </div>
        <a class="forma-button forma-button-v1" href="index.php?r=lms/managertools/show"><?php echo $e($t('Back to my team')); ?></a>
    </div>

    <div class="mgt-stats">
        <div class="mgt-stat"><div class="v"><?php echo (int)$sum['met']; ?> / <?php echo (int)$sum['total']; ?></div><div class="l"><?php echo $e($t('Role skills met')); ?></div></div>
        <div class="mgt-stat"><div class="v"><?php echo $e($hoursText); ?></div><div class="l"><?php echo $e($t('Learning time, last {d} days', ['{d}' => (int)$page['hours']['days']])); ?></div></div>
        <div class="mgt-stat"><div class="v"><?php echo count($page['courses']['in_progress']); ?></div><div class="l"><?php echo $e($t('Courses in progress')); ?></div></div>
        <?php if ($page['badges']['available']) { ?><div class="mgt-stat"><div class="v"><?php echo count($page['badges']['items']); ?></div><div class="l"><?php echo $e($t('Badges')); ?></div></div><?php } ?>
        <div class="mgt-stat"><div class="v"><?php echo count($page['certificates']); ?></div><div class="l"><?php echo $e($t('Certificates')); ?></div></div>
    </div>

    <div class="mgt-grid">
        <div class="mgt-card">
            <h3><i class="ti ti-target-arrow" aria-hidden="true"></i> <?php echo $e($t('Skills against the role')); ?></h3>
            <?php if (!$page['skills']) { ?>
                <p class="mgt-empty"><?php echo $e($page['roles'] ? $t('The role of this person does not ask for any skill yet.') : $t('This person has no company role, so there is nothing to compare with.')); ?></p>
            <?php } ?>
            <?php foreach ($page['skills'] as $s) { ?>
                <div class="mgt-skill <?php echo (int)$focus === (int)$s['id_competence'] ? 'is-focus' : ''; ?>" id="skill-<?php echo (int)$s['id_competence']; ?>">
                    <span class="n"><?php echo $e($s['name']); ?></span>
                    <span class="mgt-bar"><span class="st-<?php echo $e($s['state']); ?>" style="width:<?php echo (int)$bar($s); ?>%"></span></span>
                    <span class="mgt-pill st-<?php echo $e($s['state']); ?>"><?php echo $e($label[$s['state']]); ?></span>
                </div>
            <?php } ?>
            <?php if ($page['skills']) { ?><p class="mgt-note"><?php echo $e($t('Each bar shows the level on record against the level the role needs. Where nothing is recorded it says "No data", never "Gap".')); ?></p><?php } ?>
            <?php if (!$page['shared']) { ?><p class="mgt-note"><?php echo $e($t('This person has not agreed to share the skills they list themselves, so only what the LMS verified is shown.')); ?></p><?php } ?>
        </div>

        <div class="mgt-card">
            <h3><i class="ti ti-school" aria-hidden="true"></i> <?php echo $e($t('Training progress')); ?></h3>
            <?php foreach ($page['courses']['in_progress'] as $c) { ?><div class="mgt-line"><span><?php echo $e($c['name']); ?></span><span class="mgt-note"><?php echo $c['since'] !== '' ? $e($t('since {d}', ['{d}' => $c['since']])) : ''; ?></span></div><?php } ?>
            <?php if (!$page['courses']['in_progress']) { ?><p class="mgt-empty"><?php echo $e($t('No course in progress.')); ?></p><?php } ?>
            <div class="mgt-line mgt-sep"><span><?php echo $e($t('Completed this year')); ?></span><strong><?php echo (int)$page['courses']['completed_year']; ?></strong></div>
            <div class="mgt-line"><span><?php echo $e($t('Completed in all')); ?></span><strong><?php echo (int)$page['courses']['completed_total']; ?></strong></div>
            <div class="mgt-line"><span><?php echo $e($t('Enrolled, not started')); ?></span><strong><?php echo count($page['courses']['subscribed']); ?></strong></div>
        </div>

        <div class="mgt-card">
            <h3><i class="ti ti-award" aria-hidden="true"></i> <?php echo $e($t('Badges and certificates')); ?></h3>
            <?php if ($page['badges']['available']) { ?>
                <div class="mgt-chips"><?php foreach ($page['badges']['items'] as $b) { ?><span class="mgt-chip"><?php echo $e($b['name']); ?></span><?php } ?></div>
                <?php if (!$page['badges']['items']) { ?><p class="mgt-empty"><?php echo $e($t('No badge yet.')); ?></p><?php } ?>
            <?php } ?>
            <?php foreach ($page['certificates'] as $c) { ?><div class="mgt-line"><span><?php echo $e($c['name']); ?><?php echo $c['course'] !== '' ? ' <small>' . $e($c['course']) . '</small>' : ''; ?></span><span class="mgt-note"><?php echo $e($c['on']); ?></span></div><?php } ?>
            <?php if (!$page['certificates']) { ?><p class="mgt-empty"><?php echo $e($t('No certificate yet.')); ?></p><?php } ?>
        </div>

        <div class="mgt-card">
            <h3><i class="ti ti-thumb-up" aria-hidden="true"></i> <?php echo $e($t('Recommended courses')); ?></h3>
            <?php foreach ($page['recommendations'] as $r) { ?>
                <div class="mgt-line"><span><?php echo $e($r['course']); ?></span><span class="mgt-pill st-<?php echo $r['status'] === 'rejected' ? 'unknown' : ($r['status'] === 'accepted' ? 'met' : 'self'); ?>"><?php echo $e($statusLabel[$r['status']] ?? $r['status']); ?> · <?php echo $e($r['on']); ?></span></div>
            <?php } ?>
            <?php if (!$page['recommendations']) { ?><p class="mgt-empty"><?php echo $e($t('Nothing recommended yet.')); ?></p><?php } ?>

            <?php if ($canRecommend && $suggestions) { ?>
                <form method="post" action="index.php?r=lms/managertools/recommend&amp;id=<?php echo (int)$p['id']; ?>" class="mgt-recommend">
                    <?php echo $csrf; ?>
                    <h4><?php echo $e($t('Recommend a course for a gap')); ?></h4>
                    <?php foreach ($page['skills'] as $s) { if (empty($suggestions[$s['id_competence']])) { continue; } ?>
                        <div class="mgt-kind"><?php echo $e($s['name']); ?></div>
                        <?php foreach ($suggestions[$s['id_competence']] as $c) { ?>
                            <label class="mgt-check"><input type="checkbox" name="courses[]" value="<?php echo (int)$c['id_course']; ?>"> <?php echo $e($c['name']); ?> <?php echo $c['code'] !== '' ? '<small>' . $e($c['code']) . '</small>' : ''; ?></label>
                        <?php } ?>
                    <?php } ?>
                    <button type="submit" class="forma-button"><?php echo $e($t('Recommend')); ?></button>
                    <p class="mgt-note"><?php echo $e($t('The person gets an e-mail and sees it on their dashboard, with the courses you recommended.')); ?></p>
                </form>
            <?php } elseif ($canRecommend && $page['skills']) { ?>
                <p class="mgt-note"><?php echo $e($t('No available course is linked to the skills to work on. An administrator can link courses to competences.')); ?></p>
            <?php } ?>
        </div>
    </div>
    <p class="mgt-note"><i class="ti ti-lock" aria-hidden="true"></i> <?php echo $e($t('Opening this page is recorded in the audit log. Skills the person lists themselves are shown only because they agreed to share them.')); ?></p>
</div>
