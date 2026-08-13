<?php
    $uploadDir = FormaLms\lib\Get::abs_path('') . str_replace('\\', '/', _folder_files_ . '/' . _folder_files_app_ . '/tickets/' . $ticket['ticket_id'] . '/');
?>
<?php
echo getContentHeader('Ticket View', [
    ['label' => 'Support Desk', 'url' => 'index.php?r=alms/supportdesk/show'],
    ['label' => 'Ticket View (#' . $ticket['ticket_id'] . ')']
]);
?>

<div class="std_block">
    <div class="app-card_shadow">
        <div class="d-flex justify-content-between align-items-center">
            <h3 class="mt-3 mb-4 fw-bold primary-color"><?php echo $ticket['subject']; ?></h3>
            <div class="float-end ms-auto">
                <a href="index.php?r=alms/supportdesk/show" class="forma-button forma-button-v1 btn-sm ms-auto"><i
                        class="fa fa-undo me-2 fs-14"></i>Back</a>
            </div>
        </div>
        <div class="row">
            <div class="col-md-5">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="mt-3 mb-2 fw-bold primary-color">Ticket Information</h5>
                </div>
                <div class="card-body pt-2 px-0 pb-0">
                    <div class="table-responsive tr-lastchild">
                        <table class="table mb-0 table-information">
                            <tbody>
                            <tr>
                                <td class="w-25">
                                    <span>Ticket ID</span>
                                </td>
                                <td>:</td>
                                <td>
                                    <span class="fw-bold">#<?php echo $ticket['ticket_id']; ?></span>
                                </td>
                            </tr>
                            <tr>
                                <td class="w-25">
                                    <span>Created By</span>
                                </td>
                                <td>:</td>
                                <td>
                                    <span class="fw-bold"><?php echo ucwords($ticket['ticket_owner']); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <td class="w-25">
                                    <span>Requested By</span>
                                </td>
                                <td>:</td>
                                <td>
                                    <span class="fw-bold"><?php echo !empty($ticket['requested_by_name']) ? ucwords($ticket['requested_by_name']) : ucwords($ticket['ticket_owner']); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <td class="w-25">
                                    <span>Category</span>
                                </td>
                                <td>:</td>
                                <td>
                                    <span class="fw-bold"><?php echo $ticket['category_name']; ?></span>
                                    <?php
                                        if(isSpecialUser()){
                                            echo '<a href="#" class="action-btns1" data-bs-toggle="modal" data-bs-target="#changeCategoryModal">
                                                <i class="fa fa-pencil fs-3 ms-2 primary-color" title="Change Category" aria-label="Change Category"></i>
                                            </a>';
                                        }
                                    ?>
                                </td>
                            </tr>
                            <tr>
                                <td class="w-25">
                                    <span>Priority</span>
                                </td>
                                <td>:</td>
                                <td>
                                    <?php echo $ticket['priorityLabel'];
                                        if(isSpecialUser()){
                                            echo '<a href="#" class="action-btns1" data-bs-toggle="modal" data-bs-target="#changePriorityModal">
                                                    <i class="fa fa-pencil fs-3 ms-2 primary-color" title="Change Priority" aria-label="Change Priority"></i>
                                                </a>';
                                        }
                                    ?>
                                </td>
                            </tr>
                            <tr>
                                <td class="w-25">
                                    <span>Opened Date</span>
                                </td>
                                <td>:</td>
                                <td>
                                    <span
                                        class="fw-bold"><?php echo date('d M, Y', strtotime($ticket['created_at'])); ?></span>
                                </td>
                            </tr>
                            <?php
                                if(!empty($ticket['due_date'])){
                                    echo '
                                        <tr>
                                            <td class="w-25">
                                                <span>Due Date</span>
                                            </td>
                                            <td>:</td>
                                            <td>
                                                <span class="fw-bold">' . date('d M, Y h:i:s A', strtotime($ticket['due_date'])) . '</span>
                                            </td>
                                        </tr>';
                                }
                            ?>
                            <tr>
                                <td class="w-25">
                                    <span>Last Reply</span>
                                </td>
                                <td>:</td>
                                <td>
                                    <span
                                        class="fw-bold"><?php echo !empty($ticket['last_reply']) ? date('d M, Y h:i:s A', strtotime($ticket['last_reply'])) : '-'; ?></span>
                                </td>
                            </tr>
                            <tr>
                                <td class="w-25">
                                    <span>Last Updated By</span>
                                </td>
                                <td>:</td>
                                <td>
                                    <span
                                        class="fw-bold"><?php echo !empty($ticket['last_updated_by_name']) ? $ticket['last_updated_by_name'] : '-'; ?></span>
                                </td>
                            </tr>
                            <tr>
                                <td class="w-25">
                                    <span>Status</span>
                                </td>
                                <td>:</td>
                                <td>
                                    <?php echo $ticket['statusLabel']; ?>
                                </td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="my-5">
                        <?php
                        if($ticket['status'] == 'Closed'){
                            echo Form::openForm('reopen_ticket_form', 'index.php?r=alms/supportdesk/updateticket', false, false, "multipart/form-data", 'style="display: inline-block;"')
                            . '<input type="hidden" name="action" value="reopen_ticket"/>
                            <input type="hidden" name="ticket_id" value="' . $ticket['ticket_id'] . '"/>
                            <button type="submit" class="forma-button btn-sm ms-auto me-2"
                                    onclick="return confirm(\'Are you sure you want to Re-open this ticket?\');"><i
                                    class="fa fa-check me-2 fs-14"></i>Re-open Ticket
                            </button>'
                            . Form::closeForm();
                        }
                        else{
                            echo Form::openForm('close_ticket_form', 'index.php?r=alms/supportdesk/updateticket', false, false, "multipart/form-data", 'style="display: inline-block;"')
                            . '<input type="hidden" name="action" value="close_ticket"/>
                            <input type="hidden" name="ticket_id" value="' . $ticket['ticket_id'] . '"/>
                            <button type="submit" class="forma-button btn-sm ms-auto me-2"
                                    onclick="return confirm(\'Are you sure you want to close this ticket?\');"><i
                                    class="fa fa-check me-2 fs-14"></i>Close Ticket
                            </button>'
                            . Form::closeForm();
                        }

                        $current_time = time();
                        $ticket_creation_time = strtotime($ticket['created_at']);
                        $time_difference = $current_time - $ticket_creation_time;

                        if (empty($ticket['responses']) && $time_difference < 3600) {
                            echo Form::openForm('delete_ticket_form', 'index.php?r=alms/supportdesk/deleteticket', false, false, "multipart/form-data", 'style="display: inline-block;"')
                            . '<input type="hidden" name="ticket_id" value="' . $ticket['ticket_id'] . '"/>
                            <button type="submit" class="forma-button__action forma-delete ms-auto me-2"
                                    onclick="return confirm(\'Are you sure you want to delete this ticket?\');"><i
                                    class="fa fa-trash me-2 fs-14"></i>Delete Ticket
                            </button>'
                            . Form::closeForm();
                        }
                        ?>
                        <a href="index.php?r=alms/supportdesk/createticket"
                           class="forma-button forma-button-v1 btn-sm ms-auto"><i
                                class="fa fa-paper-plane-o me-2 fs-14"></i>Create Ticket</a>
                    </div>
                </div>
            </div>
            <div class="col-md-7">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="mt-3 mb-2 fw-bold primary-color">Description</h5>
                </div>
                <div class="readmores pt-2 px-6 mx-1">
                    <div>
                        <span><?php echo $ticket['description']; ?></span>
                    </div>
                </div>
                <?php
                    if(!empty($ticket['attachments'])){
                        echo '<div class="attachment-group">';

                        foreach($ticket['attachments'] as $indx => $attachment){
                            $file_parts = explode('.', $attachment);
                            $f_ext = (count($file_parts) > 1) ? $file_parts[1] : 'unknown';
                            echo '<a href="' . $uploadDir . $attachment . '" download="' . $attachment . '"  class="forma-button forma-button-v1 btn-sm rounded-pill py-1">
                                        <i class="fa fa-download"></i>
                                        <span>File-' . $indx + 1 . '.' . $f_ext . '</span>
                                    </a>';
                        }
                        echo '</div>';
                    }
                ?>
            </div>
        </div>
    </div>
    <?php
        if($ticket['status'] == 'Closed'){
            echo Form::openForm('reopen_ticket_form2', 'index.php?r=alms/supportdesk/updateticket', false, false, "multipart/form-data")
                . '<input type="hidden" name="action" value="reopen_ticket"/>
                <input type="hidden" name="ticket_id" value="' . $ticket['ticket_id'] . '"/>
                <div class="alert alert-warning my-3">
                    <div class="ps-0 pe-0 pb-0">
                        <div class="">
                            <strong>This ticket is closed.</strong>
                            <span class=""> Do you want to reopen it?</span>
                            <button type="submit" class="forma-button btn-sm ms-auto me-2"
                                    onclick="return confirm(\'Are you sure you want to Re-open this ticket?\');"><i
                                    class="fa fa-check me-2 fs-14"></i>Re-Open
                            </button>
                        </div>
                    </div>
                </div>'
            . Form::closeForm();
        }else{?>
    <div class="panel panel-default app-card_shadow my-3" style="padding: 0 !important;">
        <div class="panel-heading">
            <div class="panel-title" style="color:var(--color-primary);">
                <a data-toggle="collapse" href="#reply-ticket">
                    <div class="d-flex justify-content-between align-items-center">
                        <h4 class="fw-bold primary-color">Reply Ticket</h4>
                        <div class="float-end ms-auto">
                            <i class="fa fa-plus"></i>
                        </div>
                    </div>
                </a>
            </div>
            <div class="pull right">
                <a href="#" data-perform="panel-collapse">

                </a>
            </div>
        </div>
        <div id="reply-ticket" class="panel-collapse collapse">
            <div class="panel-body">
                <div class="row">
                    <div class="col-md-7">
                        <?php echo Form::openForm('reply_ticket_form', 'index.php?r=alms/supportdesk/replyticket&id=' . $ticket['ticket_id'], false, false, "multipart/form-data") ?>
                        <input type="hidden" name="ticket_id" value="<?php echo $ticket['ticket_id']; ?>"/>
                        <div class="form-group d-flex flex-column">
                            <?php
                            echo Form::getTextarea('Description', 'description', 'description', '', false, '', '');
                            ?>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <label for="status">Status <span class="text-danger fs-12">*</span></label>
                            <select class="form-select" name="status" id="status" required>
                                <?php
                                $statuses = ['In Progress', 'Resolved', 'Closed'];
                                foreach ($statuses as $status) {
                                    $selected = ($ticket['status'] == $status ? 'selected' : '');
                                    echo "<option value=\"{$status}\" {$selected}>{$status}</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="form-group d-flex flex-column">
                            <label for="attachment">Attachments <small class="text-danger">(only jpeg, jpg, png and pdf files are allowed)</small></label>
                            <div id="file-upload-container" class="sd-attachments">
                                <div class="sd-dropzone" id="sd-dropzone" role="button" tabindex="0"
                                     aria-label="Upload attachments. Drag and drop files here or click to browse.">
                                    <input type="file" class="ticket-attachment" id="attachment"
                                           name="attachment[]" accept=".jpeg,.jpg,.png,.pdf" multiple/>
                                    <span class="sd-dropzone__icon"><i class="bi bi-cloud-upload"></i></span>
                                    <p class="sd-dropzone__title"><strong>Drag and drop files here or click to browse</strong></p>
                                    <p class="sd-dropzone__meta">Allowed: JPG, JPEG, PNG and PDF &nbsp;&middot;&nbsp; Maximum size: 5MB each</p>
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
                        <div class="form-group mt-2">
                            <?php
                            echo Form::getButton('save', 'save', 'Reply Ticket', 'forma-button');
                            ?>
                        </div>
                        <?php echo Form::closeForm(); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php }
    if(!empty($ticket['responses'])) { ?>
        <div class="app-card_shadow">
        <div class="d-flex justify-content-between align-items-center">
            <h4 class="mt-3 mb-0 fw-bold primary-color">Conversations</h4>
        </div>
        <hr class="mt-3 mb-4"/>

        <div class="ticket-conversation-container">
            <?php foreach($ticket['responses'] as $response){ ?>
                <div class="list-item d-flex">
                    <div class="user-pic-parent">
                        <img class="user-pic" src="<?php echo getUserProfilePicture($response['user_id']); ?>"
                             alt="">
                    </div>
                    <!-- /.user-pic-parent -->
                    <div class="px-3">
                        <p class="mt-1 mb-0 fw-bold"><?php echo $response['responder_name'];?><span class="label label-<?php echo ($response['user_type'] == 'User' ? 'warning' : 'primary'); ?> usertype rounded-pill px-3 ms-2"><?php echo $response['user_type']; ?></span></p>
                        <p class="reply-date text-muted small mb-1"><?php echo date('d-m-Y h:i:s A', strtotime($response['created_at'])); ?></p>
                        <p class="ticket-message">
                            <?php echo $response['response'];?>
                        </p>
                        <?php
                            if(!empty($response['attachments'])){
                                echo '<div class="attachment-group">';

                                foreach($response['attachments'] as $indx => $attachment){
                                    $file_parts = explode('.', $attachment);
                                    $f_ext = (count($file_parts) > 1) ? $file_parts[1] : 'unknown';
                                    echo '<a href="' . $uploadDir . $attachment . '" download="' . $attachment . '"  class="forma-button forma-button-v1 btn-sm rounded-pill py-1">
                                                <i class="fa fa-download"></i>
                                                <span>File-' . $indx + 1 . '.' . $f_ext . '</span>
                                            </a>';
                                }
                                echo '</div>';
                            }
                        ?>

                    </div>
                </div>
            <?php }?>
        </div>
    </div>
    <?php }?>
</div>

<?php if(isSpecialUser()){?>
<div class="modal fade" id="changeCategoryModal" tabindex="-1" role="dialog" aria-labelledby="changeCategoryModalTitle" aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
    <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
        <div class="modal-content">
            <div class="modal-header primary-bg secondary-text">
            <h3 class="modal-title text-center" id="changeCategoryModalTitle">Change Category</h3>
            </div>
            <?php echo Form::openForm('create_category_form', 'index.php?r=alms/supportdesk/updateticket')
                . Form::openElementSpace(); ?>
                <div class="modal-body">
                    <input type="hidden" name="action" value="change_category"/>
                    <input type="hidden" name="ticket_id" id="iticket_id" value="<?php echo $ticket['ticket_id']; ?>"/>
                    <div class="form-group">
                        <label for="category_id">Select Category</label>
                        <select class="form-select" name="category_id" id="category_id" required>
                            <option value="">Select Category</option>
                            <?php
                            if (!empty($categories)) {
                                foreach ($categories as $category) {
                                    $selected = $ticket['category_id'] == $category['id'] ? 'selected' : '';
                                    echo "<option value=\"{$category['id']}\" {$selected}>{$category['category_name']}</option>";
                                }
                            }
                            ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" id="saveButton" class="forma-button">Save changes</button>
                    <button type="button" class="forma-button__action forma-delete" data-bs-dismiss="modal">Close</button>
                </div>
            <?php  echo Form::closeElementSpace() . Form::CloseForm(); ?>
        </div>
    </div>
</div>

<div class="modal fade" id="changePriorityModal" tabindex="-1" role="dialog" aria-labelledby="changePriorityModalTitle" aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
    <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
        <div class="modal-content">
            <div class="modal-header primary-bg secondary-text">
            <h3 class="modal-title text-center" id="changePriorityModalTitle">Change Priority</h3>
            </div>
            <?php echo Form::openForm('create_category_form', 'index.php?r=alms/supportdesk/updateticket')
                . Form::openElementSpace(); ?>
                <div class="modal-body">
                    <input type="hidden" name="action" value="change_priority"/>
                    <input type="hidden" name="ticket_id" id="iticket_id" value="<?php echo $ticket['ticket_id']; ?>"/>
                    <div class="form-group">
                        <label for="priority">Select Priority</label>
                        <select class="form-select" name="priority" id="priority" required>
                            <option value="">Select Priority</option>
                            <?php
                                $priorities = ['Low', 'Medium', 'High', 'Urgent'];
                    foreach ($priorities as $priority) {
                        $selected = $ticket['priority'] == $priority ? 'selected' : '';
                        echo "<option value=\"{$priority}\" {$selected}>{$priority}</option>";
                    }
                            ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" id="saveButton" class="forma-button">Save changes</button>
                    <button type="button" class="forma-button__action forma-delete" data-bs-dismiss="modal">Close</button>
                </div>
            <?php  echo Form::closeElementSpace() . Form::CloseForm(); ?>
        </div>
    </div>
</div>
<?php }?>
