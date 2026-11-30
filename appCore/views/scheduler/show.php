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

$e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$loads = ['light' => 'Light', 'medium' => 'Medium', 'heavy' => 'Heavy'];
$defaultOrder = array_flip(array_keys(SchedulerAdm::TASKS));

echo getContentHeader(
    'Scheduler',
    [['label' => 'System Configuration'], ['label' => 'Scheduler']],
    'One cron runs every task below, top to bottom. Keep light, frequent tasks above heavy ones so a backup or a big report never delays emails and reminders.',
    [[
        'type' => 'button',
        'label' => 'Reset all',
        'icon' => '<i data-lucide="rotate-ccw"></i>',
        'class' => 'forma-button forma-button-v1 btn-sm',
        'attributes' => ['type' => 'submit', 'form' => 'sched-reset-form'],
    ]]
);
?>
<form id="sched-reset-form" method="post" action="index.php?r=adm/scheduler/resetAll" hidden
      onsubmit="return confirm('Reset every task? All tasks are enabled, use their default interval and go back to the default order.');">
    <input type="hidden" name="confirm" value="1">
    <input type="hidden" name="authentic_request" value="<?php echo $e(Util::getSignature()); ?>">
</form>

<?php if (!empty($message)): ?>
    <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : ($messageType === 'error' ? 'danger' : 'info'); ?> alert-dismissible fade show" role="alert">
        <?php echo $e($message); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="sched-stats" aria-label="Task totals">
    <div class="sched-stat"><span class="sched-stat__icon"><i data-lucide="list-checks"></i></span>
        <div><b><?php echo (int) $stats['total_tasks']; ?></b><span>Tasks</span></div></div>
    <div class="sched-stat sched-stat--on"><span class="sched-stat__icon"><i data-lucide="circle-check"></i></span>
        <div><b id="sched-enabled-count"><?php echo (int) $stats['enabled_tasks']; ?></b><span>Enabled</span></div></div>
    <div class="sched-stat sched-stat--off"><span class="sched-stat__icon"><i data-lucide="circle-pause"></i></span>
        <div><b id="sched-disabled-count"><?php echo (int) $stats['disabled_tasks']; ?></b><span>Disabled</span></div></div>
</div>

<section class="box sched-card">
    <header class="sched-card__head">
        <div>
            <h2>Run order</h2>
            <p>Drag a task by its handle, or use the arrows, to change when it runs. The order saves on its own.</p>
        </div>
        <div class="sched-card__tools">
            <span class="sched-save" id="sched-save-status" role="status" aria-live="polite"></span>
            <button type="button" class="forma-button forma-button-v1 btn-sm" id="sched-default-order">
                <i data-lucide="arrow-down-wide-narrow"></i> Lightest first
            </button>
        </div>
    </header>

    <div class="table-responsive">
        <table class="table sched-table">
            <thead>
            <tr>
                <th scope="col" class="sched-col-order">Order</th>
                <th scope="col">Task</th>
                <th scope="col">Load</th>
                <th scope="col">Enabled</th>
                <th scope="col">Runs every</th>
                <th scope="col">Last run</th>
                <th scope="col" class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody id="sched-rows">
            <?php if (empty($tasks)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No tasks found</td></tr>
            <?php endif; ?>
            <?php foreach ($tasks as $i => $task):
                $id = (int) $task['id'];
                $name = (string) $task['task_name'];
                $known = SchedulerAdm::TASKS[$name] ?? null;
                $load = $known['load'] ?? null;
                $default = SchedulerAdm::defaultInterval($name);
                $custom = (int) ($task['interval_minutes'] ?? 0);
                $custom = $custom === $default ? 0 : $custom; // the same as the default is not a custom interval
                $about = $task['description'] ?: ($known['about'] ?? '');
                ?>
                <tr class="sched-row" data-id="<?php echo $id; ?>" data-default="<?php echo $defaultOrder[$name] ?? 999; ?>" draggable="true">
                    <td class="sched-col-order">
                        <span class="sched-handle" title="Drag to reorder" aria-hidden="true"><i data-lucide="grip-vertical"></i></span>
                        <span class="sched-pos"><?php echo $i + 1; ?></span>
                    </td>
                    <td>
                        <strong class="sched-name"><?php echo $e($name); ?></strong>
                        <?php if ($about !== ''): ?><small class="d-block text-muted"><?php echo $e($about); ?></small><?php endif; ?>
                    </td>
                    <td><?php echo $load ? '<span class="sched-load sched-load--' . $e($load) . '">' . $e($loads[$load]) . '</span>' : '<span class="text-muted">—</span>'; ?></td>
                    <td>
                        <span class="sched-switch">
                            <input class="task-toggle" type="checkbox" role="switch" id="task_<?php echo $id; ?>" data-task-id="<?php echo $id; ?>"
                                   aria-label="Run <?php echo $e($name); ?>" <?php echo $task['enabled'] ? 'checked' : ''; ?>>
                            <label for="task_<?php echo $id; ?>"></label>
                        </span>
                    </td>
                    <td>
                        <?php if ($custom > 0): ?>
                            <?php echo $e(SchedulerAdm::formatIntervalMinutesReadable($custom)); ?>
                            <small class="d-block text-muted">Custom<?php echo $default ? ' · default ' . $e(SchedulerAdm::formatIntervalMinutesReadable($default)) : ''; ?></small>
                        <?php elseif ($default): ?>
                            <?php echo $e(SchedulerAdm::formatIntervalMinutesReadable($default)); ?>
                            <small class="d-block text-muted">Default</small>
                        <?php else: ?>
                            <span class="text-muted">Not set</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo !empty($task['last_run']) ? $e(Format::date($task['last_run'], 'datetime')) : '<span class="text-muted">Never</span>'; ?></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="sched-icon" data-move="-1" aria-label="Move <?php echo $e($name); ?> up"><i data-lucide="arrow-up"></i></button>
                        <button type="button" class="sched-icon" data-move="1" aria-label="Move <?php echo $e($name); ?> down"><i data-lucide="arrow-down"></i></button>
                        <a href="index.php?r=adm/scheduler/editTask&amp;taskId=<?php echo $id; ?>" class="forma-button btn-sm sched-edit"><i data-lucide="pencil"></i> Edit</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
(function () {
    var SIGNATURE = <?php echo json_encode(Util::getSignature()); ?>;
    var body = document.getElementById('sched-rows');
    var status = document.getElementById('sched-save-status');
    if (!body) { return; }

    function post(url, params) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Signature': SIGNATURE, 'X-Requested-With': 'XMLHttpRequest' },
            body: params.toString()
        }).then(function (r) { return r.json(); });
    }
    function notify(message, ok) {
        if (window.LMSNotification) { LMSNotification[ok ? 'success' : 'error'](message); }
        status.textContent = message;
        status.className = 'sched-save ' + (ok ? 'is-ok' : 'is-error');
    }
    function rows() { return Array.prototype.slice.call(body.querySelectorAll('.sched-row')); }
    function renumber() { rows().forEach(function (row, i) { row.querySelector('.sched-pos').textContent = i + 1; }); }

    var timer = null, saved = rows().map(function (r) { return r.dataset.id; }).join(',');
    function saveOrder() {
        renumber();
        var ids = rows().map(function (r) { return r.dataset.id; });
        if (ids.join(',') === saved) { return; }
        clearTimeout(timer);
        status.textContent = 'Saving…';
        status.className = 'sched-save';
        timer = setTimeout(function () {
            var params = new URLSearchParams();
            ids.forEach(function (id) { params.append('taskIds[]', id); });
            post('ajax.adm_server.php?r=adm/scheduler/saveOrder', params).then(function (data) {
                if (data.success) { saved = ids.join(','); }
                notify(data.success ? 'Run order saved' : (data.message || 'The order could not be saved'), data.success);
            }).catch(function () { notify('The order could not be saved', false); });
        }, 400);
    }

    // arrows: keyboard and touch friendly
    body.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-move]');
        if (!btn) { return; }
        var row = btn.closest('.sched-row');
        if (btn.dataset.move === '-1' && row.previousElementSibling) {
            body.insertBefore(row, row.previousElementSibling);
        } else if (btn.dataset.move === '1' && row.nextElementSibling) {
            body.insertBefore(row.nextElementSibling, row);
        } else {
            return;
        }
        btn.focus();
        saveOrder();
    });

    // drag and drop, started from the handle only so text stays selectable
    var dragging = null, fromHandle = false;
    body.addEventListener('mousedown', function (ev) { fromHandle = !!ev.target.closest('.sched-handle'); });
    body.addEventListener('dragstart', function (ev) {
        var row = ev.target.closest && ev.target.closest('.sched-row');
        if (!row || !fromHandle) { ev.preventDefault(); return; }
        dragging = row;
        row.classList.add('is-dragging');
        ev.dataTransfer.effectAllowed = 'move';
        ev.dataTransfer.setData('text/plain', row.dataset.id);
    });
    body.addEventListener('dragover', function (ev) {
        if (!dragging) { return; }
        ev.preventDefault();
        var over = ev.target.closest('.sched-row');
        if (!over || over === dragging) { return; }
        var box = over.getBoundingClientRect();
        body.insertBefore(dragging, ev.clientY > box.top + box.height / 2 ? over.nextElementSibling : over);
    });
    body.addEventListener('dragend', function () {
        if (!dragging) { return; }
        dragging.classList.remove('is-dragging');
        dragging = null;
        saveOrder();
    });

    document.getElementById('sched-default-order').addEventListener('click', function () {
        rows().sort(function (a, b) { return a.dataset.default - b.dataset.default; })
            .forEach(function (row) { body.appendChild(row); });
        saveOrder();
    });

    // enable / disable
    body.addEventListener('change', function (ev) {
        var box = ev.target.closest('.task-toggle');
        if (!box) { return; }
        var checked = box.checked;
        post('ajax.adm_server.php?r=adm/scheduler/toggleTask', new URLSearchParams({ taskId: box.dataset.taskId }))
            .then(function (data) {
                if (!data.success) { throw new Error(data.message || 'The task could not be changed'); }
                var on = document.getElementById('sched-enabled-count'), off = document.getElementById('sched-disabled-count');
                on.textContent = +on.textContent + (checked ? 1 : -1);
                off.textContent = +off.textContent + (checked ? -1 : 1);
                notify(data.message, true);
            })
            .catch(function (err) { box.checked = !checked; notify(err.message, false); });
    });
})();
</script>

<style>
.sched-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 16px; }
.sched-stat { display: flex; align-items: center; gap: 12px; padding: 14px 16px; background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; }
.sched-stat b { display: block; font-size: 1.5rem; line-height: 1.1; }
.sched-stat span:not(.sched-stat__icon) { color: #6b7280; font-size: .85rem; }
.sched-stat__icon { display: inline-flex; width: 40px; height: 40px; align-items: center; justify-content: center; border-radius: 10px; background: #eef2f7; color: #374151; }
.sched-stat--on .sched-stat__icon { background: #e7f5ee; color: #15803d; }
.sched-stat--off .sched-stat__icon { background: #fdecec; color: #b91c1c; }

.sched-card { padding: 0; overflow: hidden; }
.sched-card__head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; padding: 16px 20px; border-bottom: 1px solid #e5e7eb; }
.sched-card__head h2 { font-size: 1.05rem; font-weight: 600; margin: 0; }
.sched-card__head p { margin: 2px 0 0; color: #6b7280; font-size: .875rem; }
.sched-card__tools { display: flex; align-items: center; gap: 12px; }
.sched-save { font-size: .85rem; color: #6b7280; }
.sched-save.is-ok { color: #15803d; }
.sched-save.is-error { color: #b91c1c; }

.sched-table { margin: 0; }
.sched-table th { font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; color: #6b7280; font-weight: 600; background: #f9fafb; white-space: nowrap; }
.sched-table td, .sched-table th { vertical-align: middle; padding: 12px 16px; }
.sched-col-order { width: 1%; white-space: nowrap; }
.sched-handle { display: inline-flex; color: #9ca3af; cursor: grab; vertical-align: middle; }
.sched-handle svg { width: 18px; height: 18px; }
.sched-pos { display: inline-flex; min-width: 26px; height: 26px; align-items: center; justify-content: center; margin-left: 4px; border-radius: 50%; background: #f3f4f6; font-weight: 600; font-size: .85rem; }
.sched-row.is-dragging { opacity: .45; }
.sched-row.is-dragging .sched-handle { cursor: grabbing; }

.sched-load { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .78rem; font-weight: 600; }
.sched-load--light { background: #e7f5ee; color: #166534; }
.sched-load--medium { background: #fef6e4; color: #92400e; }
.sched-load--heavy { background: #fdecec; color: #991b1b; }

.sched-switch { position: relative; display: inline-flex; }
.sched-switch input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.sched-switch label { position: relative; width: 44px; height: 24px; border-radius: 999px; background: #cbd5e1; cursor: pointer; transition: background .2s; margin: 0; }
.sched-switch label::after { content: ''; position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(0, 0, 0, .2); transition: transform .2s; }
.sched-switch input:checked + label { background: #15803d; }
.sched-switch input:checked + label::after { transform: translateX(20px); }
.sched-switch input:focus-visible + label { outline: 2px solid #15803d; outline-offset: 2px; }

.sched-icon { display: inline-flex; width: 30px; height: 30px; align-items: center; justify-content: center; border: 1px solid #e5e7eb; border-radius: 8px; background: #fff; color: #374151; }
.sched-icon:hover { background: #f3f4f6; }
.sched-icon svg { width: 16px; height: 16px; }
.sched-row:first-child [data-move="-1"], .sched-row:last-child [data-move="1"] { visibility: hidden; }
.sched-edit { margin-left: 6px; }
</style>
