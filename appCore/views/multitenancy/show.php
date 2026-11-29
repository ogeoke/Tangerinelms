<div class="content-header">
</div>
<div class="row">

    <!--Background color!-->
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">Package Management</h3>
                        <h6 class="box-subtitle text-muted">Manage your subscription packages</h6>
                    </div>
                    <div class="col-auto">
                        <a href="index.php?r=adm/multitenancy/create_package" class="forma-button" title="Create New Package">
                            <i data-lucide="plus"></i> Create New Package
                        </a>
                        <button type="button" class="forma-button" data-bs-toggle="modal" data-bs-target="#courseLibraryModal" title="Manage Course Library">
                            <i data-lucide="book-open"></i> Course Library
                        </button>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <table class="table table-striped m-0">
                    <thead>
                    <tr style="background-color: #f0f0f0;">
                        <th>Name</th>
                        <th>Monthly Price</th>
                        <th>Annual Discount(%)</th>
                        <th>Users Limit</th>
                        <th>Admin Limit</th>
                        <th>Course Limit</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($packages as $package): ?>
                        <tr>
                            <td><?php echo $package['name']; ?></td>
                            <td>
                                <?php
                                if ($package['hide_price'] || empty($package['monthly_price'])) {
                                    echo '-';
                                } else {
                                        echo $model->formatCurrency($package['monthly_price']);
                                }
                                ?>
                            </td>
                            <td><?php echo empty($package['annual_discount']) ? '-' : number_format($package['annual_discount'], 2); ?></td>
                            <td><?php echo $package['active_users_limit'] == -1 ? 'Unlimited' : (int)$package['active_users_limit']; ?></td>
                            <td><?php echo $package['admin_accounts_limit'] == -1 ? 'Unlimited' : (int)$package['admin_accounts_limit']; ?></td>
                            <td><?php echo $package['course_limit'] == -1 ? 'Unlimited' : (int)$package['course_limit']; ?></td>
                            <td>
                                <?php echo $package['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'; ?>
                            </td>
                            <td>
                                <a href="index.php?r=adm/multitenancy/edit_package&id=<?php echo $package['id']; ?>" class="btn-sm forma-button"><i data-lucide="pencil"></i> Edit</a>

                                <?php if (!$package['is_trial']): ?>
                                    <a href="index.php?r=adm/multitenancy/delete_package&id=<?php echo $package['id']; ?>" class="forma-button__action forma-delete btn-sm" onclick="return confirm('Delete this package?')"><i data-lucide="trash-2"></i> Delete</a>
                                <?php endif; ?>

                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>


    </div>

</div>

<!-- Course Library Modal -->
<div class="modal fade" id="courseLibraryModal" tabindex="-1" aria-labelledby="courseLibraryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded">
            <div class="modal-header">
                <h5 class="modal-title primary-color fw-bold" id="courseLibraryModalLabel">
                    Course Library
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <?php
                echo Form::openForm('course_library_form', 'index.php?r=adm/multitenancy/save_course_library', false, false);
            ?>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="courseLibraryPrice" class="form-label fw-semibold">Price</label>

                        <input type="number" class="form-control" id="courseLibraryPrice" name="price" min="0" step="0.01"
                               value="<?= htmlspecialchars($courseLibrary['price'] ?? '0') ?>"  required>
                    </div>

                    <div class="mb-3">
                        <label for="courseLibraryCourseCount" class="form-label fw-semibold">
                            Number of Courses
                        </label>
                        <input type="number" class="form-control" id="courseLibraryCourseCount" name="course_count" min="0"
                               value="<?= htmlspecialchars($courseLibrary['course_count'] ?? '1000') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="courseLibraryDescription" class="form-label fw-semibold">
                            Description
                        </label>
                        <textarea class="form-control" id="courseLibraryDescription" name="description" rows="5" 
                                    maxlength="500"><?= htmlspecialchars($courseLibrary['description'] ?? '') ?></textarea>
                    </div>

                    <div class="form-check">
                        <input type="hidden" name="active" value="0">
                        <input type="checkbox" class="form-check-input" id="courseLibraryActive" name="active" value="1"
                            <?= !empty($courseLibrary['active']) ? 'checked' : '' ?>>

                        <label class="form-check-label" for="courseLibraryActive">
                            Active
                        </label>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="forma-button__action forma-delete" data-bs-dismiss="modal"> Cancel </button>
                    <button type="submit" class="forma-button">
                        <i data-lucide="save" class="me-1"></i>  Save
                    </button>
                </div>
            <?php echo Form::closeForm(); ?>
        </div>
    </div>
</div>