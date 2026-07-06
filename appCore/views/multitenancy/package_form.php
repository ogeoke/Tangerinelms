<div class="content-header"></div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">
                            <?php echo isset($package['id']) ? 'Edit Subscription Package' : 'New Subscription Package'; ?>
                        </h3>
                        <h6 class="box-subtitle text-muted">
                            <?php echo isset($package['id']) ? 'Update existing package' : 'Add new subscription package'; ?>
                        </h6>
                    </div>
                    <div class="col-auto">
                        <a href="index.php?r=adm/multitenancy/packages" class="forma-button" title="Back to list">
                            <i class="fas fa-arrow-circle-left"></i> Back to List
                        </a>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <?php
                $formAction = isset($package['id']) ?
                    'index.php?r=adm/multitenancy/update_package&id='.$package['id'] :
                    'index.php?r=adm/multitenancy/save_package';
                echo Form::openForm('package_form', $formAction, false, false, "multipart/form-data")
                ?>
                <?php if (isset($package['id'])): ?>
                    <input type="hidden" name="id" value="<?php echo $package['id']; ?>">
                <?php endif; ?>

                    <div class="form-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="name">Package Name</label>
                                <input type="text" class="form-control" id="name" name="name"
                                       value="<?php echo isset($package['name']) ? htmlspecialchars($package['name']) : ''; ?>"
                                       placeholder="Package Name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="description">Description</label>
                                <input type="text" class="form-control" id="description" name="description"
                                       value="<?php echo isset($package['description']) ? htmlspecialchars($package['description']) : ''; ?>"
                                       placeholder="Package description...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="label">Label</label>
                                <input type="text" class="form-control" id="label" name="label"
                                       value="<?php echo isset($package['label']) ? htmlspecialchars($package['label']) : ''; ?>"
                                       placeholder="Label">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="monthly_price">Monthly Price</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><?php echo $settings['currency_icon'] ?? '₦'; ?></span>
                                    <input type="number" class="form-control" id="monthly_price" name="monthly_price"
                                           value="<?php echo isset($package['monthly_price']) ? htmlspecialchars($package['monthly_price']) : ''; ?>"
                                           placeholder="0.00" step="0.01" min="0">
                                        <div class="input-group-text">
                                        <input class="check filled-in mt-0" type="checkbox" id="hide_price" name="hide_price" value="1"
                                            <?php echo isset($package['hide_price']) && $package['hide_price'] ? 'checked' : ''; ?>>
                                            <label class="form-check-label ms-2 mb-0" for="hide_price">Hide Price</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="annual_discount">Annual Discount(%)</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="ti-cut"></i></span>
                                    <input type="number" class="form-control" id="annual_discount" name="annual_discount"
                                           value="<?php echo isset($package['annual_discount']) ? htmlspecialchars($package['annual_discount']) : ''; ?>"
                                           placeholder="50" min="0" max="100">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="active_users_limit">Active Users Limit</label>
                                    <div class="input-group">
                                    <input type="number" class="form-control" id="active_users_limit" name="active_users_limit"
                                           value="<?php echo isset($package['active_users_limit']) && $package['active_users_limit'] != -1 ? htmlspecialchars($package['active_users_limit']) : ''; ?>"
                                           placeholder="0" min="0" <?php echo isset($package['active_users_limit']) && $package['active_users_limit'] == -1 ? 'disabled' : ''; ?>>
                                        <div class="input-group-text">
                                        <input class="check filled-in mt-0 unlimited-checkbox" type="checkbox" data-target="active_users_limit"
                                               id="unlimited_active_users" name="unlimited_active_users" value="1"
                                            <?php echo isset($package['active_users_limit']) && $package['active_users_limit'] == -1 ? 'checked' : ''; ?>>
                                            <label class="form-check-label ms-2 mb-0" for="unlimited_active_users">Unlimited</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="admin_accounts_limit">Admin Accounts</label>
                                    <div class="input-group">
                                    <input type="number" class="form-control" id="admin_accounts_limit" name="admin_accounts_limit"
                                           value="<?php echo isset($package['admin_accounts_limit']) && $package['admin_accounts_limit'] != -1 ? htmlspecialchars($package['admin_accounts_limit']) : ''; ?>"
                                           placeholder="0" min="0" <?php echo isset($package['admin_accounts_limit']) && $package['admin_accounts_limit'] == -1 ? 'disabled' : ''; ?>>
                                        <div class="input-group-text">
                                        <input class="check filled-in mt-0 unlimited-checkbox" type="checkbox" data-target="admin_accounts_limit"
                                               id="unlimited_admin_accounts" name="unlimited_admin_accounts" value="1"
                                            <?php echo isset($package['admin_accounts_limit']) && $package['admin_accounts_limit'] == -1 ? 'checked' : ''; ?>>
                                            <label class="form-check-label ms-2 mb-0" for="unlimited_admin_accounts">Unlimited</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="course_limit">Course Limit</label>
                                    <div class="input-group">
                                    <input type="number" class="form-control" id="course_limit" name="course_limit"
                                           value="<?php echo isset($package['course_limit']) && $package['course_limit'] != -1 ? htmlspecialchars($package['course_limit']) : ''; ?>"
                                           placeholder="0" min="0" <?php echo isset($package['course_limit']) && $package['course_limit'] == -1 ? 'disabled' : ''; ?>>
                                        <div class="input-group-text">
                                        <input class="check filled-in mt-0 unlimited-checkbox" type="checkbox" data-target="course_limit"
                                               id="unlimited_courses" name="unlimited_courses" value="1"
                                            <?php echo isset($package['course_limit']) && $package['course_limit'] == -1 ? 'checked' : ''; ?>>
                                            <label class="form-check-label ms-2 mb-0" for="unlimited_courses">Unlimited</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="support_level">Support Level</label>
                                    <select class="form-control" id="support_level" name="support_level">
                                    <option value="basic" <?php echo isset($package['support_level']) && $package['support_level'] == 'basic' ? 'selected' : ''; ?>>Basic</option>
                                    <option value="priority" <?php echo isset($package['support_level']) && $package['support_level'] == 'priority' ? 'selected' : ''; ?>>Priority</option>
                                    <option value="dedicated" <?php echo isset($package['support_level']) && $package['support_level'] == 'dedicated' ? 'selected' : ''; ?>>Dedicated</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="call_to_action">Call to Action</label>
                                    <select class="form-control" id="call_to_action" name="call_to_action">
                                    <option value="free_trial" <?php echo isset($package['call_to_action']) && $package['call_to_action'] == 'free_trial' ? 'selected' : ''; ?>>Free Trial</option>
                                    <option value="contact_sales" <?php echo isset($package['call_to_action']) && $package['call_to_action'] == 'contact_sales' ? 'selected' : ''; ?>>Contact Sales</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="is_active">Status</label>
                                    <select class="form-control" id="is_active" name="is_active">
                                    <option value="1" <?php echo isset($package['is_active']) && $package['is_active'] ? 'selected' : ''; ?>>Active</option>
                                    <option value="0" <?php echo !isset($package['is_active']) || !$package['is_active'] ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="is_trial">Trial Package</label>
                                    <select class="form-control" id="is_trial" name="is_trial">
                                        <option value="0" <?php echo isset($package['is_trial']) && !$package['is_trial'] ? 'selected' : ''; ?>>No</option>
                                        <option value="1" <?php echo isset($package['is_trial']) && $package['is_trial'] ? 'selected' : ''; ?>>Yes</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label" for="trial_days">Trial Duration (Days)</label>
                                    <input type="number" class="form-control" id="trial_days" name="trial_days"
                                           value="<?php echo isset($package['trial_days']) ? htmlspecialchars($package['trial_days']) : '14'; ?>"
                                           min="1" max="365" <?php echo isset($package['is_trial']) && !$package['is_trial'] ? 'disabled' : ''; ?>>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <h4 class="box-title mt-40">Features</h4>
                                <div class="row">
                                <?php
                                $features = isset($package['features']) ? (array)$package['features'] : [];
                                foreach ($model::FEATURE_MAP as $key => $label):?>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check d-flex align-items-center">
                                            <input type="checkbox" class="check filled-in" id="feature_<?= $key ?>"
                                                   name="features[]" value="<?= $key ?>"
                                                <?php echo isset($features[$key]) && $features[$key] ? 'checked' : ''; ?>>
                                                <label class="form-check-label ms-2 mb-0" for="feature_<?= $key ?>"><?= $label ?> </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <h4 class="box-title mt-40">Plugins</h4>
                                <div class="row">
                                <?php
                                $plugins = isset($package['plugins']) ? (array)$package['plugins'] : [];
                                $requiredPlugins = method_exists($model, 'getRequiredPackagePlugins') ? $model->getRequiredPackagePlugins() : [];
                                $availablePlugins = $availablePlugins ?? $model->getAvailablePlugins($plugins);
                                foreach ($availablePlugins as $key => $label):?>
                                        <?php $isRequiredPlugin = in_array($key, $requiredPlugins, true); ?>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check d-flex align-items-center">
                                            <?php if ($isRequiredPlugin): ?>
                                                <input type="hidden" name="plugins[]" value="<?= $key ?>">
                                            <?php endif; ?>
                                            <input type="checkbox" class="check filled-in" id="plugin_<?= $key ?>"
                                                   name="plugins[]" value="<?= $key ?>"
                                                <?php echo (in_array($key, $plugins) || $isRequiredPlugin) ? 'checked' : ''; ?>
                                                <?php echo $isRequiredPlugin ? 'disabled' : ''; ?>>
                                                <label class="form-check-label ms-2 mb-0" for="plugin_<?= $key ?>"><?= $label ?> </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions mt-10">
                    <button type="submit" class="forma-button"><i class="fa fa-check"></i> <?php echo isset($package['id']) ? 'Update' : 'Save'; ?></button>
                        <a href="index.php?r=adm/multitenancy/packages" class="btn btn-danger">Cancel</a>
                    </div>
                <?php echo Form::closeForm(); ?>
            </div>
        </div>
    </div>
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
    });
</script>
