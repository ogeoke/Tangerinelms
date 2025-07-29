<div class="content-header"></div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">Subscription Payment Settings</h3>
                        <h6 class="box-subtitle text-muted">Manage your subscription payment settings</h6>
                    </div>
                    <div class="col-auto">
                        <a href="index.php?r=adm/multitenancy/packages" class="forma-button" title="Back to list">
                            <i class="fas fa-arrow-circle-left"></i> Back
                        </a>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <?php
                echo Form::openForm('package_form', 'index.php?r=adm/multitenancy/save_settings', false, false, "multipart/form-data")
                ?>

                <div class="form-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="fw-700 fs-16 fw-semibold form-label" for="currency_icon">Currency
                                    Icon</label>
                                <input type="text" class="form-control" id="currency_icon" name="currency_icon"
                                       value="<?php echo $settings['currency_icon'] ?? '$'; ?>"
                                       placeholder="Currency Icon" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="fw-700 fs-16 fw-semibold form-label" for="currency_code">Currency
                                    Code</label>
                                <input type="text" class="form-control" id="currency_code" name="currency_code"
                                       value="<?php echo $settings['currency_code'] ?? 'USD'; ?>"
                                       placeholder="Currency Code">
                            </div>
                        </div>
                    </div>
                    <hr>
                    <div class="row mt-2">
                        <div class="col-auto">
                            <label for="flutterwave_payment" class="form-label">Flutterwave Payment</label>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <input class="check filled-in" type="checkbox" name="flutterwave_payment"
                                       id="flutterwave_payment"
                                    <?php echo ($settings['flutterwave_enabled'] ?? 0) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-2">
                        <div class="form-group col-md-6">
                            <label for="flutterwave_public_key" class="form-label">Public Key</label>
                            <input class="form-control" placeholder="Enter flutterwave public key"
                                   name="flutterwave_public_key" type="text"
                                   value="<?php echo $settings['flutterwave_public_key'] ?? ''; ?>"
                                   id="flutterwave_public_key">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="flutterwave_secret_key" class="form-label">Secret Key</label>
                            <input class="form-control" placeholder="Enter flutterwave secret key"
                                   name="flutterwave_secret_key" type="text"
                                   value="<?php echo $settings['flutterwave_secret_key'] ?? ''; ?>"
                                   id="flutterwave_secret_key">
                        </div>
                    </div>
                    <hr>
                    <div class="row mt-2">
                        <div class="col-auto">
                            <label for="paystack_payment" class="form-label">Paystack Payment</label>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <input class="check filled-in" type="checkbox" name="paystack_payment"
                                       id="paystack_payment"
                                    <?php echo ($settings['paystack_enabled'] ?? 1) ? 'checked' : ''; ?>>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-2">
                        <div class="form-group col-md-6">
                            <label for="paystack_public_key" class="form-label">Public Key</label>
                            <input class="form-control" placeholder="Enter paystack public key"
                                   name="paystack_public_key" type="text"
                                   value="<?php echo $settings['paystack_public_key'] ?? ''; ?>"
                                   id="paystack_public_key">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="paystack_secret_key" class="form-label">Secret Key</label>
                            <input class="form-control" placeholder="Enter paystack secret key"
                                   name="paystack_secret_key" type="text"
                                   value="<?php echo $settings['paystack_secret_key'] ?? ''; ?>"
                                   id="paystack_secret_key">
                        </div>
                    </div>
                </div>
                <div class="form-actions mt-10">
                    <button type="submit" class="forma-button"><i class="fa fa-check"></i> Save Settings</button>
                    <a href="index.php?r=adm/multitenancy/packages" class="btn btn-danger">Cancel</a>
                </div>
                <?php echo Form::closeForm(); ?>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        function toggleGatewayFields(gateway) {
            const enabled = document.getElementById(gateway + '_payment').checked;
            document.getElementById(gateway + '_public_key').disabled = !enabled;
            document.getElementById(gateway + '_secret_key').disabled = !enabled;
        }

        toggleGatewayFields('flutterwave');
        toggleGatewayFields('paystack');

        document.getElementById('flutterwave_payment').addEventListener('change', function () {
            toggleGatewayFields('flutterwave');
        });
        document.getElementById('paystack_payment').addEventListener('change', function () {
            toggleGatewayFields('paystack');
        });
    });
</script>