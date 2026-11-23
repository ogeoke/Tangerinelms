<div class="content-header">
    <input type="hidden" id="tenants_authentic_request" value="<?php echo \Util::getSignature(); ?>" />
</div>
<?php if (!isset($tenants) || !is_array($tenants)) { $tenants = []; } ?>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">All Tenants</h3>
                        <h6 class="box-subtitle text-muted">View and manage all tenants here.
                        </h6>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <div class="table-responsive">
                    <table class="table table-striped m-0" id="tenantsTable">
                        <thead>
                        <tr style="background-color: #f0f0f0;">
                            <th>Tenant ID</th>
                            <th>Company</th>
                            <th>Domain</th>
                            <th>Organization Code</th>
                            <th>Package</th>
                            <th>Total Users</th>
                            <th>Created</th>
                            <th>Last Activity</th>
                            <th>Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach (($tenants ?? []) as $tenant): ?>
                                <tr id="tenant-row-<?php echo $tenant['orgId']; ?>">
                                <td><?php echo $tenant['orgId']; ?></td>
                                <td><?php echo htmlentities(UsermanagementAdm::displayName($tenant['title'])); ?></td>
                                <td>
                                    <a href="<?php echo $tenant['tenant_url']; ?>" target="_blank">
                                        <?php echo htmlentities($tenant['domain']); ?>
                                    </a>
                                </td>
                                <td><?php echo $tenant['orgCode']; ?></td>
                                <td>
                                    <?php
                                        if (!empty($tenant['is_unmanaged'])) {
                                            echo '<span class="badge bg-success">Unmanaged</span>';
                                        } else {
                                            echo !empty($tenant['package_name']) ? htmlentities($tenant['package_name']) : 'No active subscription';
                                        }
                                    ?>
                                </td>
                                <td><?php echo $tenant['user_count']; ?></td>
                                <td><?php echo Format::date($tenant['created_at'], 'datetime'); ?></td>
                                <td>
                                    <?php echo $tenant['last_activity'] ? Format::date($tenant['last_activity'], 'datetime') : 'Never'; ?>
                                </td>
                                <td>
                                    <a href="index.php?r=adm/multitenancy/details&orgId=<?php echo $tenant['orgId']; ?>"
                                       class="btn-sm forma-button">
                                        <i data-lucide="eye"></i>
                                    </a>
                                        <button onclick="confirmDeleteTenant(<?php echo $tenant['orgId']; ?>, '<?php echo htmlentities($tenant['title']); ?>')"
                                                class="btn btn-sm btn-danger">
                                        <i data-lucide="trash-2"></i>
                                        </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>


        </div>

    </div>
</div>
<script>
    function confirmDeleteTenant(orgId, tenantName) {
        Swal.fire({
            title: 'Delete Tenant?',
            html: `<div class="text-left">
               <p>You are about to permanently delete <strong>${tenantName}</strong> and all associated data.</p>
               <p>This includes:</p>
               <ul>
                 <li>All users and their data</li>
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
                deleteTenant(orgId, tenantName);
            }
        });
    }

    function deleteTenant(orgId, tenantName) {
        Swal.fire({
            title: 'Deleting Tenant',
            html: `Please wait while we delete <strong>${tenantName}</strong>...`,
            allowOutsideClick: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        const formData = new FormData();
        formData.append('orgId', orgId);
        formData.append('is_ajax', 1);
        formData.append('authentic_request', document.getElementById('tenants_authentic_request').value);

        fetch('index.php?r=adm/multitenancy/delete_tenant', {
            method: 'POST',
            body: formData
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById(`tenant-row-${orgId}`).remove();
                    Swal.fire({
                        title: 'Deleted!',
                        html: `Tenant <strong>${tenantName}</strong> has been deleted.`,
                        icon: 'success',
                        timer: 3000,
                        timerProgressBar: true,
                        customClass: {
                            confirmButton: 'forma-button'
                        },
                        buttonsStyling: false
                    });
                } else {
                    Swal.fire({
                        title: 'Error!',
                        text: data.message || 'Failed to delete tenant',
                        icon: 'error',
                        customClass: {
                            confirmButton: 'forma-button'
                        },
                        buttonsStyling: false
                    });
                }
            })
            .catch(error => {
                Swal.fire({
                    title: 'Error!',
                    text: 'An error occurred while deleting the tenant',
                    icon: 'error',
                    customClass: {
                        confirmButton: 'forma-button'
                    },
                    buttonsStyling: false
                });
            });
    }
</script>