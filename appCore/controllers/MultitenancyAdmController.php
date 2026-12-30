<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class MultitenancyAdmController extends AdmController
{
    public Services_JSON $json;
    public MultitenancyAdm $model;
    protected $queryString;
    protected $requestObj;

    private function jsonError($message, $statusCode = 400)
    {
        http_response_code((int)$statusCode);
        die($this->json->encode([
            'success' => false,
            'message' => (string)$message,
        ]));
    }

    private function jsonSuccess(array $payload = [])
    {
        $base = ['success' => true];
        die($this->json->encode(array_merge($base, $payload)));
    }

    public function init()
    {
        $this->requireGodAdmin();
        // 1Gov: Tenant Management only, for the base Super Administrator; no subscriptions, packages, plugin controls or payments
        $task = strtolower((string)(explode('/', (string)Tangerine365\lib\Get::req('r', DOTY_STRING, ''))[2] ?? ''));
        if (is1Gov() && (!isBaseSuperAdmin() || !in_array($task, self::ONEGOV_TASKS, true))) {
            $this->auditDenied($task);
            http_response_code(403);
            accessDenied();
        }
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
        switch ($res = Tangerine365\lib\Get::req('result', DOTY_STRING, '')) {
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
        $courseLibrary = $this->model->getCourseLibrary();

        $viewfile = 'packages';
        if(isBaseSuperAdmin()){
            $viewfile = 'show';
        }

        $this->render($viewfile, [
            'packages' => $packages,
            'activePackage' => $activePackage,
            'paymentSettings' => $this->model->getPaymentSettings(),
            'model' => $this->model,
            'courseLibrary' => $courseLibrary
        ]);
    }

    public function tenant_plugins()
    {
        switch ($res = Tangerine365\lib\Get::req('result', DOTY_STRING, '')) {
            case 'ok':
                Notification::success(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                Notification::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            default:
        }

        $tenantId = getCurrentTenantId();
        $activePackage = $this->model->getActiveSubscription($tenantId);
        $package = !empty($activePackage['package_id']) ? $this->model->getPackageById((int)$activePackage['package_id']) : [];
        $tenantDisabledPlugins = getTenantDisabledPlugins($tenantId);
        $tenantPlugins = !empty($package) ? $this->model->getTenantEntitledPlugins($tenantId) : [];
        $availablePlugins = !empty($tenantPlugins) ? $this->model->getAvailablePlugins($tenantPlugins, true) : [];

        $this->render('tenant_plugins', [
            'model' => $this->model,
            'currentTenant' => getCurrentTenantData(),
            'activePackage' => $activePackage,
            'package' => $package,
            'availablePlugins' => $availablePlugins,
            'tenantPlugins' => $tenantPlugins,
            'tenantDisabledPlugins' => $tenantDisabledPlugins,
        ]);
    }

    public function create_package()
    {
        $this->checkUserAccess();

        switch ($res = Tangerine365\lib\Get::req('result', DOTY_STRING, '')) {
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
            'package' => [
                'plugins' => $this->model->getRequiredPackagePlugins(),
            ],
            'availablePlugins' => $this->model->getAvailablePlugins(),
            'settings' => $this->model->getPaymentSettings()
        ]);
    }

    /** The tenant management actions kept on 1Gov: the list, a tenant's details, deleting a tenant (every tenant has every active plugin). */
    private const ONEGOV_TASKS = ['tenants', 'details', 'delete_tenant'];

    /** A refused tenant-administration request, so attempts (a tenant deletion above all) leave a trace. */
    private function auditDenied(string $task): void
    {
        $orgId = Tangerine365\lib\Get::req('orgId', DOTY_INT, 0);
        \Tangerine365\lib\Audit\AuditLog::record($task === 'delete_tenant' ? 'Tenant Deletion Denied' : 'Tenant Administration Denied', [
            'summary' => $task === 'delete_tenant' ? 'Attempt to delete a tenant refused' : 'Tenant administration page refused',
            'event_type' => $task === 'delete_tenant' ? 'tenant.delete_denied' : 'tenant.access_denied',
            'category' => 'tenant',
            'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED,
            'resource' => $orgId > 0 ? $this->auditTenantResource($orgId, (array)(new MultitenancyAdm())->getTenantDetails($orgId)) : null,
            'context' => ['Action' => $task ?: 'tenants'],
        ]);
    }

    /**
     * Audit event for a tenant-administration action.
     */
    private function auditTenant($action, $summary, $eventType, $ok, ?array $resource = null, array $context = [], array $changes = [])
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'tenant',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => $resource,
            'context' => $context,
            'changes' => $changes,
        ]);
    }

    private function auditTenantResource($orgId, array $details = []): array
    {
        return \Tangerine365\lib\Audit\AuditLog::resource('tenant', (int)$orgId, $details['title'] ?? $details['org_name'] ?? null, array_filter(['label' => 'Tenant', 'code' => $details['orgCode'] ?? '']));
    }

    private function auditPackageResource($id, $name): array
    {
        return \Tangerine365\lib\Audit\AuditLog::resource('subscription_package', $id ?: null, $name ?: null, ['label' => 'Subscription Package']);
    }

    private function checkUserAccess($redirect='index.php?r=adm/multitenancy/packages',$isAjax=false)
    {
        if(!isBaseSuperAdmin()){
            $this->auditDenied(strtolower((string)(explode('/', (string)Tangerine365\lib\Get::req('r', DOTY_STRING, ''))[2] ?? '')));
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
        $ok = (bool)$this->model->savePackage($this->requestObj);
        $this->auditTenant('Subscription Package Creation', 'Subscription package created', 'tenant.package_created', $ok, $this->auditPackageResource(null, $this->requestObj['name'] ?? ''), array_filter([
            'Trial' => !empty($this->requestObj['is_trial']) ? 'Yes' : '',
        ]));
        if ($ok) {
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
            'availablePlugins' => $this->model->getAvailablePlugins((array)($package['plugins'] ?? [])),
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

        $before = $this->model->getPackageById($id);
        $ok = (bool)$this->model->updatePackage($id, $this->requestObj);
        $this->auditTenant('Subscription Package Edit', 'Subscription package updated', 'tenant.package_updated', $ok, $this->auditPackageResource($id, $this->requestObj['name'] ?? ($before['name'] ?? '')), [], \Tangerine365\lib\Audit\AuditLog::diff((array)$before, (array)$this->requestObj, [
            'fields' => ['name', 'label', 'monthly_price', 'annual_discount', 'active_users_limit', 'admin_accounts_limit', 'course_limit', 'support_level', 'is_active', 'is_trial', 'trial_days'],
        ]));
        if ($ok) {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=err');
        }
    }

    public function delete_package()
    {
        $this->checkUserAccess();

        $id = $this->queryString['id'];

        $before = $this->model->getPackageById($id);
        $ok = (bool)$this->model->deletePackage($id);
        $this->auditTenant('Subscription Package Deletion', 'Subscription package deleted', 'tenant.package_deleted', $ok, $this->auditPackageResource($id, $before['name'] ?? ''));
        if ($ok) {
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

        $before = (array)$this->model->getPaymentSettings();
        $ok = (bool)$this->model->saveSettings($this->requestObj);
        $req = $this->requestObj;
        // enabled flags come from checkbox presence; *_secret_key values are redacted by AuditLog::diff()
        $after = [
            'currency_icon' => $req['currency_icon'] ?? null,
            'currency_code' => $req['currency_code'] ?? null,
            'flutterwave_enabled' => isset($req['flutterwave_payment']) ? '1' : '0',
            'flutterwave_public_key' => $req['flutterwave_public_key'] ?? null,
            'flutterwave_secret_key' => $req['flutterwave_secret_key'] ?? null,
            'paystack_enabled' => isset($req['paystack_payment']) ? '1' : '0',
            'paystack_public_key' => $req['paystack_public_key'] ?? null,
            'paystack_secret_key' => $req['paystack_secret_key'] ?? null,
        ];
        $this->auditTenant('Payment Settings Update', 'Subscription payment settings updated', 'tenant.payment_settings_updated', $ok,
            \Tangerine365\lib\Audit\AuditLog::resource('settings', null, 'Subscription payment settings', ['label' => 'Settings']), [],
            \Tangerine365\lib\Audit\AuditLog::diff($before, $after, ['values' => ['flutterwave_enabled' => ['0' => 'No', '1' => 'Yes'], 'paystack_enabled' => ['0' => 'No', '1' => 'Yes']]]));
        if ($ok) {
            Notification::success('Payment settings saved successfully', 'success');
        } else {
            Notification::error('Failed to save payment settings', 'error');
        }

        Util::jump_to('index.php?r=adm/multitenancy/settings');
    }

    public function save_tenant_plugins()
    {
        $tenantId = getCurrentTenantId();
        if (empty($tenantId)) {
            Notification::error('Tenant context not found');
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        }

        $activeSubscription = $this->model->getActiveSubscription($tenantId);
        if (!$activeSubscription || empty($activeSubscription['package_id'])) {
            Notification::error('No active subscription found for this tenant');
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        }

        $package = $this->model->getPackageById((int)$activeSubscription['package_id']);
        if (empty($package)) {
            Notification::error('Subscription package not found');
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        }

        $requestedPackageId = Tangerine365\lib\Get::req('package_id', DOTY_INT, 0);
        if ($requestedPackageId > 0 && (int)$requestedPackageId !== (int)$package['id']) {
            Notification::error('The selected package does not match the active tenant subscription');
            Util::jump_to('index.php?r=adm/multitenancy/packages');
        }

        $tenantPlugins = $this->model->getTenantEntitledPlugins($tenantId);
        $requestedDisabledPlugins = (array)Tangerine365\lib\Get::req('disabled_plugins', DOTY_MIXED, []);
        $requiredPlugins = method_exists($this->model, 'getRequiredPackagePlugins') ? $this->model->getRequiredPackagePlugins() : [];
        $disabledPlugins = array_values(array_diff(array_unique(array_intersect($requestedDisabledPlugins, $tenantPlugins)), $requiredPlugins));

        $previouslyDisabled = (array)$this->model->getTenantDisabledPlugins($tenantId);
        $ok = (bool)$this->model->saveTenantDisabledPlugins($tenantId, $disabledPlugins);
        $this->auditTenant('Tenant Plugin Preferences Update', 'Plugins disabled for the tenant changed', 'tenant.plugins_disabled_updated', $ok, $this->auditTenantResource($tenantId), array_filter([
            'Disabled' => implode(', ', array_diff($disabledPlugins, $previouslyDisabled)),
            'Re-enabled' => implode(', ', array_diff($previouslyDisabled, $disabledPlugins)),
            'Now Disabled' => implode(', ', $disabledPlugins) ?: 'None',
        ]));
        if ($ok) {
            Notification::success('Tenant plugin preferences saved successfully');
        } else {
            Notification::error('Failed to save tenant plugin preferences');
        }

        Util::jump_to('index.php?r=adm/multitenancy/tenant_plugins');
    }

    public function subscriptions()
    {
        $this->checkUserAccess();

        switch ($res = Tangerine365\lib\Get::req('result', DOTY_STRING, '')) {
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
        switch ($res = Tangerine365\lib\Get::req('result', DOTY_STRING, '')) {
            case 'ok':
                Notification::success(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                Notification::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            default:
        }

        $tenantId = null;
        if(!isBaseSuperAdmin()){
            $tenantId = getCurrentTenantId();
        }

        $this->render('transactions', [
            'payments' => $this->model->getSubscriptionPayments(['tenant_id' => $tenantId]),
            'model' => $this->model
        ]);
    }

    public function update_subscription_status()
    {
        $this->checkUserAccess(null, true);

        $subscriptionId = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $newStatus = Tangerine365\lib\Get::req('status', DOTY_STRING, '');

        if ($subscriptionId <= 0) {
            $this->jsonError('Invalid subscription ID', 400);
        }

        $validStatuses = ['active', 'suspended', 'canceled', 'pending', 'expired'];
        if (!in_array($newStatus, $validStatuses)) {
            $this->jsonError('Invalid status', 400);
        }

        try {
            $currentSubscription = $this->model->getSubscriptionById($subscriptionId);

            if (!$currentSubscription) {
                $this->jsonError('Subscription not found', 404);
            }

            $allowedTransitions = [
                'active' => ['suspended', 'canceled'],
                'suspended' => ['active', 'canceled'],
                'pending' => ['active', 'canceled'],
            ];

            if (isset($allowedTransitions[$currentSubscription['status']]) &&
                !in_array($newStatus, $allowedTransitions[$currentSubscription['status']])) {
                $this->jsonError("Cannot change status from {$currentSubscription['status']} to {$newStatus}", 400);
            }

            $result = $this->model->updateSubscriptionStatus($subscriptionId, $newStatus);
            $this->auditTenant('Tenant Subscription Status Change', 'Tenant subscription status changed', 'tenant.subscription_status_changed', (bool)$result,
                $this->auditTenantResource($currentSubscription['orgId'] ?? 0, $currentSubscription),
                ['Subscription ID' => $subscriptionId, 'Package' => $currentSubscription['package_name'] ?? ''],
                ['status' => ['label' => 'Status', 'old' => $currentSubscription['status'] ?? '', 'new' => $newStatus]]);

            if (!$result) {
                throw new Exception('Failed to update subscription status');
            }

            $output = [
                'message' => 'Subscription status updated successfully',
                'newStatus' => $newStatus,
                'newStatusLabel' => ucfirst($newStatus)
            ];
            $this->jsonSuccess($output);

        } catch (Exception $e) {
            $this->jsonError('Error updating subscription: ' . $e->getMessage(), 500);
        }
    }

    public function apply_subscription()
    {
        $this->checkUserAccess(null, true);

        try {
            $packageId = Tangerine365\lib\Get::req('package_id', DOTY_INT, 0);
            $tenantId = Tangerine365\lib\Get::req('tenant_id', DOTY_INT, 0);
            $billingCycle = Tangerine365\lib\Get::req('billing_cycle', DOTY_STRING, 'monthly');
            $startDate = Tangerine365\lib\Get::req('start_date', DOTY_MIXED, date('Y-m-d H:i:s'));

            if ($tenantId <= 0) {
                $this->jsonError('Invalid tenant ID', 400);
            }

            //check if package exist
            $subscription = $this->model->getPackageById($packageId);

            if (!$subscription) {
                $this->jsonError('Subscription Package not found', 404);
            }

            $subscriptionId = null;
            if ($subscription['is_trial']) {
                $subscriptionId = $this->model->applyTrial($tenantId, $startDate);
            } else {
                $subscriptionId = $this->model->applySubscription($tenantId, $packageId, $billingCycle, $startDate);
            }

            $this->auditTenant('Tenant Subscription Applied', 'Subscription package applied to tenant', 'tenant.subscription_applied', $subscriptionId > 0,
                $this->auditTenantResource($tenantId, (array)$this->model->getTenantDetails($tenantId)),
                array_filter([
                    'Package' => $subscription['name'] ?? '',
                    'Trial' => !empty($subscription['is_trial']) ? 'Yes' : 'No',
                    'Billing Cycle' => empty($subscription['is_trial']) ? $billingCycle : '',
                    'Start Date' => $startDate,
                    'Subscription ID' => $subscriptionId > 0 ? $subscriptionId : '',
                ]));
            if ($subscriptionId > 0) {
                $this->jsonSuccess([
                    'message' => 'Subscription applied successfully',
                    'subscriptionId' => $subscriptionId,
                ]);
            } else {
                $this->jsonError('Unable to apply subscription', 400);
            }
        } catch (Exception $e) {
            $this->jsonError('Error applying subscription: ' . $e->getMessage(), 400);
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
            $userRangeId = null;
            $courseLibraryEnabled = 0;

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
                } elseif ($field['variable_name'] === 'user_range_id') {
                    $userRangeId = !empty($field['value']) ? (int)$field['value'] : null;
                } elseif ($field['variable_name'] === 'course_library_enabled') {
                    $courseLibraryEnabled = !empty($field['value']) ? 1 : 0;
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

            if ($userRangeId) {
                $userRange = $this->model->getUserRangeById($userRangeId);
                if (empty($userRange)) {
                    Notification::error("Selected user range not found.");
                    Util::jump_to('index.php?r=adm/multitenancy/packages');
                    return;
                }
                if ((int)$userRange['package_id'] !== (int)$packageId) {
                    Notification::error("Selected user range does not belong to this package.");
                    Util::jump_to('index.php?r=adm/multitenancy/packages');
                    return;
                }
            }

            try {
                $paidAt = new \DateTime($responseData['data']['paid_at']);

                $transactionData = [
                    // the provider's own reference, not the one in the address: a variant of it must not count as new
                    'trx_ref' => $responseData['data']['reference'] ?? $txRef,
                    'amount' => intval($responseData['data']['amount']) / 100,
                    'currency' => $responseData['data']['currency'],
                    'payment_date' => $paidAt->format('Y-m-d H:i:s'),
                    'discount_amount' => ((float)$original_amount - (float)$discounted_amount),
                    'payment_method' => 'paystack',
                ];

                $this->model->applyPayment([
                    'tenant_id' => (int)$tenantId,
                    'package_id' => (int)$packageId,
                    'billing_cycle' => $billingCycle,
                    'start_date' => $startDate,
                    'user_range_id' => $userRangeId,
                    'course_library_enabled' => $courseLibraryEnabled,
                ], $transactionData);
                $this->auditTenant('Tenant Subscription Payment', 'Subscription payment received and subscription applied', 'tenant.subscription_applied', true,
                    $this->auditTenantResource($tenantId, (array) $this->model->getTenantDetails($tenantId)), [
                        'Payment Method' => 'paystack',
                        'Amount' => (string) $transactionData['amount'] . ' ' . (string) $transactionData['currency'],
                        'Transaction Reference' => (string) $txRef,
                        'Billing Cycle' => (string) $billingCycle,
                    ]);
            } catch (\Exception $e) {
                $this->auditTenant('Tenant Subscription Payment', 'Subscription payment received but not applied', 'tenant.subscription_applied', false,
                    $this->auditTenantResource($tenantId), [
                        'Payment Method' => 'paystack',
                        'Amount' => (string) $responseData['data']['amount'] . ' ' . (string) $responseData['data']['currency'],
                        'Transaction Reference' => (string) $txRef,
                        'Reason' => $e->getMessage(),
                    ]);
                Notification::error('Your payment could not be applied: ' . $e->getMessage() . '. Please contact support with the reference ' . htmlspecialchars((string) $txRef, ENT_QUOTES, 'UTF-8') . '.');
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
            $userRangeId = !empty($metadata['user_range_id']) ? (int)$metadata['user_range_id'] : null;
            $courseLibraryEnabled = !empty($metadata['course_library_enabled']) ? 1 : 0;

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

            if ($userRangeId) {
                $userRange = $this->model->getUserRangeById($userRangeId);
                if (empty($userRange)) {
                    Notification::error("Selected user range not found.");
                    Util::jump_to('index.php?r=adm/multitenancy/packages');
                    return;
                }
                if ((int)$userRange['package_id'] !== (int)$packageId) {
                    Notification::error("Selected user range does not belong to this package.");
                    Util::jump_to('index.php?r=adm/multitenancy/packages');
                    return;
                }
            }

            try {
                $paidAt = new \DateTime($responseData['data']['created_at']);

                $transactionData = [
                    // the provider's own reference, not the one in the address: a variant of it must not count as new
                    'trx_ref' => $responseData['data']['tx_ref'] ?? $txRef,
                    'amount' => $responseData['data']['amount'],
                    'currency' => $responseData['data']['currency'],
                    'payment_date' => $paidAt->format('Y-m-d H:i:s'),
                    'discount_amount' => ((float)$original_amount - (float)$discounted_amount),
                    'payment_method' => 'flutterwave',
                ];

                $this->model->applyPayment([
                    'tenant_id' => (int)$tenantId,
                    'package_id' => (int)$packageId,
                    'billing_cycle' => $billingCycle,
                    'start_date' => $startDate,
                    'user_range_id' => $userRangeId,
                    'course_library_enabled' => $courseLibraryEnabled,
                ], $transactionData);
                $this->auditTenant('Tenant Subscription Payment', 'Subscription payment received and subscription applied', 'tenant.subscription_applied', true,
                    $this->auditTenantResource($tenantId, (array) $this->model->getTenantDetails($tenantId)), [
                        'Payment Method' => 'flutterwave',
                        'Amount' => (string) $transactionData['amount'] . ' ' . (string) $transactionData['currency'],
                        'Transaction Reference' => (string) $txRef,
                        'Billing Cycle' => (string) $billingCycle,
                    ]);
            } catch (\Exception $e) {
                $this->auditTenant('Tenant Subscription Payment', 'Subscription payment received but not applied', 'tenant.subscription_applied', false,
                    $this->auditTenantResource($tenantId), [
                        'Payment Method' => 'flutterwave',
                        'Amount' => (string) $responseData['data']['amount'] . ' ' . (string) $responseData['data']['currency'],
                        'Transaction Reference' => (string) $txRef,
                        'Reason' => $e->getMessage(),
                    ]);
                Notification::error('Your payment could not be applied: ' . $e->getMessage() . '. Please contact support with the reference ' . htmlspecialchars((string) $txRef, ENT_QUOTES, 'UTF-8') . '.');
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
        $orgId = Tangerine365\lib\Get::req('orgId', DOTY_INT, 0);

        if (!$orgId) {
            Notification::error('Invalid Tenant ID');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }

        $tenantDetails = $this->model->getTenantDetails($orgId);

        if (empty($tenantDetails)) {
            Notification::error('Tenant details not found. Please try again.');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }

        $view = ['tenant' => $tenantDetails, 'insights' => $this->model->getTenantInsights($orgId)];
        if (is1Gov()) { // no subscriptions or plugin access there
            $this->render('tenant_details', $view);
            return;
        }
        $this->render('tenant_details', $view + [
            'availablePlugins' => $this->model->getAvailablePlugins([], false, false),
            'tenantPackagePlugins' => $this->model->getTenantPackagePlugins($orgId),
            'tenantExtraPlugins' => $this->model->getTenantExtraPlugins($orgId),
            'requiredPlugins' => $this->model->getRequiredPackagePlugins(),
        ]);
    }

    public function save_tenant_extra_plugins()
    {
        $this->checkUserAccess(null);

        $orgId = Tangerine365\lib\Get::req('orgId', DOTY_INT, 0);
        if (!$orgId) {
            Notification::error('Invalid Tenant ID');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }

        $tenantDetails = $this->model->getTenantDetails($orgId);
        if (empty($tenantDetails)) {
            Notification::error('Tenant details not found. Please try again.');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }

        $requestedPlugins = (array)Tangerine365\lib\Get::req('extra_plugins', DOTY_MIXED, []);
        $packagePlugins = $this->model->getTenantPackagePlugins($orgId);
        $requiredPlugins = $this->model->getRequiredPackagePlugins();
        $extraPlugins = array_values(array_diff(array_unique($requestedPlugins), $packagePlugins, $requiredPlugins));

        $previousExtra = (array)$this->model->getTenantExtraPlugins($orgId);
        $ok = (bool)$this->model->saveTenantExtraPlugins($orgId, $extraPlugins);
        $this->auditTenant('Tenant Plugin Access Update', 'Extra plugins granted to tenant changed', 'tenant.plugins_extra_updated', $ok, $this->auditTenantResource($orgId, $tenantDetails), array_filter([
            'Granted' => implode(', ', array_diff($extraPlugins, $previousExtra)),
            'Revoked' => implode(', ', array_diff($previousExtra, $extraPlugins)),
            'Extra Plugins' => implode(', ', $extraPlugins) ?: 'None',
        ]));
        if ($ok) {
            Notification::success('Tenant plugin access saved successfully');
        } else {
            Notification::error('Failed to save tenant plugin access');
        }

        Util::jump_to('index.php?r=adm/multitenancy/details&orgId=' . (int)$orgId);
    }

    public function delete_tenant()
    {
        $this->checkUserAccess(null,true);

        $orgId = Tangerine365\lib\Get::req('orgId', DOTY_INT, 0);
        $isAjax = Tangerine365\lib\Get::req('is_ajax', DOTY_INT, 0);

        if (!$orgId) {
            if ($isAjax) {
                echo json_encode(['success' => false, 'message' => 'Invalid request']);
                exit;
            }
            Notification::error('Invalid request');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }

        $tenantDetails = (array)$this->model->getTenantDetails($orgId); // read before it is deleted
        // what the deletion removes, counted before it happens: the audit entry is the only record left of it
        $count = static function (string $sql): int {
            $res = sql_query($sql);
            $row = $res ? sql_fetch_row($res) : false;

            return $row ? (int)$row[0] : 0;
        };
        $deletion = array_filter([
            'Tenant' => $tenantDetails['title'] ?? '',
            'Code' => $tenantDetails['orgCode'] ?? '',
            'Domain' => $tenantDetails['domain'] ?? '',
            'Tenant Admin' => ltrim((string)($tenantDetails['admin_userid'] ?? ''), '/'),
        ]) + [
            'Users Deleted' => $count('SELECT COUNT(*) FROM core_user WHERE tenant_id = ' . (int)$orgId),
            'Courses Deleted' => $count('SELECT COUNT(*) FROM learning_course WHERE tenant_id = ' . (int)$orgId),
            'Catalogues Deleted' => $count('SELECT COUNT(*) FROM learning_catalogue WHERE tenant_id = ' . (int)$orgId),
        ];
        try {
            $this->model->deleteTenant($orgId);
            \Tangerine365\lib\Audit\AuditLog::record('Tenant Deletion', [
                'summary' => 'Tenant ' . ($tenantDetails['title'] ?? $orgId) . ' deleted with its users, courses and settings',
                'event_type' => 'tenant.deleted',
                'category' => 'tenant',
                'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS,
                'severity' => 'warning', // irreversible: everything of the tenant is gone
                'resource' => $this->auditTenantResource($orgId, $tenantDetails),
                'context' => $deletion,
            ]);
            if ($isAjax) {
                echo json_encode(['success' => true, 'message' => 'Tenant deleted successfully']);
                exit;
            }
            Notification::success('Tenant deleted successfully.');
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        } catch (Exception $e) {
            \Tangerine365\lib\Audit\AuditLog::record('Tenant Deletion Failed', [
                'summary' => 'Tenant ' . ($tenantDetails['title'] ?? $orgId) . ' could not be deleted (its database changes were rolled back)',
                'event_type' => 'tenant.delete_failed',
                'category' => 'tenant',
                'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => $this->auditTenantResource($orgId, $tenantDetails),
                'context' => $deletion + ['Error' => $e->getMessage()],
            ]);
            if ($isAjax) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit;
            }
            Notification::error($e->getMessage());
            Util::jump_to('index.php?r=adm/multitenancy/tenants');
        }
    }

    public function save_course_library()
    {
        $this->checkUserAccess();

        $ok = (bool)$this->model->saveCourseLibrary($this->requestObj);
        $this->auditTenant('Course Library Settings Update', 'Subscription course library settings updated', 'tenant.course_library_updated', $ok);
        if ($ok) {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/multitenancy/packages&result=err');
        }
    }

}
