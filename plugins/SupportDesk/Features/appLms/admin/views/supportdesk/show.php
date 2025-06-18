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
        <div class="col-lg-2 col-sm-6 px-2">
            <a class="card shadow text-center" href="javascript:void(0)">
                <div class="box-body">
                    <div class="h1 text-primary"><?php echo $analytics['totalTickets']; ?></div>
                    <span>Total Tickets</span>
                </div>
                <div class="box-body bg-info btsr-0 bter-0">
                    <p>
                        <span class="mdi mdi-ticket-confirmation text-white fs-30"></span>
                    </p>
                </div>
            </a>

            <a class="card shadow text-center" href="javascript:void(0)">
                <div class="box-body">
                    <div class="h1 text-primary"><?php echo $analytics['resolvedTickets']; ?></div>
                    <span>Resolved Tickets</span>
                </div>
                <div class="box-body bg-success btsr-0 bter-0">
                    <p>
                        <span class="mdi mdi-thumb-up-outline text-white fs-30"></span>
                    </p>
                </div>
            </a>
        </div>

        <div class="col-lg-2 col-sm-6 px-2">
            <a class="card shadow text-center" href="javascript:void(0)">
                <div class="box-body">
                    <div class="h1 text-primary"><?php echo $analytics['activeTickets']; ?></div>
                    <span>Active Tickets</span>
                </div>
                <div class="box-body bg-warning btsr-0 bter-0">
                    <p>
                        <span class="mdi mdi-message-reply-text text-white fs-30"></span>
                    </p>
                </div>
            </a>

            <a class="card shadow text-center" href="javascript:void(0)">
                <div class="box-body">
                    <div class="h1 text-primary"><?php echo $analytics['closedTickets']; ?></div>
                    <span>Closed Tickets</span>
                </div>
                <div class="box-body bg-danger btsr-0 bter-0">
                    <p>
                        <span class="mdi mdi-ticket text-white fs-30"></span>
                    </p>
                </div>
            </a>
        </div>

        <div class="col-lg-4 col-12">
            <div class="card shadow">
                <div class="box-header with-border">
                    <h5>Tickets by Category</h5>
                    <div class="box-tools pull-right">
                        <ul class="card-controls">
                            <li class="dropdown">
                                <a data-bs-toggle="dropdown" href="#"><i class="ion-android-more-vertical"></i></a>
                                <div class="dropdown-menu dropdown-menu-end">
                                    <a class="dropdown-item active" href="#">Today</a>
                                    <a class="dropdown-item" href="#">Yesterday</a>
                                    <a class="dropdown-item" href="#">Last week</a>
                                    <a class="dropdown-item" href="#">Last month</a>
                                </div>
                            </li>
                            <li><a href="" class="link card-btn-reload" data-bs-toggle="tooltip" title=""
                                    data-bs-original-title="Refresh"><i class="fa fa-circle-thin"></i></a></li>
                        </ul>
                    </div>
                </div>

                <div class="box-body">
                    <div class="text-center pb-25">
                        <div class="donut"
                            data-peity='{ "fill": ["#fc4b6c", "#ffb22b", "#398bf7"], "radius": 86, "innerRadius": 50  }'>9,6,5
                        </div>
                    </div>

                    <ul class="list-inline">
                        <li class="flexbox mb-5">
                            <div>
                                <span class="badge badge-dot badge-lg me-1" style="background-color: #fc4b6c"></span>
                                <span>Technical</span>
                            </div>
                            <div>8952</div>
                        </li>

                        <li class="flexbox mb-5">
                            <div>
                                <span class="badge badge-dot badge-lg me-1" style="background-color: #ffb22b"></span>
                                <span>Accounts</span>
                            </div>
                            <div>7458</div>
                        </li>

                        <li class="flexbox">
                            <div>
                                <span class="badge badge-dot badge-lg me-1" style="background-color: #398bf7"></span>
                                <span>Other</span>
                            </div>
                            <div>3254</div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="col-lg-4 col-12">
            <div class="card shadow">
                <div class="box-header with-border">
                    <h5>Tickets by Priority</h5>

                    <div class="box-tools pull-right">
                        <ul class="card-controls">
                            <li class="dropdown">
                                <a data-bs-toggle="dropdown" href="#"><i class="ion-android-more-vertical"></i></a>
                                <div class="dropdown-menu dropdown-menu-end">
                                    <a class="dropdown-item active" href="#">Today</a>
                                    <a class="dropdown-item" href="#">Yesterday</a>
                                    <a class="dropdown-item" href="#">Last week</a>
                                    <a class="dropdown-item" href="#">Last month</a>
                                </div>
                            </li>
                            <li><a href="" class="link card-btn-reload" data-bs-toggle="tooltip" title=""
                                    data-bs-original-title="Refresh"><i class="fa fa-circle-thin"></i></a></li>
                        </ul>
                    </div>
                </div>

                <div class="box-body">
                    <div class="flexbox mt-10">
                        <div class="bar"
                            data-peity='{ "fill": ["#666EE8", "#1E9FF2", "#28D094", "#FF4961", "#FF9149"], "height": 268, "width": 120, "padding":0.2 }'>
                            952,558,1254,427,784</div>
                        <ul class="list-inline align-self-end text-muted text-end mb-0">
                            <li>Andrew <span class="badge badge-primary ms-2">154</span></li>
                            <li>Benjamin <span class="badge badge-info ms-2">154</span></li>
                            <li>Elijah <span class="badge badge-success ms-2">254</span></li>
                            <li>Chloe <span class="badge badge-danger ms-2">854</span></li>
                            <li>Daniel <span class="badge badge-warning ms-2">215</span></li>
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
