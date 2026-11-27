<?php
include_once __DIR__ . '/_ui.php';
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$isEdit = isset($package['id']);
$currency = $e($settings['currency_icon'] ?? '₦');
$isUnlimited = static fn ($k) => isset($package[$k]) && $package[$k] == -1;
$limitValue = static fn ($k) => isset($package[$k]) && $package[$k] != -1 ? $e($package[$k]) : '';
$sel = static fn ($k, $v) => isset($package[$k]) && $package[$k] == $v ? ' selected' : '';
$formAction = $isEdit
    ? 'index.php?r=adm/multitenancy/update_package&id=' . $e($package['id'])
    : 'index.php?r=adm/multitenancy/save_package';
$features = isset($package['features']) ? (array) $package['features'] : [];
$plugins = isset($package['plugins']) ? (array) $package['plugins'] : [];
$requiredPlugins = method_exists($model, 'getRequiredPackagePlugins') ? $model->getRequiredPackagePlugins() : [];
$availablePlugins = $availablePlugins ?? $model->getAvailablePlugins($plugins);
$userRanges = isset($package['user_ranges']) && is_array($package['user_ranges']) ? $package['user_ranges'] : [];
?>
<style>
/* package form only; colours come from the --mt-* tokens */
.mt-pkg, .mt-pkg__body { display: grid; gap: 1.25rem; }
.mt-pkg-check { display: inline-flex; gap: .5rem; align-items: center; margin: .25rem 0 0; color: var(--mt-fg); font-size: var(--mt-sm); font-weight: 400; cursor: pointer; }
.mt-pkg-field-actions { margin-top: .5rem; }
.mt-pkg .mt-form-grid--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.mt-pkg-modal .modal-content { border: 1px solid var(--mt-border); border-radius: var(--mt-radius-lg); background: var(--mt-card); color: var(--mt-fg); }
.mt-pkg-modal .modal-title { font-size: 1rem; font-weight: 600; }
.mt-pkg-modal .mt-table td { padding: .5rem; }
.mt-pkg-modal .mt-table .mt-input { min-width: 7rem; }
@media (max-width: 1100px) { .mt-pkg .mt-form-grid--3 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 720px) { .mt-pkg .mt-form-grid--3 { grid-template-columns: 1fr; } }
</style>
<div class="content-header"></div>
<div class="mt">
    <?php echo getContentHeader($isEdit ? 'Edit package' : 'New package', [['label' => 'Subscriptions'], ['label' => 'Subscription Packages', 'url' => 'index.php?r=adm/multitenancy/packages'], ['label' => $isEdit ? 'Edit package' : 'New package']], $isEdit ? 'Update this subscription package.' : 'Set the pricing, limits and plugins for a new subscription package.', [
        ['label' => 'Back to packages', 'url' => 'index.php?r=adm/multitenancy/packages', 'class' => 'mt-btn', 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>'],
    ]); ?>

    <?php echo Form::openForm('package_form', $formAction, 'std_form mt-pkg', false, 'multipart/form-data', '', 'mt-pkg__body'); ?>
    <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?php echo $e($package['id']); ?>">
    <?php endif; ?>
    <input type="hidden" id="user-ranges-saved" name="user_ranges_saved" value="0">

    <section class="mt-card" aria-labelledby="pkg-basics">
        <h2 id="pkg-basics"><i data-lucide="package" aria-hidden="true"></i>Basics</h2>
        <div class="mt-form-grid">
            <div class="mt-field">
                <label for="name">Package name</label>
                <input type="text" class="mt-input" id="name" name="name" value="<?php echo $e($package['name'] ?? ''); ?>" placeholder="Package name" required>
            </div>
            <div class="mt-field">
                <label for="label">Label</label>
                <input type="text" class="mt-input" id="label" name="label" value="<?php echo $e($package['label'] ?? ''); ?>" placeholder="Label">
            </div>
            <div class="mt-field" style="grid-column: 1 / -1">
                <label for="description">Description</label>
                <input type="text" class="mt-input" id="description" name="description" value="<?php echo $e($package['description'] ?? ''); ?>" placeholder="Package description...">
            </div>
        </div>
        <div class="mt-form-grid mt-form-grid--3" style="margin-top:1rem">
            <div class="mt-field">
                <label for="is_active">Status</label>
                <select class="mt-input" id="is_active" name="is_active">
                    <option value="1"<?php echo isset($package['is_active']) && $package['is_active'] ? ' selected' : ''; ?>>Active</option>
                    <option value="0"<?php echo !isset($package['is_active']) || !$package['is_active'] ? ' selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <div class="mt-field">
                <label for="call_to_action">Call to action</label>
                <select class="mt-input" id="call_to_action" name="call_to_action">
                    <option value="free_trial"<?php echo $sel('call_to_action', 'free_trial'); ?>>Free Trial</option>
                    <option value="contact_sales"<?php echo $sel('call_to_action', 'contact_sales'); ?>>Contact Sales</option>
                </select>
            </div>
            <div class="mt-field">
                <label for="support_level">Support level</label>
                <select class="mt-input" id="support_level" name="support_level" aria-describedby="support_level_hint">
                    <option value="basic"<?php echo $sel('support_level', 'basic'); ?>>Basic</option>
                    <option value="priority"<?php echo $sel('support_level', 'priority'); ?>>Priority</option>
                    <option value="dedicated"<?php echo $sel('support_level', 'dedicated'); ?>>Dedicated</option>
                </select>
                <p class="mt-hint" id="support_level_hint">Support included with this package. Basic is the default.</p>
            </div>
        </div>
    </section>

    <section class="mt-card" aria-labelledby="pkg-pricing">
        <h2 id="pkg-pricing"><i data-lucide="wallet" aria-hidden="true"></i>Pricing &amp; trial</h2>
        <div class="mt-form-grid">
            <div class="mt-field">
                <label for="monthly_price">Monthly price</label>
                <div class="mt-input-group">
                    <span class="mt-addon" aria-hidden="true"><?php echo $currency; ?></span>
                    <input type="number" class="mt-input" id="monthly_price" name="monthly_price" value="<?php echo $e($package['monthly_price'] ?? ''); ?>" placeholder="0.00" step="0.01" min="0">
                </div>
                <label class="mt-pkg-check" for="hide_price">
                    <input class="mt-switch" type="checkbox" id="hide_price" name="hide_price" value="1"<?php echo !empty($package['hide_price']) ? ' checked' : ''; ?>>
                    Hide price
                </label>
            </div>
            <div class="mt-field">
                <label for="annual_discount">Annual discount (%)</label>
                <div class="mt-input-group">
                    <span class="mt-addon" aria-hidden="true">%</span>
                    <input type="number" class="mt-input" id="annual_discount" name="annual_discount" value="<?php echo $e($package['annual_discount'] ?? ''); ?>" placeholder="50" min="0" max="100" aria-describedby="annual_discount_hint">
                </div>
                <p class="mt-hint" id="annual_discount_hint">Percentage off when a customer pays yearly. Leave empty for no discount.</p>
            </div>
            <div class="mt-field">
                <label for="is_trial">Trial package</label>
                <select class="mt-input" id="is_trial" name="is_trial" aria-describedby="is_trial_hint">
                    <option value="0"<?php echo isset($package['is_trial']) && !$package['is_trial'] ? ' selected' : ''; ?>>No</option>
                    <option value="1"<?php echo isset($package['is_trial']) && $package['is_trial'] ? ' selected' : ''; ?>>Yes</option>
                </select>
                <p class="mt-hint" id="is_trial_hint">Only one package can be the trial package.</p>
            </div>
            <div class="mt-field">
                <label for="trial_days">Trial duration (days)</label>
                <input type="number" class="mt-input" id="trial_days" name="trial_days" value="<?php echo $e($package['trial_days'] ?? '14'); ?>" min="1" max="365"<?php echo isset($package['is_trial']) && !$package['is_trial'] ? ' disabled' : ''; ?>>
            </div>
        </div>
    </section>

    <section class="mt-card" aria-labelledby="pkg-limits">
        <h2 id="pkg-limits"><i data-lucide="users" aria-hidden="true"></i>Limits &amp; user ranges</h2>
        <div class="mt-form-grid mt-form-grid--3">
            <div class="mt-field">
                <label for="active_users_limit">Active users limit</label>
                <input type="number" class="mt-input" id="active_users_limit" name="active_users_limit" value="<?php echo $limitValue('active_users_limit'); ?>" placeholder="0" min="0"<?php echo $isUnlimited('active_users_limit') ? ' disabled' : ''; ?>>
                <label class="mt-pkg-check" for="unlimited_active_users">
                    <input class="mt-switch unlimited-checkbox" type="checkbox" data-target="active_users_limit" id="unlimited_active_users" name="unlimited_active_users" value="1"<?php echo $isUnlimited('active_users_limit') ? ' checked' : ''; ?>>
                    Unlimited
                </label>
                <div class="mt-pkg-field-actions">
                    <button type="button" class="mt-btn mt-btn--sm" id="manage-user-pricing" data-bs-toggle="modal" data-bs-target="#userPricingModal">
                        <i data-lucide="layers" aria-hidden="true"></i>Manage user pricing
                    </button>
                </div>
            </div>
            <div class="mt-field">
                <label for="admin_accounts_limit">Admin accounts</label>
                <input type="number" class="mt-input" id="admin_accounts_limit" name="admin_accounts_limit" value="<?php echo $limitValue('admin_accounts_limit'); ?>" placeholder="0" min="0"<?php echo $isUnlimited('admin_accounts_limit') ? ' disabled' : ''; ?>>
                <label class="mt-pkg-check" for="unlimited_admin_accounts">
                    <input class="mt-switch unlimited-checkbox" type="checkbox" data-target="admin_accounts_limit" id="unlimited_admin_accounts" name="unlimited_admin_accounts" value="1"<?php echo $isUnlimited('admin_accounts_limit') ? ' checked' : ''; ?>>
                    Unlimited
                </label>
            </div>
            <div class="mt-field">
                <label for="course_limit">Course limit</label>
                <input type="number" class="mt-input" id="course_limit" name="course_limit" value="<?php echo $limitValue('course_limit'); ?>" placeholder="0" min="0"<?php echo $isUnlimited('course_limit') ? ' disabled' : ''; ?>>
                <label class="mt-pkg-check" for="unlimited_courses">
                    <input class="mt-switch unlimited-checkbox" type="checkbox" data-target="course_limit" id="unlimited_courses" name="unlimited_courses" value="1"<?php echo $isUnlimited('course_limit') ? ' checked' : ''; ?>>
                    Unlimited
                </label>
            </div>
        </div>
    </section>

    <section class="mt-card" aria-labelledby="pkg-features">
        <h2 id="pkg-features"><i data-lucide="list-checks" aria-hidden="true"></i>Features included</h2>
        <div class="mt-toggles">
            <?php foreach ($model::FEATURE_MAP as $key => $label): ?>
                <label class="mt-toggle" for="feature_<?= $e($key) ?>">
                    <span class="mt-toggle__text"><?= $e($label) ?></span>
                    <input type="checkbox" class="mt-switch" id="feature_<?= $e($key) ?>" name="features[]" value="<?= $e($key) ?>"<?php echo !empty($features[$key]) ? ' checked' : ''; ?>>
                </label>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="mt-card" aria-labelledby="pkg-plugins">
        <h2 id="pkg-plugins"><i data-lucide="puzzle" aria-hidden="true"></i>Plugins included</h2>
        <?php if (empty($availablePlugins)): ?>
            <p class="mt-empty">No plugins are available.</p>
        <?php else: ?>
            <div class="mt-toggles">
                <?php foreach ($availablePlugins as $key => $label): ?>
                    <?php $isRequiredPlugin = in_array($key, $requiredPlugins, true); ?>
                    <label class="mt-toggle" for="plugin_<?= $e($key) ?>">
                        <span class="mt-toggle__text"><?= $e($label) ?><?php if ($isRequiredPlugin): ?><small>Required</small><?php endif; ?></span>
                        <?php if ($isRequiredPlugin): ?>
                            <input type="hidden" name="plugins[]" value="<?= $e($key) ?>">
                        <?php endif; ?>
                        <input type="checkbox" class="mt-switch" id="plugin_<?= $e($key) ?>" name="plugins[]" value="<?= $e($key) ?>"<?php echo (in_array($key, $plugins) || $isRequiredPlugin) ? ' checked' : ''; ?><?php echo $isRequiredPlugin ? ' disabled' : ''; ?>>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="mt-form-actions">
        <a href="index.php?r=adm/multitenancy/packages" class="mt-btn">Cancel</a>
        <button type="submit" class="mt-btn mt-btn--primary"><i data-lucide="check" aria-hidden="true"></i><?php echo $isEdit ? 'Save changes' : 'Create package'; ?></button>
    </div>

    <div class="modal fade mt-pkg-modal" id="userPricingModal" tabindex="-1" aria-labelledby="userPricingModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="userPricingModalLabel">User pricing ranges</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mt-hint" style="margin-bottom:.75rem">Monthly price per range of active users. The maximum can't exceed the active users limit.</p>
                    <div class="mt-table-wrap">
                        <table class="mt-table">
                            <thead>
                                <tr>
                                    <th scope="col">Minimum users</th>
                                    <th scope="col">Maximum users</th>
                                    <th scope="col">Monthly price</th>
                                    <th scope="col" class="mt-col-actions"><span class="visually-hidden">Remove</span></th>
                                </tr>
                            </thead>
                            <tbody id="user-ranges-container">
                                <?php foreach ($userRanges as $index => $range): ?>
                                    <tr class="user-range-row">
                                        <td>
                                            <?php if (!empty($range['id'])): ?>
                                                <input type="hidden" form="package_form" name="user_ranges[<?= (int) $index ?>][id]" value="<?= (int) $range['id'] ?>">
                                            <?php endif; ?>
                                            <input type="number" form="package_form" class="mt-input" aria-label="Minimum users" name="user_ranges[<?= (int) $index ?>][min_users]" value="<?= $e($range['min_users']) ?>" min="1" required>
                                        </td>
                                        <td>
                                            <input type="number" form="package_form" class="mt-input" aria-label="Maximum users" name="user_ranges[<?= (int) $index ?>][max_users]" value="<?= $e($range['max_users']) ?>" min="1" required>
                                        </td>
                                        <td>
                                            <div class="mt-input-group">
                                                <span class="mt-addon" aria-hidden="true"><?= $currency ?></span>
                                                <input type="number" form="package_form" class="mt-input" aria-label="Monthly price" name="user_ranges[<?= (int) $index ?>][monthly_price]" value="<?= $e($range['monthly_price']) ?>" min="0" step="0.01" required>
                                            </div>
                                        </td>
                                        <td class="mt-col-actions">
                                            <button type="button" class="mt-icon-btn mt-icon-btn--danger remove-user-range" aria-label="Remove range" data-has-active-subscription="<?= !empty($range['has_active_subscription']) ? '1' : '0' ?>">
                                                <i data-lucide="trash-2" aria-hidden="true"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="mt-btn mt-btn--sm" id="add-user-range" style="margin-top:.75rem" data-currency="<?= $currency ?>"><i data-lucide="plus" aria-hidden="true"></i>Add user range</button>
                </div>
                <div class="modal-footer">
                    <button type="button" class="mt-btn" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="mt-btn mt-btn--primary" id="save-user-ranges">Save ranges</button>
                </div>
            </div>
        </div>
    </div>
    <?php echo Form::closeForm(); ?>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.unlimited-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const targetInput = document.querySelector(`[name="${this.dataset.target}"]`);
                if (this.checked) {
                    targetInput.value = '-1';
                    targetInput.disabled = true;
                } else {
                    targetInput.value = '';
                    targetInput.disabled = false;
                }
                if (this.id === 'unlimited_active_users') {
                    const manageUserPricingButton  = document.getElementById('manage-user-pricing');

                    if (manageUserPricingButton ) {
                        manageUserPricingButton .disabled = this.checked;
                    }
                }
            });

            if (checkbox.checked) {
                checkbox.dispatchEvent(new Event('change'));
            }
        });

        const isTrialSelect = document.getElementById('is_trial');
        const trialDaysInput = document.getElementById('trial_days');

        if (isTrialSelect && trialDaysInput) {
            toggleTrialDays();
            isTrialSelect.addEventListener('change', toggleTrialDays);

            function toggleTrialDays() {
                if (isTrialSelect.value === '1') {
                    trialDaysInput.disabled = false;
                    if (!trialDaysInput.value) {
                        trialDaysInput.value = '14';
                    }
                } else {
                    trialDaysInput.disabled = true;
                    trialDaysInput.value = '';
                }
            }
        }

        const container = document.getElementById('user-ranges-container');
        const addButton = document.getElementById('add-user-range');
        const saveRangesButton = document.getElementById('save-user-ranges');
        const savedRangesInput = document.getElementById('user-ranges-saved');
        const userPricingModal = document.getElementById('userPricingModal');
        const activeUsersInput = document.getElementById('active_users_limit');
        const unlimitedActiveUsers = document.getElementById('unlimited_active_users');

        if (container && addButton && saveRangesButton && userPricingModal) {
            let index = container.querySelectorAll('.user-range-row').length;
            let originalRanges = '';
            let rangesSaved = false;

            userPricingModal.addEventListener('show.bs.modal', function() {
                container.querySelectorAll('input').forEach(input => input.setAttribute('value', input.value));
                originalRanges = container.innerHTML;
                rangesSaved = false;
            });

            addButton.addEventListener('click', () => {
                const row = document.createElement('tr');
                row.className = 'user-range-row';
                row.innerHTML = `
                    <td><input type="number" form="package_form" class="mt-input" aria-label="Minimum users" name="user_ranges[${index}][min_users]" min="1" required></td>
                    <td><input type="number" form="package_form" class="mt-input" aria-label="Maximum users" name="user_ranges[${index}][max_users]" min="1" required></td>
                    <td>
                        <div class="mt-input-group">
                            <span class="mt-addon" aria-hidden="true"></span>
                            <input type="number" form="package_form" class="mt-input" aria-label="Monthly price" name="user_ranges[${index}][monthly_price]" min="0" step="0.01" required>
                        </div>
                    </td>
                    <td class="mt-col-actions">
                        <button type="button" class="mt-icon-btn mt-icon-btn--danger remove-user-range" aria-label="Remove range">
                            <i data-lucide="trash-2" aria-hidden="true"></i>
                        </button>
                    </td>
                `;
                row.querySelector('.mt-addon').textContent = addButton.dataset.currency || '';
                container.appendChild(row);

                if (window.lucide) lucide.createIcons({ root: container });
                row.querySelector('input').focus();
                index++;
            });

            container.addEventListener('click', e => {
                const button = e.target.closest('.remove-user-range');

                if (button) {
                    if (button.dataset.hasActiveSubscription === '1') {
                        Swal.fire({
                            target: userPricingModal,
                            icon: 'error',
                            title: 'Cannot Delete User Range',
                            text: 'This user range is used by an active subscription and cannot be deleted.'
                        });
                        return;
                    }
                    button.closest('.user-range-row').remove();
                }
            });

            saveRangesButton.addEventListener('click', function() {
                const activeUsersLimit = parseInt(activeUsersInput?.value || 0, 10);
                const isUnlimited = unlimitedActiveUsers?.checked;
                const ranges = container.querySelectorAll('.user-range-row');

                for (const row of ranges) {
                    const minInput = row.querySelector('[name*="[min_users]"]');
                    const maxInput = row.querySelector('[name*="[max_users]"]');
                    const minUsers = parseInt(minInput.value || 0, 10);
                    const maxUsers = parseInt(maxInput.value || 0, 10);

                    if (minUsers < 1) {
                        Swal.fire({
                            target: userPricingModal,
                            icon: 'error',
                            title: 'Invalid User Range',
                            text: 'Minimum Users must be at least 1.'
                        });
                        minInput.focus();
                        return;
                    }

                    if (maxUsers < minUsers) {
                        Swal.fire({
                            target: userPricingModal,
                            icon: 'error',
                            title: 'Invalid User Range',
                            text: 'Maximum Users cannot be less than Minimum Users.'
                        });
                        maxInput.focus();
                        return;
                    }

                    if (!isUnlimited && maxUsers > activeUsersLimit) {
                        Swal.fire({
                            target: userPricingModal,
                            icon: 'error',
                            title: 'Invalid User Range',
                            text: `Maximum Users (${maxUsers}) cannot exceed the Active Users Limit (${activeUsersLimit}).`
                        });
                        maxInput.focus();
                        return;
                    }
                }
                rangesSaved = true;
                savedRangesInput.value = '1';
                bootstrap.Modal.getInstance(userPricingModal).hide();
            });
            userPricingModal.addEventListener('hidden.bs.modal', function() {
                if (!rangesSaved) {
                    container.innerHTML = originalRanges;
                }
            });
        }
    });
</script>
