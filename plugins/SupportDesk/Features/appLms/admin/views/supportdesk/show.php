<?php
$breadcrumbs = [['label' => 'Support Desk']];
echo getContentHeader('Support Desk', $breadcrumbs);

$priorityChartData = $model->getPriorityData();
$statCards = [
    ['label' => 'Total Tickets', 'value' => $analytics['totalTickets'], 'icon' => 'mdi mdi-ticket-confirmation', 'tone' => 'blue', 'url' => 'index.php?r=alms/supportdesk/show'],
    ['label' => 'Active Tickets', 'value' => $analytics['activeTickets'], 'icon' => 'mdi mdi-message-reply-text', 'tone' => 'orange', 'url' => 'index.php?r=alms/supportdesk/show&status=' . urlencode('Open,In Progress,Waiting for Customer')],
    ['label' => 'Resolved Tickets', 'value' => $analytics['resolvedTickets'], 'icon' => 'mdi mdi-thumb-up-outline', 'tone' => 'green', 'url' => 'index.php?r=alms/supportdesk/show&status=' . urlencode('Resolved')],
    ['label' => 'Closed Tickets', 'value' => $analytics['closedTickets'], 'icon' => 'mdi mdi-ticket', 'tone' => 'red', 'url' => 'index.php?r=alms/supportdesk/show&status=' . urlencode('Closed')],
];
$totalTickets = (int) $analytics['totalTickets'];
$statusMetrics = [
    ['label' => 'Active', 'value' => (int) $analytics['activeTickets'], 'tone' => 'active'],
    ['label' => 'Resolved', 'value' => (int) $analytics['resolvedTickets'], 'tone' => 'resolved'],
    ['label' => 'Closed', 'value' => (int) $analytics['closedTickets'], 'tone' => 'closed'],
    ['label' => 'Overdue', 'value' => (int) $analytics['overdueTickets'], 'tone' => 'overdue'],
];

foreach ($statusMetrics as &$metric) {
    $metric['percent'] = $totalTickets > 0 ? round(($metric['value'] / $totalTickets) * 100) : 0;
}
unset($metric);

$highestPriority = null;
foreach ($priorityChartData['priorityData'] as $priorityRow) {
    if ((int) $priorityRow['total'] > 0 && ($highestPriority === null || (int) $priorityRow['total'] > (int) $highestPriority['total'])) {
        $highestPriority = $priorityRow;
    }
}
?>

<div class="supportdesk-dashboard">
    <section class="supportdesk-kpis" aria-label="Ticket summary">
        <div class="row">
            <?php foreach ($statCards as $statCard): ?>
                <div class="col-xl-3 col-md-6 mb-4">
                    <a class="supportdesk-kpi-card supportdesk-kpi-card--<?= $statCard['tone']; ?>"
                       href="<?= $statCard['url']; ?>">
                        <span class="supportdesk-kpi-icon" aria-hidden="true"><i class="<?= $statCard['icon']; ?>"></i></span>
                        <span class="supportdesk-kpi-content">
                            <strong><?= $statCard['value']; ?></strong>
                            <span><?= htmlspecialchars($statCard['label']); ?></span>
                        </span>
                        <span class="supportdesk-kpi-link">View tickets <i class="fa fa-angle-right" aria-hidden="true"></i></span>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ((int) $analytics['overdueTickets'] > 0): ?>
        <section class="supportdesk-sla-banner" aria-label="Overdue tickets alert">
            <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
            <span>
                <strong><?= (int) $analytics['overdueTickets']; ?></strong>
                active ticket<?= (int) $analytics['overdueTickets'] === 1 ? '' : 's'; ?> past the SLA due date.
            </span>
            <a href="index.php?r=alms/supportdesk/show&status=overdue">Review overdue tickets <i class="fa fa-arrow-right" aria-hidden="true"></i></a>
        </section>
    <?php endif; ?>

    <section class="row supportdesk-analytics" aria-label="Ticket analytics">
        <div class="col-xl-6 mb-4">
            <article class="supportdesk-panel supportdesk-panel--statistics h-p100">
                <header class="supportdesk-panel__header">
                    <h2>Ticket Statistics</h2>
                </header>
                <div class="supportdesk-panel__body supportdesk-statistics-body">
                    <div class="supportdesk-donut-wrap" aria-label="<?= $totalTickets; ?> total tickets">
                        <div class="donut" data-peity='{ "fill": ["#ff3030", "#ff9d00", "#276b1e"], "radius": 74, "innerRadius": 47 }'><?= $analytics['closedTickets'] . ',' . $analytics['activeTickets'] . ',' . $analytics['resolvedTickets']; ?></div>
                        <span class="supportdesk-donut-total"><strong><?= $totalTickets; ?></strong>Total</span>
                    </div>
                    <ul class="supportdesk-status-list">
                        <?php foreach ($statusMetrics as $metric): ?>
                            <li>
                                <span class="supportdesk-status-label supportdesk-status-label--<?= $metric['tone']; ?>"><?= $metric['label']; ?></span>
                                <strong><?= $metric['value']; ?></strong>
                                <span><?= $metric['percent']; ?>%</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <footer class="supportdesk-insight supportdesk-insight--success">
                    <i class="fa fa-line-chart" aria-hidden="true"></i>
                    <span><strong><?= $statusMetrics[0]['percent']; ?>%</strong> of tickets are currently active</span>
                </footer>
            </article>
        </div>

        <div class="col-xl-6 mb-4">
            <article class="supportdesk-panel supportdesk-panel--priority h-p100">
                <header class="supportdesk-panel__header">
                    <h2>Tickets by Priority</h2>
                </header>
                <div class="supportdesk-panel__body supportdesk-priority-body">
                    <div class="supportdesk-priority-chart" aria-label="Ticket counts by priority">
                        <div class="bar" data-peity='{ "fill": ["#ff3030", "#ee3daf", "#ff9d00", "#13a77a"], "height": 175, "width": 410, "padding": 0.3 }'><?= $priorityChartData['chartData']; ?></div>
                    </div>
                    <ul class="supportdesk-priority-list">
                        <?php foreach ($priorityChartData['priorityData'] as $row): ?>
                            <?php $priority = $row['priority']; ?>
                            <li class="priority-<?= strtolower($priority); ?>">
                                <span><?= htmlspecialchars($priority); ?></span>
                                <strong><?= $row['total']; ?></strong>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <footer class="supportdesk-insight supportdesk-insight--priority">
                    <i class="fa fa-star" aria-hidden="true"></i>
                    <?php if ($highestPriority): ?>
                        <span><strong><?= (int) $highestPriority['total']; ?> ticket<?= (int) $highestPriority['total'] === 1 ? '' : 's'; ?></strong> marked as <strong class="priority-<?= strtolower($highestPriority['priority']); ?>"><?= htmlspecialchars($highestPriority['priority']); ?></strong> priority</span>
                    <?php else: ?>
                        <span>No tickets are currently awaiting prioritisation</span>
                    <?php endif; ?>
                </footer>
            </article>
        </div>
    </section>

    <?php
    $tabs = [
        'show' => ['url' => 'index.php?r=alms/supportdesk/show', 'label' => 'Tickets', 'icon' => 'fa fa-ticket', 'adminOnly' => false],
        'createticket' => ['url' => 'index.php?r=alms/supportdesk/createticket', 'label' => 'Create New Ticket', 'icon' => 'fa fa-plus-circle', 'adminOnly' => false],
        'categories' => ['url' => 'index.php?r=alms/supportdesk/categories', 'label' => 'Categories', 'icon' => 'fa fa-th-large', 'adminOnly' => true],
        'settings' => ['url' => 'index.php?r=alms/supportdesk/settings', 'label' => 'Settings', 'icon' => 'fa fa-cog', 'adminOnly' => true],
    ];
    ?>
    <nav class="supportdesk-actions" aria-label="Support Desk actions">
        <?php foreach ($tabs as $key => $tab): ?>
            <?php if ($tab['adminOnly'] && !isSpecialUser()) { continue; } ?>
            <a href="<?= $tab['url']; ?>" class="<?= $activeTab === $key ? 'is-active' : ''; ?>">
                <i class="<?= $tab['icon']; ?>" aria-hidden="true"></i><?= htmlspecialchars($tab['label']); ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="supportdesk-ticket-list" aria-labelledby="all-tickets-heading">
        <header class="supportdesk-ticket-list__header">
            <h2 id="all-tickets-heading"><i class="fa fa-ticket" aria-hidden="true"></i> All Tickets</h2>
        </header>
        <div class="supportdesk-ticket-list__filters">
            <?php
            $pageUrl = 'index.php?r=alms/supportdesk/' . $activeTab;
            echo Form::openForm('filterform', $pageUrl, 'form-horizontal', false, 'multipart/form-data');
            ?>

            <input type="hidden" name="page" value="1" />
            <input type="hidden" name="filtered" value="<?= (int) $filtered; ?>" />
            <div class="supportdesk-filter-controls">
                <?php if (!empty($categories)): ?>
                    <select class="form-select" name="category_id" id="category_id" aria-label="Filter by category">
                        <option value="">Select Category</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= $category['id']; ?>" <?= $categoryFilter == $category['id'] ? 'selected' : ''; ?>><?= htmlspecialchars($category['category_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <select class="form-select" name="status" id="status" aria-label="Filter by status">
                    <option value="">Select Status</option>
                    <?php foreach (SupportdeskHelper::statuses() as $status): ?>
                        <option value="<?= $status; ?>" <?= $statusFilter === $status ? 'selected' : ''; ?>><?= $status; ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="supportdesk-search-field" for="searchInput">
                    <span class="sr-only">Search tickets</span>
                    <input type="text" class="form-control" id="searchInput" name="search" placeholder="Search tickets..." value="<?= htmlspecialchars($searchFilter ?? '', ENT_QUOTES, 'UTF-8'); ?>" />
                    <i class="fa fa-search" aria-hidden="true"></i>
                </label>
                <button type="submit" class="supportdesk-filter-submit"><i class="fa fa-filter" aria-hidden="true"></i> Apply Filter</button>
                <a href="index.php?r=alms/supportdesk/show" class="supportdesk-filter-clear"><i class="fa fa-refresh" aria-hidden="true"></i> Clear Filter</a>
            </div>
            <?= Form::closeForm(); ?>
        </div>

        <div class="supportdesk-table-wrap">
            <table class="table support-table" id="support-table" width="100%">
                <thead>
                    <tr>
                        <th>Ticket</th>
                        <th>Subject &amp; Category</th>
                        <th>People</th>
                        <th>Activity</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                if (!empty($records)) {
                    $tickets = $records['data'];
                    $pagination = $records['pagination'];
                    $totalPages = $pagination['total_pages'];
                    $totalRecords = $pagination['total_records'];
                    $currentPage = $pagination['current_page'];
                    $limit = $pagination['limit'];
                    $startPage = max(1, $currentPage - 4);
                    $totalPage = min($totalPages, $currentPage + 4);

                    foreach ($tickets as $index => $ticket) {
                        $createdAt = date('d M, Y', strtotime($ticket['created_at']));
                        $timeago = !empty($ticket['last_reply']) ? timeAgo($ticket['last_reply']) : timeAgo($ticket['created_at']);
                        $ticketUrl = 'index.php?r=alms/supportdesk/ticket&id=' . $ticket['ticket_id'];
                        $openedBy = htmlspecialchars(ucwords($ticket['ticket_owner']));
                        $requestedBy = htmlspecialchars(ucwords(!empty($ticket['requested_by_name']) ? $ticket['requested_by_name'] : $ticket['ticket_owner']));
                        $samePerson = strtolower($openedBy) === strtolower($requestedBy);
                        $priorityClass = strtolower($ticket['priority']);
                        $statusClass = strtolower(str_replace(' ', '-', $ticket['status']));
                        $sla = SupportdeskHelper::slaStatus($ticket['due_date'] ?? null, $ticket['status']);
                        ?>
                        <tr>
                            <td class="sd-rt-cell sd-rt-cell--ticket">
                                <a href="<?php echo $ticketUrl; ?>" class="sd-rt-id">#<?php echo htmlspecialchars($ticket['ticket_id']); ?></a>
                                <span class="sd-rt-priority sd-rt-priority--<?php echo $priorityClass; ?>"><?php echo htmlspecialchars(ucfirst($ticket['priority'])); ?></span>
                                <span class="sd-rt-status sd-rt-status--<?php echo $statusClass; ?>"><?php echo htmlspecialchars($ticket['status']); ?></span>
                            </td>
                            <td class="sd-rt-cell sd-rt-cell--subject">
                                <a href="<?php echo $ticketUrl; ?>" class="sd-rt-subject"><?php echo htmlspecialchars($ticket['subject']); ?></a>
                                <span class="sd-rt-category"><i class="fa fa-folder-o" aria-hidden="true"></i> <?php echo htmlspecialchars($ticket['category_name']); ?></span>
                            </td>
                            <td class="sd-rt-cell sd-rt-cell--people">
                                <span class="sd-rt-person">
                                    <span class="sd-rt-person__name"><?php echo $openedBy; ?></span>
                                    <span class="sd-rt-person__label"><?php echo $samePerson ? 'Opened &amp; Requested by' : 'Opened by'; ?></span>
                                </span>
                                <?php if (!$samePerson): ?>
                                <span class="sd-rt-person">
                                    <span class="sd-rt-person__name"><?php echo $requestedBy; ?></span>
                                    <span class="sd-rt-person__label">Requested by</span>
                                </span>
                                <?php endif; ?>
                            </td>
                            <td class="sd-rt-cell sd-rt-cell--activity">
                                <span class="sd-rt-activity"><i class="fa fa-calendar-o" aria-hidden="true"></i> <?php echo $createdAt; ?></span>
                                <?php if (!empty($timeago) && $timeago !== '0'): ?>
                                    <span class="sd-rt-activity">
                                        <i class="fa fa-clock-o" aria-hidden="true"></i>
                                        <?php echo htmlspecialchars($timeago); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($sla['overdue']): ?>
                                    <span class="sd-rt-overdue" title="<?= htmlspecialchars($sla['label'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fa fa-exclamation-circle" aria-hidden="true"></i> Overdue
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="sd-rt-cell sd-rt-cell--actions">
                                <a href="<?php echo $ticketUrl; ?>" class="sd-rt-view" aria-label="View ticket <?php echo htmlspecialchars($ticket['ticket_id'], ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-eye" aria-hidden="true"></i></a>
                            </td>
                        </tr>
                        <?php
                    }
                }
                ?>
                </tbody>
            </table>
        </div>

        <?php if (!empty($records)): ?>
            <?php
            $queryString = '';
            if ($filtered) {
                if (!empty($searchFilter)) { $queryString .= '&search=' . urlencode($searchFilter); }
                if (!empty($statusFilter)) { $queryString .= '&status=' . urlencode($statusFilter); }
            }
            $paginationUrl = $pageUrl . $queryString;
            ?>
            <footer class="supportdesk-pagination">
                <div>Showing <?= $totalRecords > 0 ? (($currentPage - 1) * $limit + 1) : 0; ?> to <?= min($currentPage * $limit, $totalRecords); ?> of <?= $totalRecords; ?> entries</div>
                <nav aria-label="Ticket pages">
                    <ul class="pagination">
                        <li class="paginate_button previous <?= $currentPage == 1 ? 'disabled' : ''; ?>"><a href="<?= $paginationUrl . '&page=' . ($currentPage - 1); ?>">Previous</a></li>
                        <?php if ($startPage > 1): ?><li class="paginate_button"><a href="<?= $paginationUrl; ?>&page=1">1</a></li><?php endif; ?>
                        <?php if ($startPage > 2): ?><li class="paginate_button disabled"><span>...</span></li><?php endif; ?>
                        <?php for ($i = $startPage; $i <= $totalPage; $i++): ?>
                            <li class="paginate_button <?= $i == $currentPage ? 'active' : ''; ?>"><?php if ($i == $currentPage): ?><span><?= $i; ?></span><?php else: ?><a href="<?= $paginationUrl . '&page=' . $i; ?>"><?= $i; ?></a><?php endif; ?></li>
                        <?php endfor; ?>
                        <?php if ($totalPage < $totalPages - 1): ?><li class="paginate_button disabled"><span>...</span></li><?php endif; ?>
                        <?php if ($totalPage < $totalPages): ?><li class="paginate_button"><a href="<?= $paginationUrl; ?>&page=<?= $totalPages; ?>"><?= $totalPages; ?></a></li><?php endif; ?>
                        <li class="paginate_button next <?= $currentPage == $totalPages || $totalRecords <= 0 ? 'disabled' : ''; ?>"><a href="<?= $paginationUrl . '&page=' . ($currentPage + 1); ?>">Next</a></li>
                    </ul>
                </nav>
            </footer>
        <?php endif; ?>
    </section>
</div>

<script type="text/javascript">
    $(function () {
        'use strict';
        $('.donut').peity('donut');
        $('.bar').peity('bar');
    });
</script>
