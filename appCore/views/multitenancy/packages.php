<?php include_once __DIR__ . '/_ui.php'; ?>
<?php
/*
 * Tenant admin: Subscription packages (cloud instances). Plan cards, the active subscription, and checkout
 * (course library add-on, payment frequency, Paystack / Flutterwave) for the selected plan.
 */
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
$currentTenant = getCurrentTenantData();
$packages = $packages ?? [];
$paymentSettings = $paymentSettings ?: [];
$currencyIcon = $paymentSettings['currency_icon'] ?? '₦';
$hasPaystack = !empty($paymentSettings['paystack_enabled']);
$hasFlutterwave = !empty($paymentSettings['flutterwave_enabled']);
$hasCourseLibrary = !empty($courseLibrary) && !empty($courseLibrary['active']);
$fmtDate = static fn ($d) => !empty($d) ? date('F j, Y', strtotime($d)) : '–';
$fmtLimit = static fn ($n, $unlimited, $limited) => (int) $n === -1 ? $unlimited : sprintf($limited, number_format((int) $n));
// plugin name => title, to list the plugins a plan includes (the always-included core plugins are left out)
$pluginTitles = $model->getAvailablePlugins([], true, false);
$corePlugins = MultitenancyAdm::REQUIRED_PACKAGE_PLUGINS;

// Same rules as before: the active package is current; with no subscription the first package is preselected.
$isCurrentPackage = static function ($package, $index) use ($activePackage) {
    if (!empty($activePackage) && isset($activePackage['package_id'])) {
        return $package['id'] === $activePackage['package_id'];
    }
    return empty($activePackage) && $index === 0;
};
// Monthly price shown for a package: the subscribed user range, else the first range, else the package price.
$monthlyPriceFor = static function ($package, $isCurrent) use ($activePackage) {
    $ranges = $package['user_ranges'] ?? [];
    if (empty($ranges)) {
        return $package['monthly_price'];
    }
    foreach ($ranges as $range) {
        if ($isCurrent && !empty($activePackage['user_range_id']) && (int) $activePackage['user_range_id'] === (int) $range['id']) {
            return $range['monthly_price'];
        }
    }
    return $ranges[0]['monthly_price'];
};

$activePlanName = '';
if (!empty($activePackage)) {
    foreach ($packages as $p) {
        if ($p['id'] === ($activePackage['package_id'] ?? null)) {
            $activePlanName = $p['name'];
        }
    }
}
$status = $activePackage['status'] ?? 'active';
?>
<style>
/* page-specific; colours come from the --mt-* tokens in _ui.php */
.pk-plan { position: relative; display: flex; flex-direction: column; gap: 1rem; transition: border-color .15s, box-shadow .15s; }
.pk-plan:has(.plan_change:checked) { border-color: var(--mt-primary); box-shadow: 0 0 0 1px var(--mt-primary), var(--mt-shadow); }
.pk-plan__top { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; }
.pk-plan .mt-badge svg, .pk-plan .mt-badge i { width: .875rem; height: .875rem; }
.pk-plan__name { margin: 0; font-size: 1.0625rem; font-weight: 600; line-height: 1.3; color: var(--mt-fg); }
.pk-price { display: flex; flex-wrap: wrap; gap: .25rem; align-items: baseline; margin: 0; }
.pk-price__amount { font-size: 1.75rem; font-weight: 600; line-height: 1.1; font-variant-numeric: tabular-nums; color: var(--mt-fg); }
.pk-price__period { color: var(--mt-muted-fg); font-size: var(--mt-sm); }
.pk-list { display: grid; gap: .5rem; margin: 0; padding: 0; list-style: none; font-size: var(--mt-sm); }
.pk-list li { display: flex; gap: .5rem; align-items: flex-start; }
.pk-list svg, .pk-list i { flex: none; width: 1rem; height: 1rem; margin-top: .125rem; color: var(--mt-success); }
.pk-list .pk-off { color: var(--mt-muted-fg); }
.pk-list .pk-off svg, .pk-list .pk-off i { color: var(--mt-muted-fg); }
.pk-plan__section { display: grid; gap: .5rem; padding-top: 1rem; border-top: 1px solid var(--mt-border); }
.pk-plan__label { margin: 0; color: var(--mt-muted-fg); font-size: var(--mt-xs); font-weight: 500; }
.pk-plan__cta { margin-top: auto; }
.mt input.pk-radio { position: absolute !important; width: 1px !important; height: 1px !important; margin: 0 !important; opacity: 0 !important; pointer-events: none; }
.pk-choice { width: 100%; margin: 0; }
.pk-choice__on { display: none; }
.pk-radio:checked + .pk-choice { border-color: var(--mt-primary); background: var(--mt-primary); color: var(--mt-primary-fg); }
.pk-radio:checked + .pk-choice .pk-choice__on { display: inline-flex; gap: .375rem; align-items: center; }
.pk-radio:checked + .pk-choice .pk-choice__off { display: none; }
.pk-radio:focus-visible + .pk-choice, .pk-radio:focus-visible + .pk-freq__opt { outline: 2px solid var(--mt-primary); outline-offset: 2px; }
.pk-checkout { display: grid; gap: 1.25rem; }
.pk-freq { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
.pk-freq__opt { display: flex; align-items: center; min-height: 3rem; margin: 0; padding: .75rem 1rem; border: 1px solid var(--mt-border); border-radius: var(--mt-radius); background: var(--mt-card); color: var(--mt-fg); font-size: var(--mt-sm); font-weight: 500; cursor: pointer; transition: border-color .15s, background .15s; }
.pk-freq__opt:hover { border-color: var(--mt-primary); }
.pk-radio:checked + .pk-freq__opt { border-color: var(--mt-primary); background: color-mix(in srgb, var(--mt-primary) 8%, transparent); color: var(--mt-primary); }
.pk-pay { display: flex; flex-wrap: wrap; gap: .75rem; }
.pk-pay .mt-btn { flex: 1 1 12rem; min-height: 2.75rem; }
.pk-pay .mt-btn img { width: 1.25rem; height: 1.25rem; object-fit: contain; }
.pk-addon { justify-content: flex-start; }
.pk-addon__price { margin-left: auto; color: var(--mt-muted-fg); font-size: var(--mt-xs); white-space: nowrap; }
.pk-info { display: inline-grid; place-items: center; flex: none; width: 1.5rem; height: 1.5rem; padding: 0; border: 0; border-radius: 999px; background: transparent; color: var(--mt-muted-fg); cursor: pointer; }
.pk-info:hover { color: var(--mt-primary); }
.pk-info:focus-visible { outline: 2px solid var(--mt-primary); outline-offset: 2px; }
.pk-info svg, .pk-info i { width: 1rem; height: 1rem; }
@media (max-width: 720px) { .pk-freq { grid-template-columns: 1fr; } .pk-addon { flex-wrap: wrap; } }
</style>

<div class="mt">
  <?php echo getContentHeader('Subscription plans', [['label' => 'Subscriptions'], ['label' => 'Subscription Packages']], 'Choose the plan that fits your organisation, then pick how often to pay.'); ?>

  <?php if (!empty($activePackage)) { ?>
  <section class="mt-stats" aria-label="Current subscription">
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="package" aria-hidden="true"></i></span><div><div class="mt-stat__label">Current plan</div><div class="mt-stat__value"><?php echo $e($activePlanName !== '' ? $activePlanName : '–'); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="activity" aria-hidden="true"></i></span><div><div class="mt-stat__label">Status</div><div class="mt-stat__value"><span class="mt-badge mt-badge--<?php echo $status === 'active' ? 'success' : 'warning'; ?>"><?php echo $e(ucfirst($status)); ?></span></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="calendar" aria-hidden="true"></i></span><div><div class="mt-stat__label">Started</div><div class="mt-stat__value"><?php echo $e($fmtDate($activePackage['start_date'] ?? '')); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="calendar-clock" aria-hidden="true"></i></span><div><div class="mt-stat__label">Expires</div><div class="mt-stat__value"><?php echo $e(!empty($activePackage['end_date']) ? $fmtDate($activePackage['end_date']) : 'No expiry'); ?></div></div></div>
  </section>
  <?php } ?>

  <?php if (empty($packages)) { ?>
  <div class="mt-card"><p class="mt-empty mt-empty--lg"><i data-lucide="package-open" aria-hidden="true"></i>No subscription plans are available yet.</p></div>
  <?php } else { ?>

  <section aria-labelledby="pk-plans-title">
    <h2 id="pk-plans-title" class="mt-h2"><i data-lucide="layers" aria-hidden="true"></i>Plans</h2>
    <div class="mt-grid mt-grid--3">
      <?php foreach ($packages as $index => $package) {
          $id = (int) $package['id'];
          $isTrial = !empty($package['is_trial']);
          $isCurrent = $isCurrentPackage($package, $index);
          $isSubscribed = $isCurrent && !empty($activePackage);
          $userRanges = $package['user_ranges'] ?? [];
          $monthly = $monthlyPriceFor($package, $isCurrent);
          if (is_numeric($monthly) && (float) $monthly > 10000) {
              $monthlyLabel = number_format((float) $monthly, floor($monthly) == $monthly ? 0 : 2);
          } else {
              $monthlyLabel = (string) $monthly;
          }
          $planPlugins = array_values(array_filter((array) ($package['plugins'] ?? []), static fn ($p) => !in_array($p, $corePlugins, true) && isset($pluginTitles[$p])));
      ?>
      <article class="mt-card pk-plan" aria-labelledby="pk-plan-name-<?php echo $id; ?>">
        <div class="pk-plan__top">
          <h3 class="pk-plan__name" id="pk-plan-name-<?php echo $id; ?>"><?php echo $e($package['name']); ?></h3>
          <?php if ($isSubscribed) { ?>
          <span class="mt-badge mt-badge--success"><i data-lucide="badge-check" aria-hidden="true"></i>Current plan</span>
          <?php } elseif ($isTrial) { ?>
          <span class="mt-badge mt-badge--primary">Free trial</span>
          <?php } ?>
        </div>

        <p class="pk-price package-price" data-package-id="<?php echo $id; ?>">
          <?php if ($isTrial) { ?>
          <span class="pk-price__amount">0.00</span><span class="pk-price__period">/ <?php echo (int) ($package['trial_days'] ?? 0); ?> Days</span>
          <?php } elseif (!empty($package['hide_price'])) { ?>
          <span class="pk-price__amount">Contact sales</span>
          <?php } else { ?>
          <span class="pk-price__amount"><?php echo $e($currencyIcon . $monthlyLabel); ?></span><span class="pk-price__period">/ <?php echo $e($package['billing_cycle'] ?? 'Month'); ?></span>
          <?php } ?>
        </p>

        <?php if (!empty($userRanges)) { ?>
        <div class="mt-field">
          <label for="pk-range-<?php echo $id; ?>" class="mt-label">Number of users</label>
          <select id="pk-range-<?php echo $id; ?>" class="mt-input user-range-select" data-package-id="<?php echo $id; ?>">
            <?php foreach ($userRanges as $range) {
                $selected = $isCurrent && !empty($activePackage['user_range_id']) && (int) $activePackage['user_range_id'] === (int) $range['id'];
            ?>
            <option value="<?php echo (int) $range['id']; ?>" data-price="<?php echo $e($range['monthly_price']); ?>"<?php echo $selected ? ' selected' : ''; ?>><?php echo (int) $range['min_users'] . ' - ' . (int) $range['max_users']; ?> users</option>
            <?php } ?>
          </select>
        </div>
        <?php } ?>

        <ul class="pk-list">
          <?php if (empty($userRanges)) { ?>
          <li><i data-lucide="check" aria-hidden="true"></i><?php echo $e($fmtLimit($package['active_users_limit'], 'Unlimited active users', 'Up to %s active users')); ?></li>
          <?php } ?>
          <li><i data-lucide="check" aria-hidden="true"></i><?php echo $e($fmtLimit($package['course_limit'], 'Unlimited courses', 'Up to %s courses')); ?></li>
          <li><i data-lucide="check" aria-hidden="true"></i><?php echo $e($fmtLimit($package['admin_accounts_limit'], 'Unlimited admin accounts', '%s admin accounts')); ?></li>
          <?php foreach ((array) ($package['features'] ?? []) as $feature => $enabled) { ?>
          <li<?php echo $enabled ? '' : ' class="pk-off"'; ?>><i data-lucide="<?php echo $enabled ? 'check' : 'x'; ?>" aria-hidden="true"></i><span><?php echo $e($model->getFeatureLabel($feature)); ?><?php if (!$enabled) { ?><span class="visually-hidden"> (not included)</span><?php } ?></span></li>
          <?php } ?>
          <li><i data-lucide="check" aria-hidden="true"></i><?php echo $e(ucfirst((string) ($package['support_level'] ?? ''))); ?> support</li>
        </ul>

        <?php if (!empty($planPlugins)) { ?>
        <div class="pk-plan__section">
          <p class="pk-plan__label">Included plugins</p>
          <ul class="pk-list">
            <?php foreach ($planPlugins as $plugin) { ?>
            <li><i data-lucide="puzzle" aria-hidden="true"></i><?php echo $e($pluginTitles[$plugin]); ?></li>
            <?php } ?>
          </ul>
        </div>
        <?php } ?>

        <div class="pk-plan__cta">
          <input type="radio" name="subscription_plan" class="pk-radio plan_change" id="package_<?php echo $id; ?>"<?php echo $isCurrent ? ' checked' : ''; ?>>
          <label class="mt-btn pk-choice" for="package_<?php echo $id; ?>">
            <span class="pk-choice__off"><?php echo $isSubscribed ? 'View current plan' : 'Choose ' . $e($package['name']); ?></span>
            <span class="pk-choice__on"><i data-lucide="check" aria-hidden="true"></i>Selected</span>
          </label>
        </div>
      </article>
      <?php } ?>
    </div>
  </section>

  <section class="mt-card mt-card--flush" aria-labelledby="pk-checkout-title">
    <div class="mt-card__head">
      <div>
        <h2 id="pk-checkout-title"><i data-lucide="credit-card" aria-hidden="true"></i>Checkout</h2>
        <p class="mt-sub">Details for the plan you selected above.</p>
      </div>
    </div>
    <div class="mt-card__body">
      <?php foreach ($packages as $index => $package) {
          $id = (int) $package['id'];
          $isTrial = !empty($package['is_trial']);
          $isCurrent = $isCurrentPackage($package, $index);
          $monthlyPrice = $monthlyPriceFor($package, $isCurrent);
          $discount = $package['annual_discount'] ?? 0;
          $annualPrice = $monthlyPrice * 12 * (1 - ($discount / 100));
      ?>
      <div class="plan_change_info package_<?php echo $id; ?> pk-checkout" <?php if (!$isCurrent) { ?>style="display: none;"<?php } ?>>
        <p class="mt-strong" style="margin: 0;"><?php echo $e($package['name']); ?></p>

        <?php if ($isCurrent && !empty($activePackage)) { ?>
        <dl class="mt-rows">
          <dt>Started</dt><dd><?php echo $e($fmtDate($activePackage['start_date'] ?? '')); ?></dd>
          <dt>Expires</dt><dd><?php echo $e(!empty($activePackage['end_date']) ? $fmtDate($activePackage['end_date']) : 'No expiry'); ?></dd>
          <dt>Status</dt><dd><span class="mt-badge mt-badge--<?php echo $status === 'active' ? 'success' : 'warning'; ?>"><?php echo $e(ucfirst($status)); ?></span></dd>
        </dl>
        <p class="mt-empty">This is your current plan. Choose another plan above to change it.</p>

        <?php } elseif (!$isTrial && empty($package['hide_price'])) { ?>
          <?php if ($hasCourseLibrary) { ?>
          <div class="course-library-option" data-course-library-price="<?php echo $e($courseLibrary['price'] ?? 0); ?>">
            <div class="mt-toggle pk-addon">
              <input type="checkbox" class="mt-switch course-library-checkbox" id="course_library_<?php echo $id; ?>" data-package-id="<?php echo $id; ?>">
              <label for="course_library_<?php echo $id; ?>" class="mt-toggle__text" style="margin: 0; cursor: pointer;">
                Add Course Library
                <small>Access to <?php echo number_format((int) ($courseLibrary['course_count'] ?? 0)); ?>+ ready-made courses</small>
              </label>
              <?php if (!empty($courseLibrary['description'])) { ?>
              <button type="button" class="pk-info course-library-info" aria-label="About the Course Library"
                      data-bs-toggle="popover" data-bs-placement="top" data-bs-trigger="hover focus"
                      data-bs-content="<?php echo $e($courseLibrary['description']); ?>"><i data-lucide="info" aria-hidden="true"></i></button>
              <?php } ?>
              <span class="pk-addon__price">+<?php echo $e($currencyIcon) . number_format((float) ($courseLibrary['price'] ?? 0)); ?>/month</span>
            </div>
          </div>
          <?php } ?>

          <fieldset class="payment-frequency" data-package-id="<?php echo $id; ?>" data-discount="<?php echo $e($discount); ?>" style="margin: 0; padding: 0; border: 0; min-width: 0;">
            <legend class="mt-label" style="margin-bottom: .5rem; font-size: var(--mt-sm);">Payment frequency</legend>
            <div class="pk-freq">
              <div>
                <input type="radio" class="pk-radio frequency-radio" name="frequency_<?php echo $id; ?>" id="monthly_<?php echo $id; ?>" autocomplete="off" checked
                       data-monthly="<?php echo $e($monthlyPrice); ?>" data-price="<?php echo $e($monthlyPrice); ?>">
                <label class="pk-freq__opt" for="monthly_<?php echo $id; ?>">Monthly – <?php echo $e($currencyIcon) . number_format((float) $monthlyPrice, 2); ?></label>
              </div>
              <div>
                <input type="radio" class="pk-radio frequency-radio" name="frequency_<?php echo $id; ?>" id="yearly_<?php echo $id; ?>" autocomplete="off"
                       data-monthly="<?php echo $e($monthlyPrice); ?>" data-price="<?php echo $e($annualPrice); ?>">
                <label class="pk-freq__opt" for="yearly_<?php echo $id; ?>">Yearly – <?php echo $e($currencyIcon) . number_format($annualPrice, 2); ?><?php if ($discount > 0) { ?> (Save <?php echo rtrim(rtrim(number_format($discount, 2), '0'), '.'); ?>%)<?php } ?></label>
              </div>
            </div>
          </fieldset>

          <?php if ($hasPaystack || $hasFlutterwave) { ?>
          <div class="payment-methods pk-pay">
            <?php if ($hasPaystack) { ?>
            <button type="button" class="mt-btn mt-btn--primary payment-btn paystack-btn" data-package-id="<?php echo $id; ?>" data-payment-method="paystack">
              <img src="<?php echo Layout::path(); ?>images/paystack.svg" alt="" aria-hidden="true">Pay with Paystack
            </button>
            <?php } ?>
            <?php if ($hasFlutterwave) { ?>
            <button type="button" class="mt-btn <?php echo $hasPaystack ? '' : 'mt-btn--primary'; ?> payment-btn flutterwave-btn" data-package-id="<?php echo $id; ?>" data-payment-method="flutterwave">
              <img src="<?php echo Layout::path(); ?>images/flutterwave.svg" alt="" aria-hidden="true">Pay with Flutterwave
            </button>
            <?php } ?>
          </div>
          <?php } else { ?>
          <p class="mt-empty">Online payment is not available yet. Please contact support to subscribe.</p>
          <?php } ?>

        <?php } elseif ($isTrial) { ?>
        <p class="mt-empty">This is a free trial plan; no payment is needed.</p>

        <?php } else { ?>
        <p class="mt-hint">Pricing for this plan is tailored to your organisation.</p>
        <div><button type="button" class="mt-btn mt-btn--primary contact-sales-btn"><i data-lucide="mail" aria-hidden="true"></i>Contact sales</button></div>
        <?php } ?>
      </div>
      <?php } ?>
    </div>
  </section>
  <?php } ?>
</div>

<script src="https://js.paystack.co/v2/inline.js"></script>
<script src="https://api.ravepay.co/flwv3-pug/getpaidx/api/flwpbf-inline.js"></script>
<script>
    $(document).ready(function () {
        if (window.lucide) { window.lucide.createIcons(); }

        $(document).on('change', '.plan_change', function () {
            $('.plan_change_info').hide();
            var plan_id = $(this).attr('id');
            $('.plan_change_info.' + plan_id.replace('package_', 'package_')).show();
        });

        $('.course-library-info').each(function () {
            new bootstrap.Popover(this);
        });
        function updateRangePrice(packageId) {
            var rangeSelect = $('.user-range-select[data-package-id="' + packageId + '"]');
            var monthlyPrice = parseFloat(rangeSelect.find('option:selected').data('price')) || 0;

            var courseLibraryCheckbox = $('.course-library-checkbox[data-package-id="' + packageId + '"]');

            if (courseLibraryCheckbox.length && courseLibraryCheckbox.is(':checked')) {
                var courseLibraryPrice = parseFloat(courseLibraryCheckbox.closest('.course-library-option').data('course-library-price')) || 0;
                monthlyPrice += courseLibraryPrice;
            }

            var paymentFrequency = $('.payment-frequency[data-package-id="' + packageId + '"]');
            var discount = parseFloat(paymentFrequency.data('discount')) || 0;
            var annualPrice = monthlyPrice * 12 * (1 - discount / 100);

            var currencyIcon = <?php echo json_encode($currencyIcon, $jsonFlags); ?>;
            var formatPrice = function (price) {
                return currencyIcon + Number(price).toLocaleString(undefined, {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            };

            var priceEl = $('.package-price[data-package-id="' + packageId + '"]').empty();
            priceEl.append($('<span class="pk-price__amount">').text(formatPrice(monthlyPrice)), $('<span class="pk-price__period">').text('/ Month'));

            $('#monthly_' + packageId).attr({'data-monthly': monthlyPrice, 'data-price': monthlyPrice});

            $('#yearly_' + packageId).attr({'data-monthly': monthlyPrice, 'data-price': annualPrice});

            paymentFrequency.find('label[for="monthly_' + packageId + '"]').text('Monthly – ' + formatPrice(monthlyPrice));

            paymentFrequency.find('label[for="yearly_' + packageId + '"]').text(
                'Yearly – ' + formatPrice(annualPrice) +
                (discount > 0 ? ' (Save ' + discount + '%)' : '')
            );
        }

        $(document).on('change', '.user-range-select', function () {
            updateRangePrice($(this).data('package-id'));
        });

        $(document).on('change', '.course-library-checkbox', function () {
            updateRangePrice($(this).data('package-id'));
        });

        $(document).on('click', '.payment-btn', function () {
            var packageId = $(this).data('package-id');
            var paymentMethod = $(this).data('payment-method');

            var id = $('input[name="frequency_' + packageId + '"]:checked').attr('id');
            var frequency = id.split('_')[0];
            // attr, not data: jQuery keeps the first value data() read, so a price changed after a cancelled payment was missed
            var amount = $('input[name="frequency_' + packageId + '"]:checked').attr('data-price');

            initiatePayment(packageId, paymentMethod, frequency, amount);
        });

        $(document).on('click', '.contact-sales-btn', function () {
            window.location.href = '/#';
        });

        // restore the buttons (logo + label) after a cancelled or failed payment
        function resetPaymentButtons(packageId) {
            $('.payment-btn[data-package-id="' + packageId + '"]').each(function () {
                $(this).html($(this).data('original-html')).prop('disabled', false);
            });
        }

        function initiatePayment(packageId, paymentMethod, frequency, amount) {
            $('.payment-btn[data-package-id="' + packageId + '"]').each(function () {
                if (!$(this).data('original-html')) { $(this).data('original-html', $(this).html()); }
            }).html('<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Processing...').prop('disabled', true);

            if (paymentMethod === 'paystack') {
                initiatePaystackPayment(packageId, frequency, amount);
            } else if (paymentMethod === 'flutterwave') {
                initiateFlutterwavePayment(packageId, frequency, amount);
            }
        }

        function initiatePaystackPayment(packageId, frequency, amount) {
            let tx_ref = "T365-PAYSTACK-" + Date.now() + "-" + Math.floor(Math.random() * 10000);
            let customer_email = <?php echo json_encode(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getEmail(), $jsonFlags); ?>;
            let customer_name = <?php echo json_encode($currentTenant['title'] ?? null, $jsonFlags); ?>;
            let customer_id = <?php echo json_encode($currentTenant['tenant_id'] ?? null, $jsonFlags); ?>;
            let paystack_public_key = <?php echo json_encode($paymentSettings['paystack_public_key'] ?? null, $jsonFlags); ?>;
            let currency = <?php echo json_encode($paymentSettings['currency_code'] ?? null, $jsonFlags); ?>;
            let paystackCallbackURL = "index.php?r=adm/multitenancy/paystackWebhook";

            let frequencyInput = $('input[name="frequency_' + packageId + '"]:checked');
            let discountedAmount = parseFloat(amount);
            let originalAmount = discountedAmount;

            if (frequency === 'yearly') {
                let monthly = parseFloat(frequencyInput.attr('data-monthly'));
                originalAmount = monthly * 12;
            }

            let userRangeId = $('.user-range-select[data-package-id="' + packageId + '"] option:selected').val() || '';
            let courseLibraryEnabled = $('.course-library-checkbox[data-package-id="' + packageId + '"]').is(':checked') ? 1 : 0;
            let paystack = new PaystackPop();
            paystack.newTransaction({
                key: paystack_public_key,
                email: customer_email,
                amount: Math.round(discountedAmount * 100),
                currency: currency,
                reference: tx_ref,
                metadata: {
                    custom_fields: [
                        {
                            display_name: "Customer Name",
                            variable_name: "customer_name",
                            value: customer_name
                        },
                        {
                            display_name: "Frequency",
                            variable_name: "frequency",
                            value: frequency
                        },
                        {
                            display_name: "Original Amount",
                            variable_name: "original_amount",
                            value: originalAmount
                        },
                        {
                            display_name: "Discounted Amount",
                            variable_name: "discounted_amount",
                            value: discountedAmount
                        },
                        {
                            display_name: "Package ID",
                            variable_name: "package_id",
                            value: packageId
                        },
                        {
                            display_name: "Tenant ID",
                            variable_name: "tenant_id",
                            value: customer_id
                        },
                        {
                            display_name: "User Range ID",
                            variable_name: "user_range_id",
                            value: userRangeId
                        },
                        {
                            display_name: "Course Library",
                            variable_name: "course_library_enabled",
                            value: courseLibraryEnabled
                        }

                    ]
                },
                callback: function (response) {
                    let encodedPkgId = btoa(packageId);
                    let redirectUrl = paystackCallbackURL + '&package_id=' + encodeURIComponent(encodedPkgId) + '&ref=' + encodeURIComponent(response.reference);
                    window.location.href = redirectUrl;
                },
                onCancel: function () {
                    LMSNotification.warning('Transaction was cancelled.');
                    resetPaymentButtons(packageId);
                }
            });
        }

        function initiateFlutterwavePayment(packageId, frequency, amount) {
            let tx_ref = "T365-FWAVE-" + Date.now() + "-" + Math.floor(Math.random() * 10000);
            let customer_email = <?php echo json_encode(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getEmail(), $jsonFlags); ?>;
            let customer_name = <?php echo json_encode($currentTenant['title'] ?? null, $jsonFlags); ?>;
            let customer_id = <?php echo json_encode($currentTenant['tenant_id'] ?? null, $jsonFlags); ?>;
            let flutterwave_public_key = <?php echo json_encode($paymentSettings['flutterwave_public_key'] ?? null, $jsonFlags); ?>;
            let currency = <?php echo json_encode($paymentSettings['currency_code'] ?? null, $jsonFlags); ?>;
            let flutterwaveCallbackURL = "index.php?r=adm/multitenancy/flutterwaveWebhook";

            let frequencyInput = $('input[name="frequency_' + packageId + '"]:checked');
            let discountedAmount = parseFloat(amount);
            let originalAmount = discountedAmount;

            if (frequency === 'yearly') {
                let monthly = parseFloat(frequencyInput.attr('data-monthly'));
                originalAmount = monthly * 12;
            }
            let userRangeId = $('.user-range-select[data-package-id="' + packageId + '"] option:selected').val() || '';
            let courseLibraryEnabled =  $('.course-library-checkbox[data-package-id="' + packageId + '"]').is(':checked') ? 1 : 0;
            getpaidSetup({
                txref: tx_ref,
                PBFPubKey: flutterwave_public_key,
                amount: discountedAmount,
                currency: currency,
                customer_name: customer_name,
                customer_email: customer_email,
                meta: [
                    { metaname: "original_amount", metavalue: originalAmount },
                    { metaname: "discounted_amount", metavalue: discountedAmount },
                    { metaname: "frequency", metavalue: frequency },
                    { metaname: "package_id", metavalue: packageId },
                    { metaname: "tenant_id", metavalue: customer_id },
                    { metaname: "user_range_id", metavalue: userRangeId },
                    { metaname: "course_library_enabled", metavalue: courseLibraryEnabled}
                ],
                onclose: function() {
                    resetPaymentButtons(packageId);
                },
                callback: function(result) {
                    var txRef = result.tx.txRef;
                    if (result.tx.chargeResponseCode === "00" || result.tx.chargeResponseCode === "0") {
                        let encodedPkgId = btoa(packageId);
                        let redirectUrl = flutterwaveCallbackURL + '&package_id=' + encodeURIComponent(encodedPkgId) + '&ref=' + encodeURIComponent(txRef);
                        window.location.href = redirectUrl;
                    } else {
                        alert('Payment failed');
                        LMSNotification.warning('Payment Failed.');
                        resetPaymentButtons(packageId);
                    }
                }
            });
        }

    });
</script>
