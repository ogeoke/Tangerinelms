<?php
$breadcrumbs = [
        ['label' => 'Support Desk', 'url' => 'index.php?r=alms/supportdesk/show'],
        ['label' => 'Create New Ticket']
];
echo getContentHeader('Support Desk', $breadcrumbs);
?>
<div class="sd-create-page">
    <div class="row g-4">
        <div class="col-lg-8">
            <?php echo Form::openForm('create_ticket_form', 'index.php?r=alms/supportdesk/saveticket', false, false, "multipart/form-data") ?>

            <section class="box">
                <div class="box-header">
                    <div class="d-flex align-items-start gap-3">
                        <i class="bi bi-ticket-detailed-fill box-header__icon box-header__icon--tilted"></i>

                        <div class="box-header__content">
                            <h2 class="box-header__title">Ticket Information</h2>
                            <p class="box-header__subtitle">Complete the details below to raise your support ticket.</p>
                        </div>
                    </div>
                </div>
                <div class="box-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="sd-field">
                                <label class="sd-label">
                                    Category <span class="required">*</span>
                                </label>

                                <div class="sd-input-group">
                                    <div class="sd-input-icon">
                                        <i class="bi bi-folder2-open"></i>
                                    </div>

                                    <select class="sd-select" name="category_id" id="category_id" required>
                                        <option value="">Select Category</option>
                                        <?php
                                        if (!empty($categories)) {
                                            foreach ($categories as $category) {
                                                echo "<option value=\"{$category['id']}\">{$category['category_name']}</option>";
                                            }
                                        }
                                        ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="sd-field">
                                <label class="sd-label">
                                    Priority <span class="required">*</span>
                                </label>

                                <div class="sd-input-group">
                                    <div class="sd-input-icon">
                                        <i class="bi bi-flag"></i>
                                    </div>

                                    <select class="sd-select" name="priority" id="priority" required>
                                        <option value="">Select Priority</option>
                                        <?php
                                        $priorities = ['Low', 'Medium', 'High', 'Urgent'];
                                        foreach ($priorities as $priority) {
                                            echo "<option value=\"{$priority}\">{$priority}</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                                <small class="sd-field__help">Choose the priority level for this ticket.</small>
                            </div>
                        </div>
                        <div class="col-md-<?= !empty($canRequestForOthers) ? '6' : '12' ?>">
                            <div class="sd-field">
                                <label for="subject" class="sd-label">Subject <span class="required">*</span></label>
                                <input type="text" id="subject" name="subject" class="sd-control"
                                       placeholder="Briefly describe the issue you're experiencing" maxlength="255" required/>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="sd-field">
                                <label for="reported_on" class="sd-label">Reported on date <span class="required">*</span></label>
                                <div class="sd-input-group">
                                    <div class="sd-input-icon">
                                        <i class="bi bi-calendar-event"></i>
                                    </div>
                                    <input type="date" id="reported_on" name="reported_on" class="sd-control"
                                           value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required/>
                                </div>
                                <small class="sd-field__help">Select the date the issue was originally reported.</small>
                            </div>
                        </div>
                        <?php if (!empty($canRequestForOthers)): ?>
                            <div class="col-md-6">
                                <div class="sd-field">
                                    <label for="requested_by" class="sd-label">
                                        Requested By
                                    </label>

                                    <div class="sd-input-group">
                                        <div class="sd-input-icon">
                                            <i class="bi bi-person"></i>
                                        </div>

                                        <select class="sd-select" name="requested_by" id="requested_by">
                                            <option value="">Myself</option>
                                            <?php foreach ($requestedByUsers as $user): ?>
                                                <option value="<?php echo (int)$user['idst']; ?>">
                                                    <?php echo htmlspecialchars(trim($user['firstname'] . ' ' . $user['lastname']) . ' (' . $user['userid'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <small class="sd-field__help">Choose the person the ticket is being raised
                                        for.</small>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="row g-3 mt-0">
                        <div class="col-md-12">
                            <div class="sd-field sd-description">
                                <?php
                                echo Form::getTextarea('Description <span class="text-danger fs-12">*</span>', 'description', 'description', '', false, '', '');
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="box">
                <div class="box-header">
                    <div class="d-flex align-items-start gap-3">
                        <i class="bi bi-ticket-detailed-fill box-header__icon box-header__icon--tilted"></i>
                        <div class="box-header__content">
                            <h2 class="box-header__title">Attachments</h2>
                            <p class="box-header__subtitle">Attach relevant files to help us resolve your issue
                                faster.</p>
                        </div>
                    </div>
                </div>
                <div class="box-body">
                    <div id="file-upload-container" class="sd-attachments">
                        <div class="sd-dropzone" id="sd-dropzone" role="button" tabindex="0"
                             aria-label="Upload attachments. Drag and drop files here or click to browse.">
                            <input type="file" class="ticket-attachment" id="attachment"
                                   name="attachment[]" accept=".jpeg,.jpg,.png,.pdf" multiple/>
                            <span class="sd-dropzone__icon"><i class="bi bi-cloud-upload"></i></span>
                            <p class="sd-dropzone__title"><strong>Drag and drop files here or click to browse</strong>
                            </p>
                            <p class="sd-dropzone__meta">Allowed: JPG, JPEG, PNG and PDF &nbsp;&middot;&nbsp; Maximum
                                size: 5MB each</p>
                        </div>
                        <div id="sd-selected-files" class="sd-selected-files"></div>
                        <div class="sd-attach-actions">
                            <span id="sd-file-counter" class="sd-file-counter">0 / 5 files</span>
                            <button type="button" class="forma-button forma-button-v1" id="add-attachment-btn">
                                <i class="bi bi-paperclip"></i> Add More Files
                            </button>
                        </div>
                    </div>
                </div>
                <div class="box-footer">
                    <div class="sd-form-actions">
                        <a href="index.php?r=alms/supportdesk/show" class="forma-button forma-button-v1"><i class="bi bi-x-lg"></i>
                            Cancel</a>
                        <button type="submit" class="forma-button" id="save" name="save" value="Create Ticket"><i
                                    class="bi bi-send"></i> Create Ticket
                        </button>
                    </div>
                </div>
            </section>
            <?php echo Form::closeForm(); ?>
        </div>

        <div class="col-lg-4">
            <div class="sd-tips">
                <div class="sd-tips__header">
                    <i class="bi bi-lightbulb sd-tips__icon"></i>
                    <h2 class="sd-tips__title">Ticket Tips</h2>
                </div>

                <div class="sd-tips__body">
                    <p class="sd-tips__intro">
                        Providing clear and complete information helps our team resolve your issue faster.
                    </p>

                    <ul class="sd-tips__list">
                        <li>
                            <span class="sd-tips__check"><i class="bi bi-folder2"></i></span>
                            <span>Choose the right category</span>
                        </li>

                        <li>
                            <span class="sd-tips__check"><i class="bi bi-check-square"></i></span>
                            <span>Provide a clear subject</span>
                        </li>

                        <li>
                            <span class="sd-tips__check"><i class="bi bi-pencil-square"></i></span>
                            <span>Add detailed description</span>
                        </li>

                        <li>
                            <span class="sd-tips__check"><i class="bi bi-cloud-arrow-up"></i></span>
                            <span>Attach relevant files</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
