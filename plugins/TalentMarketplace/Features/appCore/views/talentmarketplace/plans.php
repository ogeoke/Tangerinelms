<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
// the LMS course enrolment status: 0 subscribed, 1 in progress, 2 completed
$progress = [0 => $t('Enrolled'), 1 => $t('In progress'), 2 => $t('Completed')];
$sortIcon = '<svg class="tm-sort-icon" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 9l4-4 4 4M8 15l4 4 4-4"/></svg>';
$tmTab = 'plans';
echo getContentHeader($t('Development plans'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=adm/talentmarketplace/show'], ['label' => $t('Development plans'), 'url' => '#']], $t('Courses employees have chosen to develop their skills.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <div class="tm-info tm-info--rich" role="note">
        <svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 11v6M12 7.5v.01"/></svg>
        <div>
            <strong><?= $e($t('Adding a course does not enrol an employee.')) ?></strong>
            <span><?= $e($t('Employees enrol themselves when the course allows it. Otherwise, an administrator enrols them from the course.')) ?></span>
        </div>
    </div>
    <p class="tm-mailnote">
        <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
        <span><?= $e($t('Administrators receive one daily summary email.')) ?></span>
        <span class="tm-mailnote-sep" aria-hidden="true"></span>
        <span><a href="index.php?modname=event_manager&amp;op=main"><?= $e($t('Manage in Settings > Event manager.')) ?></a> <?= $e($t('It can be switched off or reworded.')) ?></span>
    </p>

    <div class="tm-listbar tm-listbar--plans">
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
        <div class="tm-searchbox tm-searchbox--right">
            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input type="search" id="tm-plan-search" placeholder="<?= $e($t('Search employee or course...')) ?>" aria-label="<?= $e($t('Search employee or course...')) ?>" autocomplete="off">
        </div>
    </div>

    <?php if (!$items): ?>
        <p class="tm-empty"><?= $e($t('Nobody has chosen a course yet.')) ?></p>
    <?php else: ?>
        <div class="tm-table-wrap tm-table-wrap--menu"><table class="tm-table tm-paged tm-sortable" id="tm-plans" data-search="tm-plan-search"<?= Text::pagerAttrs('Showing {from} - {to} of {total} courses chosen.') ?>>
            <thead><tr>
                <th data-sort="text"><?= $e($t('Employee')) ?> <?= $sortIcon ?></th>
                <th data-sort="text"><?= $e($t('Course')) ?> <?= $sortIcon ?></th>
                <th data-sort="text"><?= $e($t('For role')) ?> <?= $sortIcon ?></th>
                <th data-sort="num"><?= $e($t('Chosen on')) ?> <?= $sortIcon ?></th>
                <th data-sort="num"><?= $e($t('LMS enrolment')) ?> <?= $sortIcon ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($items as $i): ?>
                <?php
                $name = trim($i['firstname'] . ' ' . $i['lastname']) ?: ltrim((string)$i['userid'], '/');
                $when = strtotime((string)$i['added_at']);
                $role = (string)($i['vacancy_role'] ?? '') !== '' ? (string)$i['vacancy_role'] : (string)($i['competence_name'] ?? '');
                $state = $i['enrolment_status'] === null ? -1 : (int)$i['enrolment_status'];
                ?>
                <tr>
                    <td data-value="<?= $e(mb_strtolower($name, 'UTF-8')) ?>"><strong><?= $e($name) ?></strong><span class="tm-sub"><?= $e(ltrim((string)$i['userid'], '/')) ?></span></td>
                    <td data-value="<?= $e(mb_strtolower((string)$i['course_name'], 'UTF-8')) ?>"><?= $e($i['course_name']) ?><?= (string)$i['course_code'] !== '' ? '<span class="tm-sub">(' . $e($i['course_code']) . ')</span>' : '' ?></td>
                    <td data-value="<?= $e(mb_strtolower($role, 'UTF-8')) ?>">
                        <?php if ($role === ''): ?>
                            <span class="tm-muted">-</span>
                        <?php elseif ((int)($i['vacancy_id'] ?? 0) > 0): ?>
                            <a class="tm-rolelink" href="index.php?r=adm/talentmarketplace/applicants&amp;id=<?= (int)$i['vacancy_id'] ?>" title="<?= $e($i['vacancy_title'] ?? '') ?>"><?= $e($role) ?></a>
                        <?php else: ?>
                            <span class="tm-rolelink"><?= $e($role) ?></span>
                        <?php endif; ?>
                    </td>
                    <td data-value="<?= (int)$when ?>"><?= $e($when ? date('j M Y', $when) : '') ?></td>
                    <td data-value="<?= (int)$state ?>">
                        <?php if ($state === -1): ?>
                            <span class="tm-status tm-status--sm tm-status--none"><?= $e($t('Not enrolled yet')) ?></span>
                        <?php elseif ($state === 1): ?>
                            <span class="tm-status tm-status--sm tm-status--progress"><?= $e($progress[1]) ?></span>
                        <?php else: ?>
                            <span class="tm-status tm-status--sm tm-status--selected"><?= $e($progress[$state] ?? $t('Enrolled')) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
