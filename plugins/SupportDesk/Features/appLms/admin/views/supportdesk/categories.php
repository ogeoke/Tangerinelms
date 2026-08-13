<?php
$breadcrumbs = [
        ['label' => 'Support Desk', 'url' => 'index.php?r=alms/supportdesk/show'],
        ['label' => 'Categories']
];
echo getContentHeader('Support Desk', $breadcrumbs);
?>
<div class="">
    <div class="box">
        <div class="box-header">
            <h3 class="mt-3 mb-4 fw-bold primary-color">Manage Categories</h3>
            <div class="float-end ms-auto">
                <button type="button" class="forma-button ms-auto" data-bs-toggle="modal"
                        data-bs-target="#categoryModal" data-catid="" data-catname="" data-sla="" data-priority=""
                        data-title="Add New Category"><i class="fa fa-plus me-2 fs-14"></i>Create new
                </button>
            </div>
        </div>
        <div class="dtable-responsive">
            <table class="table table-hover display support-categories-table" id="support-categories-table"
                   width="100%">
                <thead>
                <tr>
                    <th>S/No</th>
                    <th>Category Name</th>
                    <th>SLA (hours)</th>
                    <th>Priority</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php
                foreach ($categories as $indx => $category) {
                    echo '<tr>
                            <td>' . $indx + 1 . '</td>
                            <td>' . $category['category_name'] . '</td>
                            <td>' . $category['sla'] . ' hours</td>
                            <td><span class="pe-2 priority priority-' . strtolower($category['priority']) . '">' . ucfirst($category['priority']) . '</span></td>
                            <td>
                               <div class="d-flex">
                                    <a href="#" class="action-btns1 edit-category" data-bs-toggle="modal" data-bs-target="#categoryModal" data-catid="' . $category['id'] . '" data-catname="' . $category['category_name'] . '" data-sla="' . $category['sla'] . '" data-priority="' . $category['priority'] . '" data-title="Edit Category">
                                        <i class="fa fa-edit primary-color" title="Edit" aria-label="Edit"></i>
                                    </a>'
                            . Form::openForm('delete_category_form', 'index.php?r=alms/supportdesk/delcategory', false, false, "multipart/form-data", 'style="display: inline-block;"')
                            . '<input type="hidden" name="category_id" value="' . $category['id'] . '"/>
                                                <a href="javascript:void(0)" class="action-btns1 delete-category" onclick="deleteCategory(this);">
                                                    <i class="fa fa-trash text-danger" title="Delete" aria-label="Delete"></i>
                                                </a>'
                            . Form::closeForm()
                            . '
                                </div>
                            </td>
                            </tr>';
                }
                ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="categoryModal" tabindex="-1" role="dialog" aria-labelledby="categoryModalTitle"
         aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
        <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
            <div class="modal-content">
                <div class="modal-header primary-bg secondary-text">
                    <h3 class="modal-title text-center" id="categoryModalTitle">Add New Category</h3>
                </div>
                <?php echo Form::openForm('create_category_form', 'index.php?r=alms/supportdesk/savecategory')
                        . Form::openElementSpace(); ?>
                <div class="modal-body">
                    <input type="hidden" name="category_id" id="icategory_id" value=""/>
                    <div class="form-group">
                        <label for="category_name">Category Name</label>
                        <input type="text" class="form-control" name="category_name" id="icategory_name" value=""
                               required>
                    </div>
                    <div class="row">
                        <div class="form-group col">
                            <label for="sla">SLA (Hours)</label>
                            <input type="text" class="form-control number" id="isla" name="sla" value="">
                        </div>
                        <div class="form-group col">
                            <label for="priority">Priority</label>
                            <select class="form-select" name="priority" id="ipriority">
                                <option value="">Select Priority</option>
                                <?php
                                $priorities = ['Low', 'Medium', 'High', 'Urgent'];
                                foreach ($priorities as $priority) {
                                    echo "<option value=\"{$priority}\">{$priority}</option>";
                                }
                                ?>
                            </select>
                        </div>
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
    <div class="nofloat">&nbsp;</div>
</div>
