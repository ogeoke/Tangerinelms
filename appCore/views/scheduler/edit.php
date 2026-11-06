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

<div class="content-header">
</div>

<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">Edit Scheduler Task</h3>
                        <h6 class="box-subtitle text-muted"><?php echo htmlspecialchars($task['task_name']); ?></h6>
                    </div>
                    <div class="col-auto">
                        <a href="index.php?r=adm/scheduler/show" class="btn-sm forma-button forma-button-v1"><i data-lucide="chevron-left"></i> Back to List</a>
                    </div>
                </div>
            </div>

            <div class="box-body">
                <?php
                $formAction = isset($package['id']) ?
                        'index.php?r=adm/multitenancy/update_package&id='.$package['id'] :
                        'index.php?r=adm/multitenancy/save_package';
                echo Form::openForm('scheduler_form', 'index.php?r=adm/scheduler/saveTask', 'needs-validation', false, "multipart/form-data",'novalidate')
                ?>
                <input type="hidden" name="taskId" value="<?php echo (int)$task['id']; ?>">

                <div class="form-group row mb-3">
                    <label for="task_name" class="col-sm-3 col-form-label">Task Name:</label>
                    <div class="col-sm-9">
                        <input type="text" class="form-control" id="task_name" value="<?php echo htmlspecialchars($task['task_name']); ?>" disabled>
                        <small class="text-muted">Task name cannot be changed</small>
                    </div>
                </div>

                <div class="form-group row mb-3">
                    <label for="enabled" class="col-sm-3 col-form-label">Task Status:</label>
                    <div class="col-sm-9">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="enabled" name="enabled" value="1"
                                    <?php echo $task['enabled'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="enabled">
                                Enable this task
                            </label>
                        </div>
                        <small class="text-muted d-block mt-2">
                            When disabled, this task will not run automatically via the scheduler
                        </small>
                    </div>
                </div>

                <hr>

                <div class="form-group row mb-3">
                    <label for="interval_minutes" class="col-sm-3 col-form-label">Interval:</label>
                    <div class="col-sm-9">
                        <div class="row gx-2">
                            <div class="col-md-6">
                                <label for="interval_value" class="form-label">Value</label>
                                <input type="number" class="form-control" id="interval_value" name="interval_value"
                                       min="1" max="999999" step="1" placeholder="Enter value">
                            </div>
                            <div class="col-md-6">
                                <label for="interval_unit" class="form-label"><?= help_tip_label('Unit', 'The unit for the interval value. Choose minutes, days, weeks or months, or custom to count the value in minutes.') ?></label>
                                <select id="interval_unit" name="interval_unit" class="form-select">
                                    <option value="minutes">Minutes</option>
                                    <option value="daily">Day(s)</option>
                                    <option value="weekly">Week(s)</option>
                                    <option value="monthly">Month(s)</option>
                                    <option value="custom">Custom (minutes)</option>
                                </select>
                            </div>
                        </div>
                        <input type="hidden" id="interval_minutes" name="interval_minutes"
                               value="<?php echo !empty($task['interval_minutes']) ? (int)$task['interval_minutes'] : ''; ?>">
                        <small class="text-muted d-block mt-2">
                            Leave empty to use the task's default interval. Choose minutes, daily, weekly or monthly — the value will be converted to minutes when saving. Use Custom to enter raw minutes.
                        </small>
                    </div>
                </div>

                <div class="alert alert-info" role="alert">
                    <strong>Default Interval:</strong>
                    <?php
                    if (isset($schedulerAdm) && method_exists($schedulerAdm, 'formatIntervalMinutesReadable')) {
                        echo htmlspecialchars($schedulerAdm->formatIntervalMinutesReadable($task['interval_minutes'] ?? null));
                    } else {
                        echo !empty($task['interval_minutes']) ? (int)$task['interval_minutes'] . ' minutes' : 'N/A';
                    }
                    ?>
                    <br>
                    <strong>Last Updated:</strong> <?php echo htmlspecialchars($task['updated_at']); ?>
                </div>

                <div class="form-group row">
                    <div class="col-sm-9 offset-sm-3">
                        <button type="submit" class="forma-button">Save Changes</button>
                        <a href="index.php?r=adm/scheduler/show" class="forma-button forma-button-v1">Cancel</a>
                    </div>
                </div>
                <?php echo Form::closeForm(); ?>
            </div>
        </div>
    </div>
</div>

<style>
.form-control:disabled {
    background-color: #e9ecef;
}

.forma-button {
    padding: 8px 16px;
    margin-right: 10px;
    font-size: 14px;
}

.input-group-text {
    background-color: #f8f9fa;
    border: 1px solid #dee2e6;
}
</style>

<script>
// Initialize interval UI and convert to minutes on submit
(function (){
    var form = document.querySelector('form[action="index.php?r=adm/scheduler/saveTask"]');
    if (!form) return;

    var hidden = document.getElementById('interval_minutes');
    var valueInput = document.getElementById('interval_value');
    var unitSelect = document.getElementById('interval_unit');

    // Helper constants in minutes
    var MINUTES_IN_MONTH = 43200; // 30 days
    var MINUTES_IN_WEEK = 10080;
    var MINUTES_IN_DAY = 1440;

    function initFromHidden() {
        var minutes = hidden.value ? parseInt(hidden.value, 10) : null;
        if (!minutes || isNaN(minutes) || minutes <= 0) {
            valueInput.value = '';
            unitSelect.value = 'minutes';
            return;
        }

        if (minutes % MINUTES_IN_MONTH === 0) {
            unitSelect.value = 'monthly';
            valueInput.value = Math.round(minutes / MINUTES_IN_MONTH);
            return;
        }
        if (minutes % MINUTES_IN_WEEK === 0) {
            unitSelect.value = 'weekly';
            valueInput.value = Math.round(minutes / MINUTES_IN_WEEK);
            return;
        }
        if (minutes % MINUTES_IN_DAY === 0) {
            unitSelect.value = 'daily';
            valueInput.value = Math.round(minutes / MINUTES_IN_DAY);
            return;
        }

        // default to minutes/custom
        unitSelect.value = 'minutes';
        valueInput.value = minutes;
    }

    function computeMinutes() {
        var v = parseInt(valueInput.value, 10);
        if (!v || isNaN(v) || v <= 0) return '';
        var unit = unitSelect.value;
        switch (unit) {
            case 'monthly': return v * MINUTES_IN_MONTH;
            case 'weekly': return v * MINUTES_IN_WEEK;
            case 'daily': return v * MINUTES_IN_DAY;
            case 'custom':
            case 'minutes':
            default:
                return v;
        }
    }

    // Convert before submit
    form.addEventListener('submit', function (e) {
        var minutes = computeMinutes();
        document.getElementById('interval_minutes').value = minutes;
        // allow empty to signify use default
        if (minutes === '') {
            document.getElementById('interval_minutes').value = '';
        }
    });

    // Initialize UI from server value
    document.addEventListener('DOMContentLoaded', initFromHidden);
    // Also init immediately in case DOMContent already fired
    initFromHidden();
})();
</script>

