<?php
$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$providers = isset($providers) && is_array($providers) ? $providers : [];
$meetingTypes = isset($meetingTypes) && is_array($meetingTypes) ? $meetingTypes : [];
$statuses = isset($statuses) && is_array($statuses) ? $statuses : [];
$timezones = isset($timezones) && is_array($timezones) ? $timezones : [];
$courses = isset($courses) && is_array($courses) ? $courses : [];
$formMode = isset($formMode) ? (string)$formMode : 'create';
$isDuplicate = isset($isDuplicate) ? (bool)$isDuplicate : false;

$isEdit = $formMode === 'edit';
$title = $isEdit ? 'Edit Meeting' : ($isDuplicate ? 'Duplicate Meeting' : 'Create Meeting');
$subtitle = $isEdit
        ? 'Update meeting details and scheduling.'
        : ($isDuplicate ? 'Review the details below and set a new schedule for this copy.' : 'Schedule a live class, webinar, or virtual session.');
$selectedMeetingType = isset($meeting['meeting_type']) ? (string)$meeting['meeting_type'] : 'general';
$startTimeInput = isset($meeting['start_time_input']) ? (string)$meeting['start_time_input'] : '';
$endTimeInput = isset($meeting['end_time_input']) ? (string)$meeting['end_time_input'] : '';
$backUrl = 'index.php?r=lms/tangerinelive/show';
$formAction = 'index.php?r=lms/tangerinelive/save';
$selectedProvider = isset($meeting['provider']) ? (string)$meeting['provider'] : '';
$providerHints = [
        'zoom' => 'Host with Zoom',
        'msteams' => 'Host with Teams',
        'jitsimeet' => 'Host with Jitsi',
];
?>

<?php echo getContentHeader($title, [
        ['label' => 'Video Conference', 'url' => $backUrl],
        ['label' => $title],
], $subtitle,
        [
                [
                        'label' => 'Back to Meetings',
                        'url' => $backUrl,
                        'class' => 'btn-sm forma-button forma-button-v1',
                        'icon' => '<i data-lucide="chevron-left"></i>',
                ],
        ]); ?>

<?php if ($isDuplicate): ?>
    <div class="alert alert-info d-flex align-items-start gap-2 mb-3">
        <i data-lucide="copy" class="mt-1"></i>
        <div>
            <strong>You're creating a copy of an existing meeting.</strong>
            Title, description and configuration were copied over — this will create a brand new meeting
            with its own provider link. Please set a new start and end time before saving.
        </div>
    </div>
<?php endif; ?>

<div class="box">
    <?php echo Form::openForm('tangerinelive_form', htmlspecialchars($formAction)); ?>
    <div class="box-body">
        <input type="hidden" name="id" value="<?= isset($meeting['id']) ? (int)$meeting['id'] : 0 ?>">

        <div class="tl-form-section">
            <div class="tl-form-section-header">
                <div class="stats-icon-box tl-stat-icon--blue">
                    <i data-lucide="file-text"></i>
                </div>
                <div>
                    <div class="tl-form-section-title">Basic Information</div>
                    <div class="tl-form-section-subtitle">Provide a title and description for your meeting.</div>
                </div>
            </div>

            <div class="row g-4 mt-1">
                <div class="col-12">
                    <label class="form-label" for="meeting_title">Meeting Title <span class="text-danger">*</span></label>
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
                            rows="3"
                            maxlength="500"
                            name="description"
                            placeholder="Enter meeting description (optional)"
                    ><?= htmlspecialchars(isset($meeting['description']) ? $meeting['description'] : '') ?></textarea>
                    <div class="text-muted small text-end mt-1" id="description_counter">
                        <?= mb_strlen((string)($meeting['description'] ?? '')) ?>/500
                    </div>
                </div>
            </div>
        </div>

        <hr class="tl-form-divider">

        <div class="tl-form-section">
            <div class="tl-form-section-header">
                <div class="stats-icon-box tl-stat-icon--blue">
                    <i data-lucide="settings"></i>
                </div>
                <div>
                    <div class="tl-form-section-title">Meeting Configuration</div>
                    <div class="tl-form-section-subtitle">Choose the type of meeting and the provider to use.</div>
                </div>
            </div>

            <div class="row g-4 mt-1">
                <div class="col-md-4">
                    <label class="form-label" for="meeting_type">Meeting Type <span class="text-danger">*</span></label>
                    <select class="form-select" id="meeting_type" name="meeting_type">
                        <?php foreach ($meetingTypes as $value => $label): ?>
                            <option value="<?= htmlspecialchars($value) ?>" <?= (isset($meeting['meeting_type']) && $meeting['meeting_type'] === $value) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-8">
                    <label class="form-label">Provider <span class="text-danger">*</span></label>
                    <div class="tl-provider-select" role="radiogroup" aria-label="Meeting provider">
                        <?php foreach ($providers as $value => $label):
                            $isChecked = $selectedProvider === $value || (!$isEdit && $selectedProvider === '' && $value === array_key_first($providers));
                            $iconUrl = isset($model) ? $model->getProviderIconUrl($value) : '';
                            ?>
                            <label class="tl-provider-option<?= $isChecked ? ' is-selected' : '' ?>">
                                <input
                                        type="radio"
                                        name="provider"
                                        value="<?= htmlspecialchars($value) ?>"
                                        <?= $isChecked ? 'checked' : '' ?>
                                >
                                <?php if ($iconUrl !== ''): ?>
                                    <span class="tl-provider-badge tl-provider-badge--lg tl-provider-badge--<?= htmlspecialchars($value) ?>">
                                        <img src="<?= htmlspecialchars($iconUrl) ?>" alt="" width="20" height="20">
                                    </span>
                                <?php endif; ?>
                                <span>
                                    <span class="d-block tl-provider-option__label"><?= htmlspecialchars($label) ?></span>
                                    <span class="d-block tl-provider-option__hint"><?= htmlspecialchars($providerHints[$value] ?? ('Host with ' . $label)) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="col-12" id="course_selector_container"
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
            </div>
        </div>

        <hr class="tl-form-divider">

        <div class="tl-form-section">
            <div class="tl-form-section-header">
                <div class="stats-icon-box tl-stat-icon--blue">
                    <i data-lucide="calendar-days"></i>
                </div>
                <div>
                    <div class="tl-form-section-title">Schedule</div>
                    <div class="tl-form-section-subtitle">Set the date, time and timezone for your meeting.</div>
                </div>
            </div>

            <div class="row g-4 mt-1">
                <div class="col-md-4">
                    <label class="form-label" for="start_time">Start Time <span class="text-danger">*</span></label>
                    <input
                            type="datetime-local"
                            id="start_time"
                            class="form-control"
                            name="start_time"
                            value="<?= htmlspecialchars($startTimeInput !== '' ? $startTimeInput : (isset($meeting['start_time']) ? str_replace(' ', 'T', substr((string)$meeting['start_time'], 0, 16)) : '')) ?>"
                    >
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="end_time">End Time <span class="text-danger">*</span></label>
                    <input
                            type="datetime-local"
                            id="end_time"
                            class="form-control"
                            name="end_time"
                            value="<?= htmlspecialchars($endTimeInput !== '' ? $endTimeInput : (isset($meeting['end_time']) ? str_replace(' ', 'T', substr((string)$meeting['end_time'], 0, 16)) : '')) ?>"
                    >
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="timezone">Timezone <span class="text-danger">*</span></label>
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
    </div>
    <div class="box-footer">
        <div class="d-flex align-items-center justify-content-end gap-2">
            <a href="<?= htmlspecialchars($backUrl) ?>" class="forma-button forma-button-v1">Cancel</a>
            <button type="submit" id="save_meeting_button" class="forma-button d-inline-flex align-items-center gap-2">
                <i data-lucide="calendar-days"></i>
                <?= $isEdit ? 'Update Meeting' : 'Create Meeting' ?>
            </button>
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

        var description = document.getElementById('meeting_description');
        var descriptionCounter = document.getElementById('description_counter');
        if (description && descriptionCounter) {
            description.addEventListener('input', function () {
                descriptionCounter.textContent = description.value.length + '/500';
            });
        }

        var providerOptions = document.querySelectorAll('.tl-provider-option');
        providerOptions.forEach(function (option) {
            var radio = option.querySelector('input[type="radio"]');
            if (!radio) return;
            radio.addEventListener('change', function () {
                providerOptions.forEach(function (o) { o.classList.remove('is-selected'); });
                if (radio.checked) option.classList.add('is-selected');
            });
        });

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

        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    })();
</script>
