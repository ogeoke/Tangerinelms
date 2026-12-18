<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Attestation\Attestation;

/** @var array $filter */
/** @var array $courses the courses that have attestations, id => name */
/** @var array $states number of rows per state */
/** @var array $rows the rows of this page */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var string $error */
$url = static fn (string $task, array $extra = []) => $h('index.php?' . http_build_query(['r' => 'alms/attestation/' . $task] + array_filter($filter) + $extra, '', '&'));
$downloads = [];
foreach ($total ? ['xlsx' => ['Excel', 'file-spreadsheet'], 'pdf' => ['PDF', 'file-type'], 'html' => ['HTML', 'file-code']] : [] as $format => [$name, $icon]) {
    $downloads[] = ['label' => $name, 'class' => "btn btn-default att-download att-download--$format", 'url' => $url('export', ['format' => $format]),
        'icon' => '<i data-lucide="' . $icon . '" aria-hidden="true"></i>', 'attributes' => ['title' => "Download this report as $name", 'aria-label' => "Download this report as $name"]];
}
$select = static function (string $name, string $label, array $options) use ($filter, $h): void {
    echo '<div class="att-field"><label for="att-' . $name . '">' . $label . '</label><select class="form-select" id="att-' . $name . '" name="' . $name . '">';
    foreach ($options as $value => $text) {
        echo '<option value="' . $h($value) . '"' . ((string) $filter[$name] === (string) $value ? ' selected' : '') . '>' . $h($text) . '</option>';
    }
    echo '</select></div>';
};
$input = static function (string $name, string $label, string $type) use ($filter, $h): void {
    echo '<div class="att-field"><label for="att-' . $name . '">' . $label . '</label><input class="form-control" id="att-' . $name . '" name="' . $name . '" type="' . $type . '" value="' . $h($filter[$name]) . '"></div>';
};
echo getContentHeader('Attestations', [['label' => 'Reports'], ['label' => 'Attestations']], 'Who has attested, and who still has to, across your courses', $downloads);
if ($error !== '') {
    echo getErrorUi($h($error));
}
?>
<form class="og-panel att-panel" method="get" action="index.php">
    <input type="hidden" name="r" value="alms/attestation/show">
    <div class="att-filters">
        <?php
        $select('id_course', 'Course', [0 => 'All courses'] + $courses);
        $select('state', 'Status', ['' => 'All', Attestation::OPEN => 'Still to be done'] + array_map(static fn ($state) => $state[0], Attestation::STATES));
        $select('type', 'Type', ['' => 'All'] + Attestation::TYPES);
        $input('text', 'Learner', 'search');
        $input('from', 'Answered from', 'date');
        $input('to', 'Answered to', 'date');
        ?>
        <div class="att-buttons">
            <button class="btn btn-primary" type="submit">Apply</button>
            <a class="btn btn-default" href="index.php?r=alms/attestation/show">Clear</a>
        </div>
    </div>
</form>
<div class="og-panel att-panel">
    <p class="att-totals"><strong><?php echo $total . ($total === 1 ? ' result' : ' results'); ?></strong>
        <?php foreach (array_intersect_key(Attestation::STATES, $states) as $state => [$label, $tone]): ?><span class="og-badge og-badge--<?php echo $tone; ?>"><?php echo $label . ': ' . $states[$state]; ?></span><?php endforeach; ?></p>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <caption class="visually-hidden">Attestations of learners</caption>
            <thead><tr><th scope="col">Learner</th><th scope="col">Course</th><th scope="col">Attestation</th><th scope="col">Status</th><th scope="col">Last answer</th><th scope="col">Valid until</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="6" class="text-muted">Nothing matches these filters.</td></tr><?php endif; ?>
            <?php foreach ($rows as $l): [$label, $tone] = Attestation::STATES[$l['state']]; $s = $l['submission']; ?>
                <tr>
                    <td><strong><?php echo $h($l['name']); ?></strong><div class="text-muted small"><?php echo $h($l['username']); ?></div></td>
                    <td><?php echo $h($l['course_name']); ?></td>
                    <td><?php echo $h($l['title']); ?><div class="text-muted small"><?php echo $h($l['placement']) . ($l['active'] ? '' : ' · Switched off'); ?></div></td>
                    <td><span class="og-badge og-badge--<?php echo $tone; ?>"><?php echo $label; ?></span>
                        <?php if ($l['held']): ?><span class="og-badge og-badge--warning">Completion on hold</span><?php endif; ?>
                        <?php if ($l['reason'] !== ''): ?><div class="text-muted small">Reason: <?php echo $h($l['reason']); ?></div><?php endif; ?></td>
                    <td><?php if ($s): ?><a href="index.php?r=alms/attestation/record&amp;id=<?php echo $l['id']; ?>&amp;id_course=<?php echo $l['id_course']; ?>&amp;id_user=<?php echo $l['id_user']; ?>" title="Download the record as PDF"><?php echo ucfirst($h($s['decision'])); ?> on <?php echo $h($s['submitted_at']); ?></a>
                        <div class="text-muted small">Version <?php echo Attestation::versionLabel($s['version']); ?></div><?php else: ?><span class="text-muted">None</span><?php endif; ?></td>
                    <td><?php echo $l['until'] ? date('Y-m-d', $l['until']) : '<span class="text-muted">' . ($l['state'] === 'accepted' ? 'No expiry' : '') . '</span>'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
        <nav class="att-pages" aria-label="Pages"><span>Page <?php echo $page; ?> of <?php echo $pages; ?></span><span>
            <?php if ($page > 1): ?><a class="btn btn-default btn-sm" href="<?php echo $url('show', ['page' => $page - 1]); ?>">Previous</a><?php endif; ?>
            <?php if ($page < $pages): ?><a class="btn btn-default btn-sm" href="<?php echo $url('show', ['page' => $page + 1]); ?>">Next</a><?php endif; ?></span></nav>
    <?php endif; ?>
</div>
