<?php
/**
 * Tenant Plugin Controls View
 * Displays plugin management interface for non-super-admin tenants
 *
 * Expected variables:
 * - $package: Current package array
 * - $tenantDisabledPlugins: Array of disabled plugin keys
 * - $model: Controller model with getAvailablePlugins() method
 */
?>

<?php if (!isSuperAdmin() && !empty($package['plugins'])): ?>
    <div class="tenant-plugin-controls mt-3 p-3 border rounded bg-white">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h6 class="text-primary mb-0">Tenant plugin controls</h6>
            <span class="badge bg-info">Applies only to this tenant</span>
        </div>
        <p class="text-muted small mb-3">
            Disable any plugins you do not want active for this tenant. Disabled plugins remain part of the subscription but will not run here.
        </p>

        <form method="post" action="index.php?r=adm/multitenancy/save_tenant_plugins">
            <input type="hidden" name="authentic_request" value="<?php echo \Util::getSignature(); ?>">
            <input type="hidden" name="package_id" value="<?php echo (int)$package['id']; ?>">
            <div class="row">
                <?php
                $packagePlugins = (array)($package['plugins'] ?? []);
                $packagePluginLabels = $model->getAvailablePlugins($packagePlugins);
                foreach ($packagePluginLabels as $pluginKey => $pluginLabel):
                ?>
                    <div class="col-md-6 mb-3">
                        <div class="form-check d-flex align-items-center">
                            <input type="checkbox"
                                   class="check filled-in"
                                   id="disable_plugin_<?php echo $package['id'] . '_' . $pluginKey; ?>"
                                   name="disabled_plugins[]"
                                   value="<?php echo htmlspecialchars($pluginKey, ENT_QUOTES); ?>"
                                <?php echo in_array($pluginKey, $tenantDisabledPlugins, true) ? 'checked' : ''; ?>>
                            <label class="form-check-label ms-2 mb-0" for="disable_plugin_<?php echo $package['id'] . '_' . $pluginKey; ?>">
                                Disable <?php echo htmlspecialchars($pluginLabel); ?>
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="mt-2">
                <button type="submit" class="forma-button forma-button-v1">
                    <i class="fa fa-save"></i> Save Plugin Preferences
                </button>
            </div>
        </form>
    </div>
<?php endif; ?>

