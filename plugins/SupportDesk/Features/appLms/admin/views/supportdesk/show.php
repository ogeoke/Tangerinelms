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
            <div class="card shadow">
                <div class="content">
                    <div class="row">
                        <div class="col-xs-4">
                            <div class="icon-big icon-primary text-center">
                                <i class="fa fa-ticket link-primary"></i>
                            </div>
                        </div>
                        <div class="col-xs-8">
                            <div class="numbers">
                                <p>Total Tickets</p>
                                <span class="fw-bold text-primary"><?php echo $analytics['totalTickets']; ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6 px-2">
            <div class="card shadow">
                <div class="content">
                    <div class="row">
                        <div class="col-xs-4">
                            <div class="icon-big icon-warning text-center">
                                <i class="fa fa-ticket link-warning"></i>
                            </div>
                        </div>
                        <div class="col-xs-8">
                            <div class="numbers">
                                <p>Active Tickets</p>
                                <span class="fw-bold text-warning"><?php echo $analytics['activeTickets']; ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6 px-2">
            <div class="card shadow">
                <div class="content">
                    <div class="row">
                        <div class="col-xs-4">
                            <div class="icon-big icon-success text-center">
                                <i class="fa fa-ticket link-success"></i>
                            </div>
                        </div>
                        <div class="col-xs-8">
                            <div class="numbers">
                                <p>Resolved Tickets</p>
                                <span class="fw-bold text-success"><?php echo $analytics['resolvedTickets']; ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6 px-2">
            <div class="card shadow">
                <div class="content">
                    <div class="row">
                        <div class="col-xs-4">
                            <div class="icon-big icon-danger text-center">
                                <i class="fa fa-ticket link-danger"></i>
                            </div>
                        </div>
                        <div class="col-xs-8">
                            <div class="numbers">
                                <p>Closed Tickets</p>
                                <span class="fw-bold text-danger"><?php echo $analytics['closedTickets']; ?></span>
                            </div>
                        </div>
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
