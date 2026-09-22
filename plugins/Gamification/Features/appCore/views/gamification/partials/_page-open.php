<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = $gmfTitle ?? 'LMS Gamification';
$gmfSubtitle = $gmfSubtitle ?? '';
echo getContentHeader($gmfTitle, [['label' => 'LMS Gamification', 'url' => 'index.php?r=adm/gamification/overview'], ['label' => $gmfTitle, 'url' => '#']], $gmfSubtitle, []);
?>
<div id="gmf-app">
    <?php include __DIR__ . '/_nav.php'; ?>
    <div class="gmf-page-body">
