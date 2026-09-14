<?php
    echo getContentHeader('Dashboard');
?>

<div class="d-flex justify-content-between align-items-center">
    <div class="d-flex justify-content-end align-items-center flex-wrap gap-2">
        <a href="index.php?r=alms/aichatbot/documents"
           class="forma-button">
            <i data-lucide="database"></i>
            Manage Knowledge Repository
        </a>

        <a href="index.php?r=alms/aichatbot/querylogs"
           class="forma-button forma-button-v2">
            <i data-lucide="chart-line"></i>
            AI Analytics
        </a>

        <a href="index.php?r=alms/aichatbot/faqs"
           class="forma-button">
            <i data-lucide="circle-help"></i>
            Manage FAQs
        </a>

        <a href="index.php?r=alms/aichatbot/settings"
           class="forma-button forma-button-v1">
            <i data-lucide="settings"></i>
            AI Settings
        </a>
    </div>
    <div class="alert alert-light d-flex justify-content-between align-items-center">
        <div>
            <strong>AI Provider:</strong>
            <?php if ($ai_connected): ?>
                <span class="badge bg-success ms-2">
                    <i data-lucide="check"></i> Connected
                </span>
            <?php else: ?>
                <span class="badge bg-danger ms-2">
                    <i data-lucide="x"></i> Disconnected
                </span>
            <?php endif; ?>
            <small class="text-muted ms-2">
                Model: <strong><?php echo htmlspecialchars($ai_model ?? 'Not Configured'); ?></strong>
            </small>
            <small class="text-muted ms-2">
                Endpoint: <strong><?php echo htmlspecialchars($ai_endpoint ?? 'Not configured'); ?></strong>
            </small>
        </div>
    </div>
</div>

<div class="row">

    <!-- Documents -->
    <div class="col-12 col-md-2">
        <a class="box box-link-pop text-center" href="index.php?r=alms/aichatbot/documents">
            <div class="box-body py-25">
                <p class="fs-40 text-primary">
                    <strong><?php echo $stats['documents']; ?></strong>
                </p>
                <p class="fw-600">
                    <i data-lucide="database" class="me-5 text-primary"></i>
                    Documents
                </p>
            </div>
        </a>
    </div>

    <!-- Chunks -->
    <div class="col-12 col-md-2">
        <a class="box box-link-pop text-center" href="javascript:void(0)">
            <div class="box-body py-25">
                <p class="fs-40 text-info">
                    <strong><?php echo $stats['chunks']; ?></strong>
                </p>
                <p class="fw-600">
                    <i data-lucide="layers" class="me-5 text-info"></i>
                    Chunks
                </p>
            </div>
        </a>
    </div>

    <!-- Conversations -->
    <div class="col-12 col-md-2">
        <a class="box box-link-pop text-center" href="javascript:void(0)">
            <div class="box-body py-25">
                <p class="fs-40 text-success">
                    <strong><?php echo $stats['conversations']; ?></strong>
                </p>
                <p class="fw-600">
                    <i data-lucide="messages" class="me-5 text-success"></i>
                    Conversations
                </p>
            </div>
        </a>
    </div>

    <!-- Active Chats -->
    <div class="col-12 col-md-2">
        <a class="box box-link-pop text-center" href="javascript:void(0)">
            <div class="box-body py-25">
                <p class="fs-40 text-warning">
                    <strong><?php echo $stats['active_conversations']; ?></strong>
                </p>
                <p class="fw-600">
                    <i data-lucide="circle" class="me-5 text-warning"></i>
                    Active Chats
                </p>
            </div>
        </a>
    </div>

    <!-- FAQs -->
    <div class="col-12 col-md-2">
        <a class="box box-link-pop text-center" href="index.php?r=alms/aichatbot/faqs">
            <div class="box-body py-25">
                <p class="fs-40 text-danger">
                    <strong><?php echo $stats['faqs']; ?></strong>
                </p>
                <p class="fw-600">
                    <i data-lucide="circle-help" class="me-5 text-danger"></i>
                    FAQs
                </p>
            </div>
        </a>
    </div>

</div>


<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">Recent Activity</h3>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <div class="table-responsive">
                    <table class="table table-striped mb-0">
                        <thead>
                        <tr>
                            <th>Sender</th>
                            <th>Message</th>
                            <th>Time</th>
                        </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($recent)): ?>
                                <?php foreach ($recent as $log): ?>
                                    <tr>
                                        <td>
                                            <span class="badge bg-primary">
                                                <?php echo htmlspecialchars($log['username'] ?? 'Unknown'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars(substr($log['query'], 0, 80)); ?>
                                        </td>
                                        <td>
                                            <?php echo date('M d, Y H:i', strtotime($log['created_at'])); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                            <tr>
                                <td colspan="3" class="text-center py-4">
                                    <i data-lucide="messages" class="fs-30 text-muted d-block mb-2"></i>
                                    <span class="text-muted">No activity yet.</span>
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>


    </div>

</div>

