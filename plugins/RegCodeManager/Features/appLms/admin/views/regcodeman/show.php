<div class="title_block">
    <h3 class="fw-bold"><a href="index.php?r=alms/regcodeman/show">Registration Code Management</a></h3>
    <hr/>
</div>

<div class="std_block">
    <div class="row">
        <div class="col-md-12">
            <div class="app-card_shadow" style="padding-bottom: 50px !important; padding-top:50px!important;">
                <?php if (!empty($messages)): ?>
                    <div class="row justify-content-center">
                        <div class="col-md-8">
                            <?php foreach ($messages as $msg): ?>
                                <div class="alert alert-<?= $msg['type'] ?> alert-dismissible" role="alert">
                                    <?= $msg['message'] ?>
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php echo Form::openForm('regcodemanform', 'index.php?r=alms/regcodeman/process', "form-horizontal", false) ?>
                <input type="hidden" name="form_action" id="form_action" value="">
                <table class="table table-hover table table-striped display lms-table mt-3" id="lms-table" width="100%">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="selectAll"></th>
                            <th>#</th>
                            <th>Email</th>
                            <th>Code</th>
                            <th>Used</th>
                            <th>Expires At</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($codeList)) {
                            $totalPages = $pagination['total_pages'];
                            $totalRecords = $pagination['total_records'];
                            $currentPage = $pagination['current_page'];
                            $limit = $pagination['limit'];
                            $startPage = max(1, $currentPage - 4);
                            $totalPage = min($totalPages, $currentPage + 4);
                        ?>
                            <?php foreach ($codeList as $index => $data) { ?>
                                <tr>
                                    <td><input type="checkbox" class="delete-checkbox" name="selected_ids[]" value="<?= (int)$data['id'] ?>"></td>
                                    <td><?= (($currentPage - 1) * $limit + $index + 1) ?></td>
                                    <td><?= htmlspecialchars($data['email']) ?></td>
                                    <td><?= htmlspecialchars($data['code']) ?></td>
                                    <td><?= $data['used'] ? '<span class="label label-success">Yes</span>' : '<span class="label label-danger">No</span>' ?></td>
                                    <td><?php $expiresAt = DateTime::createFromFormat('Y-m-d H:i:s', substr($data['expires_at'], 0, 19));
                                        echo $expiresAt ? $expiresAt->format('M d, Y - h:i:s A') : ''; ?></td>
                                    <td>
                                        <?php $createdAt = DateTime::createFromFormat('Y-m-d H:i:s', substr($data['created_at'], 0, 19));
                                        echo $createdAt ? $createdAt->format('M d, Y - h:i:s A') : ''; ?>
                                    </td>
                                    <td>
                                        <div class="action_buttons">
                                            <a class="forma-button btn-view btn-sm" title="Resend Mail" href="index.php?r=alms/regcodeman/resend&id=<?= (int)$data['id'] ?>">
                                                <i data-lucide="mail"></i>
                                            </a>
                                            <a class="forma-button__action forma-delete btn-sm ms-2" title="Delete Code"
                                                href="index.php?r=alms/regcodeman/delete&id=<?= (int)$data['id'] ?>"
                                                onclick="return confirm('Are you sure you want to delete this code?')">
                                                <i data-lucide="trash-2"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php } ?>
                        <?php } ?>
                    </tbody>
                </table>
                <?php echo Form::closeForm(); ?>
                <?php
                if (!empty($codeList)) {
                    $paginationUrl = "index.php?r=alms/regcodeman/show";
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
                                    <li class="paginate_button next <?php echo $currentPage == $pagination['total_pages'] || $totalRecords <= 0 ? 'disabled' : ''; ?>" id="lmslogger-table_next">
                                        <a href="<?php echo $paginationUrl . "&page=" . $currentPage + 1; ?>">Next</a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>

<!-- Single Code Generation Modal -->
<div class="modal fade" id="singleCodeModal" tabindex="-1" role="dialog" aria-labelledby="singleCodeModalLabel" aria-hidden="true">
    <!-- <div class="modal-dialog modal-dialog-centered modal-lg" role="document"> -->
    <div class="modal-dialog" role="document">
        <?php echo Form::openForm('singleCodeForm', 'index.php?r=alms/regcodeman/generate')
            . Form::openElementSpace(); ?>
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title fw-bold primary-color">Generate Registration Code</h4>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="email">Email Address:</label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="form-group mt-2">
                    <label for="expires_at">Expiry Date (optional):</label>
                    <input type="date" class="form-control" id="expires_at" name="expires_at">
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="sendEmail" name="send_email" value="1">
                    <label class="form-check-label" for="sendEmail">
                        Send registration code to this email
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="forma-button">Generate</button>
            </div>
        </div>
        <?php echo Form::closeElementSpace() . Form::CloseForm(); ?>
    </div>
</div>

<!-- Bulk Code Upload Modal -->
<div class="modal fade" id="bulkCodeModal" tabindex="-1" role="dialog" aria-labelledby="bulkCodeModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <?php echo Form::openForm('singleCodeForm', 'index.php?r=alms/regcodeman/bulkgenerate', false, 'post', 'multipart/form-data')
            . Form::openElementSpace(); ?>
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title fw-bold primary-color">Bulk Generate Codes (CSV)</h4>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label><?= help_tip_label('Upload CSV (Emails only):', 'A .csv file of email addresses. Each address gets its own result in the upload report.') ?></label>
                    <input type="file" name="csv_file" accept=".csv" class="form-control" required>
                </div>
                <div class="form-group mt-2">
                    <label for="bulk_expires_at">Set Expiry Date for All (optional):</label>
                    <input type="date" class="form-control" id="bulk_expires_at" name="expires_at">
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="sendBulkEmail" name="send_email" value="1">
                    <label class="form-check-label" for="sendBulkEmail">
                        Send registration codes to uploaded emails
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="forma-button">Upload & Generate</button>
            </div>
        </div>
        <?php echo Form::closeElementSpace() . Form::CloseForm(); ?>
    </div>
</div>
