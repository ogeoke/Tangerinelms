<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');

class MultitenancyAdmController extends AdmController
{
    public Services_JSON $json;
    public MultitenancyAdm $model;
    protected $queryString;
    protected $requestObj;

    public function init()
    {
        $this->model = new MultitenancyAdm();
        $this->json = new Services_JSON();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();

        if(!isCloudInstance()){
            \Util::jump_to('index.php?r=adm/dashboard/show');
        }
    }

    public function packages()
    {
        switch ($res = FormaLms\lib\Get::req('result', DOTY_STRING, '')) {
            case 'ok':
                Notification::success(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                Notification::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            default:
        }

        //$this->model->installDefaultPackage();
        $packages = $this->model->getAllPackages();
        $tenantId = getCurrentTenantId();
        $activePackage = $this->model->getActiveSubscription($tenantId);

        $viewfile = 'packages';
        if(isSuperAdmin()){
            $viewfile = 'show';
        }

        $this->render($viewfile, [
            'packages' => $packages,
            'activePackage' => $activePackage,
            'paymentSettings' => $this->model->getPaymentSettings(),
            'model' => $this->model
        ]);
    }

    public function create_package()
    {
        $this->checkUserAccess();

        switch ($res = FormaLms\lib\Get::req('result', DOTY_STRING, '')) {
            case 'ok':
                Notification::success(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                Notification::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            default:
        }

        $this->render('package_form', [
            'model' => $this->model,
            'settings' => $this->model->getPaymentSettings()
        ]);
    }

    private function checkUserAccess($redirect='index.php?r=adm/multitenancy/packages',$isAjax=false)
    {
        if(!isSuperAdmin()){
            if($isAjax){
                echo json_encode(['success' => false, 'message' => "You don't have permission to perform this operation."]);
                exit;
            }
            Notification::error("You don't have permission to perform this operation.");
            \Util::jump_to($redirect ?? 'index.php?r=adm/dashboard');
        }
    }

    public function save_package()
    {
        $this->checkUserAccess();

        if ($this->requestObj['is_trial']) {
            $existingTrial = $this->model->getExistingTrialPackage($this->requestObj['id'] ?? null);
            if ($existingTrial) {
                Notification::error('There is already a trial package (' . $existingTrial['name'] . ')');
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            if (empty($this->requestObj['trial_days']) || $this->requestObj['trial_days'] < 1) {
                Notification::error('Trial duration must be at least 1 day');
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }
        }
        if ($this->model->savePackage($this->requestObj)) {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=err');
        }
    }

    public function edit_package()
    {
        $this->checkUserAccess();

        $id = $this->queryString['id'];
        $package = $this->model->getPackageById($id);

        if (empty($package)) {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=err');
        }

        $this->render('package_form', [
            'model' => $this->model,
            'package' => $package,
            'settings' => $this->model->getPaymentSettings()
        ]);

    }

    public function update_package()
    {
        $this->checkUserAccess();

        $id = $this->queryString['id'];

        if ($this->requestObj['is_trial']) {
            $existingTrial = $this->model->getExistingTrialPackage($this->queryString['id'] ?? null);
            if ($existingTrial) {
                Notification::error('There is already a trial package (' . $existingTrial['name'] . ')');
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            if (empty($this->requestObj['trial_days']) || $this->requestObj['trial_days'] < 1) {
                Notification::error('Trial duration must be at least 1 day');
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }
        }

        if ($this->model->updatePackage($id, $this->requestObj)) {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=err');
        }
    }

    public function delete_package()
    {
        $this->checkUserAccess();

        $id = $this->queryString['id'];

        if ($this->model->deletePackage($id)) {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=err');
        }

    }

    public function settings()
    {
        $this->checkUserAccess();

        $this->render('settings', ['settings' => $this->model->getPaymentSettings()]);
    }

    public function save_settings()
    {
        $this->checkUserAccess();

        if ($this->model->saveSettings($this->requestObj)) {
            Notification::success('Payment settings saved successfully', 'success');
        } else {
            Notification::error('Failed to save payment settings', 'error');
        }

        Util::jump_to('index.php?r=adm/multitenancy/settings');
    }

    public function subscriptions()
    {
        $this->checkUserAccess();

        switch ($res = FormaLms\lib\Get::req('result', DOTY_STRING, '')) {
            case 'ok':
                Notification::success(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                Notification::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            default:
        }

        $subscriptions = $this->model->getSubscriptions();

        $this->render('subscriptions', [
            'subscriptions' => $subscriptions,
            'model' => $this->model
        ]);
    }

    public function transactions()
    {
        switch ($res = FormaLms\lib\Get::req('result', DOTY_STRING, '')) {
            case 'ok':
                Notification::success(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                Notification::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            default:
        }

        $tenantId = null;
        if(!isSuperAdmin()){
            $tenantId = getCurrentTenantId();
        }

        $this->render('transactions', [
            'payments' => $this->model->getSubscriptionPayments(['tenant_id' => $tenantId]),
            'model' => $this->model
        ]);
    }

    public function update_subscription_status()
    {
        $subscriptionId = FormaLms\lib\Get::req('id', DOTY_INT, 0);
        $newStatus = FormaLms\lib\Get::req('status', DOTY_STRING, '');

        if ($subscriptionId <= 0) {
            http_response_code(400);
            die($this->json->encode(['success' => false, 'message' => 'Invalid subscription ID']));
        }

        $validStatuses = ['active', 'suspended', 'canceled', 'pending', 'expired'];
        if (!in_array($newStatus, $validStatuses)) {
            http_response_code(400);
            die($this->json->encode(['success' => false, 'message' => 'Invalid status']));
        }

        try {
            $currentSubscription = $this->model->getSubscriptionById($subscriptionId);

            if (!$currentSubscription) {
                http_response_code(404);
                die($this->json->encode(['success' => false, 'message' => 'Subscription not found']));
            }

            $allowedTransitions = [
                'active' => ['suspended', 'canceled'],
                'suspended' => ['active', 'canceled'],
                'pending' => ['active', 'canceled'],
            ];

            if (isset($allowedTransitions[$currentSubscription['status']]) &&
                !in_array($newStatus, $allowedTransitions[$currentSubscription['status']])) {
                http_response_code(400);
                die($this->json->encode(['success' => false, 'message' => "Cannot change status from {$currentSubscription['status']} to {$newStatus}"]));
            }

            $result = $this->model->updateSubscriptionStatus($subscriptionId, $newStatus);

            if (!$result) {
                throw new Exception('Failed to update subscription status');
            }

            $output = [
                'success' => true,
                'message' => 'Subscription status updated successfully',
                'newStatus' => $newStatus,
                'newStatusLabel' => ucfirst($newStatus)
            ];
            die($this->json->encode($output));

        } catch (Exception $e) {
            http_response_code(500);
            die($this->json->encode(['success' => false, 'Error updating subscription: ' . $e->getMessage()]));
        }
    }

    public function apply_subscription()
    {
        try {
            $packageId = FormaLms\lib\Get::req('package_id', DOTY_INT, 0);
            $tenantId = FormaLms\lib\Get::req('tenant_id', DOTY_INT, '');
            $billingCycle = FormaLms\lib\Get::req('billing_cycle', DOTY_STRING, 'monthly');
            $startDate = FormaLms\lib\Get::req('start_date', DOTY_MIXED, date('Y-m-d H:i:s'));

            //check if package exist
            $subscription = $this->model->getPackageById($packageId);

            if (!$subscription) {
                http_response_code(404);
                die($this->json->encode(['success' => false, 'message' => 'Subscription Package not found']));
            }

            $subscriptionId = null;
            if ($subscription['is_trial']) {
                $subscriptionId = $this->model->applyTrial($tenantId, $startDate);
            } else {
                $subscriptionId = $this->model->applySubscription($tenantId, $packageId, $billingCycle, $startDate);
            }

            if ($subscriptionId > 0) {
                die($this->json->encode(['success' => true, 'message' => 'Subscription applied successfully', 'subscriptionId' => $subscriptionId]));
            } else {
                die($this->json->encode(['success' => false, 'message' => 'Unable to apply subscription']));
            }
        } catch (Exception $e) {
            http_response_code(400);
            die($this->json->encode(['success' => false, 'Error applying subscription: ' . $e->getMessage()]));
        }
    }

    public function paystackWebhook()
    {
        $encryptedPackageId = $this->queryString['package_id'] ?? null;
        $txRef = $this->queryString['ref'] ?? null;

        if (!$encryptedPackageId || !$txRef) {
            Notification::error("Invalid request please try again or contact the system administrator");
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        }

        $packageId = base64_decode($encryptedPackageId);

        $paymentSettings = $this->model->getPaymentSettings();

        $responseData = verifyTransaction('paystack',$paymentSettings['paystack_secret_key'], $txRef);

        if (isset($responseData['data']) && $responseData['data']['status'] === 'success') {
            $startDate = date('Y-m-d H:i:s');
            $metadata = $responseData['data']['metadata']['custom_fields'] ?? [];

            $billingCycle = null;
            $transPackageId = null;
            $tenantId = null;
            $discounted_amount = 0;
            $original_amount = 0;

            foreach ($metadata as $field) {
                if ($field['variable_name'] === 'frequency') {
                    $billingCycle = $field['value'];
                } elseif ($field['variable_name'] === 'package_id') {
                    $transPackageId = $field['value'];
                } elseif ($field['variable_name'] === 'tenant_id') {
                    $tenantId = $field['value'];
                } elseif ($field['variable_name'] === 'discounted_amount') {
                    $discounted_amount = $field['value'];
                } elseif ($field['variable_name'] === 'original_amount') {
                    $original_amount = $field['value'];
                }
            }

            if (empty($billingCycle) || empty($transPackageId) || empty($tenantId)) {
                Notification::error('Invalid request please try again or contact the system administrator');
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            if ((int)$packageId !== (int)$transPackageId) {
                Notification::error('Invalid request please try again or contact the system administrator');
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            //get the package details
            $package = $this->model->getPackageById($packageId);

            if (empty($package)) {
                Notification::error("Subscription package not found. Please try again or contact the system administrator");
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            try {
                $subscriptionId = $this->model->applySubscription($tenantId, $packageId, $billingCycle, $startDate);

                $paidAt = new \DateTime($responseData['data']['paid_at']);

                $transactionData = [
                    'subscription_id' => $subscriptionId,
                    'trx_ref' => $txRef,
                    'amount' => intval($responseData['data']['amount']) / 100,
                    'currency' => $responseData['data']['currency'],
                    'payment_date' => $paidAt->format('Y-m-d H:i:s'),
                    'billing_period_start' => $startDate,
                    'billing_period_end' => $this->model->calculateRenewalDate($startDate, $billingCycle),
                    'status' => 'successful',
                    'discount_amount' => ($original_amount - $discounted_amount),
                    'payment_method' => 'paystack',
                ];

                $this->model->createSubscriptionPayment($transactionData);
            } catch (\Exception $e) {
                Notification::error('Payment recorded failed. Please contact support.'. $e->getMessage());
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            Notification::success('Subscription payment completed successfully.');
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        } else {
            $error = $responseData['message'] ?? 'Something went wrong.';
            Notification::error($error);
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        }
    }

    public function flutterwaveWebhook()
    {
        $encryptedPackageId = $this->queryString['package_id'] ?? null;
        $txRef = $this->queryString['ref'] ?? null;

        if (!$encryptedPackageId || !$txRef) {
            Notification::error("Invalid request. Please try again or contact the system administrator.");
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        }

        $packageId = base64_decode($encryptedPackageId);
        $paymentSettings = $this->model->getPaymentSettings();

        $responseData = verifyTransaction('flutterwave',$paymentSettings['flutterwave_secret_key'], $txRef);

        if (isset($responseData['data']) && $responseData['data']['status'] === 'successful') {
            $startDate = date('Y-m-d H:i:s');
            $metadata = $responseData['data']['meta'] ?? [];


            $billingCycle = $metadata['frequency'];
            $transPackageId = $metadata['package_id'];
            $tenantId =  $metadata['tenant_id'];
            $discounted_amount = $metadata['discounted_amount'] ?? 0;
            $original_amount = $metadata['original_amount'] ?? 0;


            if (empty($billingCycle) || empty($transPackageId) || empty($tenantId)) {
                Notification::error("Invalid request metadata. Please try again or contact the system administrator.");
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            if ((int)$packageId !== (int)$transPackageId) {
                Notification::error("Package mismatch. Please try again or contact the system administrator.");
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            $package = $this->model->getPackageById($packageId);

            if (empty($package)) {
                Notification::error("Subscription package not found. Please try again or contact the system administrator.");
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            try {
                $subscriptionId = $this->model->applySubscription($tenantId, $packageId, $billingCycle, $startDate);

                $paidAt = new \DateTime($responseData['data']['created_at']);

                $transactionData = [
                    'subscription_id' => $subscriptionId,
                    'trx_ref' => $txRef,
                    'amount' => $responseData['data']['amount'],
                    'currency' => $responseData['data']['currency'],
                    'payment_date' => $paidAt->format('Y-m-d H:i:s'),
                    'billing_period_start' => $startDate,
                    'billing_period_end' => $this->model->calculateRenewalDate($startDate, $billingCycle),
                    'status' => 'successful',
                    'discount_amount' => ($original_amount - $discounted_amount),
                    'payment_method' => 'flutterwave',
                ];

                $this->model->createSubscriptionPayment($transactionData);
            } catch (\Exception $e) {
                Notification::error("Payment record failed. Please contact support. " . $e->getMessage());
                Util::jump_to('index.php?r=adm/multitenancy/packages');
            }

            Notification::success("Subscription payment completed successfully.");
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        } else {
            $error = $responseData['message'] ?? 'Payment verification failed.';
            Notification::error($error);
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        }
    }

    public function tenants()
    {
        $this->checkUserAccess(null);
        $this->render('tenants', [
            'tenants' => $this->model->getAllTenants()
        ]);
    }

    public function details()
    {
        $this->checkUserAccess(null);
        $orgId = FormaLms\lib\Get::req('orgId', DOTY_INT, 0);

        if (!$orgId) {
            Notification::error('Invalid Tenant ID');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }

        $tenantDetails = $this->model->getTenantDetails($orgId);

        if (empty($tenantDetails)) {
            Notification::error('Tenant details not found. Please try again.');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }

        $this->render('tenant_details', [
            'tenant' => $tenantDetails
        ]);
    }

    public function delete_tenant()
    {
        $this->checkUserAccess(null,true);

        $orgId = FormaLms\lib\Get::req('orgId', DOTY_INT, 0);
        $isAjax = FormaLms\lib\Get::req('is_ajax', DOTY_INT, 0);

        if (!$orgId) {
            if ($isAjax) {
                echo json_encode(['success' => false, 'message' => 'Invalid request']);
                exit;
            }
            Notification::error('Invalid request');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }

        try {
            $this->model->deleteTenant($orgId);
            if ($isAjax) {
                echo json_encode(['success' => true, 'message' => 'Tenant deleted successfully']);
                exit;
            }
            Notification::success('Tenant deleted successfully.');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        } catch (Exception $e) {
            if ($isAjax) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit;
            }
            Notification::error($e->getMessage());
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }
    }

}
