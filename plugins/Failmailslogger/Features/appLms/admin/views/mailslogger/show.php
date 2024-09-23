<h1> Fail Mails Logger </h1>
<hr>

<div class="std_block app-card_shadow">
    <?php echo Form::openForm('filterform', 'index.php?r=alms/mailslogger/show',"form-inline",false,"multipart/form-data") ?>
        <div class="form-group">
            <div  id="actiondiv">
                <label for="action">Action</label>
                <select id="action" name="action" class="select2 form-control" data-placeholder="Filter by status" style="width:100%;">
                    <option value =""></option>
                    <option value ="0">Pending</option>
                    <option value ="1">Re-Sent</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="userid">Start Date</label>
            <?php
                echo Form::getInputDatefield('date_filter', 'startdate', 'startdate', $startdatefilter);
            ?>
        </div>
        <div class="form-group">
            <label for="userid">End Date</label>
            <?php
                echo Form::getInputDatefield('date_filter', 'enddate', 'enddate', $enddatefilter);
            ?>
        </div>
        <button type="submit" class="forma-button">Apply Filter</button>
        <a href="index.php?r=alms/mailslogger/show" class="forma-button">Clear Filter</a>
    <?php echo Form::closeForm();?>
    <table class="table table-hover table table-striped display lmslogger-table" id="lmslogger-activity-table" width="100%">
        <thead>
            <tr>
                <th>Recipient</th>
                <th>Subject</th>
                <th>Failure Reason</th>
                <th>Date/Time</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php
                if(!empty($mailLogs)){
                    foreach($mailLogs as $log){
                        $emailData = json_decode($log['email_data'], true);
                        echo '<tr>
                                <td>'.$emailData['recipent'][0].'</td>
                                <td>'.$emailData['subject'].'</td>
                                <td>'.$log['failure_reason'].'</td>
                                <td>'.(!empty($log['created_at']) ? \Format::date($log['created_at'], 'datetime', true) : '').'</td>
                                <td>
                                    <a class="forma-button btn-view btn-sm" title="Resend Mail" href="index.php?r=alms/mailslogger/resend&id='.$log['id'].'"><i class="fa fa-recycle"></i></a>
                                    <a class="forma-button forma-button-v1 btn-download btn-sm" title="Delete Mail" href="index.php?r=alms/mailslogger/downloadlog&id='.$log['id'].'"><i class="fa fa-trash"></i></a>
                                </td>
                            </tr>';
                    }
                }
            ?>
        </tbody>
    </table>
</div>
