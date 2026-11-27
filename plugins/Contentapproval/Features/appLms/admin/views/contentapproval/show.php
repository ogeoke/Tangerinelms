<?php echo getContentHeader('Course Content Approval', [['label' => 'E-learning'], ['label' => 'Course Content Approval', 'url' => 'index.php?r=alms/contentapproval/show']]); ?>
<?php
    if (empty($activeTab) || (!in_array($activeTab,['pending_approval','approval_history']))) {
        $activeTab = 'pending_approval';
    }
?>
<div class="std_block">
    <div id="global_conf" class="tabs-wrapper">
        <ul class="nav nav-tabs">
            <li class="<?php echo $activeTab == 'pending_approval' ? 'active' : '' ?>">
                <a href="index.php?r=alms/contentapproval/show" class="nav-link">
                Pending Approvals
                </a>
            </li>
            <li class="<?php echo $activeTab == 'approval_history' ? 'active' : '' ?>">
                <a href="index.php?r=alms/contentapproval/show&active_tab=approval_history" class="nav-link">
                Approval History
                </a>
            </li>
        </ul>
        <div class="app-card_shadow">
           <?php
            $queryParam = ($activeTab == 'approval_history' ? '&active_tab=approval_history' : '');
            echo Form::openForm('filterform', 'index.php?r=alms/contentapproval/show'.$queryParam, "form-horizontal", false, "multipart/form-data") ?>
                <input type="hidden" name="active_tab" value="<?php echo $activeTab; ?>"/>
                <input type="hidden" name="page" value="1"/>
                <input type="hidden" name="filtered" value="<?php echo (int)$filtered; ?>"/>

                <div class="form-row d-flex align-items-bottom justify-content-center gap-3">
                    <div class="form-group col-md-3">
                        <label for="course_filter">Course</label>
                        <select id="course_filter" name="course_filter" class="select2 form-control" data-placeholder="Filter by Course" style="width:100%;">
                            <option value=""></option>
                            <?php
                                if (!empty($courseArr)) {
                                    foreach ($courseArr as $course) {
                                        $selected = ($course['idCourse'] == $courseFilter ? 'selected="selected"' : '');
                                        echo '<option value="'. $course['idCourse'] .'" ' . $selected . '>' . $course['courseName'] . '</option>';
                                    }
                                }
                            ?>
                        </select>
                    </div>

                    <div class="form-group col-md-2">
                        <label for="upload_date_filter">Upload Date</label>
                        <?php echo Form::getInputDatefield('date_filter', 'upload_date_filter', 'upload_date_filter', $uploadDateFilter); ?>
                    </div>

                    <div class="form-group col-md-3 d-flex align-items-end gap-2">
                        <button type="submit" class="forma-button">Apply Filter</button>
                        <a href="index.php?r=alms/contentapproval/show<?php echo $queryParam; ?>" class="forma-button forma-button-v1">Clear Filter</a>

                    </div>
                </div>
            <?php echo Form::closeForm(); ?>
            <?php if($activeTab == 'pending_approval'){ echo Form::openForm('contentApprovalform', 'index.php?r=alms/contentapproval/update'.$queryParam, "form-horizontal"); } ?>
            <table class="table table-hover table table-striped display approval-table" id="approval-table" width="100%">
                <thead>
                    <tr>
                        <th scope="col" class="text-center"><?php if($activeTab == 'pending_approval'){ echo '<label><input type="checkbox" class="me-3" id="contentapproval_select_all"/>#</label>';} else{ echo '#' ;} ?></th>
                        <th scope="col">Course</th>
                        <th scope="col">Object Title</th>
                        <th scope="col">Object Type</th>
                        <th scope="col">Uploaded By</th>
                        <th scope="col">Created Date</th>
                        <?php
                            if($activeTab == 'approval_history'){
                                echo '<th scope="col">Reviewed By</th>
                                <th scope="col">Comment</th>
                                <th scope="col">Reviewed Date</th>';
                            }
                        ?>
                        <th scope="col">status</th>
                        <?php
                            if($activeTab == 'pending_approval'){
                                echo '<th scope="col">Action</th>';
                            }
                        ?>
                    </tr>
                </thead>
                <tbody>
                    <?php
                        $records = $approvalRecords['data'];
                        $pagination = $approvalRecords['pagination'];
                        $totalPages = $pagination['total_pages'];
                        $totalRecords = $pagination['total_records'] ?? 0;
                        $currentPage = $pagination['current_page'] ?? 1;
                        $limit = $pagination['limit'];
                        $startPage = max(1, $currentPage - 4);
                        $totalPage = min($totalPages, $currentPage + 4);

                        if(!empty($records)){
                            foreach($records as $index => $record){
                                $sn = ($currentPage - 1) * $limit + $index + 1;
                                $snLabel = $sn;
                                if($activeTab == 'pending_approval'){
                                    $snLabel = '<label><input type="checkbox" class="content-checkbox me-3" name="selected_ids[]" value="' . $record['idOrg'] . '" /> '. $sn . '</label>';
                                }
                                echo '<tr>
                                        <td class="text-center">' . $snLabel . '</td>
                                        <td>' . $record['objectDet']['course_name'] . '</td>
                                        <td>' . $record['objectDet']['title'] . '</td>
                                        <td>' . $record['objectDet']['objectType'] . '</td>
                                        <td>' . $record['objectDet']['author_name'] . '</td>
                                        <td>' . (!empty($record['created_at']) ? \Format::date($record['created_at'], 'datetime', true) : '') . '</td>';
                                        if($activeTab == 'approval_history'){
                                            echo '<td>' . $record['reviewed_by_name'] . '</td>
                                            <td>' . $record['comment'] . '</td>
                                            <td>' . (!empty($record['reviewed_at']) ? \Format::date($record['reviewed_at'], 'datetime', true) : '') . '</td>';
                                        }
                                        echo '<td>' . $model->getStatusBadge($record['approval_status']) . '</td>';
                                        if($activeTab == 'pending_approval'){
                                            echo '<td>
                                            <a class="forma-button btn-view btn-sm" title="View Object Detail" href="../appLms/index.php?modname=organization&op=custom_playitem&edit=1&id_item='. $record['objectDet']['idOrg'] .'" target="_BLANK"><i data-lucide="eye"></i> Preview</a>
                                             <!--<a class="forma-button forma-button-v1 btn-download btn-sm" title="Download Log" href="index.php?r=alms/contentapproval/downloadlog&id='.$log['id'].'"><i data-lucide="download"></i></a>-->
                                        </td>';
                                        }

                                    echo '</tr>';
                            }
                        }
                    ?>
                </tbody>
            </table>

            <?php
               if(!empty($records)){
                   $queryString = '&active_tab=' . urlencode($activeTab);
                   if ($filtered) {
                       if (!empty($courseFilter)) {
                           $queryString .= '&course_filter=' . urlencode($courseFilter);
                       }
                       if (!empty($uploadDateFilter)) {
                           $queryString .= '&upload_date_filter=' . urlencode($uploadDateFilter);
                       }
                   }

                   $paginationUrl = "index.php?r=alms/contentapproval/show" . $queryString;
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
                        <li class="paginate_button previous <?php echo $currentPage == 1 ? 'disabled' : ''; ?>" id="approval-table_previous">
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
                        <li class="paginate_button next <?php echo $currentPage == $pagination['total_pages'] || $totalRecords <= 0 ? 'disabled' : ''; ?>" id="approval-table_next">
                          <a href="<?php echo $paginationUrl. "&page=" . $currentPage + 1; ?>">Next</a>
                        </li>
                      </ul>
                    </div>
                  </div>
                </div>
           <?php
                if($activeTab == 'pending_approval' && $totalRecords > 0){
                    echo Form::getTextarea('Comment text', 'contentapproval_comment', 'contentapproval_comment','');
               ?>
            <div class="d-flex align-items-center mt-5">
                <button type="submit" class="forma-button approve-btn me-2" name="action" value="approved" disabled>Approve Selected</button>
                <button type="submit" class="forma-button forma-button-v1 reject-btn" name="action" value="rejected" disabled>Reject Selected</button>
            </div>
            <?php echo Form::closeForm(); }} ?>
        </div>
        <div class="nofloat">&nbsp;</div>
    </div>
</div>