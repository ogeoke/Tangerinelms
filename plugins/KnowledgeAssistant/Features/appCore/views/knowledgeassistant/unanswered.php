<?php
$statusBadgeClasses = ['open' => 'is-open', 'reviewing' => 'is-reviewing', 'resolved' => 'is-resolved', 'ignored' => 'is-ignored'];
?>
<?php echo getContentHeader('Unanswered Questions', [['label' => 'Knowledge AI Assistant', 'url' => 'index.php?r=adm/knowledgeassistant/show'], ['label' => 'Unanswered Questions', 'url' => '#']], 'Review repeated low-confidence Knowledge Repository questions.', []); ?>
<?php $active = 'unanswered';
include __DIR__ . '/_tabs.php'; ?>
<form class="ka-card ka-gap-filters" method="get"><input type="hidden" name="r"
                                                         value="adm/knowledgeassistant/unanswered"><label>Status <select
                name="status">
            <option value="">All</option><?php foreach (['open', 'reviewing', 'resolved', 'ignored'] as $value): ?>
                <option
                value="<?= $value ?>" <?= $statusFilter === $value ? 'selected' : '' ?>><?= ucfirst($value) ?></option><?php endforeach; ?>
        </select></label><label>Confidence <select name="confidence">
            <option value="">All</option>
            <option value="low" <?= $confidenceFilter === 'low' ? 'selected' : '' ?>>Low</option>
            <option value="none" <?= $confidenceFilter === 'none' ? 'selected' : '' ?>>None</option>
        </select></label>
    <button class="forma-button">Filter</button>
</form>
<div class="ka-card ka-unanswered-admin" data-url="index.php?r=adm/knowledgeassistant/updateunansweredstatus"
     data-authentic-request="<?= htmlspecialchars($authenticRequest, ENT_QUOTES, 'UTF-8') ?>">
    <div class="ka-admin-status" role="status"></div>
    <div class="ka-table-wrap">
        <table class="ka-table">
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
                <td><?= htmlspecialchars($question['sample_question'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= (int)$question['occurrence_count'] ?></td>
                <td><?= htmlspecialchars(strtoupper($question['last_confidence_level']), ENT_QUOTES, 'UTF-8') ?></td>
                <td><?php if (!empty($question['resolved_knowledge_item_id']) && !empty($question['resolved_knowledge_title'])) : ?><a href="index.php?r=adm/knowledgerepo/view&amp;id=<?= (int)$question['resolved_knowledge_item_id'] ?>"><?= htmlspecialchars($question['resolved_knowledge_title'], ENT_QUOTES, 'UTF-8') ?> <span aria-hidden="true">↗</span></a><?php else : ?><?= htmlspecialchars((string)($question['best_match_title'] ?: '—'), ENT_QUOTES, 'UTF-8') ?><?php endif; ?></td>
                <td><?= htmlspecialchars($question['first_seen_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($question['last_seen_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="ka-gap-status"><span
                            class="ka-gap-status-badge <?= htmlspecialchars($gapStatusClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($gapStatus), ENT_QUOTES, 'UTF-8') ?></span>
                </td>
                <td class="ka-admin-actions">
                    <?php if (in_array($gapStatus, ['open', 'reviewing'], true)) : ?><button type="button" data-status="reviewing">Reviewing</button>
                    <button type="button" data-status="resolved">Resolved</button>
                    <button type="button" data-status="ignored">Ignore</button>
                    <a href="index.php?r=adm/knowledgerepo/create&amp;unanswered_id=<?= (int)$question['id'] ?>">Create Knowledge</a><?php elseif ($gapStatus === 'resolved' && !empty($question['resolved_knowledge_item_id']) && !empty($question['resolved_knowledge_title'])) : ?><a href="index.php?r=adm/knowledgerepo/view&amp;id=<?= (int)$question['resolved_knowledge_item_id'] ?>">View Knowledge</a><?php endif; ?></td>
                </tr><?php endforeach; ?><?php if (!$questions): ?>
                <tr>
                    <td colspan="8">No unanswered questions match these filters.</td>
                </tr><?php endif; ?></tbody>
        </table>
    </div>
</div>
