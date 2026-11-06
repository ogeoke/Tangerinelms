<style>
    .btn-check + .btn.btn-outline-primary {
        color: var(--color-primary);
        border-color: var(--color-primary);
    }

    .btn-outline-primary:hover,
    .btn-outline-primary:checked,
    .btn-outline-primary:active,
    .btn-outline-primary.active {
        background-color: var(--color-primary);
        color: #fff;
    }
    .btn-check:checked + .btn.btn-outline-primary,
    .btn-outline-primary.active,
    .btn-outline-primary:active{
        background-color: var(--color-primary) !important;
        border-color: var(--color-primary) !important;
        color: #fff !important;
    }
    .btn-check + .btn.btn-outline-primary:hover {
        color: var(--color-primary);
        border-color: var(--color-primary);
    }

    .package-list .form-check label.form-check-label {
        padding-left: 20px !important;
        padding-right: 20px !important;
        padding-top: 15px !important;
        padding-bottom: 15px !important;
        width: 100% !important;
        min-height: auto !important;
        display: block !important;
        box-shadow: none !important;
        border: 1px solid var(--bs-border-color);
        border-radius: var(--bs-border-radius);
        white-space: normal !important;
        word-break: break-word !important;
    }

    .package-list .form-check label.form-check-label * {
        white-space: normal !important;
    }

    .package-list .form-check {
        padding: 0 !important;
        margin-bottom: 12px;
        display: block !important;
    }

    .package-list .form-check-input {
        display: none !important;
    }

    /* Prevent text from overflowing buttons on small screens */
    .btn, .payment-btn, .forma-button {
        white-space: normal !important;
        word-break: break-word !important;
    }
    .course-library-option {
        margin: 20px 0;
        padding: 15px;
        background: #f8f9fa;
        border-radius: 8px;
    }
</style>

<div class="content-header">
    <?php $currentTenant = getCurrentTenantData();?>
</div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">Subscription Plans</h3>
                        <h6 class="box-subtitle text-muted">Choose a plan that fits your needs</h6>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <div class="row">
                    <div class="col-12 col-md-5 col-lg-4 mb-4 mb-md-0">
                        <div class="package-list">
                            <?php foreach ($packages as $index => $package): ?>
                                <?php
                                    $isTrial = $package['is_trial'] ?? false;

                                    $isCurrent = false;
                                    if (!empty($activePackage) && isset($activePackage['package_id'])) {
                                        $isCurrent = $package['id'] === $activePackage['package_id'];
                                    } elseif (empty($activePackage) && $index === 0) {
                                        $isCurrent = true;
                                    }
                                ?>
                                <div class="form-check p-0">
                                    <input type="radio"
                                           name="subscription_plan"
                                           class="form-check-input input-primary plan_change"
                                           id="package_<?php echo $package['id']; ?>"
                                        <?php echo $isCurrent ? 'checked' : ''; ?>/>
                                    <label class="form-check-label d-block" for="package_<?php echo $package['id']; ?>">
                                        <span class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                            <span class="d-flex flex-column align-items-start gap-1 flex-grow-1">
                                                <span class="h5 mb-0 fw-semibold d-block"><?php echo htmlspecialchars($package['name']); ?></span>
                                                <span class="badge <?php echo $isCurrent ? 'current-plan-badge' : ''; ?>">
                                                    <?php echo $isCurrent ? 'Current Plan' : 'Click to Select'; ?>
                                                </span>
                                            </span>
                                            <span class="flex-shrink-0">
                                                <span class="h4 mb-0 fw-bold package-price" data-package-id="<?= $package['id'] ?>">
                                                    <?php if ($isTrial): ?>
                                                        0.00/ <span class="text-sm"><?= $package['trial_days'] ?> Days</span>
                                                    <?php elseif ($package['hide_price']): ?>
                                                        Contact Sales
                                                    <?php else: ?>
                                                        <?php
                                                        $monthly_display = $package['monthly_price'];
                                                        if (!empty($package['user_ranges'])) {
                                                            foreach ($package['user_ranges'] as $range) {
                                                                if ($isCurrent && !empty($activePackage['user_range_id']) && (int)$activePackage['user_range_id'] === (int)$range['id']) {
                                                                    $monthly_display = $range['monthly_price'];
                                                                    break;
                                                                }
                                                            }

                                                            if ($monthly_display === $package['monthly_price']) {
                                                                $monthly_display = $package['user_ranges'][0]['monthly_price'];
                                                            }
                                                        }
                                                        if (is_numeric($monthly_display)) {
                                                            if (floatval($monthly_display) > 10000) {
                                                                $decimals = (floor($monthly_display) == $monthly_display) ? 0 : 2;
                                                                $monthly_display = number_format($monthly_display, $decimals);
                                                            } else {
                                                                $monthly_display = htmlspecialchars($monthly_display);
                                                            }
                                                        } else {
                                                            $monthly_display = htmlspecialchars($monthly_display);
                                                        }
                                                        ?>
                                                        <?= htmlspecialchars($paymentSettings['currency_icon'] ?? '₦') ?><?= $monthly_display ?>/
                                                        <span class="text-sm"><?= htmlspecialchars($package['billing_cycle'] ?? 'Month') ?></span>
                                                    <?php endif; ?>
                                                </span>
                                            </span>
                                        </span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="col-12 col-md-7 col-lg-8">
                        <div class="d-none d-lg-flex justify-content-center mb-3">
                            <img src="<?php echo Layout::path(); ?>images/img-bulb.svg" alt="images" class="img-fluid" style="max-height: 220px;">
                        </div>

                        <?php foreach ($packages as $index => $package): ?>
                            <?php
                            $isTrial = $package['is_trial'] ?? false;

                            $isCurrent = false;
                            if (!empty($activePackage) && isset($activePackage['package_id'])) {
                                $isCurrent = $package['id'] === $activePackage['package_id'];
                            } elseif (empty($activePackage) && $index === 0) {
                                $isCurrent = true;
                            }

                            $features = $package['features'];
                            $plugins = $package['plugins'];
                            $userRanges = $package['user_ranges'] ?? [];

                            $featureItems = [];
                            if (!empty($userRanges)) {
                                $rangeOptions = '';
                                foreach ($userRanges as $range) {
                                    $selected = '';

                                    if ($isCurrent &&!empty($activePackage['user_range_id']) &&(int)$activePackage['user_range_id'] === (int)$range['id']) {
                                        $selected = ' selected';
                                    }

                                    $rangeOptions .= '<option value="' . (int)$range['id'] . '" data-price="' . htmlspecialchars($range['monthly_price']) . '"' . $selected . '>' .
                                                        (int)$range['min_users'] . ' - ' . (int)$range['max_users'] . ' users' .
                                                    '</option>';
                                }
                               
                                $featureItems[] = '<li class="mb-2 d-flex align-items-center">' .
                                    '<select class="form-control user-range-select" ' .
                                    'data-package-id="' . (int) $package['id'] . '" ' .
                                    'style="width: 180px;">' .
                                    $rangeOptions .
                                    '</select>' .
                                    '</li>';
                            } else {
                                $featureItems[] = '<li class="mb-2"><i data-lucide="check" class="text-success me-2"></i>' .
                                    ($package['active_users_limit'] == -1 ? 'Unlimited active users' : 'Up to ' . number_format($package['active_users_limit']) . ' active users') .
                                    '</li>';
                            }
                            $featureItems[] = '<li class="mb-2"><i data-lucide="check" class="text-success me-2"></i>' .
                                ($package['course_limit'] == -1 ? 'Unlimited courses' : 'Up to ' . number_format($package['course_limit']) . ' courses') .
                                '</li>';
                            $featureItems[] = '<li class="mb-2"><i data-lucide="check" class="text-success me-2"></i>' .
                                ($package['admin_accounts_limit'] == -1 ? 'Unlimited admin accounts' : number_format($package['admin_accounts_limit']) . ' admin accounts') .
                                '</li>';

                            foreach ($features as $feature => $enabled) {
                                $featureItems[] = '<li class="mb-2"><i data-lucide="' . ($enabled ? 'check' : 'x') . '" class="me-2"></i>' .
                                    $model->getFeatureLabel($feature) . '</li>';
                            }

                            $featureItems[] = '<li class="mb-2"><i data-lucide="check" class="text-success me-2"></i>' .
                                ucfirst($package['support_level']) . ' support</li>';

                            $chunks = array_chunk($featureItems, ceil(count($featureItems) / 2));
                            $tenantDisabledPlugins = $tenantDisabledPlugins ?? [];
                            ?>

                            <div class="plan_change_info package_<?php echo $package['id']; ?>" <?php if (!$isCurrent): ?>style="display: none;"<?php endif; ?>>
                                <div class="row mb-4 mt-3">
                                    <?php foreach ($chunks as $chunk): ?>
                                        <div class="col-12 col-sm-6 d-flex justify-content-start justify-content-sm-center mb-2 mb-sm-0">
                                            <ul class="list-unstyled mb-0">
                                                <?= implode('', $chunk) ?>
                                            </ul>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <?php if ($isCurrent && !empty($activePackage)): ?>
                                    <div class="subscription-details mt-3 p-3 border rounded bg-light">
                                        <h6 class="text-success mb-3">Subscription Details</h6>

                                        <div class="mb-2 d-flex justify-content-between">
                                            <span><strong>Started:</strong></span>
                                            <span><?= date('F j, Y', strtotime($activePackage['start_date'] ?? '')) ?></span>
                                        </div>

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

                                <?php elseif (!$isTrial && !$package['hide_price']): ?>
                                    <!-- Course Library -->
                                    <?php if (!empty($courseLibrary) && !empty($courseLibrary['active'])): ?>
                                        <div class="course-library-option" data-course-library-price="<?= htmlspecialchars($courseLibrary['price'] ?? 0) ?>">
                                            <div class="d-flex align-items-start">
                                                <div class="form-check d-flex align-items-start p-0">
                                                    <input type="checkbox" class="form-check-input course-library-checkbox mt-1" id="course_library_<?= $package['id'] ?>" data-package-id="<?= $package['id'] ?>">
                                                    <label class="form-check-label ms-2" for="course_library_<?= $package['id'] ?>" style="cursor: pointer;">
                                                        <span class="d-block fw-semibold">
                                                            Add Course Library
                                                        </span>
                                                        <span class="d-block text-muted small">
                                                            Access to <?= number_format((int)($courseLibrary['course_count'] ?? 0)) ?>+ ready-made courses
                                                        </span>
                                                    </label>
                                                </div>
                                                <i data-lucide="info" class="text-muted ms-2 mt-1 course-library-info" role="button" tabindex="0"
                                                    data-bs-toggle="popover" data-bs-placement="top" data-bs-trigger="hover focus" data-bs-content="<?= htmlspecialchars($courseLibrary['description'] ?? '', ENT_QUOTES) ?>"
                                                    style="cursor: pointer;"></i>
                                                <span class="ms-auto text-muted small text-nowrap">+
                                                    <?= htmlspecialchars($paymentSettings['currency_icon'] ?? '$') ?>
                                                    <?= number_format((float)($courseLibrary['price'] ?? 0),) ?>/month
                                                </span>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    <div class="payment-frequency"  data-package-id="<?= $package['id'] ?>" data-discount="<?= htmlspecialchars($package['annual_discount'] ?? 0) ?>">
                                        <h5 class="mb-3">Payment Frequency</h5>
                                        <div class="d-flex flex-column flex-xxl-row gap-2 w-p100" role="group">
                                            <?php
                                            $monthlyPrice = $package['monthly_price'];
                                            if (!empty($package['user_ranges'])) {
                                                foreach ($package['user_ranges'] as $range) {
                                                    if ($isCurrent && !empty($activePackage['user_range_id']) && (int)$activePackage['user_range_id'] === (int)$range['id']) {
                                                        $monthlyPrice = $range['monthly_price'];
                                                        break;
                                                    }
                                                }

                                                if ($monthlyPrice === $package['monthly_price']) {
                                                    $monthlyPrice = $package['user_ranges'][0]['monthly_price'];
                                                }
                                            }

                                            $discount = $package['annual_discount'] ?? 0;
                                            $annualPrice = $monthlyPrice * 12 * (1 - ($discount / 100));
                                            $currencyIcon = $paymentSettings['currency_icon'];
                                            ?>
                                            <input type="radio" class="btn-check frequency-radio" name="frequency_<?php echo $package['id']; ?>"
                                                   id="monthly_<?php echo $package['id']; ?>" autocomplete="off" checked
                                                   data-monthly="<?= htmlspecialchars($monthlyPrice) ?>"
                                                   data-price="<?= htmlspecialchars($monthlyPrice) ?>">
                                            <label class="btn btn-outline-primary rounded w-p100 py-2 px-3 m-0" for="monthly_<?php echo $package['id']; ?>">
                                                Monthly – <?= htmlspecialchars($currencyIcon) . number_format($monthlyPrice, 2) ?>
                                            </label>

                                            <input type="radio" class="btn-check frequency-radio" name="frequency_<?php echo $package['id']; ?>"
                                                   id="yearly_<?php echo $package['id']; ?>" autocomplete="off"
                                                   data-monthly="<?= htmlspecialchars($monthlyPrice) ?>"
                                                   data-price="<?= htmlspecialchars($annualPrice) ?>">
                                            <label class="btn btn-outline-primary rounded w-p100 py-2 px-3 m-0" for="yearly_<?php echo $package['id']; ?>">
                                                Yearly – <?= htmlspecialchars($currencyIcon) . number_format($annualPrice, 2) ?>
                                                <?php if ($discount > 0): ?>
                                                    (Save <?= rtrim(rtrim(number_format($discount, 2), '0'), '.') ?>%)
                                                <?php endif; ?>
                                            </label>
                                        </div>


                                    </div>

                                    <?php
                                    $hasPaystack = $paymentSettings['paystack_enabled'] ?? false;
                                    $hasFlutterwave = $paymentSettings['flutterwave_enabled'] ?? false;
                                    ?>

                                    <?php if ($hasPaystack || $hasFlutterwave): ?>
                                        <div class="payment-methods d-flex flex-column flex-sm-row gap-2 mt-3">
                                            <?php if ($hasPaystack): ?>
                                                <button class="payment-btn paystack-btn m-0 w-p100"
                                                        data-package-id="<?= $package['id'] ?>"
                                                        data-payment-method="paystack">
                                                    <img src="<?php echo Layout::path(); ?>images/paystack.svg" alt="images" class="img-fluid w-20 me-2">Pay with Paystack
                                                </button>
                                            <?php endif; ?>

                                            <?php if ($hasFlutterwave): ?>
                                                <button class="payment-btn flutterwave-btn m-0 w-p100"
                                                        data-package-id="<?= $package['id'] ?>"
                                                        data-payment-method="flutterwave">
                                                    <img src="<?php echo Layout::path(); ?>images/flutterwave.svg" alt="images" class="img-fluid w-20 me-2">Pay with Flutterwave
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php elseif ($isTrial): ?>
                                    <!-- no payment buttons -->
                                <?php else: ?>
                                    <button class="forma-button forma-button-v1 w-p100 mt-3 contact-sales-btn">
                                        Contact Sales
                                    </button>
                                <?php endif; ?>

                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://js.paystack.co/v2/inline.js"></script>
<script src="https://api.ravepay.co/flwv3-pug/getpaidx/api/flwpbf-inline.js"></script>
<script>
    $(document).ready(function () {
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

            var currencyIcon = <?= json_encode($paymentSettings['currency_icon']) ?>;
            var formatPrice = function (price) {
                return currencyIcon + Number(price).toLocaleString(undefined, {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            };

            $('.package-price[data-package-id="' + packageId + '"]').html(formatPrice(monthlyPrice) + '/ <span class="text-sm">Month</span>');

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
            var amount = $('input[name="frequency_' + packageId + '"]:checked').data('price');

            initiatePayment(packageId, paymentMethod, frequency, amount);
        });

        $(document).on('click', '.contact-sales-btn', function () {
            window.location.href = '/#';
        });

        function initiatePayment(packageId, paymentMethod, frequency, amount) {
            $('.payment-btn[data-package-id="' + packageId + '"]').html('<span class="spinner-border spinner-border-sm" role="status"></span> Processing...').prop('disabled', true);

            if (paymentMethod === 'paystack') {
                initiatePaystackPayment(packageId, frequency, amount);
            } else if (paymentMethod === 'flutterwave') {
                initiateFlutterwavePayment(packageId, frequency, amount);
            }
        }

        function initiatePaystackPayment(packageId, frequency, amount) {
            let tx_ref = "T365-PAYSTACK-" + Date.now() + "-" + Math.floor(Math.random() * 10000);
            let customer_email = <?php echo json_encode(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getEmail()); ?>;
            let customer_name = <?php echo json_encode($currentTenant['title']); ?>;
            let customer_id = <?php echo json_encode($currentTenant['tenant_id']); ?>;
            let paystack_public_key = <?php echo json_encode($paymentSettings['paystack_public_key']); ?>;
            let currency = <?php echo json_encode($paymentSettings['currency_code']); ?>;
            let paystackCallbackURL = "index.php?r=adm/multitenancy/paystackWebhook";

            let frequencyInput = $('input[name="frequency_' + packageId + '"]:checked');
            let discountedAmount = parseFloat(amount);
            let originalAmount = discountedAmount;

            if (frequency === 'yearly') {
                let monthly = parseFloat(frequencyInput.data('monthly'));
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
                    $('.payment-btn[data-package-id="' + packageId + '"]').html('Pay with Paystack').prop('disabled', false);
                }
            });
        }

        function initiateFlutterwavePayment(packageId, frequency, amount) {
            let tx_ref = "T365-FWAVE-" + Date.now() + "-" + Math.floor(Math.random() * 10000);
            let customer_email = <?php echo json_encode(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getEmail()); ?>;
            let customer_name = <?php echo json_encode($currentTenant['title']); ?>;
            let customer_id = <?php echo json_encode($currentTenant['tenant_id']); ?>;
            let flutterwave_public_key = <?php echo json_encode($paymentSettings['flutterwave_public_key']); ?>;
            let currency = <?php echo json_encode($paymentSettings['currency_code']); ?>;
            let flutterwaveCallbackURL = "index.php?r=adm/multitenancy/flutterwaveWebhook";

            let frequencyInput = $('input[name="frequency_' + packageId + '"]:checked');
            let discountedAmount = parseFloat(amount);
            let originalAmount = discountedAmount;

            if (frequency === 'yearly') {
                let monthly = parseFloat(frequencyInput.data('monthly'));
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
                    $('.payment-btn[data-package-id="' + packageId + '"]').html('Pay with Flutterwave').prop('disabled', false);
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
                        $('.payment-btn[data-package-id="' + packageId + '"]').html('Pay with Flutterwave').prop('disabled', false);
                    }
                }
            });
        }

    });
</script>
