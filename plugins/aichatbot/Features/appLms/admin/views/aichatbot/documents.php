<div class="content-header">
    <div class="row align-items-center mb-3">

        <div class="col-md-6">
            <h2 class="mb-0 header-title">
                <i class="fa fa-database"></i>
                Manage Knowledge Repository
            </h2>
        </div>

        <div class="col-md-6 text-right">
            <a href="index.php?r=alms/aichatbot/show"
               class="forma-button forma-button-v1">
                <i class="fa fa-arrow-left"></i>
                Back to Dashboard
            </a>
        </div>

    </div>
</div>

<hr>

<!-- Upload Form -->
<div class="box mb-4">
    <div class="box-header">
        <h3 class="box-title border-0 primary-color fw-bold">Upload New Document</h3>
    </div>
    <div class="box-body">
        <?php echo Form::openForm('doc_upload_form', 'index.php?r=alms/aichatbot/upload', false, false, "multipart/form-data") ?>
            <div class="row">
                <div class="col-md-4">
                    <input type="text"
                           id="title"
                           name="title"
                           class="form-control"
                           placeholder="Document Title" autocomplete="title"
                           required>
                </div>

                <div class="col-md-4">
                    <input type="file"
                           id="document"
                           name="document"
                           class="form-control"
                           required>
                </div>

                <div class="col-md-4">
                    <button type="submit"
                            class="forma-button">
                        <i class="fa fa-upload"></i>
                        Upload
                    </button>
                </div>
            </div>
        <?php echo Form::closeForm(); ?>
    </div>
</div>

<!-- Documents Table -->
<div class="box">
    <div class="box-header">
        <h3 class="box-title border-0 primary-color fw-bold">Documents</h3>
    </div>

    <div class="box-body">
        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                <tr>
                    <th>S/N</th>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th width="120">Actions</th>
                </tr>
                </thead>

                <tbody>
                <?php if (!empty($documents)): ?>
                    <?php foreach ($documents as $index => $doc): ?>
                        <tr>
                            <td><?php echo $index+1; ?></td>
                            <td><?php echo htmlspecialchars($doc['title']); ?></td>
                            <td><?php echo strtoupper($doc['type']); ?></td>
                            <td>
                                <?php if ($doc['status'] === 'indexed'): ?>
                                    <span class="badge bg-success">Indexed</span>
                                <?php elseif ($doc['status'] === 'pending'): ?>
                                    <span class="badge bg-warning">Pending</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Failed</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $doc['created_at']; ?></td>
                            <td>

                                <!-- Reindex Button -->
                                <?php if ($doc['status'] === 'failed' || $doc['status'] === 'processing' || $doc['status'] === 'indexed'): ?>
                                    <a href="javascript:void(0);"
                                       class="text-primary reindex-document me-2"
                                       data-id="<?php echo $doc['id']; ?>">
                                        <i class="fa fa-sync"></i>
                                    </a>
                                <?php endif; ?>

                                <!-- Delete Button -->
                                <a href="javascript:void(0);"
                                   class="text-danger delete-document"
                                   data-id="<?php echo $doc['id']; ?>">
                                    <i class="fa fa-trash"></i>
                                </a>

                            </td>

                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center py-4">
                            <i class="fa fa-folder-open fs-30 text-muted d-block mb-2"></i>
                            <span class="text-muted">No documents uploaded yet.</span>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>

            </table>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {

        document.querySelectorAll('.delete-document').forEach(function (btn) {

            btn.addEventListener('click', function () {

                const documentId = this.getAttribute('data-id');

                Swal.fire({
                    title: 'Delete Document?',
                    text: "This will permanently remove the document and all its chunks.",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, delete it',
                    cancelButtonText: 'Cancel',
                    customClass: {
                        confirmButton: 'forma-button__action forma-delete me-2',
                        cancelButton: 'forma-button forma-button-v1'
                    },
                    buttonsStyling: false
                }).then((result) => {

                    if (result.isConfirmed) {
                        window.location.href =
                            'index.php?r=alms/aichatbot/delete&id=' + documentId;
                    }

                });

            });

        });

        document.querySelectorAll('.reindex-document').forEach(btn => {

            btn.addEventListener('click', function () {

                const id = this.getAttribute('data-id');

                Swal.fire({
                    title: 'Re-index Document?',
                    text: "This will regenerate chunks and embeddings.",
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Reindex',
                    cancelButtonText: 'Cancel',
                    customClass: {
                        confirmButton: 'forma-button me-2',
                        cancelButton: 'forma-button forma-button-v1'
                    },
                    buttonsStyling: false
                }).then((result) => {

                    if (result.isConfirmed) {
                        window.location.href =
                            'index.php?r=alms/aichatbot/reindex&id=' + id;
                    }

                });

            });

        });


    });
</script>
