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
                                <?php echo $package['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-danger">Inactive</span>'; ?>
                            </td>
                            <td>
                                <a href="index.php?r=adm/multitenancy/edit_package&id=<?php echo $package['id']; ?>" class="btn-sm forma-button"><i data-lucide="pencil"></i> Edit</a>

                                <?php if (!$package['is_trial']): ?>
                                    <a href="index.php?r=adm/multitenancy/delete_package&id=<?php echo $package['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this package?')"><i data-lucide="trash-2"></i> Delete</a>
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