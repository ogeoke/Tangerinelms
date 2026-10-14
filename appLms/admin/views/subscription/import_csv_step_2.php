<?php
require __DIR__ . '/import_csv_shared.php';
$crumbs[] = ['label' => Lang::t('_IMPORT', 'course'), 'url' => $import_url];
$crumbs[] = ['label' => 'Results'];

$badges = ['success' => 'Successful', 'failed' => 'Failed', 'skipped' => 'Skipped'];
$cards = [
    ['key' => 'total', 'class' => 'total', 'icon' => 'file-text', 'label' => 'Total Records', 'text' => 'Total rows processed from the CSV file.'],
    ['key' => 'success', 'class' => 'success', 'icon' => 'circle-check', 'label' => 'Successful', 'text' => 'Users successfully subscribed.'],
    ['key' => 'failed', 'class' => 'failed', 'icon' => 'circle-alert', 'label' => 'Failed', 'text' => 'Users could not be subscribed.'],
    ['key' => 'skipped', 'class' => 'skipped', 'icon' => 'clock', 'label' => 'Skipped', 'text' => 'Users were already subscribed.'],
];
$size = $import_info['file_size'] >= 1048576
    ? round($import_info['file_size'] / 1048576, 1) . ' MB'
    : ($import_info['file_size'] >= 1024 ? round($import_info['file_size'] / 1024, 1) . ' KB' : $import_info['file_size'] . ' B');

$actions = [[
    'label' => 'Back to Import',
    'url' => $e($import_url),
    'class' => 'csi-btn csi-btn--outline',
    'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>',
]];
if ($results) {
    $actions[] = [
        'label' => 'Download Import Report',
        'type' => 'button',
        'class' => 'csi-btn csi-btn--primary',
        'icon' => '<i data-lucide="download" aria-hidden="true"></i>',
        'attributes' => ['type' => 'button', 'id' => 'csi-report', 'data-filename' => $report_filename],
    ];
}

echo getContentHeader('Import Results', $crumbs, 'Review the results of the course subscription import.', $actions);
?>
<div class="std_block csi">
  <div class="csi-layout">
    <div class="csi-main">
      <?php if (!$results) { ?>
        <section class="csi-card csi-empty">
          <i data-lucide="inbox" aria-hidden="true"></i>
          <p>No import results available.</p>
          <a class="csi-btn csi-btn--outline" href="<?= $e($import_url); ?>"><i data-lucide="arrow-left" aria-hidden="true"></i> Back to Import</a>
        </section>
      <?php } else { ?>
        <section class="csi-card csi-summary" aria-label="Import summary">
          <?php foreach ($cards as $card) { ?>
            <div class="csi-stat csi-stat--<?= $card['class']; ?>">
              <span class="csi-stat-icon" aria-hidden="true"><i data-lucide="<?= $card['icon']; ?>"></i></span>
              <div>
                <p class="csi-stat-label"><?= $card['label']; ?></p>
                <p class="csi-stat-value"><?= (int) $summary[$card['key']]; ?></p>
                <p class="csi-stat-text"><?= $card['text']; ?></p>
              </div>
            </div>
          <?php } ?>
        </section>

        <?php if ($summary['success'] === $summary['total']) { ?>
          <p class="csi-banner csi-banner--ok" role="status"><i data-lucide="circle-check" aria-hidden="true"></i> <?= $summary['total'] === 1 ? 'The user was' : 'All ' . (int) $summary['total'] . ' users were'; ?> subscribed successfully.</p>
        <?php } ?>

        <section class="csi-card" aria-labelledby="csi-details">
          <div class="csi-results-head">
            <h2 id="csi-details" class="csi-results-title">Details of subscriptions</h2>
            <div class="csi-search">
              <i data-lucide="search" aria-hidden="true"></i>
              <input type="search" id="csi-search" placeholder="Search by username or name..." aria-label="Search results by username, name, status or message">
            </div>
          </div>
          <div class="csi-table-wrap csi-table-wrap--scroll">
            <table class="csi-table csi-results" id="csi-results">
              <thead>
                <tr><th scope="col">#</th><th scope="col">Username</th><th scope="col">Last Name</th><th scope="col">First Name</th><th scope="col">Status</th><th scope="col">Message</th></tr>
              </thead>
              <tbody>
                <?php foreach ($results as $i => $row) { ?>
                  <tr>
                    <td><?= $i + 1; ?></td>
                    <td><?= $row['username'] !== '' ? $e($row['username']) : '<span class="csi-muted">(empty)</span>'; ?></td>
                    <td><?= $e($row['lastname']); ?></td>
                    <td><?= $e($row['firstname']); ?></td>
                    <td><span class="csi-status csi-status--<?= $row['status']; ?>"><?= $badges[$row['status']]; ?></span></td>
                    <td><?= $e($row['message']); ?></td>
                  </tr>
                <?php } ?>
                <tr class="csi-noresults" hidden><td colspan="6">No records match your search.</td></tr>
              </tbody>
            </table>
          </div>
          <div class="csi-pager">
            <p class="csi-muted" id="csi-pager-info" aria-live="polite"></p>
            <nav class="csi-pager-nav" id="csi-pager-nav" aria-label="Results pages"></nav>
          </div>
        </section>
        <?php // Same rows as the table above; the report is built from this in the browser, so it never re-runs the import. ?>
        <script type="application/json" id="csi-report-data"><?= json_encode(array_map(static function ($row) use ($badges) {
            return [$row['username'], $row['lastname'], $row['firstname'], $badges[$row['status']], $row['message']];
        }, $results), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?></script>
      <?php } ?>
    </div>

    <aside class="csi-side">
      <?php $course_card(); ?>

      <section class="csi-card" aria-labelledby="csi-import-summary">
        <h2 class="csi-side-title csi-side-title--info" id="csi-import-summary"><span class="csi-side-icon"><i data-lucide="chart-column" aria-hidden="true"></i></span>CSV Import Summary</h2>
        <dl class="csi-dl">
          <dt><i data-lucide="user" aria-hidden="true"></i> Imported by</dt><dd><?= $e($import_info['imported_by']); ?></dd>
          <dt><i data-lucide="calendar" aria-hidden="true"></i> Import date</dt><dd><?= $e($import_info['date']); ?></dd>
          <dt><i data-lucide="file" aria-hidden="true"></i> File name</dt><dd class="csi-break"><?= $e($import_info['file_name']); ?></dd>
          <dt><i data-lucide="hard-drive" aria-hidden="true"></i> File size</dt><dd><?= $e($size); ?></dd>
          <dt><i data-lucide="list" aria-hidden="true"></i> Total records</dt><dd><?= (int) $summary['total']; ?></dd>
        </dl>
      </section>

      <?php if ($results) { ?>
        <section class="csi-card csi-card--info" aria-labelledby="csi-help">
          <h2 class="csi-side-title csi-side-title--info" id="csi-help"><span class="csi-side-icon"><i data-lucide="info" aria-hidden="true"></i></span>Helpful Information</h2>
          <p>You can download the import report to get a complete list of users and their subscription status.</p>
        </section>
      <?php } ?>
    </aside>
  </div>
</div>
