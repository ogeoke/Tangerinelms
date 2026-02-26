<?php defined('IN_FORMA') or exit('Direct access is forbidden'); ?>

<div class="content-header">
    <div class="row align-items-center mb-3">

        <div class="col-md-6">
            <h2 class="mb-0 header-title">
                <i class="fa fa-chart-line"></i>
                AI Query Logs & Analytics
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

<div class="row">

    <div class="col-12 col-md-3">
        <div class="box box-link-pop text-center">
            <div class="box-body py-25">
                <p class="fs-40 text-primary">
                    <strong><?php echo (int)$stats['total_queries']; ?></strong>
                </p>
                <p class="fw-600">
                    <i class="fa fa-database me-5 text-primary"></i>
                    Total Queries
                </p>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-3">
        <div class="box box-link-pop text-center">
            <div class="box-body py-25">
                <p class="fs-40 text-info">
                    <strong><?php echo (int)$stats['today_queries']; ?></strong>
                </p>
                <p class="fw-600">
                    <i class="fa fa-calendar-day me-5 text-info"></i>
                    Today
                </p>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-3">
        <div class="box box-link-pop text-center">
            <div class="box-body py-25">
                <p class="fs-40 text-success">
                    <strong><?php echo (int)$stats['helpful']; ?></strong>
                </p>
                <p class="fw-600">
                    <i class="fa fa-thumbs-up me-5 text-success"></i>
                    Helpful
                </p>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-3">
        <div class="box box-link-pop text-center">
            <div class="box-body py-25">
                <p class="fs-40 text-danger">
                    <strong><?php echo (int)$stats['not_helpful']; ?></strong>
                </p>
                <p class="fw-600">
                    <i class="fa fa-thumbs-down me-5 text-danger"></i>
                    Not Helpful
                </p>
            </div>
        </div>
    </div>

</div>

<div class="row">
    <div class="col-12">

        <div class="box mt-3">

            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">
                            Query Logs
                        </h3>
                    </div>
                </div>

            </div>

            <div class="box-body">

                <div class="table-responsive">
                    <table class="table table-striped mb-0">

                        <thead>
                        <tr>
                            <th width="15%">User</th>
                            <th width="40%">Query</th>
                            <th width="15%">Rating</th>
                            <th width="20%">Date</th>
                            <th width="10%">Action</th>
                        </tr>
                        </thead>
                        <tbody>

                        <?php if (!empty($logs)): ?>

                            <?php foreach ($logs as $log): ?>
                                <tr>

                                    <td>
                                        <span class="badge bg-primary">
                                            <?php echo htmlspecialchars($log['username'] ?? 'Unknown'); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars(substr($log['query'], 0, 150)); ?>
                                    </td>

                                    <td>
                                        <?php if ($log['rating'] === 1 || $log['rating'] === '1'): ?>
                                            <span class="badge bg-success">
                                                <i class="fa fa-thumbs-up"></i> Helpful
                                            </span>

                                        <?php elseif ($log['rating'] === 0 || $log['rating'] === '0'): ?>
                                            <span class="badge bg-danger">
                                                <i class="fa fa-thumbs-down"></i> Not Helpful
                                            </span>

                                        <?php else: ?>
                                            <span class="badge bg-secondary">
                                                <i class="fa fa-minus-circle"></i> Not Rated
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('M d, Y H:i', strtotime($log['created_at'])); ?></td>
                                    <td>
                                        <button class="btn-sm forma-button view-response-btn"
                                                data-query="<?php echo htmlspecialchars($log['query'], ENT_QUOTES); ?>"
                                                data-response="<?php echo htmlspecialchars($log['response'], ENT_QUOTES); ?>">
                                            <i class="fa fa-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="4" class="text-center py-4">
                                    <i class="fa fa-chart-line fs-30 text-muted d-block mb-2"></i>
                                    <span class="text-muted">
                                        No AI query logs available yet.
                                    </span>
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>
                    </table>
                </div>

                <?php
                if ($totalPages > 1):

                    $start = ($page - 1) * $limit + 1;
                    $end   = min($page * $limit, $total);

                    $range = 2;
                    ?>

                    <div class="row mt-3 align-items-center">

                        <!-- Pagination Info -->
                        <div class="col-md-6 text-left mb-2 mb-md-0">
                            <small class="text-muted">
                                Showing <?php echo $start; ?>–<?php echo $end; ?>
                                of <?php echo $total; ?> results
                                (Page <?php echo $page; ?> of <?php echo $totalPages; ?>)
                            </small>
                        </div>

                        <!-- Pagination Links -->
                        <div class="col-md-6 text-md-right text-center">

                            <ul class="pagination justify-content-md-end justify-content-center mb-0">

                                <!-- First -->
                                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                    <a class="page-link"
                                       href="index.php?r=alms/aichatbot/querylogs&page=1">
                                        First
                                    </a>
                                </li>

                                <!-- Previous -->
                                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                    <a class="page-link"
                                       href="index.php?r=alms/aichatbot/querylogs&page=<?php echo $page - 1; ?>">
                                        &laquo;
                                    </a>
                                </li>

                                <?php
                                $startPage = max(1, $page - $range);
                                $endPage   = min($totalPages, $page + $range);

                                if ($startPage > 1):
                                    ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">...</span>
                                    </li>
                                <?php endif; ?>

                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link"
                                           href="index.php?r=alms/aichatbot/querylogs&page=<?php echo $i; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>

                                <?php if ($endPage < $totalPages): ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">...</span>
                                    </li>
                                <?php endif; ?>

                                <!-- Next -->
                                <li class="page-item <?php echo ($page >= $totalPages) ? 'disabled' : ''; ?>">
                                    <a class="page-link"
                                       href="index.php?r=alms/aichatbot/querylogs&page=<?php echo $page + 1; ?>">
                                        &raquo;
                                    </a>
                                </li>

                                <!-- Last -->
                                <li class="page-item <?php echo ($page >= $totalPages) ? 'disabled' : ''; ?>">
                                    <a class="page-link"
                                       href="index.php?r=alms/aichatbot/querylogs&page=<?php echo $totalPages; ?>">
                                        Last
                                    </a>
                                </li>

                            </ul>

                        </div>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </div>
</div>

<div class="modal fade" id="responseModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fa fa-robot"></i>
                    AI Response Details
                </h5>
                <button type="button" class="close" data-dismiss="modal">
                    &times;
                </button>
            </div>

            <div class="modal-body">

                <div class="mb-3">
                    <label class="fw-bold">User Question:</label>
                    <div id="modalQuery" class="p-2 bg-light border rounded"></div>
                </div>

                <div>
                    <label class="fw-bold">AI Response:</label>
                    <div id="modalResponse"
                         class="p-2 bg-light border rounded"
                         style="max-height:400px; overflow:auto;">
                    </div>
                </div>

            </div>

            <div class="modal-footer">
                <button type="button"
                        class="forma-button"
                        data-dismiss="modal">
                    Close
                </button>
            </div>

        </div>
    </div>
</div>

<script>
    document.addEventListener('click', function (e) {

        const btn = e.target.closest('.view-response-btn');
        if (!btn) return;

        const query = btn.dataset.query || '';
        const response = btn.dataset.response || '';

        document.getElementById('modalQuery').innerText = query;
        document.getElementById('modalResponse').innerHTML = response;

        $('#responseModal').modal('show');
    });
</script>