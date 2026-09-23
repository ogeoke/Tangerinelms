<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = $gmfTitle ?? 'LMS Gamification';
$gmfSubtitle = $gmfSubtitle ?? '';
$gmfShowDateFilter = $gmfShowDateFilter ?? false;
$gmfDateFilterOptions = $gmfDateFilterOptions ?? [];
$gmfDateFilterSelected = $gmfDateFilterSelected ?? '';
// Only the breadcrumb from the core header is used here — title/subtitle
// are rendered as part of #gmf-app below (gmf-page-head) so they can use
// the plugin's own large-heading treatment without touching the LMS's
// global .page-title styling.
echo getContentHeader('', [['label' => 'LMS Gamification', 'url' => 'index.php?r=adm/gamification/overview'], ['label' => $gmfTitle, 'url' => '#']], '', []);
?>
<div id="gmf-app">
    <div class="gmf-page-head">
        <div>
            <h1 class="gmf-page-head__title"><?= gmf_e($gmfTitle) ?></h1>
            <?php if ($gmfSubtitle): ?><p class="gmf-page-head__subtitle"><?= gmf_e($gmfSubtitle) ?></p><?php endif; ?>
        </div>
        <?php if ($gmfShowDateFilter && $gmfDateFilterOptions): ?>
            <label class="gmf-date-filter" for="gmf-page-period">
                <i data-lucide="calendar" aria-hidden="true"></i>
                <select id="gmf-page-period">
                    <?php foreach ($gmfDateFilterOptions as $key => $label): ?>
                        <option value="<?= gmf_e($key) ?>" <?= $key === $gmfDateFilterSelected ? 'selected' : '' ?>><?= gmf_e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <i data-lucide="chevron-down" aria-hidden="true"></i>
            </label>
        <?php endif; ?>
    </div>
    <?php include __DIR__ . '/_nav.php'; ?>
    <div class="gmf-page-body">
