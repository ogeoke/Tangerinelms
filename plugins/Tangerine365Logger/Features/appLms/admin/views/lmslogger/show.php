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
                        ?>
                    </tbody>
                </table>
            </div>
            <div class="tab-pane <?php echo $active_tab == 'systemlogs' ? 'active' : '' ?>" id="tab_systemlogs">
                <table class="table table-hover table table-striped display lmslogger-table" id="lmslogger-system-table">
                    <thead>
                        <tr>
                            <th scope="col">Title</th>
                            <th scope="col">Event</th>
                            <th scope="col">Recipents</th>
                            <th scope="col">Start Date</th>
                            <th scope="col">End Date</th>
                            <th scope="col">Status</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            foreach($notifydata as $notification){
                                echo '<tr>
                                        <td>'.$notification['title'].'</td>
                                        <td>'.$notification['event'].'</td>
                                        <td>'.$notification['recipient_type'].'</td>
                                        <td>'.(!empty($notification['start_date']) ? \Format::date($notification['start_date'], 'date') : '').'</td>
                                        <td>'.(!empty($notification['end_date']) ? \Format::date($notification['end_date'], 'date') : '').'</td>
                                        <td>'.($notification['status']==1 ? '<label class="label label-success">Enabled</label>' : '<label class="label label-danger">Disabled</label>').'</td>
                                        <td>
                                            <a style="color:white;" class="btn btn-primary btn-edit-confirm btn-sm" title="Edit" href="index.php?r=alms/tiga/edit_notification&id='.$notification['id'].'"><i class="fa fa-edit"></i></a>
                                            <a style="color:white;" class="btn btn-success btn-view btn-sm" title="View" href="index.php?r=alms/tiga/view_notification&id='.$notification['id'].'"><i class="fa fa-eye"></i></a>
                                            <a style="color:white;" class="btn btn-danger btn-delete-confirm btn-sm" title="Delete" href="index.php?r=alms/tiga/delete_notification&id='.$notification['id'].'" onclick="return deleteItem(this);"><i class="fa fa-trash"></i></a>

                                        </td>
                                    </tr>';
                            }
                        ?>
                    </tbody>
                </table>
            </div>

        </div>
        <div class="nofloat">&nbsp;</div>
    </div>
</div>
