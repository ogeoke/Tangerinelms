<h1>Manage Course Recommendations</h1>
<hr>

<div class="std_block">
<div class="row">
    <div class="col-md-12">
    <div class="app-card_shadow" style="padding-bottom: 50px!important;">
    <?php echo Form::openForm('bulkDeleteForm', 'index.php?r=alms/coursereco/bulk_delete',"form-horizontal",false) ?>
    <table class="table table-hover table table-striped display lms-table" id="lms-table" width="100%">
        <thead>
            <tr>
                <th><input type="checkbox" id="selectAll"></th>
                <th>#</th>
                <th>User</th>
                <th>Course</th>
                <th>Created At</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($recommendations)) {
                $totalPages = $pagination['total_pages'];
                $totalRecords = $pagination['total_records'];
                $currentPage = $pagination['current_page'];
                $limit = $pagination['limit'];
                $startPage = max(1, $currentPage - 4);
                $totalPage = min($totalPages, $currentPage + 4);
            ?>
                <?php foreach ($recommendations as $index => $data) { ?>
                    <tr>
                        <td><input type="checkbox" class="delete-checkbox" name="selected_ids[]" value="<?= (int)$data['id'] ?>"></td>
                        <td><?= (($currentPage - 1) * $limit + $index + 1) ?></td>
                        <td><?= htmlspecialchars($data['firstname'] . ' ' . $data['lastname']) ?></td>
                        <td><?= htmlspecialchars($data['course_name']) ?></td>
                        <td>
                            <?php
                            $createdAt = DateTime::createFromFormat('Y-m-d H:i:s', $data['created_at']);
                            echo $createdAt ? $createdAt->format('M d, Y - h:i:s A') : '';
                            ?>
                        </td>
                        <td>
                            <?php
                                $statusLabels = [
                                    'pending' => '<span class="label label-warning">Pending</span>',
                                    'accepted' => '<span class="label label-success">Accepted</span>',
                                    'rejected' => '<span class="label label-danger">Rejected</span>',
                                ];
                                echo $statusLabels[$data['status']] ?? '<span class="label label-default">Unknown</span>';
                            ?>
                        </td>
                        <td>
                            <div class="action_buttons">
                                <?php if ($data['status'] === 'pending') { ?>
                                    <a class="forma-button btn-view btn-sm" title="Remind User" href="index.php?r=alms/coursereco/remind&id=<?= (int)$data['id'] ?>">
                                        <i class="fa fa-envelope"></i>
                                    </a>
                                <?php } ?>
                                <a class="forma-button__action forma-delete btn-sm ms-2" title="Delete Recommendation"
                                   href="index.php?r=alms/coursereco/delete&id=<?= (int)$data['id'] ?>"
                                   onclick="return confirm('Are you sure you want to delete this recommendation?')">
                                    <i class="fa fa-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php } ?>
            <?php } ?>
        </tbody>
    </table>
    <?php echo Form::closeForm();?>
    <?php
       if(!empty($recommendations)){
           $paginationUrl = "index.php?r=alms/coursereco/show";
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
