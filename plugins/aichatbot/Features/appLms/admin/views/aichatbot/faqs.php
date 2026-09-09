<?php defined('IN_FORMA') or exit('Direct access is forbidden'); ?>

<?php
    echo getContentHeader('Manage FAQs',
    [
        ['label' => 'AI Chatbot', 'url' => 'index.php?r=alms/aichatbot/show'],
        ['label' => 'Manage FAQs'],
    ]);
?>
<div class="box">
    <div class="box-header with-border">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4 class="box-title border-0">FAQ List</h4>
            <div class="d-flex gap-2">
                <a href="index.php?r=alms/aichatbot/faqcreate"
                   class="forma-button">
                    <i data-lucide="plus"></i>
                    Add New FAQ
                </a>
            </div>
        </div>
    </div>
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
                        <i data-lucide="search"></i> Filter
                    </button>
                </div>

            </div>
        </form>


        <!-- BULK FORM -->
        <?php echo Form::openForm('faq_bulkaction_form', 'index.php?r=alms/aichatbot/faqbulk', false, false) ?>
        <div class="mb-3 mt-3">
            <div class="d-flex align-items-center">

                <select name="bulk_action" class="form-select w-auto me-2" required>
                    <option value="">Bulk Action</option>
                    <option value="publish">Publish</option>
                    <option value="draft">Move to Draft</option>
                    <option value="delete">Delete</option>
                </select>

                <button type="submit"
                        class="btn btn-danger bulk-apply">
                    <i data-lucide="check"></i> Apply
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
                    <th>Actions</th>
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
                                                <i data-lucide="loader-circle" class="lucide-spin"></i> Processing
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
                                <div class="d-flex align-items-center gap-1 flex-nowrap">

                                    <a href="index.php?r=alms/aichatbot/faqedit&id=<?php echo $faq['id']; ?>"
                                       class="btn forma-button btn-sm"
                                       title="Edit FAQ">
                                        <i data-lucide="pencil"></i>
                                    </a>

                                    <a href="index.php?r=alms/aichatbot/faqreindex&id=<?php echo $faq['id']; ?>"
                                       class="btn forma-button forma-button-v1 btn-sm"
                                       title="Re-index FAQ">
                                        <i data-lucide="refresh-cw"></i>
                                    </a>

                                    <button type="button"
                                            class="btn btn-sm faq-toggle
                                            <?php echo $faq['status'] === 'published' ? 'btn-secondary' : 'btn-success'; ?>"
                                            data-id="<?php echo $faq['id']; ?>"
                                            data-status="<?php echo $faq['status']; ?>">
                                        <i data-lucide="<?php echo $faq['status'] === 'published' ? 'eye-off' : 'check'; ?>"></i>
                                    </button>

                                    <button type="button"
                                            class="btn btn-sm btn-danger faq-delete"
                                            data-id="<?php echo $faq['id']; ?>"
                                            title="Delete FAQ">
                                        <i data-lucide="trash-2"></i>
                                    </button>

                                </div>
                            </td>

                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center py-4">
                            <i data-lucide="circle-help" class="fs-30 text-muted d-block mb-2"></i>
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

    document.querySelector('.bulk-apply').addEventListener('click', function (e) {

        e.preventDefault();

        let selected = document.querySelectorAll('input[name="ids[]"]:checked');

        if (selected.length === 0) {
            Swal.fire({
                title: 'No Selection',
                text: 'Select at least one FAQ.',
                icon: 'warning',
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
