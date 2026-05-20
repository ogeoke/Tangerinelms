<?php
$breadcrumbs = [['label' => 'Support Desk', 'url' => 'index.php?r=alms/supportdesk/show']];
if (!empty($activeTab) && $activeTab !== 'show') {
    $tabLabels = [
        'createticket' => 'Create New Ticket',
        'categories' => 'Categories',
        'settings' => 'Settings'
    ];
    if (isset($tabLabels[$activeTab])) {
        $breadcrumbs[] = ['label' => $tabLabels[$activeTab]];
    }
} else {
    // For the main 'show' tab, just show Support Desk in breadcrumbs (last item)
    $breadcrumbs = [['label' => 'Support Desk']];
}
echo getContentHeader('Support Desk', $breadcrumbs);
?>
<?php
if (empty($activeTab) || (!in_array($activeTab, ['show', 'createticket', 'categories','settings']))) {
    $activeTab = 'show';
}
?>
<div class="">
    <div class="row mb-5">
        <div class="col-lg-4 col-12">
            <div class="row">
                <div class="col-6">
                    <a class="box shadow text-center" href="javascript:void(0)">
                        <div class="box-body">
                            <div class="fs-24 fw-bold text-primary"><?php echo $analytics['totalTickets']; ?></div>
                            <span>Total Tickets</span>
                        </div>
                        <div class="box-body bg-info btsr-0 bter-0">
                            <p>
                                <span class="mdi mdi-ticket-confirmation text-white fs-30"></span>
                            </p>
                        </div>
                    </a>

                    <a class="box shadow text-center" href="javascript:void(0)">
                        <div class="box-body">
                            <div class="fs-24 fw-bold text-primary"><?php echo $analytics['resolvedTickets']; ?></div>
                            <span>Resolved Tickets</span>
                        </div>
                        <div class="box-body bg-success btsr-0 bter-0">
                            <p>
                                <span class="mdi mdi-thumb-up-outline text-white fs-30"></span>
                            </p>
                        </div>
                    </a>
                </div>
                <div class="col-6">
                    <a class="box shadow text-center" href="javascript:void(0)">
                        <div class="box-body">
                            <div class="fs-24 fw-bold text-primary"><?php echo $analytics['activeTickets']; ?></div>
                            <span>Active Tickets</span>
                        </div>
                        <div class="box-body bg-warning btsr-0 bter-0">
                            <p>
                                <span class="mdi mdi-message-reply-text text-white fs-30"></span>
                            </p>
                        </div>
                    </a>

                    <a class="box shadow text-center" href="javascript:void(0)">
                        <div class="box-body">
                            <div class="fs-24 fw-bold text-primary"><?php echo $analytics['closedTickets']; ?></div>
                            <span>Closed Tickets</span>
                        </div>
                        <div class="box-body bg-danger btsr-0 bter-0">
                            <p>
                                <span class="mdi mdi-ticket text-white fs-30"></span>
                            </p>
                        </div>
                    </a>
                </div>
            </div>
        </div>

        <div class="col-lg-4 col-12">
            <div class="box shadow">
                <div class="box-header with-border">
                    <h5>Ticket Statistics</h5>
                    <div class="box-tools pull-right">
                        <ul class="box-controls">
                            <li>
                                <a href="" class="link box-btn-reload" data-bs-toggle="tooltip" title=""
                                    data-bs-original-title="Refresh"><i class="fa fa-refresh"></i></a>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="box-body">
                    <div class="text-center pb-25">
                        <div class="donut"
                            data-peity='{ "fill": ["#ff562f ", "#ffb22b", "#475E27"], "radius": 86, "innerRadius": 50  }'><?=$analytics['closedTickets'] .','. $analytics['activeTickets'] .','. $analytics['resolvedTickets']; ?>
                        </div>
                    </div>

                    <ul class="list-inline">
                        <li class="flexbox mb-5">
                            <div>
                                <span class="badge badge-dot badge-lg me-1 bg-warning"></span>
                                <span>Active</span>
                            </div>
                            <div><?php echo $analytics['activeTickets']; ?></div>
                        </li>

                        <li class="flexbox mb-5">
                            <div>
                                <span class="badge badge-dot badge-lg me-1 bg-primary"></span>
                                <span>Resolved</span>
                            </div>
                            <div><?php echo $analytics['resolvedTickets']; ?></div>
                        </li>

                        <li class="flexbox">
                            <div>
                                <span class="badge badge-dot badge-lg me-1 bg-danger"></span>
                                <span>Closed</span>
                            </div>
                            <div><?php echo $analytics['closedTickets']; ?></div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        <?php
            $priorityChartData = $model->getPriorityData();
            $priorityColors = [
                'Urgent' => 'danger',
                'High' => 'pink',
                'Medium' => 'warning',
                'Low' => 'success'
            ];
        ?>
        <div class="col-lg-4 col-12">
            <div class="box shadow">
                <div class="box-header with-border">
                    <h5>Tickets by Priority</h5>

                    <div class="box-tools pull-right">
                        <ul class="box-controls">
                            <li><a href="" class="link box-btn-reload" data-bs-toggle="tooltip" title=""
                                    data-bs-original-title="Refresh"><i class="fa fa-refresh"></i></a></li>
                        </ul>
                    </div>
                </div>

                <div class="box-body">
                    <div class="flexbox mt-10">
                        <div class="bar"
                             data-peity='{ "fill": ["#f7284a", "#ef4eb8", "#fbc518", "#0dcd94"], "height": 268, "width": 120, "padding":0.2 }'>
                            <?= $priorityChartData['chartData'] ?>
                        </div>

                        <ul class="list-inline align-self-end text-muted text-end mb-0">
                            <?php foreach ($priorityChartData['priorityData'] as $row): ?>
                                <?php
                                $priority = $row['priority'];
                                $colorClass = $priorityColors[$priority] ?? 'secondary';
                                ?>
                                <li>
                                    <?= htmlspecialchars($priority) ?>
                                    <span class="badge badge-<?= $colorClass ?> ms-2"><?= $row['total'] ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                </div>
            </div>
        </div>
    </div>
    <div id="global_conf" class="tabs-wrapper">
        <nav class="buttonsBar tabs-wrapper">
            <ul class="nav nav-tabs slider-menu--tabs">
                <?php
                $tabs = [
                    'show' => ['url' => 'index.php?r=alms/supportdesk/show', 'label' => 'Tickets', 'adminOnly' => false],
                    'createticket' => ['url' => 'index.php?r=alms/supportdesk/createticket', 'label' => 'Create New Ticket', 'adminOnly' => false],
                    'categories' => ['url' => 'index.php?r=alms/supportdesk/categories', 'label' => 'categories', 'adminOnly' => true],
                    'settings' => ['url' => 'index.php?r=alms/supportdesk/settings', 'label' => 'settings', 'adminOnly' => true],
                ];

                foreach ($tabs as $key => $tab) {
                    $isActive = $activeTab === $key ? 'active' : '';
                    if($tab['adminOny'] && !isSpecialUser()){
                        continue;
                    }
                    echo "<li class=\"$isActive\">
                            <a href=\"{$tab['url']}\">{$tab['label']}</a>
                          </li>";
                }
                ?>
            </ul>
        </nav>

        <?php
            $viewfile = $viewPath . '/supportdesk/' . ($activeTab !== 'show' ? $activeTab . '.php' : 'alltickets.php');
            include($viewfile);
        ?>
        <div class="nofloat">&nbsp;</div>
    </div>
</div>
<script type="text/javascript">
    $(function () {
        "use strict";

        // donut chart
        $('.donut').peity('donut');

        // bar chart
        $(".bar").peity("bar");

    }); // End of use strict
</script>
