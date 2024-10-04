<h1> LMS Audit Logger </h1>
<hr>

<div class="std_block">
    <div class="tabs-wrapper">
        <ul class="nav nav-tabs">
            <li class="<?php echo $active_tab == 'activitylogs' ? 'active' : '' ?>">
                <a href="index.php?r=alms/lmslogger/show" class="nav-link">
                    Activity Logs
                </a>
            </li>
            <?php if($showSystemLogs){?>
                <li class="<?php echo $active_tab == 'systemlogs' ? 'active' : '' ?>">
                    <a href="index.php?r=alms/lmslogger/show&active_tab=systemlogs" class="nav-link">
                        System Logs
                    </a>
                </li>
            <?php }?>
        </ul>
        <div class="app-card_shadow">
           <?php
            $queryParam = $active_tab == 'systemlogs' ? '&active_tab=systemlogs' : '';
            echo Form::openForm('filterform', 'index.php?r=alms/lmslogger/show'.$queryParam, "form-horizontal", false, "multipart/form-data") ?>
                <input type="hidden" name="active_tab" value="<?php echo $active_tab; ?>"/>
                <input type="hidden" name="page" value="1"/>
                <input type="hidden" name="filtered" value="<?php echo (int)$filtered; ?>"/>

                <div class="form-row d-flex align-items-bottom justify-content-center gap-3">
                    <div class="form-group col-md-2">
                        <label for="userid">User ID</label>
                        <input type="text" class="form-control" id="userid" name="userid" placeholder="User ID" value="<?php echo $useridfilter; ?>">
                    </div>

                    <div class="form-group col-md-3">
                        <label for="action">Action</label>
                        <select id="action" name="action" class="select2 form-control" data-placeholder="Filter by Action" style="width:100%;">
                            <option value=""></option>
                            <?php
                                if (!empty($actionsArr)) {
                                    foreach ($actionsArr as $action) {
                                        $selected = ($action == $actionfilter ? 'selected="selected"' : '');
                                        echo "<option $selected>$action</option>";
                                    }
                                }
                            ?>
                        </select>
                    </div>

                    <div class="form-group col-md-2">
                        <label for="start_date">Start Date</label>
                        <?php echo Form::getInputDatefield('date_filter', 'start_date', 'start_date', $startdatefilter); ?>
                    </div>

                    <div class="form-group col-md-2">
                        <label for="end_date">End Date</label>
                        <?php echo Form::getInputDatefield('date_filter', 'end_date', 'end_date', $enddatefilter); ?>
                    </div>

                    <div class="form-group col-md-3 d-flex align-items-end gap-2">
                        <button type="submit" class="forma-button">Apply Filter</button>
                        <a href="index.php?r=alms/lmslogger/show<?php echo $queryParam; ?>" class="forma-button forma-button-v1">Clear Filter</a>
                        <?php
                            if($active_tab == 'systemlogs'){
                                echo '<a href="index.php?r=alms/lmslogger/clearlog&logtype=2" class="forma-button" onclick="return confirm(\'Are you sure you want to clear the log?\')">Clear Log</a>';
                            }
                        ?>
                    </div>
                </div>
            <?php echo Form::closeForm(); ?>

            <table class="table table-hover table table-striped display lmslogger-table" id="lmslogger-table" width="100%">
                <thead>
                    <tr>
                        <th style="width:5%;">#</th>
                        <th style="width:15%;">User ID</th>
                        <th style="width:10%;">IP Address</th>
                        <th style="width:20%;">Action Perfomed</th>
                        <th style="width:25%;">Page Accessed</th>
                        <th style="width:15%;">Log Date</th>
                        <th style="Width:15%;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                        if(!empty($logrecords)){
                            $logData = $logrecords['data'];
                            $pagination = $logrecords['pagination'];
                            $totalPages = $pagination['total_pages'];
                            $totalRecords = $pagination['total_records'];
                            $currentPage = $pagination['current_page'];
                            $limit = $pagination['limit'];
                            $startPage = max(1, $currentPage - 4);
                            $totalPage = min($totalPages, $currentPage + 4);

                            if(!empty($logData)){
                                foreach($logData as $index => $log){
                                    echo '<tr>
                                            <td>'. ($currentPage - 1) * $limit + $index + 1 . '</td>
                                            <td>'.$log['userid'].'</td>
                                            <td>'.$log['ip'].'</td>
                                            <td>'.$log['action'].'</td>
                                            <td>'.$log['url'].'</td>
                                            <td>'.(!empty($log['created_at']) ? \Format::date($log['created_at'], 'datetime', true) : '').'</td>
                                            <td>
                                                <a class="forma-button btn-view btn-sm" title="View Log Detail" href="index.php?r=alms/lmslogger/viewlog&id='.$log['id'].'"><i class="fa fa-eye"></i></a>
                                                <a class="forma-button forma-button-v1 btn-download btn-sm" title="Download Log" href="index.php?r=alms/lmslogger/downloadlog&id='.$log['id'].'"><i class="fa fa-download"></i></a>
                                            </td>
                                        </tr>';
                                }
                            }
                        }
                    ?>
                </tbody>
            </table>

            <?php
               if(!empty($logrecords)){
                   if ($filtered) {
                       $queryString = '&active_tab=' . urlencode($active_tab);

                       if (!empty($useridfilter)) {
                           $queryString .= '&userid=' . urlencode($useridfilter);
                       }
                       if (!empty($actionfilter)) {
                           $queryString .= '&action=' . urlencode($actionfilter);
                       }
                       if (!empty($startdatefilter)) {
                           $queryString .= '&start_date=' . urlencode($startdatefilter);
                       }
                       if (!empty($enddatefilter)) {
                           $queryString .= '&end_date=' . urlencode($enddatefilter);
                       }
                   }

                   $paginationUrl = "index.php?r=alms/lmslogger/show" . $queryString;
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
        <div class="nofloat">&nbsp;</div>
    </div>
</div>
