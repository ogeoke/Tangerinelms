<?php
$breadcrumbs = [
        ['label' => 'Support Desk', 'url' => 'index.php?r=alms/supportdesk/show'],
        ['label' => 'Create New Ticket']
];
echo getContentHeader('Support Desk', $breadcrumbs);
?>
<div class="">
    <div class="box">
        <div class="box-header">
            <h3 class="mt-3 mb-4 fw-bold primary-color">New Ticket</h3>
        </div>
        <div class="box-body">
            <div class="row">
                <div class="col-lg-12">
                    <?php echo Form::openForm('create_ticket_form', 'index.php?r=alms/supportdesk/saveticket', false, false, "multipart/form-data") ?>
                    <div class="form-group d-flex flex-column">
                        <label for="category_id">Category <span class="text-danger fs-12">*</span></label>
                        <select class="form-select" name="category_id" id="category_id" required>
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
                    <div class="form-group d-flex flex-column">
                        <label for="subject">Subject <span class="text-danger fs-12">*</span></label>
                        <input type="text" id="subject" name="subject" class="form-control" placeholder="Subject"
                               required/>
                    </div>
                    <div class="form-group d-flex flex-column">
                        <?php
                        echo Form::getTextarea('Description <span class="text-danger fs-12">*</span>', 'description', 'description', '', false, '', '');
                        ?>
                    </div>
                    <div class="form-group d-flex flex-column">
                        <label for="priority">Priority</label>
                        <select class="form-select" name="priority" id="priority">
                            <option value="">Select Priority</option>
                            <?php
                            $priorities = ['Low', 'Medium', 'High', 'Urgent'];
                            foreach ($priorities as $priority) {
                                echo "<option value=\"{$priority}\">{$priority}</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <?php if (!empty($canRequestForOthers)): ?>
                        <div class="form-group d-flex flex-column">
                            <label for="requested_by">Requested By</label>
                            <select class="form-select" name="requested_by" id="requested_by">
                                <option value="">Myself</option>
                                <?php foreach ($requestedByUsers as $user): ?>
                                    <option value="<?php echo (int)$user['idst']; ?>">
                                        <?php echo htmlspecialchars(trim($user['firstname'] . ' ' . $user['lastname']) . ' (' . $user['userid'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Choose the person the ticket is being raised for.</small>
                        </div>
                    <?php endif; ?>
                    <div class="form-group d-flex flex-column" id="file-upload-container">
                        <label for="attachment">Attachments <small class="text-danger">(only jpeg, jpg, png and pdf
                                files are allowed)</small></label>
                        <div class="d-flex align-items-center mb-2">
                            <input type="file" class="form-control ticket-attachment" id="attachment"
                                   name="attachment[]" accept=".jpeg,.jpg,.png,.pdf">
                        </div>
                        <div id="file-list" class="mt-2"></div>
                        <button type="button" class="forma-button forma-button-v1 mt-2 w-p100" id="add-attachment-btn">
                            Add More
                            Attachment
                        </button>
                    </div>
                    <div class="form-group mt-2">
                        <?php
                        echo Form::getButton('save', 'save', 'Create Ticket', 'forma-button px-5 py-3 w-p100');
                        ?>
                    </div>
                    <?php echo Form::closeForm(); ?>
                </div>
            </div>
        </div>
    </div>
</div>
