<div class="content-header">
    <div class="row align-items-center mb-3">
        <div class="col-md-6">
            <h2 class="mb-0">
                <i class="fa fa-question-circle"></i>
                Manage FAQs
            </h2>
        </div>

        <div class="col-md-6 text-right">
            <a href="index.php?r=alms/aichatbot/show"
               class="forma-button forma-button-v1">
                <i class="fa fa-arrow-left"></i>
                Back to Dashboard
            </a>
            <a href="index.php?r=alms/aichatbot/faqcreate"
               class="forma-button">
                <i class="fa fa-plus"></i>
                Add New FAQ
            </a>
        </div>
    </div>
</div>

<hr>

<div class="box">
    <div class="box-body">

        <!-- FILTER + SEARCH -->
        <form name="faq_filter_form" method="get">
            <input type="hidden" name="r" value="alms/aichatbot/faqs">

            <div class="row">

                <div class="col-md-4">
                    <input type="text"
                           name="q"
                           value="<?php echo htmlspecialchars($q ?? ''); ?>"
                           class="form-control"
                           placeholder="Search question...">
                </div>

                <div class="col-md-3">
                    <select name="status" class="form-control">
                        <option value="">All Status</option>
                        <option value="published" <?php echo ($status ?? '') === 'published' ? 'selected' : ''; ?>>
                            Published
                        </option>
                        <option value="draft" <?php echo ($status ?? '') === 'draft' ? 'selected' : ''; ?>>
                            Draft
                        </option>
                    </select>
                </div>

                <div class="col-md-2">
                    <button class="forma-button">
                        <i class="fa fa-search"></i> Filter
                    </button>
                </div>

            </div>
        </form>


        <!-- BULK FORM -->
        <?php echo Form::openForm('faq_bulkaction_form', 'index.php?r=alms/aichatbot/faqbulk', false, false) ?>
            <div class="mb-3 mt-3">
                <div class="d-flex align-items-center">

                    <select name="bulk_action" class="form-control w-auto me-2" required>
                        <option value="">Bulk Action</option>
                        <option value="publish">Publish</option>
                        <option value="draft">Move to Draft</option>
                        <option value="delete">Delete</option>
                    </select>

                    <button type="submit"
                            class="btn btn-danger bulk-apply">
                        <i class="fa fa-check"></i> Apply
                    </button>

                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-striped mb-0">
                    <thead>
                    <tr>
                        <th width="40">
                            <input type="checkbox" id="selectAll">
                        </th>
                        <th>Question</th>
                        <th>Status</th>
                        <th>Index Status</th>
                        <th>Created</th>
                        <th width="180">Actions</th>
                    </tr>
                    </thead>
                    <tbody>

                    <?php if (!empty($faqs)): ?>
                        <?php foreach ($faqs as $faq): ?>
                            <tr>
                                <td>
                                    <input type="checkbox"
                                           name="ids[]"
                                           value="<?php echo $faq['id']; ?>">
                                </td>

                                <td>
                                    <strong><?php echo htmlspecialchars($faq['question']); ?></strong>
                                </td>

                                <td>
                                    <?php if ($faq['status'] === 'published'): ?>
                                        <span class="badge bg-success">Published</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Draft</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php switch ($faq['index_status'] ?? 'not_indexed'):
                                        case 'indexed': ?>
                                            <span class="badge bg-success">Indexed</span>
                                            <?php break; ?>

                                        <?php case 'processing': ?>
                                            <span class="badge bg-warning text-dark">
                                                <i class="fa fa-spinner fa-spin"></i> Processing
                                            </span>
                                            <?php break; ?>

                                        <?php case 'failed': ?>
                                            <span class="badge bg-danger">Failed</span>
                                            <?php break; ?>

                                        <?php default: ?>
                                            <span class="badge bg-secondary">Not Indexed</span>
                                        <?php endswitch; ?>
                                </td>

                                <td>
                                    <?php echo date('M d, Y', strtotime($faq['created_at'])); ?>
                                </td>

                                <td>

                                    <!-- Edit -->
                                    <a href="index.php?r=alms/aichatbot/faqedit&id=<?php echo $faq['id']; ?>"
                                       class="btn forma-button btn-sm"
                                       title="Edit FAQ">
                                        <i class="fa fa-edit"></i>
                                    </a>

                                    <!-- Reindex -->
                                    <a href="index.php?r=alms/aichatbot/faqreindex&id=<?php echo $faq['id']; ?>"
                                       class="btn btn-sm btn-info"
                                       title="Re-index FAQ">
                                        <i class="fa fa-sync"></i>
                                    </a>

                                    <!-- Publish / Draft Toggle -->
                                    <button type="button"
                                            class="btn btn-sm faq-toggle
                                            <?php echo $faq['status'] === 'published' ? 'btn-danger' : 'btn-success'; ?>"
                                            data-id="<?php echo $faq['id']; ?>"
                                            data-status="<?php echo $faq['status']; ?>"
                                            title="<?php echo $faq['status'] === 'published' ? 'Move to Draft' : 'Publish FAQ'; ?>">

                                        <?php if ($faq['status'] === 'published'): ?>
                                            <i class="fa fa-eye-slash"></i>
                                        <?php else: ?>
                                            <i class="fa fa-check"></i>
                                        <?php endif; ?>

                                    </button>

                                    <!-- Delete -->
                                    <button type="button"
                                            class="btn btn-sm btn-danger faq-delete"
                                            data-id="<?php echo $faq['id']; ?>"
                                            title="Delete FAQ">
                                        <i class="fa fa-trash"></i>
                                    </button>

                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-4">
                                <i class="fa fa-question-circle fs-30 text-muted d-block mb-2"></i>
                                <span class="text-muted">No FAQs found.</span>
                            </td>
                        </tr>
                    <?php endif; ?>

                    </tbody>
                </table>
            </div>
        <?php echo Form::closeForm(); ?>


        <!-- PAGINATION -->
        <?php if (!empty($totalPages) && $totalPages > 1): ?>
            <div class="mt-3 d-flex justify-content-between align-items-center">

                <div>
                    Page <?php echo $page; ?> of <?php echo $totalPages; ?>
                </div>

                <ul class="pagination mb-0">

                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link"
                               href="index.php?r=alms/aichatbot/faqs&page=<?php echo $page - 1; ?>&q=<?php echo urlencode($q ?? ''); ?>&status=<?php echo urlencode($status ?? ''); ?>">
                                Previous
                            </a>
                        </li>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                            <a class="page-link"
                               href="index.php?r=alms/aichatbot/faqs&page=<?php echo $i; ?>&q=<?php echo urlencode($q ?? ''); ?>&status=<?php echo urlencode($status ?? ''); ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <li class="page-item">
                            <a class="page-link"
                               href="index.php?r=alms/aichatbot/faqs&page=<?php echo $page + 1; ?>&q=<?php echo urlencode($q ?? ''); ?>&status=<?php echo urlencode($status ?? ''); ?>">
                                Next
                            </a>
                        </li>
                    <?php endif; ?>

                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>


<script>
    document.getElementById('selectAll').addEventListener('click', function () {
        const checkboxes = document.querySelectorAll('input[name="ids[]"]');
        checkboxes.forEach(cb => cb.checked = this.checked);
    });

    /* =============================
   STATUS TOGGLE (AJAX + SWEETALERT)
============================= */

    document.querySelectorAll('.faq-toggle').forEach(btn => {
        btn.addEventListener('click', function () {

            let faqId = this.dataset.id;
            let currentStatus = this.dataset.status;
            let newStatus = currentStatus === 'published' ? 'draft' : 'published';

            Swal.fire({
                title: newStatus === 'published'
                    ? 'Publish FAQ?'
                    : 'Move FAQ to Draft?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Yes',
                cancelButtonText: 'Cancel',
                customClass: {
                    confirmButton: 'forma-button me-2',
                    cancelButton: 'forma-button forma-button-v1'
                },
                buttonsStyling: false
            }).then(result => {

                if (result.isConfirmed) {
                    window.location.href =
                        'index.php?r=alms/aichatbot/faqtoggle&id=' + faqId;
                }
            });

        });
    });

    /* =============================
    SINGLE DELETE
    ============================= */

    document.querySelectorAll('.faq-delete').forEach(btn => {
        btn.addEventListener('click', function () {

            let faqId = this.dataset.id;

            Swal.fire({
                title: 'Delete FAQ?',
                text: "This cannot be undone.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, delete it',
                cancelButtonText: 'Cancel',
                customClass: {
                    confirmButton: 'forma-button__action forma-delete me-2',
                    cancelButton: 'forma-button forma-button-v1'
                },
                buttonsStyling: false
            }).then(result => {

                if (result.isConfirmed) {
                    window.location.href =
                        'index.php?r=alms/aichatbot/faqdelete&id=' + faqId;
                }

            });
        });
    });


    /* =============================
    BULK ACTION CONFIRM
    ============================= */

    document.querySelector('.bulk-apply').addEventListener('click', function (e) {

        e.preventDefault();

        let selected = document.querySelectorAll('input[name="ids[]"]:checked');

        if (selected.length === 0) {
            Swal.fire({
                title:'No Selection',
                text:'Select at least one FAQ.',
                icon:'warning',
                customClass: {
                    confirmButton: 'forma-button me-2'
                },
                buttonsStyling: false
            });
            return;
        }

        Swal.fire({
            title: 'Apply Bulk Action?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Apply',
            customClass: {
                confirmButton: 'forma-button me-2',
                cancelButton: 'forma-button forma-button-v1'
            },
            buttonsStyling: false
        }).then(result => {

            if (result.isConfirmed) {
                this.closest('form').submit();
            }

        });

    });
</script>