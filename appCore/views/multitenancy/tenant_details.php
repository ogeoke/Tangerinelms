<div class="content-header">
</div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="border-0 primary-color">Tenant Details</h3>
                    </div>
                    <div class="col-auto">
                        <a href="index.php?r=adm/multitenancy/tenants" class="forma-button forma-button-v1">
                            <i data-lucide="chevron-left"></i> Back to List
                        </a>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <div class="row">
                    <div class="col-md-6">
                        <h4>Basic Information</h4>
                        <table class="table table-bordered">
                            <tr>
                                <th>Tenant Name</th>
                                <td><?php echo htmlentities($tenant['title']); ?></td>
                            </tr>
                            <tr>
                                <th>Tenant ID</th>
                                <td><?php echo $tenant['orgId']; ?></td>
                            </tr>
                            <tr>
                                <th>Organization Code</th>
                                <td><?php echo htmlentities($tenant['orgCode']); ?></td>
                            </tr>
                            <tr>
                                <th>Domain</th>
                                <td>
                                    <a href="<?php echo $tenant['tenant_url']; ?>" target="_blank">
                                        <?php echo htmlentities($tenant['domain']).' ('.$tenant['tenant_url'].')'; ?>
                                    </a>
                                </td>
                            </tr>
                            <tr>
                                <th>Total Users</th>
                                <td><?php echo isset($tenant['user_count']) ? $tenant['user_count'] : 'N/A'; ?></td>
                            </tr>
                            <tr>
                                <th>Last Activity</th>
                                <td>
                                    <?php if (!empty($tenant['last_activity'])): ?>
                                        <?php echo Format::date($tenant['last_activity'], 'datetime'); ?>
                                    <?php else: ?>
                                        Never
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <th>Created At</th>
                                <td><?php echo Format::date($tenant['created_at'], 'datetime'); ?></td>
                            </tr>
                        </table>
                    </div>

                    <div class="col-md-6">
                        <h4>Admin User</h4>
                        <?php if (isset($tenant['admin_user'])): ?>
                            <table class="table table-bordered">
                                <tr>
                                    <th>User ID</th>
                                    <td><?php echo $tenant['admin_user']['idst']; ?></td>
                                </tr>
                                <tr>
                                    <th>Username</th>
                                    <td><?php echo htmlentities($tenant['admin_user']['username']); ?></td>
                                </tr>
                                <tr>
                                    <th>Name</th>
                                    <td><?php echo htmlentities($tenant['admin_user']['firstname'] . ' ' . $tenant['admin_user']['lastname']); ?></td>
                                </tr>
                                <tr>
                                    <th>Email</th>
                                    <td><?php echo htmlentities($tenant['admin_user']['email']); ?></td>
                                </tr>
                            </table>
                        <?php else: ?>
                            <div class="alert alert-danger">No admin user found</div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="row mt-4">
                    <div class="col-md-6">
                        <h4>Subscription Information</h4>
                        <?php if (isset($tenant['subscription'])): ?>
                            <table class="table table-bordered">
                                <tr>
                                    <th>Package Name</th>
                                    <td><?php echo htmlentities($tenant['subscription']['package_name']); ?>
                                        <?php if ($tenant['subscription']['min_users'] !== null && $tenant['subscription']['max_users'] !== null): ?>
                                            <span class="badge bg-warning ms-2">
                                                <?php echo (int)$tenant['subscription']['min_users']; ?> - <?php echo (int)$tenant['subscription']['max_users']; ?> users
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Status</th>
                                    <td>
                                        <span class="badge badge-<?php echo $tenant['subscription']['status'] === 'active' ? 'success' : 'warning'; ?>">
                                            <?php echo ucfirst($tenant['subscription']['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Start Date</th>
                                    <td><?php echo Format::date($tenant['subscription']['start_date'], 'datetime'); ?></td>
                                </tr>
                                <tr>
                                    <th>End Date</th>
                                    <td>
                                        <?php if (!empty($tenant['subscription']['end_date'])): ?>
                                            <?php echo Format::date($tenant['subscription']['end_date'], 'datetime'); ?>
                                            <?php if ($tenant['subscription']['end_date'] < date('Y-m-d H:i:s')): ?>
                                                <span class="badge badge-danger ml-2">Expired</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            N/A
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </table>
                        <?php else: ?>
                            <div class="alert alert-danger">No active subscription found</div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                        <h4>Course Information</h4>
                        <?php if (isset($tenant['catalogue'])): ?>
                            <table class="table table-bordered">
                                <tr>
                                    <th>Total Courses</th>
                                    <td><?php echo (int)$tenant['total_courses']; ?></td>
                                </tr>
                                <tr>
                                    <th>Catalogue ID</th>
                                    <td><?php echo $tenant['catalogue']['idCatalogue']; ?></td>
                                </tr>
                                <tr>
                                    <th>Catalogue Name</th>
                                    <td><?php echo htmlentities($tenant['catalogue']['name']); ?></td>
                                </tr>
                            </table>
                        <?php else: ?>
                            <div class="alert alert-danger">No catalogue found</div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="row mt-4">
                    <div class="col-12">
                        <h4>Tenant Plugin Access</h4>
                        <form method="post" action="index.php?r=adm/multitenancy/save_tenant_extra_plugins">
                            <input type="hidden" name="orgId" value="<?php echo (int)$tenant['orgId']; ?>">
                            <input type="hidden" name="authentic_request" value="<?php echo \Util::getSignature(); ?>">

                            <div class="row">
                                <?php foreach (($availablePlugins ?? []) as $pluginKey => $pluginLabel): ?>
                                    <?php
                                    $isPackagePlugin = in_array($pluginKey, $tenantPackagePlugins ?? [], true);
                                    $isRequiredPlugin = in_array($pluginKey, $requiredPlugins ?? [], true);
                                    $isExtraPlugin = in_array($pluginKey, $tenantExtraPlugins ?? [], true);
                                    ?>
                                    <div class="col-md-6 col-lg-4 mb-3">
                                        <div class="form-check d-flex align-items-center p-2 border rounded bg-light">
                                            <input type="checkbox"
                                                   class="form-check-input filled-in"
                                                   id="extra_plugin_<?php echo htmlspecialchars($pluginKey, ENT_QUOTES); ?>"
                                                   name="extra_plugins[]"
                                                   value="<?php echo htmlspecialchars($pluginKey, ENT_QUOTES); ?>"
                                                <?php echo ($isExtraPlugin || $isPackagePlugin || $isRequiredPlugin) ? 'checked' : ''; ?>
                                                <?php echo ($isPackagePlugin || $isRequiredPlugin) ? 'disabled' : ''; ?>>
                                            <label class="form-check-label ms-2 mb-0 flex-grow-1" for="extra_plugin_<?php echo htmlspecialchars($pluginKey, ENT_QUOTES); ?>">
                                                <span class="d-block fw-500"><?php echo htmlspecialchars($pluginLabel); ?></span>
                                                <small class="text-muted d-block">
                                                    <?php echo ($isPackagePlugin || $isRequiredPlugin) ? 'Included in package' : 'Add directly to this tenant'; ?>
                                                </small>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <button type="submit" class="forma-button forma-button-v1">
                                <i data-lucide="save"></i> Save Plugin Access
                            </button>
                        </form>
                    </div>
                </div>

                <div class="mt-4">
                    <form id="deleteTenantForm" method="post" action="index.php?r=adm/multitenancy/delete_tenant">
                        <input type="hidden" name="orgId" value="<?php echo $tenant['orgId']; ?>">
                        <input type="hidden" name="authentic_request" value="<?php echo \Util::getSignature(); ?>">
                        <button type="button" onclick="confirmDeleteTenant('<?php echo htmlentities($tenant['title'], ENT_QUOTES); ?>')"
                       class="btn btn-danger float-right">
                        <i data-lucide="trash-2"></i> Delete Tenant
                    </button>
                    </form>
                </div>
            </div>


        </div>

    </div>
</div>
<script>
    function confirmDeleteTenant(tenantName) {
        Swal.fire({
            title: 'Delete Tenant?',
            html: `<div class="text-left">
               <p>You are about to permanently delete <strong>${tenantName}</strong> and all associated data.</p>
               <p>This includes:</p>
               <ul>
                 <li>All users (${<?php echo isset($tenant['user_count']) ? $tenant['user_count'] : 0; ?>} users will be deleted)</li>
                 <li>All courses and learning objects</li>
                 <li>All tenant settings</li>
                 <li>All subscriptions and billing information</li>
               </ul>
               <p class="text-danger"><strong>This action cannot be undone!</strong></p>
               </div>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'Cancel',
            focusCancel: true,
            reverseButtons: true,
            width: '600px',
            input: 'text',
            inputLabel: 'Type "DELETE" to confirm:',
            inputPlaceholder: 'DELETE',
            inputValidator: (value) => {
                if (value !== 'DELETE') {
                    return 'You must type DELETE to confirm';
                }
            }
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('deleteTenantForm').submit();
            }
        });
    }
</script>
