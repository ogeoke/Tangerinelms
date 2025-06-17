<div class="title_block">
    <h1>Support Desk</h1>
</div>
<hr>
<?php
if (empty($activeTab) || (!in_array($activeTab, ['show', 'createticket', 'categories','settings']))) {
    $activeTab = 'show';
}
?>
<div class="std_block">
    <div class="row mb-5">
        <div class="col-lg-3 col-sm-6 px-2">
            <a class="card shadow text-center" href="javascript:void(0)">
                <div class="box-body">
                    <div class="fw-bold text-primary"><?php echo $analytics['totalTickets']; ?></div>
                    <span>Total Tickets</span>
                </div>
                <div class="box-body bg-info btsr-0 bter-0">
                    <p>
                        <span class="mdi mdi-ticket-confirmation text-white fs-30"></span>
                    </p>
                </div>
            </a>
        </div>
        <div class="col-lg-3 col-sm-6 px-2">
            <a class="card shadow text-center" href="javascript:void(0)">
                <div class="box-body">
                    <div class="fw-bold text-primary"><?php echo $analytics['resolvedTickets']; ?></div>
                    <span>Resolved Tickets</span>
                </div>
                <div class="box-body bg-success btsr-0 bter-0">
                    <p>
                        <span class="mdi mdi-thumb-up-outline text-white fs-30"></span>
                    </p>
                </div>
            </a>
        </div>
        <div class="col-lg-3 col-sm-6 px-2">
            <a class="card shadow text-center" href="javascript:void(0)">
                <div class="box-body">
                    <div class="fw-bold text-primary"><?php echo $analytics['activeTickets']; ?></div>
                    <span>Active Tickets</span>
                </div>
                <div class="box-body bg-warning btsr-0 bter-0">
                    <p>
                        <span class="mdi mdi-message-reply-text text-white fs-30"></span>
                    </p>
                </div>
            </a>
        </div>
        <div class="col-lg-3 col-sm-6 px-2">
            <a class="card shadow text-center" href="javascript:void(0)">
                <div class="box-body">
                    <div class="fw-bold text-primary"><?php echo $analytics['closedTickets']; ?></div>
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
                            <a href=\"{$tab['url']}\" class=\"nav-link\">{$tab['label']}</a>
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
