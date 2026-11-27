<?php
$kaEscape = static function ($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
$kaDate = static function ($value) use ($kaEscape): string {
    $timestamp = $value ? strtotime((string)$value) : false;
    return $kaEscape($timestamp ? date('M j, Y g:i A', $timestamp) : 'Never');
};
$summary = $dashboard['summary']; $quality = $dashboard['quality']; $confidence = $dashboard['confidence']; $indexHealth = $dashboard['index'];
$usageTotal = array_sum(array_column($dashboard['usage'], 'count'));
$usageMax = max(array_merge([1], array_column($dashboard['usage'], 'count')));
?>
<?php echo getContentHeader('Knowledge AI Assistant', [['label' => 'Contents'], ['label' => 'Knowledge AI Assistant', 'url' => 'index.php?r=adm/knowledgeassistant/show']], 'Grounded answers derived from the Knowledge Repository.', []); ?>
<?php $active = 'dashboard'; include __DIR__ . '/_tabs.php'; ?>
<div class="ka-admin-dashboard">
    <section class="ka-admin-kpis" aria-label="Knowledge Assistant summary">
        <?php foreach (['indexed' => 'Indexed Knowledge', 'questions' => 'Questions Asked', 'conversations' => 'Conversations', 'unanswered' => 'Unanswered', 'helpful' => 'Helpful', 'provider_errors' => 'Provider Errors'] as $key => $label): ?>
            <article class="ka-stat"><span><?= $kaEscape($label) ?></span><strong><?= number_format((int)$summary[$key]) ?></strong><small><?= $key === 'questions' ? 'All time' : ($key === 'unanswered' ? 'Open or reviewing' : '') ?></small></article>
        <?php endforeach; ?>
    </section>
    <div class="ka-admin-dashboard-grid ka-admin-dashboard-grid--primary">
        <section class="ka-admin-panel">
            <header><div><h2>Assistant Usage</h2><p>Questions asked over the last 30 days</p></div><strong><?= number_format($usageTotal) ?></strong></header>
            <?php if ($usageTotal): ?><div class="ka-admin-usage-chart" role="img" aria-label="<?= number_format($usageTotal) ?> questions over the last 30 days">
                <?php foreach ($dashboard['usage'] as $day): ?><span title="<?= $kaEscape($day['label']) ?>: <?= (int)$day['count'] ?>" style="--ka-bar-height:<?= (int)$day['count'] > 0 ? max(3, (int)round(((int)$day['count'] / $usageMax) * 100)) : 0 ?>%"><i></i><small><?= $kaEscape($day['label']) ?></small></span><?php endforeach; ?>
            </div><?php else: ?><p class="ka-admin-empty">No assistant usage recorded in the last 30 days.</p><?php endif; ?>
        </section>
        <section class="ka-admin-panel">
            <header><div><h2>Answer Quality</h2><p>User feedback and unanswered queries</p></div></header>
            <?php $qualityMax = max(1, $quality['helpful'], $quality['not_helpful'], $quality['unanswered']); ?>
            <div class="ka-admin-metric-bars"><?php foreach (['helpful' => 'Helpful', 'not_helpful' => 'Not Helpful', 'unanswered' => 'Unanswered'] as $key => $label): ?><div><span><?= $kaEscape($label) ?><strong><?= number_format((int)$quality[$key]) ?></strong></span><i><b class="is-<?= $kaEscape($key) ?>" style="width:<?= (int)round(($quality[$key] / $qualityMax) * 100) ?>%"></b></i></div><?php endforeach; ?></div>
            <p class="ka-admin-footnote">Feedback received: <?= number_format($quality['feedback_received']) ?> / <?= number_format($quality['answers']) ?> answers</p>
        </section>
    </div>
    <div class="ka-admin-dashboard-grid">
        <section class="ka-admin-panel">
            <header><div><h2>Knowledge Coverage</h2><p>Confidence for Knowledge Repository queries</p></div></header>
            <?php if (array_sum($confidence)): ?><div class="ka-admin-confidence"><?php foreach (['high' => 'High Confidence', 'medium' => 'Medium Confidence', 'low' => 'Low Confidence', 'none' => 'No Match'] as $key => $label): ?><div><span class="is-<?= $kaEscape($key) ?>"></span><b><?= $kaEscape($label) ?></b><strong><?= number_format((int)$confidence[$key]) ?></strong></div><?php endforeach; ?></div><?php else: ?><p class="ka-admin-empty">No confidence data available yet.</p><?php endif; ?>
        </section>
        <section class="ka-admin-panel">
            <header><div><h2>Index Health</h2><p class="ka-admin-health is-<?= $indexHealth['status'] === 'Healthy' ? 'healthy' : 'attention' ?>"><?= $kaEscape($indexHealth['status']) ?></p></div><a href="index.php?r=adm/knowledgeassistant/index">View Knowledge Index <span aria-hidden="true">→</span></a></header>
            <dl class="ka-admin-health-list"><div><dt>Indexed items</dt><dd><?= number_format($indexHealth['indexed_items']) ?> / <?= number_format($indexHealth['repository_items']) ?></dd></div><div><dt>Searchable chunks</dt><dd><?= number_format($indexHealth['chunks']) ?></dd></div><div><dt>Files extracted</dt><dd><?= number_format($indexHealth['extracted_files']) ?> / <?= number_format($indexHealth['files']) ?></dd></div><div><dt>Extraction failures</dt><dd><?= number_format($indexHealth['failed_files']) ?></dd></div><div><dt>Last indexed</dt><dd><?= $kaDate($indexHealth['last_indexed']) ?></dd></div></dl>
            <?php if ($indexHealth['failed_files']): ?><p class="ka-admin-warning"><?= number_format($indexHealth['failed_files']) ?> file extraction <?= $indexHealth['failed_files'] === 1 ? 'failure requires' : 'failures require' ?> attention.</p><?php endif; ?>
        </section>
    </div>
    <div class="ka-admin-dashboard-grid">
        <section class="ka-admin-panel">
            <header><div><h2>Most Used Knowledge</h2><p>Sources used in assistant answers</p></div><a href="index.php?r=adm/knowledgeassistant/index">View Index <span aria-hidden="true">→</span></a></header>
            <?php if ($dashboard['most_used']): ?><ol class="ka-admin-ranked-list"><?php foreach ($dashboard['most_used'] as $source): ?><li><span><?= $kaEscape($source['title']) ?></span><strong><?= number_format((int)$source['count']) ?> <?= $source['count'] === 1 ? 'use' : 'uses' ?></strong></li><?php endforeach; ?></ol><?php else: ?><p class="ka-admin-empty">No Knowledge sources have been used yet.</p><?php endif; ?>
        </section>
        <section class="ka-admin-panel">
            <header><div><h2>Recent Knowledge Gaps</h2><p>Open and reviewing unanswered questions</p></div><a href="index.php?r=adm/knowledgeassistant/unanswered">View All <span aria-hidden="true">→</span></a></header>
            <?php if ($dashboard['gaps']): ?><ul class="ka-admin-gap-list"><?php foreach ($dashboard['gaps'] as $gap): ?><li><strong><?= $kaEscape($gap['sample_question']) ?></strong><span><?= number_format((int)$gap['occurrence_count']) ?> <?= $gap['occurrence_count'] === 1 ? 'time' : 'times' ?> · <?= $kaEscape(ucfirst($gap['last_confidence_level'])) ?> · <?= $kaDate($gap['last_seen_at']) ?></span></li><?php endforeach; ?></ul><?php else: ?><p class="ka-admin-empty">No open Knowledge gaps.</p><?php endif; ?>
        </section>
    </div>
</div>
