<?php
$breadcrumbs = [
        ['label' => 'Support Desk', 'url' => 'index.php?r=alms/supportdesk/show'],
        ['label' => 'Settings']
];
echo getContentHeader('Support Desk', $breadcrumbs);
?>
<div class="">
    <?php include __DIR__ . '/_tabs.php'; ?>
    <div class="box">
        <div class="box-header">
            <h3 class="mt-3 mb-4 fw-bold primary-color">Manage Support Emails</h3>
            <div class="float-end ms-auto">
                <button type="button" class="forma-button ms-auto" data-bs-toggle="modal"
                        data-bs-target="#supportEmailModal" data-id="" data-email=""
                        data-title="Add New Support Email"><i class="fa fa-plus me-2 fs-14"></i>Create new
                </button>
            </div>
        </div>
        <div class="dtable-responsive">
            <table class="table table-hover display support-categories-table" id="support-categories-table"
                   width="100%">
                <thead>
                <tr>
                    <th>S/No</th>
                    <th>Email</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php
                foreach ($supportEmails as $indx => $supportEmail) {
                    $rowData = '<tr>
                            <td>' . $indx + 1 . '</td>
                            <td>' . $supportEmail['email'] . '</td>
                            <td>
                               <div class="d-flex">';
                    if ($supportEmail['email'] !== 'info@zercomsystems.com') {
                        $rowData .= '<a href="#" class="action-btns1 edit-category" data-bs-toggle="modal" data-bs-target="#supportEmailModal" data-id="' . $supportEmail['id'] . '" data-email="' . $supportEmail['email'] . '" data-title="Edit Support Email">
                                                        <i class="fa fa-edit primary-color" title="Edit" aria-label="Edit"></i>
                                                    </a>'
                                . Form::openForm('delete_email_form', 'index.php?r=alms/supportdesk/delemail', false, false, "multipart/form-data", 'style="display: inline-block;"')
                                . '<input type="hidden" name="email_id" value="' . $supportEmail['id'] . '"/>
                                                    <a href="javascript:void(0)" class="action-btns1 delete-category" onclick="deleteEmail(this);">
                                                        <i class="fa fa-trash text-danger" title="Delete" aria-label="Delete"></i>
                                                    </a>'
                                . Form::closeForm();
                    }
                    $rowData .= '</div>
                            </td>
                            </tr>';

                    echo $rowData;
                }
                ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="supportEmailModal" tabindex="-1" role="dialog"
         aria-labelledby="supportEmailModalTitle" aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
        <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
            <div class="modal-content">
                <div class="modal-header primary-bg secondary-text">
                    <h3 class="modal-title text-center" id="supportEmailModalTitle">Add New Support Email</h3>
                </div>
                <?php echo Form::openForm('create_support_email_form', 'index.php?r=alms/supportdesk/savesupportemail')
                        . Form::openElementSpace(); ?>
                <div class="modal-body">
                    <input type="hidden" name="email_id" id="iemail_id" value=""/>
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="text" class="form-control" name="email" id="iemail" value="" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" id="saveButton" class="forma-button">Save changes</button>
                    <button type="button" class="forma-button forma-button-v1" data-bs-dismiss="modal">Close
                    </button>
                    <div id="loading_div" class="dialog_loading_msg hidden"><span style="float:left;">Processing please wait ...</span>
                    </div>
                </div>
                <?php echo Form::closeElementSpace() . Form::CloseForm(); ?>
            </div>
        </div>
    </div>
</div>
