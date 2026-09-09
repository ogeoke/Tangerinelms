<h1>Emails Logger </h1>
<hr>

<div class="std_block">
<div class="row">
    <div class="col-md-3">
    <div class="app-card_shadow">
    <?php echo Form::openForm('filterform', 'index.php?r=alms/emaillogger/show',"form-horizontal",false,"multipart/form-data") ?>
 <input type="hidden" name="page" value="1"/>
        <input type="hidden" name="filtered" value="<?php echo (int)$filtered; ?>"/>
        <div class="table_filters">
            <div class="form-group">
                <label for="status">Filter by recipient</label>
                <input type="text" id="recipient" name="recipient" class="form-control" placeholder="Filter by recipient" />
            </div>
            <div class="form-group">
                <label for="status">Filter by subject</label>
                <input type="text" id="subject" name="subject" class="form-control" placeholder="Filter by subject" />
            </div>

            <div class="form-group">
                <label for="status">Status</label>
                <select id="status" name="status" class="select2 form-control" data-placeholder="Filter by status" style="width:100%;">
                    <option value ="">Filter by status</option>
                    <option value ="success" <?php echo (isset($statusFilter) && $statusFilter == 'success' ? 'selected' : ''); ?>>Success</option>
                    <option value ="failed" <?php echo (isset($statusFilter) && $statusFilter == 'failed' ? 'selected' : ''); ?>>Failed</option>
                </select>
            </div>

            <div class="form-group">
                <label for="userid">Start Date</label>
                <?php
                    echo Form::getInputDatefield('date_filter', 'startdate', 'startdate', $startdateFilter);
                ?>
            </div>

            <div class="form-group">
                <label for="userid">End Date</label>
                <?php
                    echo Form::getInputDatefield('date_filter', 'enddate', 'enddate', $enddateFilter);
                ?>
            </div>

            <div class="form-group d-flex align-items-center justify-content-center gap-2">
                <button type="submit" class="forma-button">Apply Filter</button>
                <a href="index.php?r=alms/emaillogger/show" class="forma-button">Clear Filter</a>
            </div>

        </div>
            <?php echo Form::closeForm();?>
    </div>
    </div>

    <div class="col-md-9">
    <div class="app-card_shadow" style="padding-bottom: 50px!important;">
    <table class="table table-hover table table-striped display lmslogger-table" id="lmslogger-activity-table" width="100%">
        <thead>
            <tr>
                <th>#</th>
                <th>Recipient</th>
                <th>Sender</th>
                <th>Subject</th>
                <th>Sent At</th>
                <th>Status</th>
                <th>Error Message</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php
                if(!empty($logs)){
                    $totalPages = $pagination['total_pages'];
                    $totalRecords = $pagination['total_records'];
                    $currentPage = $pagination['current_page'];
                    $limit = $pagination['limit'];
                    $startPage = max(1, $currentPage - 4);
                    $totalPage = min($totalPages, $currentPage + 4);

                    foreach($logs as $index => $log){
                        $emailData = json_decode($log['mail_data'], true);
                        $sent = $log['status'] === 'success' ? true : false;
                        $status = $log['status'] === 'success' ? '<span class="label label-success">Success</span>' : '<span class="label label-danger">Failed</span>';
                        echo '<tr>
                                <td>'. ($currentPage - 1) * $limit + $index + 1 . '</td>
                                <td>'.$log['recipient'].'</td>
                                <td>'.$log['sender'].'</td>
                                <td>'.$log['subject'].'</td>
                                <td>'.(!empty($log['sent_at']) ?  date('M d, Y - h:i:s A', strtotime($log['sent_at'])) : '').'</td>
                                <td>'.$status.'</td>
                                <td>'.$log['error_message'].'</td>
                                <td>
                                               <div class="action_buttons">
                                   <button type="button" class="forma-button btn-preview btn-sm " title="Preview Mail" onclick="fetchEmail(' . $log['id'] . ')"><i data-lucide="eye"></i></button>';
                                if(!$sent){
                                    echo '<a class="forma-button btn-view btn-sm " title="Resend Mail" href="index.php?r=alms/emaillogger/resend&id='.$log['id'].'"><i data-lucide="repeat-2"></i></a>';
                                }
                                echo '<a class="forma-button forma-button-v1 btn-download btn-sm ms-2" title="Delete Mail" href="index.php?r=alms/emaillogger/delete&id='.$log['id'].'" onclick="return confirm(\'Are you sure you want to delete this log?\')"><i data-lucide="trash-2"></i></a></div>
                                </td>
                            </tr>';
                    }
                }
            ?>
        </tbody>
    </table>
    <?php
       if(!empty($logs)){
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

           $paginationUrl = "index.php?r=alms/emaillogger/show" . $queryString;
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
    </div>
</div>
</div>

  <!-- Modal -->
  <div class="modal fade" id="mailPreviewModal" tabindex="-1" aria-hidden="false" aria-labelledby="mailPreviewModalLabel" aria-hidden="false">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header primary-bg secondary-text">
          <h5 class="modal-title text-center secondary-text" id="mailPreviewModalLabel">Email Preview</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">

        </div>
        <div class="modal-footer">
          <button type="button" class="forma-button forma-button-v1" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

