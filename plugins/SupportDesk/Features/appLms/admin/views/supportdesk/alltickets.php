<div class="std_block app-card_shadow">
    <h3 class="mt-3 mb-4 fw-bold primary-color">All Tickets</h3>
    <div class="card-body border-bottom py-3 bg-white">
        <div class="row gx-0 gy-3 align-items-center">
            <div class="col-xl-12 col-md-12">
                <?php
                $pageUrl = "index.php?r=alms/supportdesk/" . $activeTab;

                echo Form::openForm('filterform', $pageUrl, "form-horizontal", false, "multipart/form-data") ?>
                <div class="d-flex gap-3 flex-wrap flex-sm-nowrap align-items-center">
                    <input type="hidden" name="page" value="1"/>
                    <input type="hidden" name="filtered" value="<?php echo (int)$filtered; ?>"/>
                     <?php
                    if (!empty($categories)) {
                        echo '<select class="form-select" name="category_id" id="category_id">
                         <option value="">Select Category</option>';
                        foreach ($categories as $category) {
                            $selected = ($categoryFilter == $category['id'] ? 'selected' : '');
                            echo "<option value=\"{$category['id']}\" {$selected}>{$category['category_name']}</option>";
                        }
                        echo '</select>';
                    }
                    ?>

                    <select class="form-select" name="status" id="status">
                        <option value="">Select status</option>
                        <?php
                            $statuses = ['Open', 'In Progress', 'Resolved', 'Closed'];
                            foreach ($statuses as $status) {
                                $selected = ($statusFilter == $status ? 'selected' : '');
                                echo "<option value=\"{$status}\" {$selected}>{$status}</option>";
                            }
                        ?>
                    </select>

                    <input type="text" class="form-control" id="searchInput" name="search" placeholder="Search..." value="<?php echo $searchFilter ?? ''; ?>">

                    <button type="submit" class="filter forma-button p-4">
                        <i class="fa fa-search"></i> Apply Filter
                    </button>
                    <a href="index.php?r=alms/supportdesk/show" class="filter forma-button__action forma-delete">
                        <i class="fa fa-refresh"></i> Clear Filter
                    </a>

                </div>
                <?php echo Form::closeForm(); ?>
            </div>
        </div>
    </div>
<div class="dtable-responsive">
    <table class="table table-hover table-striped display support-table" id="support-table" width="100%">
        <thead>
            <tr>
                <th>S/No</th>
                <th>Ticket Id</th>
                <th>Ticket Details</th>
                <th>Created By</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php
        if (!empty($records)) {
            $tickets = $records['data'];
            $pagination = $records['pagination'];
            $totalPages = $pagination['total_pages'];
            $totalRecords = $pagination['total_records'];
            $currentPage = $pagination['current_page'];
            $limit = $pagination['limit'];
            $startPage = max(1, $currentPage - 4);
            $totalPage = min($totalPages, $currentPage + 4);

            foreach ($tickets as $index => $ticket) {
                $createdAt = date('d M, Y', strtotime($ticket['created_at']));
                $timeago = !empty($ticket['last_reply']) ? timeAgo($ticket['last_reply']) : timeAgo($ticket['created_at']);
                echo '<tr>
                        <td>' . ($currentPage - 1) * $limit + $index + 1 . '</td>
                        <td><a href="index.php?r=alms/supportdesk/ticket&id=' . $ticket['ticket_id'] . '" class="fs-14 d-block fw-bold">#' . $ticket['ticket_id'] . '</a></td>
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="">
                                    <span class="fs-14 d-block fw-bold primary-color">' . $ticket['subject'] . '</span>
                                    <ul class="fs-13 font-weight-normal d-flex custom-ul">
                                        <li class="pe-2 text-muted" title="Date"><i class="fa fa-calendar me-1 fs-14"></i> ' . $createdAt . '</li>
                                        <li class="pe-2 priority priority-' . strtolower($ticket['priority']) . '" title="Priority">' . ucfirst($ticket['priority']) . '</li>
                                        <li class="px-2 text-muted" title="Category"><i class="fa fa-th-large me-1 fs-14"></i>' . $ticket['category_name'] . '</li>
                                         <li class="px-3 text-muted" title="Last Replied"><i class="fa fa-clock-o me-1 fs-14"></i>' . $timeago . '</li>
                                    </ul>
                                </div>
                            </div>
                        </td>

                        <td>' . ucwords($ticket['ticket_owner']) . '</td>
                        <td>' . $model->getTicketStatusLabel($ticket['status']) . '</td>
                        <td>
                            <a href="index.php?r=alms/supportdesk/ticket&id=' . $ticket['ticket_id'] . '" class="primary-color ticket-action"> <i class="fa fa-eye"></i></a>

                        </td>
                        </tr>';
            }
        }
        ?>
        </tbody>
    </table>
</div>
    <?php
    if (!empty($records)) {
        $queryString = '';
        if ($filtered) {
            if (!empty($searchFilter)) {
                $queryString .= '&search=' . urlencode($searchFilter);
            }
            if (!empty($statusFilter)) {
                $queryString .= '&status=' . urlencode($statusFilter);
            }
        }

        $paginationUrl = $pageUrl . $queryString;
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
                        <li class="paginate_button previous <?php echo $currentPage == 1 ? 'disabled' : ''; ?>"
                            id="lmslogger-table_previous">
                            <a href="<?php echo $paginationUrl . "&page=" . $currentPage - 1; ?>">Previous</a>
                        </li>
                        <?php
                        if ($startPage > 1) {
                            echo '<li class="paginate_button"><a href="' . $paginationUrl . "&page=1" . '">1</a></li>';
                            if ($startPage > 2) {
                                echo '<li class="paginate_button"><span>...</span></li>';
                            }
                        }

                        for ($i = $startPage; $i <= $totalPage; $i++) {
                            if ($i == $currentPage) {
                                echo '<li class="paginate_button active"><span>' . $i . '</span></li>';
                            } else {
                                echo '<li class="paginate_button"><a href="' . $paginationUrl . '&page=' . $i . '">' . $i . '</a></li>';
                            }
                        }

                        if ($totalPage < $totalPages) {
                            if ($totalPage < $totalPages - 1) {
                                echo '<li class="paginate_button"><span>...</span></li>';
                            }
                            echo '<li class="paginate_button"><a href="' . $paginationUrl . '&page=' . $totalPages . '">' . $totalPages . '</a></li>';
                        }
                        ?>
                        <!-- Next Button -->
                        <li class="paginate_button next <?php echo $currentPage == $pagination['total_pages'] || $totalRecords <= 0 ? 'disabled' : ''; ?>"
                            id="lmslogger-table_next">
                            <a href="<?php echo $paginationUrl . "&page=" . $currentPage + 1; ?>">Next</a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    <?php } ?>
</div>