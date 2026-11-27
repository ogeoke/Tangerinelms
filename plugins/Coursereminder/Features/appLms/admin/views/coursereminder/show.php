<?php
echo getContentHeader('Course Reminder Configuration', [['label' => 'E-learning'], ['label' => 'Course Reminder']]);
?>
<?php
if (empty($activeTab) || (!in_array($activeTab, ['login_reminder', 'start_reminder', 'end_reminder']))) {
    $activeTab = 'login_reminder';
}
?>
<div class="std_block box">
    <div id="global_conf" class="tabs-wrapper">
        <ul class="<?php echo Layout::getTabClass(); ?>">
            <li class="<?php echo $activeTab == 'login_reminder' ? 'active' : '' ?>">
                <a data-toggle="pill" href="#tab_login_reminder" class="nav-link">
                    Course Login Reminder
                </a>
            </li>
            <li class="<?php echo $activeTab == 'start_reminder' ? 'active' : '' ?>">
                <a data-toggle="pill" href="#tab_start_reminder" class="nav-link">
                    Course Start Reminder
                </a>
            </li>
            <li class="<?php echo $activeTab == 'end_reminder' ? 'active' : '' ?>">
                <a data-toggle="pill" href="#tab_end_reminder" class="nav-link">
                    Course End Reminder
                </a>
            </li>
        </ul>
        <div class="tab-content app-card_shadow">
            <!-- Course Login Reminder Start -->
            <div class="tab-pane <?php echo $activeTab == 'login_reminder' ? 'active' : '' ?>" id="tab_login_reminder">
                <div class="row">
                    <div class="col-md-7">
                        <?php echo Form::openForm('course_login_reminder_form', 'index.php?r=alms/coursereminder/saveconfig') ?>
                        <input type="hidden" name="reminder_type" id="reminder_type" value="course_login" />
                        <div class="form-group">
                            <h2 class="mb-1">Course Login Reminder Settings</h2>
                            <h5 class="mb-2">A notification sent to users who have not started a course X days after enrolling.</h5>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <label for="subject">Mail Subject</label>
                            <input type="text" id="subject" name="subject" class="form-control" value="<?php echo isset($courseLogin['subject']) ? $courseLogin['subject'] : '' ?>" required/>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <?php
                            echo Form::getTextarea('Reminder Message', 'message', 'message', isset($courseLogin['message']) ? $courseLogin['message'] : '');
                            ?>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <label for="is_active">Active Status</label>
                            <select id="is_active" name="is_active" class="form-control">
                                <option value="1" <?php echo isset($courseLogin['is_active']) && $courseLogin['is_active'] == 1 ? 'selected' : '' ?>>Active</option>
                                <option value="0" <?php echo isset($courseLogin['is_active']) && $courseLogin['is_active'] == 0 ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="form-group mt-2">
                            <?php
                            echo Form::getButton('save', 'save', Lang::t('_SAVE', 'transaction'), false);
                            ?>
                        </div>
                        <?php echo Form::closeForm(); ?>
                    </div>
                    <div class="col-md-5">
                        <div class="form-group d-flex align-items-center gap-5">
                            <h2 class="m-0 me-3">Reminder Intervals</h2>
                            <button type="button" class="forma-button" data-bs-toggle="modal" data-bs-target="#intervalModal" data-rtype="course_login" data-intervalId="" data-days="0" data-hours="0" data-mins="0">Add Interval</button>
                        </div>
                        <table class="table table-hover table table-striped table-bordered display reminder-table" id="gpoll-table">
                            <thead>
                                <tr>
                                    <th scope="col">Days</th>
                                    <th scope="col">Hour</th>
                                    <th scope="col">Minute</th>
                                    <th scope="col" class="dt-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $intervals = isset($courseLogin['intervals']) ? $courseLogin['intervals'] : [];

                                if (!empty($intervals)) {
                                    foreach ($intervals as $interval) {
                                        echo '<tr>
                                                <td>' . $interval['days'] . '</td>
                                                <td>' . $interval['hours'] . '</td>
                                                <td>' . $interval['mins'] . '</td>
                                                <td class="dt-right">
                                                    <button type="button" class="forma-button forma-button-v1" data-bs-toggle="modal" data-bs-target="#intervalModal" data-rtype="course_login" data-intervalId="' . $interval['id'] . '" data-days="' . $interval['days'] . '" data-hours="' . $interval['hours'] . '" data-mins="' . $interval['mins'] . '"><i data-lucide="pencil"></i> Edit</button>
                                                    <a class="forma-button__action forma-delete" href="index.php?r=alms/coursereminder/deleteInterval&amp;id=' . $interval['id'] . '&amp;activeTab=login_reminder" onclick="return confirm(\'Are you sure you want to delete this reminder interval?\')">
                                                    <i data-lucide="trash-2"></i> Delete
                                                    </a>
                                                </td>
                                            </tr>';
                                    }
                                }
                                ?>
                            </tbody>
                        </table>
                        <div>
                            <h2 class="mb-1 mt-5">Notification Variables</h2>
                            <ul>
                                <li><code class="fw-bold">[user]</code>: Will print the name of the user receiving the notification.</li>
                                <li><code class="fw-bold">[course]</code>: Displays the course title.</li>
                                <li><code class="fw-bold">[period]</code>: Displays the time period (days, hours, or minutes) as set in the notification settings.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Course Start Reminder Start -->
            <div class="tab-pane <?php echo $activeTab == 'start_reminder' ? 'active' : '' ?>" id="tab_start_reminder">
                <div class="row">
                    <div class="col-md-7">
                        <?php echo Form::openForm('course_start_reminder_form', 'index.php?r=alms/coursereminder/saveconfig') ?>
                        <input type="hidden" name="reminder_type" id="reminder_type" value="course_start" />
                        <div class="form-group">
                            <h2 class="mb-1">Course Start Reminder Settings</h2>
                            <h5 class="mb-2">A notification sent to users X days before the course start date (if set).</h5>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <label for="subject">Mail Subject</label>
                            <input type="text" id="subject" name="subject" class="form-control" value="<?php echo isset($courseStart['subject']) ? $courseStart['subject'] : '' ?>" required/>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <?php
                            echo Form::getTextarea('Reminder Message', 'message', 'message', isset($courseStart['message']) ? $courseStart['message'] : '');
                            ?>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <label for="is_active">Active Status</label>
                            <select id="is_active" name="is_active" class="form-control">
                                <option value="1" <?php echo isset($courseStart['is_active']) && $courseStart['is_active'] == 1 ? 'selected' : '' ?>>Active</option>
                                <option value="0" <?php echo isset($courseStart['is_active']) && $courseStart['is_active'] == 0 ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="form-group mt-2">
                            <?php
                            echo Form::getButton('save', 'save', Lang::t('_SAVE', 'transaction'), false);
                            ?>
                        </div>
                        <?php echo Form::closeForm(); ?>
                    </div>
                    <div class="col-md-5">
                        <div class="form-group d-flex align-items-center gap-5">
                            <h2 class="m-0 me-3">Reminder Intervals</h2>
                            <button type="button" class="forma-button" data-bs-toggle="modal" data-bs-target="#intervalModal" data-rtype="course_start" data-intervalId="" data-days="0" data-hours="0" data-mins="0">Add Interval</button>
                        </div>
                        <table class="table table-hover table table-striped table-bordered display reminder-table" id="gpoll-table">
                            <thead>
                                <tr>
                                    <th scope="col">Days</th>
                                    <th scope="col">Hour</th>
                                    <th scope="col">Minute</th>
                                    <th scope="col" class="dt-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $intervals = isset($courseStart['intervals']) ? $courseStart['intervals'] : [];

                                if (!empty($intervals)) {
                                    foreach ($intervals as $interval) {
                                        echo '<tr>
                                                <td>' . $interval['days'] . '</td>
                                                <td>' . $interval['hours'] . '</td>
                                                <td>' . $interval['mins'] . '</td>
                                                <td class="dt-right">
                                                    <button type="button" class="forma-button forma-button-v1" data-bs-toggle="modal" data-bs-target="#intervalModal" data-rtype="course_start" data-intervalId="' . $interval['id'] . '" data-days="' . $interval['days'] . '" data-hours="' . $interval['hours'] . '" data-mins="' . $interval['mins'] . '"><i data-lucide="pencil"></i> Edit</button>
                                                    <a class="forma-button__action forma-delete" href="index.php?r=alms/coursereminder/deleteInterval&amp;id=' . $interval['id'] . '&amp;activeTab=start_reminder" onclick="return confirm(\'Are you sure you want to delete this reminder interval?\')">
                                                    <i data-lucide="trash-2"></i> Delete
                                                    </a>
                                                </td>
                                            </tr>';
                                    }
                                }
                                ?>
                            </tbody>
                        </table>
                        <div>
                            <h2 class="mb-1 mt-5">Notification Variables</h2>
                            <ul>
                                <li><code class="fw-bold">[user]</code>: Will print the name of the user receiving the notification.</li>
                                <li><code class="fw-bold">[course]</code>: Displays the course title.</li>
                                <li><code class="fw-bold">[period]</code>: Displays the time period (days, hours, or minutes) as set in the notification settings.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Course End Reminder Start -->
            <div class="tab-pane <?php echo $activeTab == 'end_reminder' ? 'active' : '' ?>" id="tab_end_reminder">
                <div class="row">
                    <div class="col-md-7">
                        <?php echo Form::openForm('course_end_reminder_form', 'index.php?r=alms/coursereminder/saveconfig') ?>
                        <input type="hidden" name="reminder_type" id="reminder_type" value="course_end" />
                        <div class="form-group">
                            <h2 class="mb-1">Course End Reminder Settings</h2>
                            <h5 class="mb-2">A notification sent to users who have not completed a course X days before the course end date (if set).</h5>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <label for="subject">Mail Subject</label>
                            <input type="text" id="subject" name="subject" class="form-control" value="<?php echo isset($courseEnd['subject']) ? $courseEnd['subject'] : '' ?>" required/>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <?php
                            echo Form::getTextarea('Reminder Message', 'message', 'message', isset($courseEnd['message']) ? $courseEnd['message'] : '');
                            ?>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <label for="is_active">Active Status</label>
                            <select id="is_active" name="is_active" class="form-control">
                                <option value="1" <?php echo isset($courseEnd['is_active']) && $courseEnd['is_active'] == 1 ? 'selected' : '' ?>>Active</option>
                                <option value="0" <?php echo isset($courseEnd['is_active']) && $courseEnd['is_active'] == 0 ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="form-group mt-2">
                            <?php
                            echo Form::getButton('save', 'save', Lang::t('_SAVE', 'transaction'), false);
                            ?>
                        </div>
                        <?php echo Form::closeForm(); ?>
                    </div>
                    <div class="col-md-5">
                        <div class="form-group d-flex align-items-center gap-5">
                            <h2 class="m-0 me-3">Reminder Intervals</h2>
                            <button type="button" class="forma-button" data-bs-toggle="modal" data-bs-target="#intervalModal" data-rtype="course_end" data-intervalId="" data-days="0" data-hours="0" data-mins="0">Add Interval</button>
                        </div>
                        <table class="table table-hover table table-striped table-bordered display reminder-table" id="gpoll-table">
                            <thead>
                                <tr>
                                    <th scope="col">Days</th>
                                    <th scope="col">Hour</th>
                                    <th scope="col">Minute</th>
                                    <th scope="col" class="dt-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $intervals = isset($courseEnd['intervals']) ? $courseEnd['intervals'] : [];

                                if (!empty($intervals)) {
                                    foreach ($intervals as $interval) {
                                        echo '<tr>
                                                <td>' . $interval['days'] . '</td>
                                                <td>' . $interval['hours'] . '</td>
                                                <td>' . $interval['mins'] . '</td>
                                                <td class="dt-right">
                                                    <button type="button" class="forma-button forma-button-v1" data-bs-toggle="modal" data-bs-target="#intervalModal" data-rtype="course_end" data-intervalId="' . $interval['id'] . '" data-days="' . $interval['days'] . '" data-hours="' . $interval['hours'] . '" data-mins="' . $interval['mins'] . '"><i data-lucide="pencil"></i> Edit</button>
                                                    <a class="forma-button__action forma-delete" href="index.php?r=alms/coursereminder/deleteInterval&amp;id=' . $interval['id'] . '&amp;activeTab=end_reminder" onclick="return confirm(\'Are you sure you want to delete this reminder interval?\')">
                                                    <i data-lucide="trash-2"></i> Delete
                                                    </a>
                                                </td>
                                            </tr>';
                                    }
                                }
                                ?>
                            </tbody>
                        </table>
                        <div>
                            <h2 class="mb-1 mt-5">Notification Variables</h2>
                            <ul>
                                <li><code class="fw-bold">[user]</code>: Will print the name of the user receiving the notification.</li>
                                <li><code class="fw-bold">[course]</code>: Displays the course title.</li>
                                <li><code class="fw-bold">[period]</code>: Displays the time period (days, hours, or minutes) as set in the notification settings.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <div class="nofloat">&nbsp;</div>
    </div>
</div>

<?php $courseId = 0; include __DIR__ . '/_intervalmodal.php'; ?>
