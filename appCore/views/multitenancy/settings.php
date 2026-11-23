<?php
/* Payment Settings, base Super Admin: currency and the Flutterwave / Paystack gateways used for subscription payments. */
include_once __DIR__ . '/_ui.php';
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$settings = is_array($settings ?? null) ? $settings : [];
$gateways = [
    'flutterwave' => ['label' => 'Flutterwave', 'on' => (bool) ($settings['flutterwave_enabled'] ?? 0)],
    'paystack' => ['label' => 'Paystack', 'on' => (bool) ($settings['paystack_enabled'] ?? 1)],
];
?>
<div class="mt">
  <header class="mt-page">
    <div class="mt-page__title">
      <h1>Payment settings</h1>
      <p>The currency and payment gateways tenants use to pay for subscriptions.</p>
    </div>
    <div class="mt-page__actions">
      <a href="index.php?r=adm/multitenancy/packages" class="mt-btn"><i data-lucide="chevron-left" aria-hidden="true"></i>Back to packages</a>
    </div>
  </header>

  <?php echo Form::openForm('package_form', 'index.php?r=adm/multitenancy/save_settings', false, false, 'multipart/form-data'); ?>
  <div class="mt" style="gap:1.25rem">
    <section class="mt-card" aria-labelledby="mt-currency">
      <h2 id="mt-currency"><i data-lucide="coins" aria-hidden="true"></i>Currency</h2>
      <div class="mt-form-grid">
        <div class="mt-field">
          <label for="currency_icon">Currency symbol</label>
          <input type="text" class="mt-input" id="currency_icon" name="currency_icon" value="<?php echo $e($settings['currency_icon'] ?? '$'); ?>" placeholder="e.g. ₦ or $" required>
          <p class="mt-hint">Shown before prices.</p>
        </div>
        <div class="mt-field">
          <label for="currency_code">Currency code</label>
          <input type="text" class="mt-input" id="currency_code" name="currency_code" value="<?php echo $e($settings['currency_code'] ?? 'USD'); ?>" placeholder="e.g. NGN or USD">
          <p class="mt-hint">The ISO code sent to the payment gateway.</p>
        </div>
      </div>
    </section>

    <div class="mt-grid">
      <?php foreach ($gateways as $key => $g) { ?>
      <section class="mt-card" aria-labelledby="mt-gw-<?php echo $key; ?>">
        <div style="display:flex;gap:1rem;align-items:center;justify-content:space-between;margin-bottom:1rem">
          <h2 id="mt-gw-<?php echo $key; ?>" style="margin:0"><i data-lucide="credit-card" aria-hidden="true"></i><?php echo $g['label']; ?></h2>
          <label class="mt-toggle" for="<?php echo $key; ?>_payment" style="padding:.375rem .75rem">
            <span class="mt-toggle__text" id="<?php echo $key; ?>_state"><?php echo $g['on'] ? 'Enabled' : 'Disabled'; ?></span>
            <input type="checkbox" class="mt-switch" name="<?php echo $key; ?>_payment" id="<?php echo $key; ?>_payment"<?php echo $g['on'] ? ' checked' : ''; ?>>
          </label>
        </div>
        <div class="mt-form">
          <div class="mt-field">
            <label for="<?php echo $key; ?>_public_key">Public key</label>
            <input class="mt-input" type="text" name="<?php echo $key; ?>_public_key" id="<?php echo $key; ?>_public_key" value="<?php echo $e($settings[$key . '_public_key'] ?? ''); ?>" placeholder="Enter <?php echo $g['label']; ?> public key" autocomplete="off">
          </div>
          <div class="mt-field">
            <label for="<?php echo $key; ?>_secret_key">Secret key</label>
            <div class="mt-input-group">
              <input class="mt-input" type="password" name="<?php echo $key; ?>_secret_key" id="<?php echo $key; ?>_secret_key" value="<?php echo $e($settings[$key . '_secret_key'] ?? ''); ?>" placeholder="Enter <?php echo $g['label']; ?> secret key" autocomplete="new-password" style="border-radius:var(--mt-radius) 0 0 var(--mt-radius)">
              <button type="button" class="mt-btn js-reveal" data-target="<?php echo $key; ?>_secret_key" aria-label="Show secret key" style="border-left:0;border-radius:0 var(--mt-radius) var(--mt-radius) 0"><i data-lucide="eye" aria-hidden="true"></i></button>
            </div>
            <p class="mt-hint">Stored for verifying payments. Never shown to tenants.</p>
          </div>
        </div>
      </section>
      <?php } ?>
    </div>

    <div class="mt-form-actions">
      <a href="index.php?r=adm/multitenancy/packages" class="mt-btn">Cancel</a>
      <button type="submit" class="mt-btn mt-btn--primary"><i data-lucide="check" aria-hidden="true"></i>Save settings</button>
    </div>
  </div>
  <?php echo Form::closeForm(); ?>
</div>

<script>
  (function () {
    function toggleGatewayFields(gateway) {
      var enabled = document.getElementById(gateway + '_payment').checked;
      document.getElementById(gateway + '_public_key').disabled = !enabled;
      document.getElementById(gateway + '_secret_key').disabled = !enabled;
      document.getElementById(gateway + '_state').textContent = enabled ? 'Enabled' : 'Disabled';
    }
    ['flutterwave', 'paystack'].forEach(function (g) {
      toggleGatewayFields(g);
      document.getElementById(g + '_payment').addEventListener('change', function () { toggleGatewayFields(g); });
    });
    document.addEventListener('click', function (e) {
      var b = e.target.closest('.js-reveal');
      if (!b) { return; }
      var input = document.getElementById(b.dataset.target), show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      b.setAttribute('aria-label', show ? 'Hide secret key' : 'Show secret key');
      b.innerHTML = '<i data-lucide="' + (show ? 'eye-off' : 'eye') + '" aria-hidden="true"></i>';
      if (window.lucide) { window.lucide.createIcons(); }
    });
    if (window.lucide) { window.lucide.createIcons(); }
  })();
</script>
