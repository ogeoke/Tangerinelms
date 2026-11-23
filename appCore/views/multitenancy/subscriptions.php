<?php
include_once __DIR__ . '/_ui.php';

$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
// the currency icon may be stored as an HTML entity: escape tags, keep entities
$currencyIcon = htmlspecialchars((string) (($model->getPaymentSettings() ?: [])['currency_icon'] ?? ''), ENT_QUOTES, 'UTF-8', false);
$money = static fn ($amount) => $currencyIcon . number_format((float) $amount, 2); // same output as $model->formatCurrency(), one settings query
$fmtDate = static fn ($d) => !empty($d) ? date('M j, Y', strtotime($d)) : '';

$subscriptions = $subscriptions ?? [];
$statusCounts = array_count_values(array_map(static fn ($s) => (string) ($s['status'] ?? ''), $subscriptions));
$stats = [
    ['label' => 'Total subscriptions', 'value' => count($subscriptions), 'icon' => 'layers'],
    ['label' => 'Active', 'value' => $statusCounts['active'] ?? 0, 'icon' => 'circle-check'],
    ['label' => 'Pending', 'value' => $statusCounts['pending'] ?? 0, 'icon' => 'clock'],
    ['label' => 'Suspended, canceled or expired', 'value' => ($statusCounts['suspended'] ?? 0) + ($statusCounts['canceled'] ?? 0) + ($statusCounts['expired'] ?? 0), 'icon' => 'circle-pause'],
];
$statusBadge = ['active' => 'mt-badge--success', 'pending' => 'mt-badge--warning', 'suspended' => 'mt-badge--danger', 'expired' => 'mt-badge--danger', 'canceled' => ''];
?>
<style>
/* page-specific: modal + filter controls, scoped to this page */
.mt-subs .mt-toolbar__filters { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
.mt-subs .mt-toolbar__filters select.mt-input { width: auto; min-width: 10rem; }
.mt-subs .mt-toolbar__count { width: 100%; margin: 0; color: var(--mt-muted-fg); font-size: var(--mt-xs); }
.mt-subs .modal-content { border: 1px solid var(--mt-border); border-radius: var(--mt-radius-lg); background: var(--mt-card); color: var(--mt-fg); }
.mt-subs .modal-header, .mt-subs .modal-footer { padding: 1rem 1.5rem; border-color: var(--mt-border); }
.mt-subs .modal-body { padding: 1.25rem 1.5rem; }
.mt-subs .modal-title { font-size: 1rem; font-weight: 600; }
.mt-subs #subscriptionsNoMatch { margin: 1rem 1.5rem; }
@media (max-width: 720px) { .mt-subs .mt-toolbar__filters, .mt-subs .mt-toolbar__filters select.mt-input { width: 100%; } }
</style>

<div class="mt mt-subs">
    <input type="hidden" id="subscription_authentic_request" value="<?php echo $e(\Util::getSignature()); ?>" />

    <header class="mt-page">
        <div class="mt-page__title">
            <h1>Tenant subscriptions</h1>
            <p>View and change the subscription each tenant is on.</p>
        </div>
        <div class="mt-page__actions">
            <button type="button" class="mt-btn mt-btn--primary" data-bs-toggle="modal" data-bs-target="#addSubscriptionModal">
                <i data-lucide="plus" aria-hidden="true"></i> Add subscription
            </button>
        </div>
    </header>

    <section class="mt-stats" aria-label="Subscription summary">
        <?php foreach ($stats as $stat): ?>
            <div class="mt-card mt-stat">
                <span class="mt-stat__icon"><i data-lucide="<?php echo $e($stat['icon']); ?>" aria-hidden="true"></i></span>
                <div>
                    <div class="mt-stat__label"><?php echo $e($stat['label']); ?></div>
                    <div class="mt-stat__value"><?php echo number_format((int) $stat['value']); ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="mt-card mt-card--flush" aria-label="Subscriptions">
        <?php if (!empty($subscriptions)): ?>
            <div class="mt-toolbar">
                <div class="mt-search">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <label for="searchInput" class="visually-hidden">Search tenant or package</label>
                    <input type="search" class="mt-input" id="searchInput" placeholder="Search tenant or package...">
                </div>
                <div class="mt-toolbar__filters">
                    <label for="statusFilter" class="visually-hidden">Status</label>
                    <select class="mt-input" id="statusFilter">
                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="pending">Pending</option>
                        <option value="suspended">Suspended</option>
                        <option value="canceled">Canceled</option>
                        <option value="expired">Expired</option>
                    </select>
                    <label for="billingCycleFilter" class="visually-hidden">Billing cycle</label>
                    <select class="mt-input" id="billingCycleFilter">
                        <option value="">All billing cycles</option>
                        <option value="monthly">Monthly</option>
                        <option value="yearly">Yearly</option>
                        <option value="annual">Annual</option>
                    </select>
                    <button type="button" class="mt-btn" id="clearFiltersBtn">
                        <i data-lucide="x" aria-hidden="true"></i> Clear filters
                    </button>
                </div>
                <p class="mt-toolbar__count" aria-live="polite">
                    Showing <span id="filteredCount">0</span> of <span id="totalCount">0</span> subscriptions
                </p>
            </div>
        <?php endif; ?>

        <div class="mt-table-wrap">
            <table class="mt-table" id="subscriptionsTable">
                <thead>
                <tr>
                    <th scope="col">Tenant</th>
                    <th scope="col">Package</th>
                    <th scope="col">Billing cycle</th>
                    <th scope="col">Status</th>
                    <th scope="col">Start date</th>
                    <th scope="col">End date</th>
                    <th scope="col">Renewal date</th>
                    <th scope="col" class="mt-num">Amount</th>
                    <th scope="col" class="mt-col-actions"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php if (!empty($subscriptions)): ?>
                    <?php foreach ($subscriptions as $subscription):
                        $status = (string) ($subscription['status'] ?? '');
                        $cycle = (string) ($subscription['billing_cycle'] ?? '');
                        $isTrial = !empty($subscription['is_trial']);
                        $endDate = $fmtDate($subscription['end_date'] ?? null);
                        $renewal = !empty($subscription['renewal_date']) ? ($subscription['renewal_date_formatted'] ?? '') : '';
                        $search = mb_strtolower(($subscription['org_name'] ?? '') . ' ' . ($subscription['orgCode'] ?? '') . ' ' . ($subscription['package_name'] ?? ''));
                        ?>
                        <tr data-subscription-row data-search="<?php echo $e($search); ?>" data-status="<?php echo $e($status); ?>" data-cycle="<?php echo $e($cycle); ?>">
                            <td>
                                <div class="mt-strong"><?php echo $e($subscription['org_name'] ?? ''); ?></div>
                                <?php if (!empty($subscription['orgCode'])): ?>
                                    <div class="mt-muted"><?php echo $e($subscription['orgCode']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="mt-strong"><?php echo $e($subscription['package_name'] ?? ''); ?></div>
                                <?php if ($isTrial): ?>
                                    <span class="mt-badge mt-badge--info">Trial, <?php echo (int) ($subscription['trial_days_remaining'] ?? 0); ?> days left</span>
                                <?php elseif (!empty($subscription['user_range'])): ?>
                                    <div class="mt-muted"><?php echo $e($subscription['user_range']); ?> users</div>
                                <?php endif; ?>
                            </td>
                            <td class="mt-nowrap">
                                <?php echo $e(ucfirst($cycle)); ?>
                                <?php if ($cycle === 'yearly'): ?>
                                    <div class="mt-muted"><?php echo $e((float) ($subscription['package_annual_discount'] ?? 0)); ?>% discount</div>
                                <?php endif; ?>
                            </td>
                            <td><span class="mt-badge <?php echo $statusBadge[$status] ?? ''; ?>"><?php echo $e(ucfirst($status)); ?></span></td>
                            <td class="mt-nowrap"><?php echo $e($subscription['start_date_formatted'] ?? ''); ?></td>
                            <td class="mt-nowrap"><?php echo $endDate !== '' ? $e($endDate) : '<span class="mt-muted">None</span>'; ?></td>
                            <td class="mt-nowrap"><?php echo $renewal !== '' ? $e($renewal) : '<span class="mt-muted">None</span>'; ?></td>
                            <td class="mt-num mt-nowrap"><?php echo $money($subscription['price_per_cycle'] ?? 0); ?></td>
                            <td class="mt-col-actions">
                                <div class="mt-actions">
                                    <?php if ($status === 'active'): ?>
                                        <button type="button" class="mt-icon-btn mt-icon-btn--danger js-sub-status"
                                                data-subscription-id="<?php echo (int) $subscription['id']; ?>" data-status="suspended"
                                                title="Suspend" aria-label="Suspend subscription for <?php echo $e($subscription['org_name'] ?? ''); ?>">
                                            <i data-lucide="pause" aria-hidden="true"></i>
                                        </button>
                                    <?php elseif ($status === 'suspended'): ?>
                                        <button type="button" class="mt-icon-btn js-sub-status"
                                                data-subscription-id="<?php echo (int) $subscription['id']; ?>" data-status="active"
                                                title="Reactivate" aria-label="Reactivate subscription for <?php echo $e($subscription['org_name'] ?? ''); ?>">
                                            <i data-lucide="play" aria-hidden="true"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9">
                            <div class="mt-empty mt-empty--lg">
                                <i data-lucide="package-open" aria-hidden="true"></i>
                                <span>No subscriptions yet. Add one to put a tenant on a package.</span>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <p class="mt-empty" id="subscriptionsNoMatch" hidden>No subscriptions match these filters.</p>
    </section>

    <!-- Add Subscription Modal -->
    <div class="modal fade" id="addSubscriptionModal" tabindex="-1" aria-labelledby="addSubscriptionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="addSubscriptionModalLabel">Add subscription</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="addSubscriptionForm" method="post" class="mt-form-grid">
                        <div class="mt-field">
                            <label for="tenantSelect">Tenant</label>
                            <select class="mt-input" id="tenantSelect" name="tenant_id" required>
                                <option value="">Select tenant</option>
                                <?php foreach ($model->getAllTenants() as $tenant): ?>
                                    <option value="<?php echo (int) $tenant['orgId']; ?>"><?php echo $e($tenant['title'] ?? ''); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mt-field">
                            <label for="packageSelect">Package</label>
                            <select class="mt-input" id="packageSelect" name="package_id" required>
                                <option value="">Select package</option>
                                <?php foreach ($model->getAllPackages() as $package): ?>
                                    <option value="<?php echo (int) $package['id']; ?>"><?php echo $e($package['name'] ?? ''); ?> - <?php echo $money($package['monthly_price'] ?? 0); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mt-field">
                            <label for="billingCycle">Billing cycle</label>
                            <select class="mt-input" id="billingCycle" name="billing_cycle" required>
                                <option value="monthly">Monthly</option>
                                <option value="yearly">Yearly (with discount)</option>
                            </select>
                        </div>
                        <div class="mt-field">
                            <label for="startDate">Start date</label>
                            <input type="date" class="mt-input" id="startDate" name="start_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="mt-btn" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="mt-btn mt-btn--primary" id="saveSubscriptionBtn">Save Subscription</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Search and Filter Functionality (client-side, reads each row's data-* attributes)
    function applyFilters() {
        const searchInput = document.getElementById('searchInput');
        if (!searchInput) return; // no subscriptions, no toolbar
        const searchTerm = searchInput.value.toLowerCase().trim();
        const statusFilter = document.getElementById('statusFilter').value.toLowerCase();
        const billingCycleFilter = document.getElementById('billingCycleFilter').value.toLowerCase();

        const rows = document.querySelectorAll('#subscriptionsTable tbody tr[data-subscription-row]');
        let visibleCount = 0;

        rows.forEach(row => {
            const isVisible = (!searchTerm || row.dataset.search.includes(searchTerm)) &&
                (!statusFilter || row.dataset.status === statusFilter) &&
                (!billingCycleFilter || row.dataset.cycle === billingCycleFilter);
            row.style.display = isVisible ? '' : 'none';
            if (isVisible) visibleCount++;
        });

        document.getElementById('filteredCount').textContent = visibleCount;
        document.getElementById('totalCount').textContent = rows.length;
        document.getElementById('subscriptionsNoMatch').hidden = visibleCount > 0 || rows.length === 0;
    }

    function clearFilters() {
        const searchInput = document.getElementById('searchInput');
        if (!searchInput) return;
        searchInput.value = '';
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
        if (window.lucide) window.lucide.createIcons();

        // Initialize filter counter
        applyFilters();

        // Add filter event listeners
        $('#searchInput').on('input', applyFilters);
        $('#statusFilter, #billingCycleFilter').on('change', applyFilters);
        $('#clearFiltersBtn').on('click', clearFilters);

        // Suspend / reactivate buttons carry their id and target status as data attributes
        $('#subscriptionsTable').on('click', '.js-sub-status', function () {
            changeSubscriptionStatus(parseInt(this.dataset.subscriptionId, 10), this.dataset.status);
        });

        $('#saveSubscriptionBtn').click(function () {
            const formData = $('#addSubscriptionForm').serialize() + '&authentic_request=' + encodeURIComponent($("#subscription_authentic_request").val());

            $.ajax({
                url: 'ajax.adm_server.php?r=adm/multitenancy/apply_subscription',
                type: 'POST',
                data: formData,
                dataType: 'json',
                beforeSend: function () {
                    $('#saveSubscriptionBtn').prop('disabled', true).html('<i data-lucide="loader-circle" class="lucide-spin" aria-hidden="true"></i> Saving...');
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
