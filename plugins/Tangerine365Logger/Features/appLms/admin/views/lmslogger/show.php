<h1> LMS Audit Logger </h1>
<hr>

<div class="std_block">
    <div class="tabs-wrapper">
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
                <!-- <form>
                    <div id="filterdiv">
                        <div class="form-group">
                            <label>User ID</label>
                            <select id="userid" name="userid" class="form-control select2" data-placeholder="Filter by User ID" style="width: 100%;">
                                <option value=""></option>
                                <option>Single</option>
                                <option>Married</option>
                                <option>Divorced</option>
                                <option>Widowed</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Action</label>
                            <select id="action" name="action" class="form-control select2" data-placeholder="Filter by Action" style="width: 100%;">
                                <option value=""></option>
                                <option>Single</option>
                                <option>Married</option>
                                <option>Divorced</option>
                                <option>Widowed</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>User ID</label>
                            <select id="logdate" name="logdate" class="form-control select2" data-placeholder="Filter by Log Date" style="width: 100%;">
                                <option value=""></option>
                                <option>Single</option>
                                <option>Married</option>
                                <option>Divorced</option>
                                <option>Widowed</option>
                            </select>
                        </div>
                    </div>
                </form> -->
                <table class="table table-hover table table-striped display lmslogger-table" id="lmslogger-activity-table" width="100%">
                    <thead>
                        <tr>
                            <th style="width:15%;">User ID</th>
                            <th style="width:15%;">IP Address</th>
                            <th style="width:20%;">Action Perfomed</th>
                            <th style="width:25%;">Page Accessed</th>
                            <th style="width:15%;">Log Date</th>
                            <th style="Width:15%;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            if(!empty($activitylogs)){
                                foreach($activitylogs as $logData){
                                    echo '<tr>
                                            <td style="width:15%;">'.$logData['userid'].'</td>
                                            <td style="width:15%;">'.$logData['ip'].'</td>
                                            <td style="width:20%;">'.$logData['action'].'</td>
                                            <td style="width:25%;">'.$logData['url'].'</td>
                                            <td style="width:15%;">'.(!empty($logData['created_at']) ? \Format::date($logData['created_at'], 'datetime', true) : '').'</td>
                                            <td style="Width:15%;">
                                                <a class="forma-button btn-view btn-sm" title="View Log Detail" href="index.php?r=alms/lmslogger/viewlog&id='.$logData['id'].'"><i class="fa fa-eye"></i></a>
                                                <a class="forma-button forma-button-v1 btn-download btn-sm" title="Download Log" href="index.php?r=alms/lmslogger/downloadlog&id='.$logData['id'].'"><i class="fa fa-download"></i></a>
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
                        <th style="width:15%;">User ID</th>
                            <th style="width:15%;">IP Address</th>
                            <th style="width:20%;">Action Perfomed</th>
                            <th style="width:25%;">Page Accessed</th>
                            <th style="width:15%;">Log Date</th>
                            <th style="Width:15%;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            if(!empty($systemlogs)){
                                foreach($systemlogs as $logData){
                                    echo '<tr>
                                            <td style="width:15%;">'.$logData['userid'].'</td>
                                            <td style="width:15%;">'.$logData['ip'].'</td>
                                            <td style="width:20%;">'.$logData['action'].'</td>
                                            <td style="width:25%;">'.$logData['url'].'</td>
                                            <td style="width:15%;">'.(!empty($logData['created_at']) ? \Format::date($logData['created_at'], 'datetime', true) : '').'</td>
                                            <td style="Width:15%;">
                                                <a class="forma-button btn-view btn-sm" title="View Log Detail" href="index.php?r=alms/lmslogger/viewlog&id='.$logData['id'].'"><i class="fa fa-eye"></i></a>
                                                <a class="forma-button forma-button-v1 btn-download btn-sm" title="Download Log" href="index.php?r=alms/lmslogger/downloadlog&id='.$logData['id'].'"><i class="fa fa-download"></i></a>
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
