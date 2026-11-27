<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 */

?>
<?php echo getContentHeader('Scheduler', [['label' => 'System Configuration'], ['label' => 'Scheduler']]); ?>
<div class="row">
    <div class="col-12">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : ($messageType === 'error' ? 'danger' : 'info'); ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">Scheduler Tasks Management</h3>
                        <h6 class="box-subtitle text-muted">Manage your scheduled tasks</h6>
                    </div>
                    <div class="col-auto">
                        <a href="index.php?r=adm/scheduler/resetAll" class="btn-sm forma-button" onclick="return confirm('Are you sure you want to reset all tasks to default configuration?');"><i data-lucide="refresh-cw"></i> Reset All</a>
                    </div>
                </div>
            </div>


            <div class="box-body">
                <div class="row g-3 mb-4 scheduler-stat-row">
                    <div class="col-12 col-md-4">
                        <div class="card shadow-sm border-0 h-100 stat-card stat-card--total">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="stat-card-label">Total Tasks</div>
                                    <div class="stat-card-value"><?php echo htmlspecialchars($stats['total_tasks']); ?></div>
                                </div>
                                <div class="stat-card-icon text-primary"><i data-lucide="list-checks"></i></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="card shadow-sm border-0 h-100 stat-card stat-card--enabled">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="stat-card-label">Enabled</div>
                                    <div class="stat-card-value text-success"><?php echo htmlspecialchars($stats['enabled_tasks']); ?></div>
                                </div>
                                <div class="stat-card-icon text-success"><i data-lucide="circle-check"></i></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="card shadow-sm border-0 h-100 stat-card stat-card--disabled">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="stat-card-label">Disabled</div>
                                    <div class="stat-card-value text-danger"><?php echo htmlspecialchars($stats['disabled_tasks']); ?></div>
                                </div>
                                <div class="stat-card-icon text-danger"><i data-lucide="ban"></i></div>
                            </div>
                        </div>
                    </div>
                </div>

                <table class="table table-hover table-striped">
                    <thead class="table-light">
                    <tr>
                        <th>Task Name</th>
                        <th>Status</th>
                        <th>Default Interval (min)</th>
                        <th>Custom Interval (min)</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($tasks)): ?>
                        <?php foreach ($tasks as $task): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($task['task_name']); ?></strong>
                                    <?php if (!empty($task['description'])): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($task['description']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="scheduler-toggle-wrap">
                                        <input
                                                class="task-toggle scheduler-toggle"
                                                type="checkbox"
                                                id="task_<?php echo (int)$task['id']; ?>"
                                                data-task-id="<?php echo (int)$task['id']; ?>"
                                                <?php echo $task['enabled'] ? 'checked' : ''; ?>
                                        >
                                        <label class="scheduler-toggle-label" for="task_<?php echo (int)$task['id']; ?>"></label>
                                    </div>
                                </td>
                                <td>
                                    <?php $defaultMinutes = $task['default_interval_minutes'] ?? $task['interval_minutes'] ?? null; ?>
                                    <?php echo htmlspecialchars($schedulerAdm::formatIntervalMinutesReadable($defaultMinutes)); ?>
                                </td>
                                <td>
                                    <?php if (isset($task['interval_minutes']) && $task['interval_minutes'] !== '' && (int)$task['interval_minutes'] > 0): ?>
                                        <?php echo htmlspecialchars($schedulerAdm::formatIntervalMinutesReadable($task['interval_minutes'])); ?>
                                    <?php else: ?>
                                        <span class="text-muted">Not set</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="index.php?r=adm/scheduler/editTask&taskId=<?php echo (int)$task['id']; ?>" class="forma-button__action forma-button">
                                        <i data-lucide="pencil"></i> Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted">No tasks found</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.task-toggle').forEach(function(checkbox) {
        checkbox.addEventListener('change', function() {
            const taskId = this.dataset.taskId;
            const isChecked = this.checked;

            fetch('ajax.adm_server.php?r=adm/scheduler/toggleTask', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'taskId=' + encodeURIComponent(taskId)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show success message
                    showNotification(data.message, 'success');
                } else {
                    this.checked = !isChecked;
                    showNotification(data.message || 'Error toggling task', 'error');
                }
            })
            .catch(error => {
                this.checked = !isChecked;
                showNotification('Error: ' + error.message, 'error');
            });
        });
    });
});

function showNotification(message, type) {
    const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
    const alertHtml = '<div class="alert ' + alertClass + ' alert-dismissible fade show" role="alert">' +
                      message +
                      '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
                      '</div>';

    // Create element safely
    const wrapper = document.createElement('div');
    wrapper.innerHTML = alertHtml;
    const alertEl = wrapper.firstElementChild;

    const box = document.querySelector('.box');
    if (box && box.parentNode) {
        box.parentNode.insertBefore(alertEl, box);
    } else {
        // Last resort: prepend to body
        document.body.insertBefore(alertEl, document.body.firstChild);
    }

    setTimeout(function() {
        if (alertEl && alertEl.parentNode) {
            alertEl.remove();
        }
    }, 5000);
}
</script>

<style>
.info-box {
    display: flex;
    align-items: center;
    padding: 15px;
    background-color: #f8f9fa;
    border-radius: 4px;
    border-left: 4px solid #007bff;
}

.info-box-content {
    display: flex;
    flex-direction: column;
}

.info-box-text {
    font-size: 14px;
    color: #666;
    margin-bottom: 5px;
}

.info-box-number {
    font-size: 24px;
    font-weight: bold;
    color: #333;
}

.forma-button__action {
    padding: 5px 10px;
    font-size: 12px;
    margin-right: 5px;
}

.badge {
    padding: 5px 10px;
    font-size: 12px;
}

.scheduler-toggle-wrap {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.scheduler-toggle {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}

.scheduler-toggle-label {
    position: relative;
    width: 44px;
    height: 24px;
    border-radius: 999px;
    background: #ced4da;
    cursor: pointer;
    transition: background 0.2s ease;
}

.scheduler-toggle-label::after {
    content: '';
    position: absolute;
    top: 3px;
    left: 3px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #fff;
    transition: transform 0.2s ease;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
}

.scheduler-toggle:checked + .scheduler-toggle-label {
    background: #198754;
}

.scheduler-toggle:checked + .scheduler-toggle-label::after {
    transform: translateX(20px);
}

.scheduler-toggle:focus + .scheduler-toggle-label {
    box-shadow: 0 0 0 3px rgba(25, 135, 84, 0.25);
}

.scheduler-stat-row .stat-card {
    border-left: 4px solid transparent;
}

.scheduler-stat-row .stat-card--total {
    border-left-color: #0d6efd;
}

.scheduler-stat-row .stat-card--enabled {
    border-left-color: #198754;
}

.scheduler-stat-row .stat-card--disabled {
    border-left-color: #dc3545;
}

.stat-card-label {
    font-size: 0.85rem;
    font-weight: 600;
    color: #6c757d;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    margin-bottom: 0.35rem;
}

.stat-card-value {
    font-size: 2rem;
    font-weight: 700;
    line-height: 1;
    color: #212529;
}

.stat-card-icon {
    font-size: 2rem;
    opacity: 1;
}
</style>

