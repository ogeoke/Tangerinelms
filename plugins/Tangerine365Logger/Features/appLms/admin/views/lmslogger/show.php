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
            <?php if($showSystemLogs){?>
                <li class="<?php echo $active_tab == 'systemlogs' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_systemlogs" class="nav-link">
                    <em>System Logs</em>
                </a>
            </li>
            <?php
            }?>
        </ul>
        <div class="tab-content">
            <div class="tab-pane <?php echo $active_tab == 'activitylogs' ? 'active' : '' ?>" id="tab_activitylogs">
                <?php echo Form::openForm('filterform', 'index.php?r=alms/lmslogger/show',"form-inline",false,"multipart/form-data") ?>
                    <input type="hidden" name="active_tab" value="activitylogs"/>
                    <div class="form-group">
                        <label for="userid">User ID</label>
                        <input type="text" class="form-control" id="userid" name="userid" placeholder="User ID" value="<?php echo $useridfilter; ?>">
                    </div>
                    <div class="form-group">
                        <div  id="actiondiv">
                            <label for="action">Action</label>
                            <select id="action" name="action" class="select2 form-control" data-placeholder="Filter by Action" style="width:100%;">
                                <option value=""></option>
                                <?php
                                    if(!empty($activityActions)){
                                        foreach($activityActions as $action){
                                            $selected = ($action == $actionfilter ? 'selected="selected"' : '');
                                            echo "<option $selected>$action</option>";
                                        }
                                    }
                                ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="userid">Start Date</label>
                        <?php
                            echo Form::getInputDatefield('date_filter', 'start_date', 'start_date', $startdatefilter);
                        ?>
                    </div>
                    <div class="form-group">
                        <label for="userid">End Date</label>
                        <?php
                            echo Form::getInputDatefield('date_filter', 'end_date', 'end_date', $enddatefilter);
                        ?>
                    </div>
                    <button type="submit" class="forma-button">Apply Filter</button>
                    <a href="index.php?r=alms/lmslogger/show" class="forma-button">Clear Filter</a>
                <?php echo Form::closeForm();?>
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
            <?php if($showSystemLogs){?>
            <div class="tab-pane <?php echo $active_tab == 'systemlogs' ? 'active' : '' ?>" id="tab_systemlogs">
            <div style="margin-bottom:10px;">
                <a href="index.php?r=alms/lmslogger/clearlog&logtype=2" class="forma-button" onclick="return confirm('Are you sure you want to clear the log?')">Clear Log</a>
            </div>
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
                                                <a class="forma-button forma-button-v1 btn-download btn-sm" title="Download Log As Pdf" href="index.php?r=alms/lmslogger/downloadlog&id='.$logData['id'].'"><i class="fa fa-download"></i></a>
                                                <a class="forma-button btn-sm" title="Download Log As Text" href="index.php?r=alms/lmslogger/exportlogtext&id='.$logData['id'].'"><i class="fa fa-file"></i></a>
                                            </td>
                                        </tr>';
                                }
                            }
                        ?>
                    </tbody>
                </table>
            </div>
            <?php }?>
        </div>
        <div class="nofloat">&nbsp;</div>
    </div>
</div>
