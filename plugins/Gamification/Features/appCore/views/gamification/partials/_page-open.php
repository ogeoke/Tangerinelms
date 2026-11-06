<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
$gmfTitle = $gmfTitle ?? 'LMS Gamification';
$gmfSubtitle = $gmfSubtitle ?? null;
// Real getContentHeader() actions: an array of ['label','url','class','icon','type','attributes']
// items, each rendered as a native <a> or <button> — see lib/lib.template.php.
// This is the ONLY content getContentHeader() itself can place in its header
// row; it has no slot for arbitrary controls (confirmed by inspecting every
// real call site with populated actions across appCore/appLms/plugins — all
// of them are link/button actions, e.g. KnowledgeRepository's "New
// Knowledge"). Every page sets its own $gmfActions before including this
// partial - e.g. a future "New Reward Rule" button on Rules, or Overview's
// period-filter dropdown button (see overview.php); it defaults to none.
$gmfActions = $gmfActions ?? [];
$gmfBreadcrumbs = $gmfBreadcrumbs ?? [
    ['label' => 'LMS Gamification', 'url' => 'index.php?r=adm/gamification/overview'],
    ['label' => $gmfTitle, 'url' => '#'],
];

echo getContentHeader($gmfTitle, $gmfBreadcrumbs, $gmfSubtitle, $gmfActions);
?>
<div id="gmf-app">
    <?php include __DIR__ . '/_nav.php'; ?>
    <div class="gmf-page-body">
    <?php if (!empty($defaultsStatus['message'])) { gmf_defaults_notice($defaultsStatus); } ?>
