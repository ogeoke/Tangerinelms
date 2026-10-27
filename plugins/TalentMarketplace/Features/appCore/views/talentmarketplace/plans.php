<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
// the LMS course enrolment status: 0 subscribed, 1 in progress, 2 completed
$progress = [0 => $t('Enrolled'), 1 => $t('In progress'), 2 => $t('Completed')];
$tmTab = 'plans';
echo getContentHeader($t('Development plans'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=adm/talentmarketplace/show'], ['label' => $t('Development plans'), 'url' => '#']], $t('The courses employees chose to close a gap.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <p><?= $e($t('Adding a course to a plan does not enrol anybody. If the course allows it, the employee enrols themselves; otherwise an administrator enrols them from the course. Administrators also get one summary e-mail a day (Settings > Event manager: it can be switched off or reworded).')) ?></p>

    <div class="tm-toolbar">
        <form method="get" action="index.php" class="tm-filter">
            <input type="hidden" name="r" value="adm/talentmarketplace/plans">
            <label for="tm-show"><?= $e($t('Show')) ?></label>
            <select id="tm-show" name="show" onchange="this.form.submit()">
                <option value=""<?= $filter === '' ? ' selected' : '' ?>><?= $e($t('All courses chosen')) ?></option>
                <option value="notenrolled"<?= $filter === 'notenrolled' ? ' selected' : '' ?>><?= $e($t('Not enrolled yet')) ?></option>
                <option value="enrolled"<?= $filter === 'enrolled' ? ' selected' : '' ?>><?= $e($t('Already enrolled')) ?></option>
            </select>
            <noscript><button type="submit" class="forma-button forma-button--border"><?= $e($t('Show')) ?></button></noscript>
        </form>
    </div>

    <?php if (!$items): ?>
        <p class="tm-empty"><?= $e($t('Nobody has chosen a course yet.')) ?></p>
    <?php else: ?>
        <div class="tm-table-wrap"><table class="tm-table tm-paged" id="tm-plans"<?= Text::pagerAttrs('Showing {from} - {to} of {total} courses chosen.') ?>>
            <thead><tr>
                <th><?= $e($t('Employee')) ?></th>
                <th><?= $e($t('Course')) ?></th>
                <th><?= $e($t('For')) ?></th>
                <th><?= $e($t('Chosen on')) ?></th>
                <th><?= $e($t('Enrolment in the LMS')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($items as $i): ?>
                <?php $name = trim($i['firstname'] . ' ' . $i['lastname']) ?: ltrim((string)$i['userid'], '/'); ?>
                <tr>
                    <td><strong><?= $e($name) ?></strong> <span class="tm-muted"><?= $e(ltrim((string)$i['userid'], '/')) ?></span></td>
                    <td><?= $e($i['course_name']) ?><?= (string)$i['course_code'] !== '' ? ' <span class="tm-muted">(' . $e($i['course_code']) . ')</span>' : '' ?></td>
                    <td>
                        <?php if ((string)($i['vacancy_title'] ?? '') !== ''): ?>
                            <a href="index.php?r=adm/talentmarketplace/applicants&amp;id=<?= (int)$i['vacancy_id'] ?>"><?= $e($i['vacancy_title']) ?></a>
                        <?php elseif ((string)($i['competence_name'] ?? '') !== ''): ?>
                            <?= $e($i['competence_name']) ?>
                        <?php else: ?>-<?php endif; ?>
                    </td>
                    <td><?= $e(strtotime((string)$i['added_at']) ? date('j M Y', strtotime((string)$i['added_at'])) : '') ?></td>
                    <td>
                        <?php if ($i['enrolment_status'] === null): ?>
                            <span class="tm-badge tm-badge--submitted"><?= $e($t('Not enrolled yet')) ?></span>
                        <?php else: ?>
                            <span class="tm-badge tm-badge--published"><?= $e($progress[(int)$i['enrolment_status']] ?? $t('Enrolled')) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
