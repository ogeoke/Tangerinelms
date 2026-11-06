<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$statusLabel = [
    'draft' => $t('Draft'), 'published' => $t('Published'), 'closed' => $t('Closed'), 'filled' => $t('Filled'), 'cancelled' => $t('Cancelled'),
];
$day = static function (?string $date): string {
    $time = $date ? strtotime($date) : false;

    return $time ? date('j M Y', $time) : '-';
};
$counts = [];
foreach ($vacancies as $v) {
    $counts[$v['status']] = ($counts[$v['status']] ?? 0) + 1;
}
$total = count($vacancies);
$sortIcon = '<svg class="tm-sort-icon" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 9l4-4 4 4M8 15l4 4 4-4"/></svg>';
$tmTab = 'show';
echo getContentHeader($t('Talent Marketplace'), [['label' => $t('Talent Marketplace'), 'url' => '#']], $t('Manage internal vacancies and review applications.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <?php if (!$enabled): ?>
        <div class="tm-flash tm-flash--warn"><?= $e($t('The marketplace is switched off, so employees do not see it yet. Switch it on under Settings when your company roles and competences are ready.')) ?></div>
    <?php endif; ?>

    <div class="tm-listbar">
        <div class="tm-searchbox">
            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input type="search" id="tm-search" placeholder="<?= $e($t('Search vacancies...')) ?>" aria-label="<?= $e($t('Search vacancies...')) ?>" autocomplete="off">
        </div>
        <form method="get" action="index.php" class="tm-filter">
            <input type="hidden" name="r" value="adm/talentmarketplace/show">
            <label for="tm-status"><?= $e($t('Show')) ?></label>
            <select id="tm-status" name="status" onchange="this.form.submit()">
                <option value=""><?= $e($t('All vacancies')) ?></option>
                <?php foreach ($statusLabel as $key => $label): ?>
                    <option value="<?= $e($key) ?>"<?= $filter === $key ? ' selected' : '' ?>><?= $e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="forma-button forma-button--border"><?= $e($t('Show')) ?></button></noscript>
        </form>
        <div class="tm-counts" aria-label="<?= $e($t('Vacancies by status')) ?>">
            <span><?= $e($t('{n} vacancies', ['{n}' => $total])) ?></span>
            <?php foreach ($statusLabel as $key => $label): ?>
                <?php if (!empty($counts[$key])): ?><span class="tm-count tm-count--<?= $e($key) ?>"><?= (int)$counts[$key] ?> <?= $e($label) ?></span><?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php if ($canManage): ?>
            <a class="forma-button forma-button--active tm-new" href="index.php?r=adm/talentmarketplace/edit"><?= $e($t('New vacancy')) ?></a>
        <?php endif; ?>
    </div>

    <?php if (!$vacancies): ?>
        <p class="tm-empty"><?= $e($t('There are no vacancies yet.')) ?></p>
    <?php else: ?>
        <div class="tm-table-wrap tm-table-wrap--menu">
            <table class="tm-table tm-sortable" id="tm-vacancies" data-total="<?= (int)$total ?>">
                <thead>
                    <tr>
                        <th data-sort="text"><?= $e($t('Vacancy')) ?> <?= $sortIcon ?></th>
                        <th data-sort="text"><?= $e($t('Company role')) ?> <?= $sortIcon ?></th>
                        <th data-sort="text"><?= $e($t('Status')) ?> <?= $sortIcon ?></th>
                        <th data-sort="num"><?= $e($t('Places')) ?> <?= $sortIcon ?></th>
                        <th data-sort="num"><?= $e($t('Apply by')) ?> <?= $sortIcon ?></th>
                        <th data-sort="num"><?= $e($t('Applications')) ?> <?= $sortIcon ?></th>
                        <?php if ($canReview): ?><th data-sort="num"><?= $e($t('Recommended')) ?> <?= $sortIcon ?></th><?php endif; ?>
                        <th><?= $e($t('Actions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($vacancies as $v): ?>
                    <?php
                    $apply = $v['apply_by'] ? strtotime((string)$v['apply_by']) : 0;
                    $canEdit = $canManage && !in_array($v['status'], ['closed', 'cancelled'], true);
                    $menu = [];
                    if ($canManage) {
                        if (in_array($v['status'], ['draft', 'closed'], true)) {
                            $menu[] = ['publish', $t('Publish vacancy'), 'check'];
                        }
                        if (in_array($v['status'], ['published', 'filled'], true)) {
                            $menu[] = ['close', $t('Close vacancy'), 'ban'];
                        }
                        if ($v['status'] !== 'cancelled') {
                            $menu[] = ['cancel', $t('Cancel vacancy'), 'trash'];
                        }
                    }
                    ?>
                    <tr>
                        <td data-value="<?= $e(mb_strtolower((string)$v['title'], 'UTF-8')) ?>">
                            <strong><?= $e($v['title']) ?></strong>
                            <?php if (!empty($v['role_changed'])): ?>
                                <div class="tm-note"><?= $e($t('The company role has changed since the requirements were copied. Open the vacancy to review them.')) ?></div>
                            <?php endif; ?>
                        </td>
                        <td data-value="<?= $e(mb_strtolower((string)$v['role_name'], 'UTF-8')) ?>"><?= $e($v['role_name']) ?></td>
                        <td data-value="<?= $e($v['status']) ?>">
                            <span class="tm-status tm-status--sm tm-status--<?= $e($v['status']) ?>">
                                <?php if ($v['status'] === 'filled'): ?>
                                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" fill="currentColor" stroke="none"/><path d="M8 12.5l3 3 5-6" stroke="#fff"/></svg>
                                <?php endif; ?>
                                <?= $e($statusLabel[$v['status']] ?? $v['status']) ?>
                            </span>
                        </td>
                        <td data-value="<?= (int)$v['places_taken'] ?>"><?= (int)$v['places_taken'] ?> <?= $e($t('of')) ?> <?= (int)$v['places_total'] ?></td>
                        <td data-value="<?= (int)$apply ?>"><?= $e($day($v['apply_by'])) ?></td>
                        <td data-value="<?= (int)$v['applications'] ?>">
                            <?php if ($canReview && (int)$v['applications'] > 0): ?>
                                <a class="tm-applink" href="index.php?r=adm/talentmarketplace/applicants&amp;id=<?= (int)$v['id'] ?>" title="<?= $e($t('Open the applications')) ?>"><?= (int)$v['applications'] ?> <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></a>
                            <?php else: ?>
                                <span class="<?= (int)$v['applications'] === 0 ? 'tm-muted' : '' ?>"><?= (int)$v['applications'] ?></span>
                            <?php endif; ?>
                        </td>
                        <?php if ($canReview): ?>
                            <td data-value="<?= (int)($v['recommended'] ?? -1) ?>">
                                <?php if (($v['recommended'] ?? null) === null): ?>
                                    <span class="tm-muted">-</span>
                                <?php else: ?>
                                    <a class="tm-applink" href="index.php?r=adm/talentmarketplace/<?= $v['status'] === 'published' ? 'applicants' : 'edit' ?>&amp;id=<?= (int)$v['id'] ?>" title="<?= $e($t('Open the recommended employees')) ?>"><?= (int)$v['recommended'] ?><?= (int)$v['recommended'] >= 99 ? '+' : '' ?></a>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td class="tm-actions">
                            <div class="tm-rowactions">
                                <?php if ($canEdit): ?>
                                    <a class="tm-editlink" href="index.php?r=adm/talentmarketplace/edit&amp;id=<?= (int)$v['id'] ?>">
                                        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l4-1 11-11a2.1 2.1 0 0 0-3-3L5 16l-1 4z"/><path d="M14 7l3 3"/></svg>
                                        <?= $e($t('Edit')) ?>
                                    </a>
                                <?php endif; ?>
                                <?php if ($menu): ?>
                                    <details class="tm-kebab">
                                        <summary aria-label="<?= $e($t('More actions')) ?>" title="<?= $e($t('More actions')) ?>">
                                            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="currentColor"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>
                                        </summary>
                                        <div class="tm-kebab-menu">
                                            <?php foreach ($menu as [$action, $label, $icon]): ?>
                                                <form method="post" action="index.php?r=adm/talentmarketplace/<?= $e($action) ?>"<?= $action === 'cancel' ? ' onsubmit="return confirm(\'' . $e($t('Cancel this vacancy?')) . '\');"' : '' ?>>
                                                    <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                                                    <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                                    <button type="submit">
                                                        <?php if ($icon === 'ban'): ?><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/></svg>
                                                        <?php elseif ($icon === 'trash'): ?><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>
                                                        <?php else: ?><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/></svg><?php endif; ?>
                                                        <?= $e($label) ?>
                                                    </button>
                                                </form>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="tm-listfoot">
                <p class="tm-showing" id="tm-showing" data-template="<?= $e($t('Showing {from} - {to} of {total} vacancies.')) ?>"><?= $e($t('Showing {from} - {to} of {total} vacancies.', ['{from}' => 1, '{to}' => $total, '{total}' => $total])) ?></p>
                <div class="tm-pager" id="tm-pager" data-rows="<?= $e($t('Rows per page')) ?>" data-label="<?= $e($t('Pages')) ?>" data-prev="<?= $e($t('Previous page')) ?>" data-next="<?= $e($t('Next page')) ?>"></div>
            </div>
        </div>
    <?php endif; ?>
</div>
