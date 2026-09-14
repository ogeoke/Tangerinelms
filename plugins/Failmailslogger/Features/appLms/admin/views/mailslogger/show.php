<h1> Failed Mails Logger </h1>
<hr>

<div class="std_block app-card_shadow">

    <?php echo Form::openForm('filterform', 'index.php?r=alms/mailslogger/show',"form-horizontal",false,"multipart/form-data") ?>

        <input type="hidden" name="page" value="1"/>
        <input type="hidden" name="filtered" value="<?php echo (int)$filtered; ?>"/>
        <div class="row d-flex align-items-bottom justify-content-center gap-3">
            <div class="form-group col-md-3">
                <label for="status">Status</label>
                <select id="status" name="status" class="select2 form-control" data-placeholder="Filter by status" style="width:100%;">
                    <option value =""></option>
                    <option value ="0" <?php echo (isset($statusFilter) && $statusFilter == 0 ? 'selected' : ''); ?>>Pending</option>
                    <option value ="1" <?php echo (isset($statusFilter) && $statusFilter == 1 ? 'selected' : ''); ?>>Re-Sent</option>
                </select>
            </div>

            <div class="form-group col-md-3">
                <label for="userid">Start Date</label>
                <?php
                    echo Form::getInputDatefield('date_filter', 'startdate', 'startdate', $startdateFilter);
                ?>
            </div>

            <div class="form-group col-md-3">
                <label for="userid">End Date</label>
                <?php
                    echo Form::getInputDatefield('date_filter', 'enddate', 'enddate', $enddateFilter);
                ?>
            </div>

            <div class="form-group col-md-3 d-flex align-items-end gap-2">
                <button type="submit" class="forma-button">Apply Filter</button>
                <a href="index.php?r=alms/mailslogger/show" class="forma-button">Clear Filter</a>
            </div>

        </div>
    <?php echo Form::closeForm();?>
    <table class="table table-hover table table-striped display lmslogger-table" id="lmslogger-activity-table" width="100%">
        <thead>
            <tr>
                <th>#</th>
                <th>Recipient</th>
                <th>Subject</th>
                <th>Failure Reason</th>
                <th>Date/Time</th>
                <th>Status</th>
                <th class="w-100">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php
                if(!empty($mailLogs)){
                    $logData = $mailLogs['data'];
                    $pagination = $mailLogs['pagination'];
                    $totalPages = $pagination['total_pages'];
                    $totalRecords = $pagination['total_records'];
                    $currentPage = $pagination['current_page'];
                    $limit = $pagination['limit'];
                    $startPage = max(1, $currentPage - 4);
                    $totalPage = min($totalPages, $currentPage + 4);

                    foreach($logData as $log){
                        $emailData = json_decode($log['mail_data'], true);
                        $sent = $log['sent_status'] == 1 ? true : false;
                        $status = $log['sent_status'] == 0 ? 'Pending' : '<span class="fw-bold primary-color">Resent</span>';
                        echo '<tr>
                                <td>'. ($currentPage - 1) * $limit + $index + 1 . '</td>
                                <td>'.$emailData['recipient'][0].'</td>
                                <td>'.$emailData['subject'].'</td>
                                <td>'.$log['failure_reason'].'</td>
                                <td>'.(!empty($log['created_at']) ? \Format::date($log['created_at'], 'datetime', true) : '').'</td>
                                <td>'.$status.'</td>
                                <td>';
                                if(!$sent){
                                    echo '<a class="forma-button btn-view btn-sm " title="Resend Mail" href="index.php?r=alms/mailslogger/resend&id='.$log['id'].'"><i data-lucide="repeat-2"></i></a>';
                                }
                                echo '<a class="forma-button forma-button-v1 btn-download btn-sm ms-2" title="Delete Mail" href="index.php?r=alms/mailslogger/delete&id='.$log['id'].'" onclick="return confirm(\'Are you sure you want to delete this log?\')"><i data-lucide="trash-2"></i></a>
                                </td>
                            </tr>';
                    }
                }
            ?>
        </tbody>
    </table>
    <?php
       if(!empty($mailLogs)){
           $queryString = '';
           if ($filtered) {
               if (!empty($startdateFilter)) {
                   $queryString .= '&startdate=' . urlencode($startdateFilter);
               }
               if (!empty($enddateFilter)) {
                   $queryString .= '&enddate=' . urlencode($enddateFilter);
               }
               if (!empty($statusFilter)) {
                   $queryString .= '&status=' . urlencode($statusFilter);
               }
           }

           $paginationUrl = "index.php?r=alms/mailslogger/show" . $queryString;
       ?>

        <!-- Pagination -->
        <div class="row d-flex align-items-center">
          <div class="col-md-5">
            <div class="dataTables_info">
                Showing <?php echo $totalRecords > 0 ? ($currentPage - 1) * $limit + 1 : 0; ?> to
                <?php echo min($currentPage * $limit, $totalRecords); ?> of
                <?php echo $totalRecords; ?> entries
            </div>
          </div>
          <div class="col-md-7 d-flex justify-content-md-end">
            <div class="dataTables_paginate paging_simple_numbers">
              <ul class="pagination">
               <!-- Previous Button -->
                <li class="paginate_button previous <?php echo $currentPage == 1 ? 'disabled' : ''; ?>" id="lmslogger-table_previous">
                  <a href="<?php echo $paginationUrl. "&page=" . $currentPage - 1; ?>">Previous</a>
                </li>
                <?php
                    if ($startPage > 1) {
                        echo '<li class="paginate_button"><a href="'.$paginationUrl ."&page=1" . '">1</a></li>';
                        if ($startPage > 2) {
                            echo '<li class="paginate_button"><span>...</span></li>';
                        }
                    }

                    for ($i = $startPage; $i <= $totalPage; $i++) {
                        if ($i == $currentPage) {
                            echo '<li class="paginate_button active"><span>' . $i . '</span></li>';
                        } else {
                            echo '<li class="paginate_button"><a href="'.$paginationUrl.'&page='.$i.'">' . $i . '</a></li>';
                        }
                    }

                    if ($totalPage < $totalPages) {
                        if ($totalPage < $totalPages - 1) {
                            echo '<li class="paginate_button"><span>...</span></li>';
                        }
                        echo '<li class="paginate_button"><a href="'.$paginationUrl.'&page=' . $totalPages . '">' . $totalPages . '</a></li>';
                    }
                ?>
                 <!-- Next Button -->
                <li class="paginate_button next <?php echo $currentPage == $pagination['total_pages'] || $totalRecords <= 0 ? 'disabled' : ''; ?>" id="lmslogger-table_next">
                  <a href="<?php echo $paginationUrl. "&page=" . $currentPage + 1; ?>">Next</a>
                </li>
              </ul>
            </div>
          </div>
        </div>
   <?php }?>
</div>
