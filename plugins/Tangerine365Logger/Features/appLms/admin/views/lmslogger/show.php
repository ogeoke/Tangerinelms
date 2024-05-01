<h1> LMS Audit Logger </h1>
<hr>

<div class="std_block">
    <div id="global_conf" class="tabs-wrapper">
        <ul class="nav nav-tabs">
            <li class="<?php echo $active_tab == 'activitylogs' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_activitylogs" class="nav-link">
                    <em>Activity Logs</em>
                </a>
            </li>
            <li class="<?php echo $active_tab == 'systemlogs' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_systemlogs" class="nav-link">
                    <em>System Logs</em>
                </a>
            </li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane <?php echo $active_tab == 'activitylogs' ? 'active' : '' ?>" id="tab_activitylogs">
                <table class="table table-hover table table-striped display lmslogger-table" id="lmslogger-activity-table">
                    <thead>
                        <tr>
                            <th scope="col">User ID</th>
                            <th scope="col">IP Address</th>
                            <th scope="col">Action Perfomed</th>
                            <th scope="col">Page Accessed</th>
                            <th scope="col">Log Date</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            if(!empty($activitylogs)){
                                foreach($activitylogs as $logData){
                                    echo '<tr>
                                            <td>'.$logData['userid'].'</td>
                                            <td>'.$logData['ip'].'</td>
                                            <td>'.$logData['action'].'</td>
                                            <td>'.$logData['url'].'</td>
                                            <td>'.(!empty($logData['created_at']) ? \Format::date($logData['created_at'], 'datetime', true) : '').'</td>
                                            <td>
                                                <a style="color:white;" class="btn btn-primary btn-view btn-sm" title="View Log Detail" href="index.php?r=alms/lmslogger/viewlog&id='.$logData['id'].'&logtype='.$logData['logtype'].'"><i class="fa fa-eye"></i></a>
                                                <a style="color:white;" class="btn btn-success btn-download btn-sm" title="Download Log" href="index.php?r=alms/lmslogger/downloadlog&id='.$logData['id'].'&logtype='.$logData['logtype'].'"><i class="fa fa-download"></i></a>
                                            </td>
                                        </tr>';
                                }
                            }
                        ?>
                    </tbody>
                </table>
            </div>
            <div class="tab-pane <?php echo $active_tab == 'systemlogs' ? 'active' : '' ?>" id="tab_systemlogs">
                <table class="table table-hover table table-striped display lmslogger-table" id="lmslogger-system-table">
                    <thead>
                        <tr>
                            <th scope="col">User ID</th>
                            <th scope="col">IP Address</th>
                            <th scope="col">Action Perfomed</th>
                            <th scope="col">Page Accessed</th>
                            <th scope="col">Log Date</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            if(!empty($systemlogs)){
                                foreach($systemlogs as $logData){
                                    echo '<tr>
                                            <td>'.$logData['userid'].'</td>
                                            <td>'.$logData['ip'].'</td>
                                            <td>'.$logData['action'].'</td>
                                            <td>'.$logData['url'].'</td>
                                            <td>'.(!empty($logData['created_at']) ? \Format::date($logData['created_at'], 'datetime', true) : '').'</td>
                                            <td>
                                                <a style="color:white;" class="btn btn-primary btn-view btn-sm" title="View Log Detail" href="index.php?r=alms/lmslogger/viewlog&id='.$logData['id'].'&logtype='.$logData['logtype'].'"><i class="fa fa-eye"></i></a>
                                                <a style="color:white;" class="btn btn-success btn-download btn-sm" title="Download Log" href="index.php?r=alms/lmslogger/downloadlog&id='.$logData['id'].'&logtype='.$logData['logtype'].'"><i class="fa fa-download"></i></a>
                                            </td>
                                        </tr>';
                                }
                            }
                        ?>
                    </tbody>
                </table>
            </div>

        </div>
        <div class="nofloat">&nbsp;</div>
    </div>
</div>
