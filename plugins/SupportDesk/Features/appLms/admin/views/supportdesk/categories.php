<?php
$breadcrumbs = [
        ['label' => 'Support Desk', 'url' => 'index.php?r=alms/supportdesk/show'],
        ['label' => 'Categories']
];
echo getContentHeader('Support Desk', $breadcrumbs);
?>
<div class="supportdesk-dashboard supportdesk-categories">
    <section class="supportdesk-ticket-list" aria-labelledby="categories-heading">
        <header class="supportdesk-ticket-list__header supportdesk-categories__header">
            <h2 id="categories-heading"><i data-lucide="layout-grid" aria-hidden="true"></i> Manage Categories</h2>
            <button type="button" class="sd-btn sd-btn--primary sd-btn--sm" data-bs-toggle="modal"
                    data-bs-target="#categoryModal" data-catid="" data-catname="" data-sla="" data-priority=""
                    data-title="Add New Category"><i class="bi bi-plus-lg"></i> Create New Category
            </button>
        </header>
        <div class="supportdesk-table-wrap">
            <table class="table support-table support-categories-table" id="support-categories-table" width="100%">
                <thead>
                <tr>
                    <th>Category Name</th>
                    <th>SLA (hours)</th>
                    <th>Priority</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php
                foreach ($categories as $category) {
                    $catPriority = strtolower($category['priority']);
                    $catName = htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td class="sd-rt-cell sd-rt-cell--subject">
                            <span class="sd-rt-subject"><?php echo $catName; ?></span>
                        </td>
                        <td class="sd-rt-cell sd-rt-cell--activity">
                            <span class="sd-rt-activity"><i data-lucide="clock" aria-hidden="true"></i> <?php echo htmlspecialchars($category['sla']); ?> hours</span>
                        </td>
                        <td class="sd-rt-cell sd-rt-cell--ticket">
                            <span class="sd-rt-priority sd-rt-priority--<?php echo $catPriority; ?>"><?php echo htmlspecialchars(ucfirst($category['priority'])); ?></span>
                        </td>
                        <td class="sd-rt-cell sd-rt-cell--actions">
                            <div class="sd-rt-actions">
                                <a href="#" class="sd-rt-action sd-rt-action--edit edit-category" data-bs-toggle="modal"
                                   data-bs-target="#categoryModal"
                                   data-catid="<?php echo (int)$category['id']; ?>" data-catname="<?php echo $catName; ?>"
                                   data-sla="<?php echo htmlspecialchars($category['sla'], ENT_QUOTES, 'UTF-8'); ?>"
                                   data-priority="<?php echo htmlspecialchars($category['priority'], ENT_QUOTES, 'UTF-8'); ?>"
                                   data-title="Edit Category">
                                    <i data-lucide="pencil" title="Edit" aria-label="Edit"></i>
                                </a>
                                <?php echo Form::openForm('delete_category_form', 'index.php?r=alms/supportdesk/delcategory', false, false, "multipart/form-data"); ?>
                                    <input type="hidden" name="category_id" value="<?php echo (int)$category['id']; ?>"/>
                                    <a href="javascript:void(0)" class="sd-rt-action sd-rt-action--delete delete-category" onclick="deleteCategory(this);">
                                        <i data-lucide="trash-2" title="Delete" aria-label="Delete"></i>
                                    </a>
                                <?php echo Form::closeForm(); ?>
                            </div>
                        </td>
                    </tr>
                    <?php
                }
                ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- ==================== CATEGORY MODAL ==================== -->
    <div class="modal fade" id="categoryModal" tabindex="-1" role="dialog" aria-labelledby="categoryModalTitle"
         aria-hidden="true" style="background: hsla(0, 0%, 90%, 0.584);">
        <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
            <div class="modal-content">
                <div class="modal-header primary-bg secondary-text">
                    <h3 class="modal-title" id="categoryModalTitle">Add New Category</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <?php echo Form::openForm('create_category_form', 'index.php?r=alms/supportdesk/savecategory')
                        . Form::openElementSpace(); ?>
                <div class="modal-body">
                    <input type="hidden" name="category_id" id="icategory_id" value=""/>
                    <div class="sd-cat-field">
                        <label for="category_name" class="sd-field-label">Category Name <span class="required">*</span></label>
                        <input type="text" class="sd-control" name="category_name" id="icategory_name" value="" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <div class="sd-cat-field">
                                <label for="sla" class="sd-field-label">SLA (Hours)</label>
                                <input type="text" class="sd-control number" id="isla" name="sla" value="">
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="sd-cat-field">
                                <label for="priority" class="sd-field-label">Priority</label>
                                <select class="sd-control sd-select" name="priority" id="ipriority">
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
                </div>
                <div class="modal-footer">
                    <button type="submit" id="saveButton" class="sd-btn sd-btn--primary">Save changes</button>
                    <button type="button" class="sd-btn sd-btn--ghost" data-bs-dismiss="modal">Close</button>
                    <div id="loading_div" class="dialog_loading_msg hidden"><span style="float:left;">Processing please wait ...</span>
                    </div>
                </div>
                <?php echo Form::closeElementSpace() . Form::CloseForm(); ?>
            </div>
        </div>
    </div>
    <div class="nofloat">&nbsp;</div>
</div>
