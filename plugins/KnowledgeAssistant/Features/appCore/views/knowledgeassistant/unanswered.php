<?php
$statusBadgeClasses = ['open' => 'is-open', 'reviewing' => 'is-reviewing', 'resolved' => 'is-resolved', 'ignored' => 'is-ignored'];
$confidenceBadgeClasses = ['high' => 'is-high', 'medium' => 'is-medium', 'low' => 'is-low', 'none' => 'is-none'];
$krEscape = static function ($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
$from = $total > 0 ? $startIndex + 1 : 0;
$to = min($startIndex + $perPage, $total);
?>
<?php echo getContentHeader('Unanswered Questions', [['label' => 'Knowledge AI Assistant', 'url' => 'index.php?r=adm/knowledgeassistant/show'], ['label' => 'Unanswered Questions', 'url' => '#']], 'Review repeated low-confidence Knowledge Repository questions.', []); ?>
<?php $active = 'unanswered';
include __DIR__ . '/_tabs.php'; ?>
<form class="ka-card ka-gap-filters" method="get" action="index.php"><input type="hidden" name="r"
                                                         value="adm/knowledgeassistant/unanswered"><label>Status <select
                name="status">
            <option value="">All</option><?php foreach (['open', 'reviewing', 'resolved', 'ignored'] as $value): ?>
                <option
                value="<?= $value ?>" <?= $statusFilter === $value ? 'selected' : '' ?>><?= ucfirst($value) ?></option><?php endforeach; ?>
        </select></label><label>Confidence <select name="confidence">
            <option value="">All</option>
            <?php foreach (['high', 'medium', 'low', 'none'] as $value): ?><option value="<?= $value ?>" <?= $confidenceFilter === $value ? 'selected' : '' ?>><?= ucfirst($value) ?></option><?php endforeach; ?>
        </select></label>
    <input type="hidden" name="per_page" value="<?= (int)$perPage ?>"><input type="hidden" name="page" value="1">
    <button class="forma-button">Filter</button>
</form>
<div class="ka-card ka-unanswered-admin" data-url="index.php?r=adm/knowledgeassistant/updateunansweredstatus"
     data-authentic-request="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>">
    <div class="ka-admin-status" role="status"></div>
    <header class="ka-gap-table-toolbar"><span>Showing <?= (int)$from ?>&ndash;<?= (int)$to ?> of <?= (int)$total ?> unanswered questions</span><?php
        $queryParams = ['r' => 'adm/knowledgeassistant/unanswered', 'status' => $statusFilter, 'confidence' => $confidenceFilter];
        $selectId = 'ka_unanswered_per_page';
        include \Plugin\KnowledgeRepository\Plugin::adminView('knowledgerepo/partials/_per_page.php');
    ?></header>
    <div class="ka-table-wrap table-responsive">
        <table class="ka-table ka-unanswered-table">
            <thead>
            <tr>
                <th>Question</th>
                <th>Times Asked</th>
                <th>Confidence</th>
                <th>Best Match</th>
                <th>First Seen</th>
                <th>Last Seen</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody><?php foreach ($questions as $question): ?><?php $gapStatus = strtolower((string)($question['status'] ?? 'open'));
                $gapStatusClass = $statusBadgeClasses[$gapStatus] ?? 'is-unknown'; ?>
                <tr data-id="<?= (int)$question['id'] ?>">
                <td class="ka-gap-question"><?= htmlspecialchars($question['sample_question'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="ka-gap-count"><?= (int)$question['occurrence_count'] ?></td>
                <?php $confidence = strtolower((string)($question['last_confidence_level'] ?? 'none')); ?><td><span class="ka-gap-confidence-badge <?= $confidenceBadgeClasses[$confidence] ?? 'is-none' ?>"><?= htmlspecialchars(ucfirst($confidence), ENT_QUOTES, 'UTF-8') ?></span></td>
                <td><?php if (!empty($question['resolved_knowledge_item_id']) && !empty($question['resolved_knowledge_title'])) : ?><a class="forma-button forma-button--border" href="index.php?r=adm/knowledgerepo/view&amp;id=<?= (int)$question['resolved_knowledge_item_id'] ?>"><?= htmlspecialchars($question['resolved_knowledge_title'], ENT_QUOTES, 'UTF-8') ?> <span aria-hidden="true">↗</span></a><?php else : ?><?= htmlspecialchars((string)($question['best_match_title'] ?: '—'), ENT_QUOTES, 'UTF-8') ?><?php endif; ?></td>
                <td><?= htmlspecialchars($question['first_seen_display'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($question['last_seen_display'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="ka-gap-status"><span
                            class="ka-gap-status-badge <?= htmlspecialchars($gapStatusClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($gapStatus), ENT_QUOTES, 'UTF-8') ?></span>
                </td>
                <td class="ka-actions-cell"><div class="ka-admin-actions ka-actions">
                    <?php if (in_array($gapStatus, ['open', 'reviewing'], true)) : ?><button type="button" class="forma-button forma-button--border" data-status="reviewing">Reviewing</button>
                    <button type="button" class="forma-button forma-button--border" data-status="resolved">Resolved</button>
                    <button type="button" class="forma-button forma-button--border" data-status="ignored">Ignore</button>
                    <a class="forma-button forma-button--border" href="index.php?r=adm/knowledgerepo/create&amp;unanswered_id=<?= (int)$question['id'] ?>">Create Knowledge</a><?php elseif ($gapStatus === 'resolved' && !empty($question['resolved_knowledge_item_id']) && !empty($question['resolved_knowledge_title'])) : ?><a href="index.php?r=adm/knowledgerepo/view&amp;id=<?= (int)$question['resolved_knowledge_item_id'] ?>">View Knowledge</a><?php endif; ?></div></td>
                </tr><?php endforeach; ?><?php if (!$questions): ?>
                <tr>
                    <td colspan="8" class="ka-gap-empty">No unanswered questions found for the selected filters.</td>
                </tr><?php endif; ?></tbody>
        </table>
    </div>
    <?php $itemLabel = 'unanswered questions'; include \Plugin\KnowledgeRepository\Plugin::adminView('knowledgerepo/partials/_pagination.php'); ?>
</div>
