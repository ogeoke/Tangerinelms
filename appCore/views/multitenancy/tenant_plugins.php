<?php
/**
 * Tenant Plugin Controls Page
 * Allows tenants to manage which plugins are active for their subscription
 */
?>

<div class="content-header">
    <?php $currentTenant = $currentTenant ?? getCurrentTenantData(); ?>
</div>

<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">Plugin Controls</h3>
                        <h6 class="box-subtitle text-muted">Manage which plugins are active for your subscription</h6>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <?php if (!empty($package)): ?>
                    <?php if (!empty($activePackage)): ?>
                        <div class="subscription-details mb-4 p-3 border rounded bg-light">
                            <h6 class="text-success mb-3">Active Subscription</h6>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-2 d-flex justify-content-between">
                                        <span><strong>Package:</strong></span>
                                        <span><?= htmlspecialchars($package['name']) ?></span>
                                    </div>

                                    <div class="mb-2 d-flex justify-content-between">
                                        <span><strong>Started:</strong></span>
                                        <span><?= date('F j, Y', strtotime($activePackage['start_date'] ?? '')) ?></span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-2 d-flex justify-content-between">
                                        <span><strong>Expires:</strong></span>
                                        <span><?= date('F j, Y', strtotime($activePackage['end_date'] ?? '')) ?></span>
                                    </div>

                                    <div class="d-flex justify-content-between">
                                        <span><strong>Status:</strong></span>
                                        <span class="badge bg-<?= ($activePackage['status'] ?? 'active') === 'active' ? 'success' : 'secondary' ?>">
                            <?= ucfirst($activePackage['status'] ?? 'active') ?>
                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($availablePlugins)): ?>
                        <div class="tenant-plugin-controls p-3 border rounded bg-white">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h5 class="text-primary mb-0">
                                    <i data-lucide="plug" class="me-2"></i>Manage Plugins
                                </h5>
                                <span class="badge bg-info">Applies only to this tenant</span>
                            </div>

                            <p class="text-muted mb-4">
                                <i data-lucide="info" class="me-2"></i>
                                Disable any plugins you do not want active for this tenant. Disabled plugins remain part of the subscription but will not run here.
                            </p>

                            <form method="post" action="index.php?r=adm/multitenancy/save_tenant_plugins">
                                <input type="hidden" name="authentic_request" value="<?php echo \Util::getSignature(); ?>">
                                <input type="hidden" name="package_id" value="<?php echo (int)$package['id']; ?>">

                                <div class="row">
                                    <?php $requiredPlugins = method_exists($model, 'getRequiredPackagePlugins') ? $model->getRequiredPackagePlugins() : []; ?>
                                    <?php foreach ($availablePlugins as $pluginKey => $pluginLabel): ?>
                                        <?php if (in_array($pluginKey, $requiredPlugins, true)) { continue; } ?>
                                        <div class="col-md-6 col-lg-4 mb-3">
                                            <div class="form-check d-flex align-items-center p-2 border rounded bg-light">
                                                <input type="checkbox"
                                                       class="form-check-input filled-in"
                                                       id="disable_plugin_<?php echo htmlspecialchars($pluginKey, ENT_QUOTES); ?>"
                                                       name="disabled_plugins[]"
                                                       value="<?php echo htmlspecialchars($pluginKey, ENT_QUOTES); ?>"
                                                    <?php echo in_array($pluginKey, $tenantDisabledPlugins, true) ? 'checked' : ''; ?>>
                                                <label class="form-check-label ms-2 mb-0 flex-grow-1" for="disable_plugin_<?php echo htmlspecialchars($pluginKey, ENT_QUOTES); ?>">
                                                    <span class="d-block fw-500">
                                                        <?php echo htmlspecialchars($pluginLabel); ?>
                                                    </span>
                                                    <small class="text-muted d-block">
                                                        Click to disable for this tenant
                                                    </small>
                                                </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="mt-4 pt-3 border-top">
                                    <button type="submit" class="forma-button forma-button-v1">
                                        <i data-lucide="save" class="me-2"></i>Save Plugin Preferences
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info" role="alert">
                            <i data-lucide="info" class="me-2"></i>
                            <strong>No plugins available</strong> for your current subscription package.
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-warning" role="alert">
                        <i data-lucide="triangle-alert" class="me-2"></i>
                        <strong>No active subscription</strong> found for your tenant. Please select a subscription package first.
                    </div>
                    <a href="index.php?r=adm/multitenancy/packages" class="forma-button forma-button-v1">
                        <i data-lucide="arrow-left" class="me-2"></i>Back to Packages
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
    .form-check-input.filled-in {
        border-radius: 2px;
    }

    .form-check-input:checked {
        background-color: var(--color-primary);
        border-color: var(--color-primary);
    }

    .subscription-details .d-flex {
        align-items: center;
        justify-content: space-between;
    }
</style>
