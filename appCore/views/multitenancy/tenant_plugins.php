<?php
/* Plugin Controls, tenant admin: switch off plugins of the tenant's package that it doesn't want running. */
include_once __DIR__ . '/_ui.php';
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$currentTenant = $currentTenant ?? getCurrentTenantData();
$tenantDisabledPlugins = (array) ($tenantDisabledPlugins ?? []);
$requiredPlugins = method_exists($model, 'getRequiredPackagePlugins') ? $model->getRequiredPackagePlugins() : [];
$day = static fn ($d) => !empty($d) ? date('j M Y', strtotime($d)) : '–';
$status = $activePackage['status'] ?? 'active';
?>
<div class="mt">
  <?php echo getContentHeader('Plugin controls', [['label' => 'Tenant Management', 'url' => 'index.php?r=adm/multitenancy/tenants'], ['label' => 'Plugin controls']], 'Choose which of your package\'s plugins run for your organisation.'); ?>

  <?php if (empty($package)) { ?>
  <section class="mt-card">
    <div class="mt-empty mt-empty--lg"><i data-lucide="package-x" aria-hidden="true"></i><strong>No active subscription</strong>Choose a subscription package first.
      <a href="index.php?r=adm/multitenancy/packages" class="mt-btn mt-btn--primary"><i data-lucide="package" aria-hidden="true"></i>View packages</a></div>
  </section>
  <?php } else { ?>
  <section class="mt-stats" aria-label="Active subscription">
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="package" aria-hidden="true"></i></span><div><div class="mt-stat__label">Package</div><div class="mt-stat__value"><?php echo $e($package['name']); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="circle-check" aria-hidden="true"></i></span><div><div class="mt-stat__label">Status</div><div class="mt-stat__value"><span class="mt-badge mt-badge--<?php echo $status === 'active' ? 'success' : 'warning'; ?>"><?php echo $e(ucfirst((string) $status)); ?></span></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="calendar" aria-hidden="true"></i></span><div><div class="mt-stat__label">Started</div><div class="mt-stat__value"><?php echo $e($day($activePackage['start_date'] ?? null)); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="calendar-clock" aria-hidden="true"></i></span><div><div class="mt-stat__label">Renews / expires</div><div class="mt-stat__value"><?php echo $e($day($activePackage['end_date'] ?? null)); ?></div></div></div>
  </section>

  <section class="mt-card" aria-labelledby="mt-plugins-title">
    <h2 id="mt-plugins-title"><i data-lucide="plug" aria-hidden="true"></i>Plugins in your package</h2>
    <?php $plugins = array_diff_key((array) ($availablePlugins ?? []), array_flip($requiredPlugins)); ?>
    <?php if (!$plugins) { ?>
    <p class="mt-empty">Your package has no optional plugins.</p>
    <?php } else { ?>
    <p class="mt-sub" style="margin:-.5rem 0 1rem">Switched-off plugins stay in your subscription but don't run for your organisation. You can switch them back on at any time.</p>
    <form method="post" action="index.php?r=adm/multitenancy/save_tenant_plugins" id="mtPluginForm">
      <input type="hidden" name="authentic_request" value="<?php echo $e(\Util::getSignature()); ?>">
      <input type="hidden" name="package_id" value="<?php echo (int) $package['id']; ?>">
      <div class="mt-toggles">
        <?php foreach ($plugins as $pluginKey => $pluginLabel) { $off = in_array($pluginKey, $tenantDisabledPlugins, true); $id = 'plugin_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $pluginKey); ?>
        <label class="mt-toggle" for="<?php echo $e($id); ?>">
          <span class="mt-toggle__text"><?php echo $e($pluginLabel); ?><small class="js-state"><?php echo $off ? 'Off' : 'On'; ?></small></span>
          <!-- switched on = running; the controller takes the switched-off ones as disabled_plugins[] -->
          <input type="checkbox" class="mt-switch js-plugin" id="<?php echo $e($id); ?>" data-plugin="<?php echo $e($pluginKey); ?>"<?php echo $off ? '' : ' checked'; ?>>
        </label>
        <?php } ?>
      </div>
      <div class="mt-form-actions" style="margin-top:1rem"><button type="submit" class="mt-btn mt-btn--primary"><i data-lucide="save" aria-hidden="true"></i>Save plugin preferences</button></div>
    </form>
    <?php } ?>
  </section>
  <?php } ?>
</div>
<script>
  (function () {
    var form = document.getElementById('mtPluginForm');
    if (form) {
      form.addEventListener('change', function (e) {
        if (e.target.classList.contains('js-plugin')) { e.target.closest('.mt-toggle').querySelector('.js-state').textContent = e.target.checked ? 'On' : 'Off'; }
      });
      form.addEventListener('submit', function () {
        form.querySelectorAll('input[name="disabled_plugins[]"]').forEach(function (i) { i.remove(); });
        form.querySelectorAll('.js-plugin:not(:checked)').forEach(function (cb) {
          var h = document.createElement('input'); h.type = 'hidden'; h.name = 'disabled_plugins[]'; h.value = cb.dataset.plugin; form.appendChild(h);
        });
      });
    }
    if (window.lucide) { window.lucide.createIcons(); }
  })();
</script>
