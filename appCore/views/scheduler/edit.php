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
$name = (string) $task['task_name'];
$known = SchedulerAdm::TASKS[$name] ?? null;
$default = SchedulerAdm::defaultInterval($name);
$custom = (int) ($task['interval_minutes'] ?? 0);
$about = $task['description'] ?: ($known['about'] ?? '');

echo getContentHeader(
    'Edit task',
    [['label' => 'System Configuration'], ['label' => 'Scheduler', 'url' => 'index.php?r=adm/scheduler/show'], ['label' => $name]],
    $about !== '' ? $about : null,
    [['label' => 'Back to tasks', 'url' => 'index.php?r=adm/scheduler/show', 'icon' => '<i data-lucide="chevron-left"></i>', 'class' => 'forma-button forma-button-v1 btn-sm']]
);
?>
<section class="box sched-edit">
    <?php echo Form::openForm('scheduler_form', 'index.php?r=adm/scheduler/saveTask'); ?>
    <input type="hidden" name="taskId" value="<?php echo (int) $task['id']; ?>">
    <input type="hidden" id="interval_minutes" name="interval_minutes" value="<?php echo $custom > 0 ? $custom : ''; ?>">

    <div class="sched-edit__row">
        <div class="sched-edit__label">
            <h2>Status</h2>
            <p>A disabled task is skipped every time the scheduler runs.</p>
        </div>
        <div class="sched-edit__field">
            <span class="sched-switch">
                <input type="checkbox" role="switch" id="enabled" name="enabled" value="1" <?php echo $task['enabled'] ? 'checked' : ''; ?>>
                <label for="enabled"></label>
            </span>
            <label for="enabled" class="sched-edit__switch-text">Run this task</label>
        </div>
    </div>

    <div class="sched-edit__row">
        <div class="sched-edit__label">
            <h2>Runs every</h2>
            <p>Default: <strong><?php echo $default ? $e(SchedulerAdm::formatIntervalMinutesReadable($default)) : 'not known'; ?></strong>.
                Choose “Default” to go back to it.</p>
        </div>
        <div class="sched-edit__field">
            <div class="sched-edit__interval">
                <input type="number" class="form-control" id="interval_value" min="1" max="999999" step="1" inputmode="numeric" aria-label="How many">
                <select id="interval_unit" class="form-select" aria-label="Unit">
                    <option value="default">Default</option>
                    <option value="1">Minute(s)</option>
                    <option value="60">Hour(s)</option>
                    <option value="1440">Day(s)</option>
                    <option value="10080">Week(s)</option>
                    <option value="43200">Month(s) of 30 days</option>
                </select>
            </div>
            <p class="sched-edit__preview" id="interval_preview" aria-live="polite"></p>
        </div>
    </div>

    <div class="sched-edit__row sched-edit__meta">
        <div class="sched-edit__label"><h2>History</h2></div>
        <dl class="sched-edit__field">
            <div><dt>Last changed</dt><dd><?php echo !empty($task['updated_at']) ? $e(Format::date($task['updated_at'], 'datetime')) : 'Never'; ?></dd></div>
        </dl>
    </div>

    <div class="sched-edit__actions">
        <a href="index.php?r=adm/scheduler/show" class="forma-button forma-button-v1">Cancel</a>
        <button type="submit" class="forma-button">Save changes</button>
    </div>
    <?php echo Form::closeForm(); ?>
</section>

<script>
(function () {
    var form = document.getElementById('scheduler_form');
    var hidden = document.getElementById('interval_minutes');
    var value = document.getElementById('interval_value');
    var unit = document.getElementById('interval_unit');
    var preview = document.getElementById('interval_preview');
    var DEFAULT_TEXT = <?php echo json_encode($default ? SchedulerAdm::formatIntervalMinutesReadable($default) : 'its default interval'); ?>;
    if (!form) { return; }

    // the stored minutes shown in the largest unit that divides them
    var minutes = parseInt(hidden.value, 10);
    if (minutes > 0) {
        var units = [43200, 10080, 1440, 60, 1];
        for (var i = 0; i < units.length; i++) {
            if (minutes % units[i] === 0) { unit.value = String(units[i]); value.value = minutes / units[i]; break; }
        }
    }

    function total() {
        var v = parseInt(value.value, 10);
        return unit.value === 'default' || !(v > 0) ? '' : v * parseInt(unit.value, 10);
    }
    function refresh() {
        var isDefault = unit.value === 'default';
        value.disabled = isDefault;
        value.required = !isDefault;
        if (isDefault) { value.value = ''; }
        var m = total();
        preview.textContent = isDefault ? 'Uses the default: every ' + DEFAULT_TEXT + '.'
            : (m ? 'Runs every ' + m.toLocaleString() + ' minute' + (m === 1 ? '' : 's') + '.' : 'Enter how often it runs.');
    }
    unit.addEventListener('change', function () { refresh(); if (!value.disabled) { value.focus(); } });
    value.addEventListener('input', refresh);
    form.addEventListener('submit', function (ev) {
        if (unit.value !== 'default' && !total()) { ev.preventDefault(); value.focus(); return; }
        hidden.value = total();
    });
    refresh();
})();
</script>

<style>
.sched-edit { padding: 0; overflow: hidden; }
.sched-edit__row { display: grid; grid-template-columns: minmax(200px, 320px) 1fr; gap: 24px; padding: 20px; border-bottom: 1px solid #e5e7eb; }
.sched-edit__label h2 { font-size: 1rem; font-weight: 600; margin: 0 0 4px; }
.sched-edit__label p { margin: 0; color: #6b7280; font-size: .875rem; }
.sched-edit__field { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 0; }
.sched-edit__switch-text { margin: 0; cursor: pointer; }
.sched-edit__interval { display: flex; gap: 8px; width: 100%; max-width: 420px; }
.sched-edit__interval input { max-width: 140px; }
.sched-edit__preview { width: 100%; margin: 0; color: #6b7280; font-size: .875rem; }
.sched-edit__meta dl, .sched-edit__meta dd { margin: 0; }
.sched-edit__meta dt { font-size: .8rem; color: #6b7280; font-weight: 500; }
.sched-edit__actions { display: flex; justify-content: flex-end; gap: 10px; padding: 16px 20px; background: #f9fafb; }
@media (max-width: 767px) { .sched-edit__row { grid-template-columns: 1fr; gap: 12px; } }

.sched-switch { position: relative; display: inline-flex; }
.sched-switch input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.sched-switch label { position: relative; width: 44px; height: 24px; border-radius: 999px; background: #cbd5e1; cursor: pointer; transition: background .2s; margin: 0; }
.sched-switch label::after { content: ''; position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(0, 0, 0, .2); transition: transform .2s; }
.sched-switch input:checked + label { background: #15803d; }
.sched-switch input:checked + label::after { transform: translateX(20px); }
.sched-switch input:focus-visible + label { outline: 2px solid #15803d; outline-offset: 2px; }
</style>
