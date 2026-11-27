<?php
$e = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$pagination = $logrecords['pagination'];
$rows = $logrecords['data'];
$activeFilters = array_filter($filters, static function ($value) {
    return $value !== '';
});
$buildQuery = [AuditLogTabState::class, 'buildQuery'];
$query = ['r' => 'alms/lmslogger/show', 'active_tab' => $active_tab, 'limit' => $pagination['limit'], 'sort' => $sort, 'direction' => $direction] + $activeFilters;
$url = static function (array $changes = []) use ($query, $buildQuery) {
    return 'index.php?' . $buildQuery(array_merge($query, $changes));
};
$percent = static function ($part, $total) {
    return $total ? number_format(($part / $total) * 100, 1) . '% of logs' : '0% of logs';
};
$sortLink = static function ($column, $label) use ($sort, $direction, $url, $e) {
    $next = ($sort === $column && $direction === 'asc') ? 'desc' : 'asc';
    return '<a href="' . $e($url(['sort' => $column, 'direction' => $next, 'page' => 1])) . '">' . $e($label) . ' <i data-lucide="chevrons-up-down" aria-hidden="true"></i></a>';
};
$resourceLabel = static function ($resourceUrl) {
    $parsed = parse_url((string)$resourceUrl);
    $path = $parsed['path'] ?? (string)$resourceUrl;
    if (!empty($parsed['query'])) {
        parse_str(html_entity_decode($parsed['query'], ENT_QUOTES, 'UTF-8'), $queryParameters);
        if (!empty($queryParameters['r'])) {
            return ($path ?: '/index.php') . '?r=' . $queryParameters['r'];
        }
    }
    return $path ?: '—';
};
?>
<?php
echo getContentHeader(
        'LMS Audit Logger',
        [['label' => 'Reports'], ['label' => 'LMS Audit Logger', 'url' => 'index.php?r=alms/lmslogger/show']],
        'Monitor user activity, system events and security-related actions.',
        [
                [
                        'label' => 'Export CSV',
            'url' => 'index.php?' . $buildQuery(array_merge($query, ['r' => 'alms/lmslogger/exportcsv'])),
                        'class' => 'audit-btn',
                        'icon' => '<i data-lucide="file-down"></i>',
                ],
                [
                        'label' => 'Settings',
                        'url' => 'index.php?r=adm/pluginmanager/showSettings&plugin=Tangerine365Logger',
                        'class' => 'audit-btn',
                        'icon' => '<i data-lucide="settings"></i>',
                ],
        ]
);
?>
<div class="audit-page">
    <section class="audit-stats" aria-label="All audit event statistics">
        <?php foreach ([
                               ['database', 'Total Events', $statistics['total'], 'All-time', 'total'],
                               ['user-round', 'User Activity', $statistics['activity'], $percent($statistics['activity'], $statistics['total']), 'activity'],
                               ['settings', 'System Events', $statistics['system'], $percent($statistics['system'], $statistics['total']), 'system'],
                               ['triangle-alert', 'Errors / Warnings', $statistics['issues'], 'Needs review', 'issues'],
                       ] as $card): ?>
            <article class="audit-stat audit-stat--<?= $e($card[4]); ?>"><span class="audit-stat__icon"><i
                            data-lucide="<?= $e($card[0]); ?>"></i></span>
                <div>
                    <span><?= $e($card[1]); ?></span><strong><?= number_format($card[2]); ?></strong><small><?= $e($card[3]); ?></small>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="audit-panel">
        <nav class="audit-tabs" role="tablist" aria-label="Audit log type">
            <a role="tab" aria-selected="<?= $active_tab === 'activitylogs' ? 'true' : 'false'; ?>"
               class="<?= $active_tab === 'activitylogs' ? 'is-active' : ''; ?>"
               href="<?= $e($url(['active_tab' => 'activitylogs', 'page' => 1])); ?>"><i data-lucide="list-filter"></i>
                Activity Logs <span><?= number_format($statistics['activity']); ?></span></a>
            <?php if ($showSystemLogs): ?><a role="tab"
                                             aria-selected="<?= $active_tab === 'systemlogs' ? 'true' : 'false'; ?>"
                                             class="<?= $active_tab === 'systemlogs' ? 'is-active' : ''; ?>"
                                             href="<?= $e($url(['active_tab' => 'systemlogs', 'page' => 1])); ?>"><i
                        data-lucide="settings"></i> System Logs
                <span><?= number_format($statistics['system']); ?></span></a><?php endif; ?>
        </nav>

        <form class="audit-search" method="get" action="index.php">
            <input type="hidden" name="r" value="alms/lmslogger/show"><input type="hidden" name="active_tab"
                                                                             value="<?= $e($active_tab); ?>"><input
                    type="hidden" name="page" value="1">
            <label class="audit-search__input"><i data-lucide="search"></i><span
                        class="sr-only">Search audit logs</span><input name="search"
                                                                       value="<?= $e($filters['search']); ?>"
                                                                       placeholder="Search user, action, IP address, URL..."></label>
            <button type="button" class="audit-btn" data-filter-toggle
                    aria-expanded="<?= $activeFilters ? 'true' : 'false'; ?>" aria-controls="audit-filters"><i
                        data-lucide="sliders-horizontal"></i> Filters <?php if ($activeFilters): ?>
                    <b><?= count($activeFilters); ?></b><?php endif; ?></button>
            <button class="audit-btn audit-btn--primary" type="submit">Search</button>
            <div id="audit-filters" class="audit-filters" <?= $activeFilters ? '' : 'hidden'; ?>>
                <label>User<input name="userid" value="<?= $e($filters['userid']); ?>"></label>
                <label>Action<select name="action">
                        <option value="">All actions</option><?php foreach ($actionsArr as $action): ?>
                            <option <?= $filters['action'] === $action ? 'selected' : ''; ?>><?= $e($action); ?></option><?php endforeach; ?>
                    </select></label>
                <label>Severity<select name="severity">
                        <option value="">All statuses
                        </option><?php foreach (['success', 'info', 'warning', 'error', 'critical', 'system'] as $severity): ?>
                            <option
                            value="<?= $severity; ?>" <?= $filters['severity'] === $severity ? 'selected' : ''; ?>><?= ucfirst($severity); ?></option><?php endforeach; ?>
                    </select></label>
                <label>IP Address<input name="ip" value="<?= $e($filters['ip']); ?>"></label>
                <label>Start Date<input type="date" name="start_date"
                                        value="<?= $e($filters['start_date']); ?>"></label>
                <label>End Date<input type="date" name="end_date" value="<?= $e($filters['end_date']); ?>"></label>
                <div class="audit-quick-dates">
                    <button type="button" data-date-range="today">Today</button>
                    <button type="button" data-date-range="7">Last 7 Days</button>
                    <button type="button" data-date-range="30">Last 30 Days</button>
                </div>
                <div class="audit-filter-actions">
                    <button class="audit-btn audit-btn--primary" type="submit">Apply Filters</button>
                    <a href="index.php?r=alms/lmslogger/show&amp;active_tab=<?= $e($active_tab); ?>">Clear all</a></div>
            </div>
        </form>

        <?php if ($activeFilters): ?>
            <div class="audit-chips"
                 aria-label="Active filters"><?php foreach ($activeFilters as $key => $value): $next = $activeFilters;
                unset($next[$key]); ?><a
                href="<?= $e('index.php?' . $buildQuery(['r' => 'alms/lmslogger/show', 'active_tab' => $active_tab] + $next)); ?>"><?= $e(ucwords(str_replace('_', ' ', $key)) . ': ' . $value); ?>
                <span aria-hidden="true">×</span></a><?php endforeach; ?><a class="audit-chips__clear"
                                                                            href="index.php?r=alms/lmslogger/show&amp;active_tab=<?= $e($active_tab); ?>">
                Clear all</a></div><?php endif; ?>

        <div class="audit-toolbar"><p>
                Showing <?= $pagination['total_records'] ? number_format(($pagination['current_page'] - 1) * $pagination['limit'] + 1) : 0; ?>
                –<?= number_format(min($pagination['current_page'] * $pagination['limit'], $pagination['total_records'])); ?>
                of <?= number_format($pagination['total_records']); ?> results</p>
            <div><a class="audit-btn" href="<?= $e($url()); ?>"><i data-lucide="refresh-cw"></i> Refresh</a><label>Rows
                    per page: <select data-page-size><?php foreach ([25, 50, 100] as $size): ?>
                            <option <?= $size === (int)$pagination['limit'] ? 'selected' : ''; ?>><?= $size; ?></option><?php endforeach; ?>
                    </select></label><?php if ($active_tab === 'systemlogs' && $showSystemLogs): ?>
                    <button class="audit-btn audit-btn--danger" type="button" data-clear-open><i
                                data-lucide="trash-2"></i> Clear System Logs
                    </button><?php endif; ?></div>
        </div>

        <?php if (!$rows): ?>
            <div class="audit-empty"><i data-lucide="search-x"></i>
                <h2><?= $active_tab === 'systemlogs' ? 'No system logs found' : 'No activity logs found'; ?></h2>
                <p>No events match the
                    selected filters.</p><?php if ($activeFilters): ?><a class="audit-btn"
                                                                         href="index.php?r=alms/lmslogger/show&amp;active_tab=<?= $e($active_tab); ?>">
                        Clear Filters</a><?php endif; ?></div>
        <?php else: ?>
            <div class="audit-table-wrap">
            <table class="audit-table">
                <thead>
                <tr>
                    <th>#</th>
                    <th><?= $sortLink('created_at', 'Date & Time'); ?></th>
                    <th><?= $sortLink('userid', 'User'); ?></th>
                    <th><?= $sortLink('action', 'Action'); ?></th>
                    <th><?= $sortLink('ip', 'IP Address'); ?></th>
                    <th>Resource / Page</th>
                    <th><?= $sortLink('severity', 'Status'); ?></th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $index => $log): $resource = $resourceLabel($log['url']); $affected = AuditLogPresenter::resourceSummary($log); ?>
                    <tr>
                        <td><?= number_format(($pagination['current_page'] - 1) * $pagination['limit'] + $index + 1); ?></td>
                        <td>
                            <time><?= $e(Format::date($log['created_at'], 'datetime', true)); ?></time>
                        </td>
                        <td>
                            <div class="audit-user">
                                <span><?= $e(strtoupper(substr((string)$log['userid'], 0, 1))); ?></span><strong><?= $e($log['userid']); ?></strong>
                            </div>
                        </td>
                        <td>
                            <strong><?= $e($log['action']); ?></strong><small><?= $e($log['category'] ?: ucfirst($log['logtype'])); ?></small>
                        </td>
                        <td><?= $e($log['ip']); ?></td>
                        <td title="<?= $e($log['url']); ?>">
                            <?php if ($affected !== ''): ?>
                                <strong><?= $e($affected); ?></strong><small><?= $e($resource); ?></small>
                            <?php else: ?>
                                <strong><?= $e($resource); ?></strong><small><?= $e($log['event_type']); ?></small>
                            <?php endif; ?></td>
                        <td>
                            <span class="audit-status audit-status--<?= $e($log['severity']); ?>"><i></i><?= $e(ucfirst($log['severity'])); ?></span>
                        </td>
                        <td>
                            <button class="audit-icon-btn" type="button" data-log-details="<?= (int)$log['id']; ?>"
                                    title="View details" aria-label="View details for event <?= (int)$log['id']; ?>"><i
                                        data-lucide="eye"></i></button>
                        </td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div><?php endif; ?>

        <?php if ($pagination['total_pages'] > 1): $current = $pagination['current_page'];
            $first = max(1, $current - 2);
            $last = min($pagination['total_pages'], $current + 2); ?>
            <nav class="audit-pagination" aria-label="Audit log pages"><a
                    class="<?= $current === 1 ? 'is-disabled' : ''; ?>"
                    href="<?= $e($url(['page' => max(1, $current - 1)])); ?>">‹ Previous</a><?php if ($first > 1): ?><a
                href="<?= $e($url(['page' => 1])); ?>">1</a><?php if ($first > 2): ?>
                    <span>…</span><?php endif; ?><?php endif; ?><?php for ($i = $first; $i <= $last; $i++): ?><a
                class="<?= $i === $current ? 'is-active' : ''; ?>"
                href="<?= $e($url(['page' => $i])); ?>"><?= $i; ?></a><?php endfor; ?><?php if ($last < $pagination['total_pages']): ?><?php if ($last < $pagination['total_pages'] - 1): ?>
                <span>…</span><?php endif; ?><a
                href="<?= $e($url(['page' => $pagination['total_pages']])); ?>"><?= number_format($pagination['total_pages']); ?></a><?php endif; ?>
            <a class="<?= $current === $pagination['total_pages'] ? 'is-disabled' : ''; ?>"
               href="<?= $e($url(['page' => min($pagination['total_pages'], $current + 1)])); ?>">Next ›</a>
            </nav><?php endif; ?>
    </section>
    <?php require __DIR__ . '/_drawer.php'; ?>
</div>

<div class="audit-modal" data-clear-modal hidden role="dialog" aria-modal="true" aria-labelledby="clear-log-title">
    <div><h2 id="clear-log-title">Clear System Logs?</h2>
        <p>This permanently removes all system audit records visible to this tenant and cannot be undone.</p>
        <form method="post" action="index.php?r=alms/lmslogger/clearlog">
            <?php echo Form::getAuthenticRequest('clearlog_form'); ?>
            <button type="button" class="audit-btn" data-clear-close>Cancel</button>
            <button type="submit" class="audit-btn audit-btn--danger">Permanently clear logs</button>
        </form>
    </div>
</div>
