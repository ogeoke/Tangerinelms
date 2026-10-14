<div class="content-header">
    <input type="hidden" id="subscription_authentic_request" value="<?php echo \Util::getSignature(); ?>" />
</div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">Tenant Subscriptions</h3>
                        <h6 class="box-subtitle text-muted">View and edit active tenant subscriptions.
                        </h6>
                    </div>
                    <div class="col-auto">
                        <button class="forma-button" data-bs-toggle="modal" data-bs-target="#addSubscriptionModal" title="Add New Subscription">
                            <i data-lucide="plus"></i> Add Subscription
                        </button>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <!-- Search and Filter Section -->
                <div class="card mb-3" style="border: 1px solid #e0e0e0; background-color: #f9f9f9;">
                    <div class="card-body p-3">
                        <div class="row gy-3">
                            <div class="col-md-4">
                                <div class="input-group">
                                    <span class="input-group-text"><i data-lucide="search"></i></span>
                                    <input type="text" class="form-control" id="searchInput" placeholder="Search tenant or package...">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" id="statusFilter">
                                    <option value="">All Statuses</option>
                                    <option value="active">Active</option>
                                    <option value="pending">Pending</option>
                                    <option value="suspended">Suspended</option>
                                    <option value="canceled">Canceled</option>
                                    <option value="expired">Expired</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" id="billingCycleFilter">
                                    <option value="">All Billing Cycles</option>
                                    <option value="monthly">Monthly</option>
                                    <option value="yearly">Yearly</option>
                                    <option value="annual">Annual</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="forma-button forma-button-v1" id="clearFiltersBtn">
                                    <i data-lucide="x"></i> Clear Filters
                                </button>
                            </div>
                        </div>
                        <div class="row mt-2">
                            <div class="col-12">
                                <small class="text-muted">
                                    Showing <span id="filteredCount">0</span> of <span id="totalCount">0</span> subscriptions
                                </small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped m-0" id="subscriptionsTable">
                    <thead>
                    <tr style="background-color: #f0f0f0;">
                        <th>Tenant</th>
                        <th>Package</th>
                        <th>Billing Cycle</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Renewal Date</th>
                        <th>Status</th>
                            <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                        <?php
                        if (!empty($subscriptions)):
                            foreach ($subscriptions as $subscription):
                                $isTrial = !empty($subscription['is_trial']);
                                $statusClass = [
                                    'active' => 'success',
                                    'pending' => 'warning',
                                    'canceled' => 'secondary',
                                    'expired' => 'danger',
                                    'suspended' => 'danger'
                                ][$subscription['status']] ?? 'secondary';
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="ms-3">
                                                <p class="fw-bold mb-0"><?php echo $subscription['org_name']; ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="fw-bold"><?php echo $subscription['package_name']; ?></span>
                                        <?php if ($isTrial): ?>
                                            <span class="badge bg-warning ms-2">Trial (<?php echo (int)$subscription['trial_days_remaining']; ?> days left)</span>
                                        <?php elseif ($subscription['min_users'] !== null && $subscription['max_users'] !== null): ?>
                                            <span class="badge bg-warning ms-2">
                                                <?php echo (int)$subscription['min_users']; ?> - <?php echo (int)$subscription['max_users']; ?> users
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                    <span class="badge bg-<?php echo $subscription['billing_cycle'] == 'yearly' ? 'info' : 'primary'; ?>">
                                        <?php echo ucfirst($subscription['billing_cycle']); ?>
                                    </span>
                                        <?php if ($subscription['billing_cycle'] == 'yearly'): ?>
                                            <small class="text-muted d-block"><?php echo (float)$subscription['package_annual_discount']; ?>% discount</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $subscription['start_date_formatted']; ?></td>
                                    <td>
                                        <?php if (!empty($subscription['end_date'])): ?>
                                            <?php echo date('M j, Y', strtotime($subscription['end_date'])); ?>
                                        <?php else: ?>
                                            <span class="text-muted">None</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $subscription['renewal_date_formatted']; ?></td>
                                    <td>
                                    <span class="badge bg-<?php echo $statusClass; ?>">
                                        <?php echo ucfirst($subscription['status']); ?>
                                    </span>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <?php if ($subscription['status'] == 'active'): ?>
                                                <button class="btn btn-sm btn-warning"
                                                        onclick="changeSubscriptionStatus(<?php echo (int)$subscription['id']; ?>, 'suspended')"
                                                        title="Suspend">
                                                    <i data-lucide="pause"></i>
                                                </button>
                                            <?php elseif ($subscription['status'] == 'suspended'): ?>
                                                <button class="btn-sm forma-button"
                                                        onclick="changeSubscriptionStatus(<?php echo (int)$subscription['id']; ?>, 'active')"
                                                        title="Reactivate">
                                                    <i data-lucide="play"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php
                            endforeach;
                        else:
                            ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <div class="d-flex flex-column align-items-center">
                                        <i data-lucide="package-open" class="lucide-5x text-muted mb-2"></i>
                                        <p class="text-muted">No subscriptions found</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>


    </div>

</div>
</div>
<!-- Add Subscription Modal -->
<div class="modal fade" id="addSubscriptionModal" tabindex="-1" aria-labelledby="addSubscriptionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addSubscriptionModalLabel">Add New Subscription</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="addSubscriptionForm" method="post">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label for="tenantSelect" class="form-label">Tenant</label>
                                <select class="form-select" id="tenantSelect" name="tenant_id" required>
                                    <option value="">Select Tenant</option>
                                    <?php
                                    $tenants = $model->getAllTenants();
                                    foreach ($tenants as $tenant) {
                                        echo '<option value="' . $tenant['orgId'] . '">'
                                            . $tenant['title'] . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label for="packageSelect" class="form-label">Package</label>
                                <select class="form-select" id="packageSelect" name="package_id" required>
                                    <option value="">Select Package</option>
                                    <?php
                                    $packages = $model->getAllPackages();
                                    foreach ($packages as $package) {
                                        echo '<option value="' . $package['id'] . '">'
                                            . htmlspecialchars($package['name']) . ' - '
                                            . $model->formatCurrency($package['monthly_price']) . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label for="billingCycle" class="form-label">Billing Cycle</label>
                                <select class="form-select" id="billingCycle" name="billing_cycle" required>
                                    <option value="monthly">Monthly</option>
                                    <option value="yearly">Yearly (with discount)</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label for="startDate" class="form-label">Start Date</label>
                                <input type="date" class="form-control" id="startDate" name="start_date"
                                       value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-md btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn-md forma-button" id="saveSubscriptionBtn">Save Subscription</button>
            </div>
        </div>
    </div>
</div>

<script>
    // Search and Filter Functionality
    function applyFilters() {
        const searchTerm = document.getElementById('searchInput').value.toLowerCase();
        const statusFilter = document.getElementById('statusFilter').value.toLowerCase();
        const billingCycleFilter = document.getElementById('billingCycleFilter').value.toLowerCase();

        const tableBody = document.querySelector('#subscriptionsTable tbody');
        const rows = tableBody.querySelectorAll('tr');
        let visibleCount = 0;

        rows.forEach(row => {
            // Skip the "no subscriptions" message row
            if (row.querySelector('.d-flex.flex-column')) {
                return;
            }

            // Extract row data
            const tenantName = row.querySelector('td:nth-child(1)')?.textContent || '';
            const packageName = row.querySelector('td:nth-child(2)')?.textContent || '';
            const billingCycle = row.querySelector('td:nth-child(3)')?.textContent.toLowerCase() || '';
            const status = row.querySelector('td:nth-child(7)')?.textContent.toLowerCase() || '';

            // Apply search filter
            const matchesSearch = !searchTerm ||
                tenantName.toLowerCase().includes(searchTerm) ||
                packageName.toLowerCase().includes(searchTerm);

            // Apply status filter
            const matchesStatus = !statusFilter || status.includes(statusFilter.trim());

            // Apply billing cycle filter
            const matchesBillingCycle = !billingCycleFilter ||
                billingCycle.includes(billingCycleFilter.trim());

            // Show or hide row
            const isVisible = matchesSearch && matchesStatus && matchesBillingCycle;
            row.style.display = isVisible ? '' : 'none';

            if (isVisible) {
                visibleCount++;
            }
        });

        // Update counter
        const totalCount = rows.length;
        document.getElementById('filteredCount').textContent = visibleCount;
        document.getElementById('totalCount').textContent = totalCount;
    }

    function clearFilters() {
        document.getElementById('searchInput').value = '';
        document.getElementById('statusFilter').value = '';
        document.getElementById('billingCycleFilter').value = '';
        applyFilters();
    }

    function changeSubscriptionStatus(subscriptionId, newStatus) {
        confirmAction({
            title: 'Are you sure?',
            text: 'Are you sure you want to ' + newStatus + ' this subscription?',
            confirmText: 'Yes, ' + newStatus,
            onConfirm: function() {
                showLoadingModal('Processing please wait...');
                var formData = new FormData();
                formData.append('id', subscriptionId);
                formData.append('status', newStatus);
                formData.append('authentic_request', $("#subscription_authentic_request").val());

                $.ajax({
                    type: 'POST',
                    url: 'ajax.adm_server.php?r=adm/multitenancy/update_subscription_status',
                    data: formData,
                    cache: false,
                    contentType: false,
                    processData: false ,
                    success: function(data) {
                        var resp = JSON.parse(data);
                        if(resp.success){
                            LMSNotification.success(resp.message);
                            location.reload();
                        }
                        else{
                            LMSNotification.error(resp.message);
                        }
                        hideLoadingModal();
                    },
                    error: function(xhr, status, errorThrown) {
                        let message = 'An unexpected error occurred';

                        if (xhr.responseText) {
                            var response = JSON.parse(xhr.responseText);
                            message = response.message;
                        }
                        hideLoadingModal();
                        LMSNotification.error(message);
                    }
                });
            }
        });
    }

    $(document).ready(function () {
        // Initialize filter counter
        applyFilters();

        // Add filter event listeners
        document.getElementById('searchInput').addEventListener('keyup', applyFilters);
        document.getElementById('statusFilter').addEventListener('change', applyFilters);
        document.getElementById('billingCycleFilter').addEventListener('change', applyFilters);
        document.getElementById('clearFiltersBtn').addEventListener('click', clearFilters);

        $('#saveSubscriptionBtn').click(function () {
            const formData = $('#addSubscriptionForm').serialize() + '&authentic_request=' + encodeURIComponent($("#subscription_authentic_request").val());

            $.ajax({
                url: 'ajax.adm_server.php?r=adm/multitenancy/apply_subscription',
                type: 'POST',
                data: formData,
                dataType: 'json',
                beforeSend: function () {
                    $('#saveSubscriptionBtn').prop('disabled', true).html('<i data-lucide="loader-circle" class="lucide-spin"></i> Saving...');
                    if (window.lucide) window.lucide.createIcons({root: document.getElementById('saveSubscriptionBtn')});
                },
                success: function (response) {
                    if (response.success) {
                        $('#addSubscriptionModal').modal('hide');
                        LMSNotification.success('Subscription created successfully');
                        // Reinitialize filters after reload
                        setTimeout(() => {
                            clearFilters();
                            applyFilters();
                            location.reload();
                        }, 1000);
                    } else {
                        LMSNotification.error(response.message || 'Error creating subscription');
                    }
                },
                error: function (xhr) {
                    LMSNotification.error('Request failed: ' + xhr.statusText);
                },
                complete: function () {
                    $('#saveSubscriptionBtn').prop('disabled', false).html('Save Subscription');
                }
            });
        });
    });
</script>
