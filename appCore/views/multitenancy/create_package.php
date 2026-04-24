<div class="content-header"></div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">New Package</h3>
                        <h6 class="box-subtitle text-muted">Manage your subscription packages</h6>
                    </div>
                    <div class="col-auto">
                        <a href="index.php?r=adm/multitenancy/packages" class="forma-button" title="Create New Package">
                            <i class="fas fa-arrow-circle-left"></i> Back to List
                        </a>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <form action="index.php?r=adm/multitenancy/create_package" method="POST">
                    <div class="form-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label">Package Name *</label>
                                    <input type="text" class="form-control" name="name" placeholder="Package Name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label">Description</label>
                                    <input type="text" class="form-control" name="description" placeholder="Package description...">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label">Monthly Price *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">₦</span>
                                        <input type="number" class="form-control" name="monthly_price" placeholder="270" required>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label">Annual Discount</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="ti-cut"></i></span>
                                        <input type="number" class="form-control" name="annual_discount" placeholder="50" min="0" max="100">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label">Active Users Limit *</label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" name="features[active_users]" placeholder="0" min="0" required>
                                        <div class="input-group-text">
                                            <input class="form-check-input mt-0 unlimited-checkbox"
                                                   type="checkbox"
                                                   data-target="features[active_users]"
                                                   name="features[unlimited_active_users]"
                                                   value="1">
                                            <label class="form-check-label ms-2">Unlimited</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label">Admin Accounts *</label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" name="features[admin_accounts]" placeholder="0" min="0" required>
                                        <div class="input-group-text">
                                            <input class="form-check-input mt-0 unlimited-checkbox"
                                                   type="checkbox"
                                                   data-target="features[admin_accounts]"
                                                   name="features[unlimited_admin_accounts]"
                                                   value="1">
                                            <label class="form-check-label ms-2">Unlimited</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label">Course Limit</label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" name="features[course_limit]" placeholder="0" min="0">
                                        <div class="input-group-text">
                                            <input class="form-check-input mt-0 unlimited-checkbox"
                                                   type="checkbox"
                                                   data-target="features[course_limit]"
                                                   name="features[unlimited_courses]"
                                                   value="1">
                                            <label class="form-check-label ms-2">Unlimited</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label">Email Support Level</label>
                                    <select class="form-control" name="features[support]">
                                        <option value="basic">Basic</option>
                                        <option value="priority">Priority</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-700 fs-16 form-label">Call to Action</label>
                                    <select class="form-control" name="call_to_action">
                                        <option value="free_trial">Free Trial</option>
                                        <option value="contact_sales">Contact Sales</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <h4 class="box-title mt-40">Features</h4>
                                <div class="row">
                                    <?php foreach ($model::FEATURE_MAP as $key => $label):
                                        if (in_array($key, $model::BOOLEAN_FEATURES)): ?>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input type="checkbox" class="form-check-input" id="feature_<?= $key ?>" name="features[]" value="<?= $key ?>">
                                                <label class="form-check-label ms-2" for="feature_<?= $key ?>"><?= $label ?> </label>
                                            </div>
                                        </div>
                                        <?php endif;
                                    endforeach; ?>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <h4 class="box-title mt-40">Plugins</h4>
                                <div class="row">
                                    <?php
                                    $availablePlugins = $availablePlugins ?? $model->getAvailablePlugins();
                                    foreach ($availablePlugins as $key => $label):?>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input type="checkbox" class="form-check-input" id="plugin_<?= $key ?>" name="plugins[]" value="<?= $key ?>">
                                                <label class="form-check-label ms-2" for="plugin_<?= $key ?>"><?= $label ?> </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions mt-10">
                        <button type="submit" class="forma-button"><i class="fa fa-check"></i> Save</button>
                        <a href="index.php?r=adm/multitenancy/packages" class="btn btn-danger">Cancel</a>
                    </div>
                </form>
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
                    targetInput.value = '0';
                    targetInput.disabled = true;
                } else {
                    targetInput.value = '';
                    targetInput.disabled = false;
                }
            });
        });
    });
</script>