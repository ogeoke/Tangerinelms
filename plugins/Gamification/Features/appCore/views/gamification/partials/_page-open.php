<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = $gmfTitle ?? 'LMS Gamification';
$gmfSubtitle = $gmfSubtitle ?? null;
// Real getContentHeader() actions: an array of ['label','url','class','icon','type','attributes']
// items, each rendered as a native <a> or <button> — see lib/lib.template.php.
// This is the ONLY content getContentHeader() itself can place in its header
// row; it has no slot for arbitrary controls (confirmed by inspecting every
// real call site with populated actions across appCore/appLms/plugins — all
// of them are link/button actions, e.g. KnowledgeRepository's "New
// Knowledge"). Use this for real buttons (Rules: "New Reward Rule", Badges:
// "Create Badge", ...); it is empty on Overview.
$gmfActions = $gmfActions ?? [];
$gmfBreadcrumbs = $gmfBreadcrumbs ?? [
    ['label' => 'LMS Gamification', 'url' => 'index.php?r=adm/gamification/overview'],
    ['label' => $gmfTitle, 'url' => '#'],
];
// Optional page-owned HTML (e.g. Overview's period <select>) for a control
// that isn't a getContentHeader() action. Rendered as ordinary page content
// directly below the native header — the same place KnowledgeRepository
// puts its own filter bar (see knowledgerepo/show.php) — never inside
// getContentHeader()'s own markup.
$gmfFilterHtml = $gmfFilterHtml ?? '';

echo getContentHeader($gmfTitle, $gmfBreadcrumbs, $gmfSubtitle, $gmfActions);
?>
<div id="gmf-app">
    <?php if ($gmfFilterHtml !== ''): ?>
        <div class="gmf-header-filter"><?= $gmfFilterHtml ?></div>
    <?php endif; ?>
    <?php include __DIR__ . '/_nav.php'; ?>
    <div class="gmf-page-body">
