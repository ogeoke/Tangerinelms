<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
$gmfTitle = $gmfTitle ?? 'LMS Gamification';
$gmfSubtitle = $gmfSubtitle ?? '';
?>
<div id="gmf-app">
    <div class="gmf-page">
        <div class="gmf-page__header">
            <div>
                <h1 class="gmf-page__title"><i data-lucide="trophy" aria-hidden="true"></i> <?= gmf_e($gmfTitle) ?></h1>
                <?php if ($gmfSubtitle): ?><p class="gmf-page__subtitle"><?= gmf_e($gmfSubtitle) ?></p><?php endif; ?>
            </div>
        </div>
        <?php include __DIR__ . '/_nav.php'; ?>
