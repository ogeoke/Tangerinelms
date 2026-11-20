<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
$gmfTitle = $gmfTitle ?? 'Gamification';
$gmfSubtitle = $gmfSubtitle ?? '';

// The same header as the other learner pages; the breadcrumb follows the sidebar (Achievements > Gamification)
$gmfIsHub = $gmfTitle === 'Hub';
$gmfBreadcrumbs = [['label' => 'Achievements']];
$gmfBreadcrumbs[] = $gmfIsHub ? ['label' => 'Gamification'] : ['label' => 'Gamification', 'url' => 'index.php?r=lms/gamification/hub'];
if (!$gmfIsHub) {
    $gmfBreadcrumbs[] = ['label' => $gmfTitle];
}
echo getContentHeader(gmf_e($gmfIsHub ? 'Gamification' : $gmfTitle), $gmfBreadcrumbs, $gmfSubtitle ?: null);
?>
<div id="gmf-app">
    <div class="gmf-page">
        <?php include __DIR__ . '/_nav.php'; ?>
