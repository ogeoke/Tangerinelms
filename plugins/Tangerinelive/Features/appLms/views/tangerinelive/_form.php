<?php
$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$providers = isset($providers) && is_array($providers) ? $providers : [];
$meetingTypes = isset($meetingTypes) && is_array($meetingTypes) ? $meetingTypes : [];
$statuses = isset($statuses) && is_array($statuses) ? $statuses : [];
$timezones = isset($timezones) && is_array($timezones) ? $timezones : [];
$courses = isset($courses) && is_array($courses) ? $courses : [];
$formMode = isset($formMode) ? (string)$formMode : 'create';

$isEdit = $formMode === 'edit';
$title = $isEdit ? 'Edit Meeting' : 'Create Meeting';
$subtitle = $isEdit ? 'Update meeting details and scheduling.' : 'Schedule a live class, webinar, or virtual session.';
$selectedMeetingType = isset($meeting['meeting_type']) ? (string)$meeting['meeting_type'] : 'general';
$startTimeInput = isset($meeting['start_time_input']) ? (string)$meeting['start_time_input'] : '';
$endTimeInput = isset($meeting['end_time_input']) ? (string)$meeting['end_time_input'] : '';
$backUrl = 'index.php?r=lms/tangerinelive/show';
$formAction = 'index.php?r=lms/tangerinelive/save';
?>

<?php echo getContentHeader($title, [], $subtitle,
        [
                [
                        'label' => 'Back to Meetings',
                        'url' => $backUrl,
                        'class' => 'btn-sm forma-button forma-button-v1',
                        'icon' => '<i class="fa fa-arrow-left"></i>',
                ],
        ]); ?>

<div class="box">
    <?php echo Form::openForm('tangerinelive_form', htmlspecialchars($formAction)); ?>
    <div class="box-body">
        <div class="row g-4">
            <input type="hidden" name="id" value="<?= isset($meeting['id']) ? (int)$meeting['id'] : 0 ?>">

            <div class="col-12">
                <div class="fw-bold fs-5">Basic Information</div>
            </div>

            <div class="col-12">
                <label class="form-label" for="meeting_title">Meeting Title</label>
                <input
                        type="text"
                        id="meeting_title"
                        class="form-control form-control-lg"
                        name="title"
                        placeholder="Enter meeting title"
                        value="<?= htmlspecialchars(isset($meeting['title']) ? $meeting['title'] : '') ?>"
                >
            </div>

            <div class="col-12">
                <label class="form-label" for="meeting_description">Description</label>
                <textarea
                        id="meeting_description"
                        class="form-control"
                        rows="4"
                        name="description"
                        placeholder="Meeting description"
                ><?= htmlspecialchars(isset($meeting['description']) ? $meeting['description'] : '') ?></textarea>
            </div>

            <div class="col-12">
                <div class="fw-bold fs-5 mt-2">Meeting Configuration</div>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="meeting_type">Meeting Type</label>
                <select class="form-select" id="meeting_type" name="meeting_type">
                    <?php foreach ($meetingTypes as $value => $label): ?>
                        <option value="<?= htmlspecialchars($value) ?>" <?= (isset($meeting['meeting_type']) && $meeting['meeting_type'] === $value) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4" id="course_selector_container"
                 style="<?= $selectedMeetingType === 'course' ? '' : 'display:none;' ?>">
                <label class="form-label" for="course_id">Course</label>
                <select class="form-select" id="course_id" name="course_id">
                    <option value="0">Select Course</option>
                    <?php foreach ($courses as $value => $label): ?>
                        <option value="<?= (int)$value ?>" <?= (isset($meeting['course_id']) && (int)$meeting['course_id'] === (int)$value) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="provider">Provider</label>
                <select class="form-select" id="provider" name="provider">
                    <?php foreach ($providers as $value => $label): ?>
                        <option value="<?= htmlspecialchars($value) ?>" <?= (isset($meeting['provider']) && $meeting['provider'] === $value) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12">
                <div class="fw-bold fs-5 mt-2">Schedule</div>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="start_time">Start Time</label>
                <input
                        type="datetime-local"
                        id="start_time"
                        class="form-control"
                        name="start_time"
                        value="<?= htmlspecialchars($startTimeInput !== '' ? $startTimeInput : (isset($meeting['start_time']) ? str_replace(' ', 'T', substr((string)$meeting['start_time'], 0, 16)) : '')) ?>"
                >
            </div>

            <div class="col-md-4">
                <label class="form-label" for="end_time">End Time</label>
                <input
                        type="datetime-local"
                        id="end_time"
                        class="form-control"
                        name="end_time"
                        value="<?= htmlspecialchars($endTimeInput !== '' ? $endTimeInput : (isset($meeting['end_time']) ? str_replace(' ', 'T', substr((string)$meeting['end_time'], 0, 16)) : '')) ?>"
                >
            </div>

            <div class="col-md-4">
                <label class="form-label" for="timezone">Timezone</label>
                <select class="form-select" id="timezone" name="timezone">
                    <?php foreach ($timezones as $value => $label): ?>
                        <option value="<?= htmlspecialchars($value) ?>" <?= (isset($meeting['timezone']) && $meeting['timezone'] === $value) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>
    <div class="box-footer">
        <div class="d-flex align-items-center justify-content-end gap-2">
            <a href="<?= htmlspecialchars($backUrl) ?>" class="forma-button forma-button-v1">Cancel</a>
            <button type="submit" id="save_meeting_button" class="forma-button"><?= $isEdit ? 'Update Meeting' : 'Create Meeting' ?></button>
        </div>
    </div>
    <?php echo Form::closeForm(); ?>
</div>

<script>
    (function () {
        var form = document.getElementById('tangerinelive_form');
        var saveButton = document.getElementById('save_meeting_button');
        var meetingType = document.getElementById('meeting_type');
        var courseContainer = document.getElementById('course_selector_container');
        var isSubmitting = false;

        if (meetingType && courseContainer) {
            var toggleCourseField = function () {
                courseContainer.style.display = meetingType.value === 'course' ? '' : 'none';
            };

            toggleCourseField();
            meetingType.addEventListener('change', toggleCourseField);
        }

        if (form && saveButton) {
            form.addEventListener('submit', function (event) {
                if (isSubmitting) {
                    event.preventDefault();
                    return;
                }

                isSubmitting = true;
                saveButton.disabled = true;
            });
        }
    })();
</script>
