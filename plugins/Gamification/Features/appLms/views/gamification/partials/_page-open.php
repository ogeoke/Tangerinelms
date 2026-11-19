<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
$gmfTitle = $gmfTitle ?? 'Gamification';
$gmfSubtitle = $gmfSubtitle ?? '';
?>
<div id="gmf-app">
    <div class="gmf-page">
        <?php if (function_exists('useNewUi') && useNewUi()): ?>
            <?php // 1Gov: breadcrumb follows the learner sidebar (Achievements > Gamification), like the other learner pages ?>
            <nav aria-label="breadcrumb" class="gmf-page__crumbs">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="index.php"><?php echo use1GovBranding() ? 'Overview' : 'Dashboard'; ?></a></li>
                    <li class="breadcrumb-item">Achievements</li>
                    <?php if ($gmfTitle === 'Hub'): ?>
                        <li class="breadcrumb-item active" aria-current="page">Gamification</li>
                    <?php else: ?>
                        <li class="breadcrumb-item"><a href="index.php?r=lms/gamification/hub">Gamification</a></li>
                        <li class="breadcrumb-item active" aria-current="page"><?= gmf_e($gmfTitle) ?></li>
                    <?php endif; ?>
                </ol>
            </nav>
        <?php endif; ?>
        <div class="gmf-page__header">
            <div>
                <h1 class="gmf-page__title"><i data-lucide="trophy" aria-hidden="true"></i> <?= gmf_e($gmfTitle) ?></h1>
                <?php if ($gmfSubtitle): ?><p class="gmf-page__subtitle"><?= gmf_e($gmfSubtitle) ?></p><?php endif; ?>
            </div>
        </div>
        <?php include __DIR__ . '/_nav.php'; ?>
