<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class MultitenancyAdm extends Model
{
    protected $db;
    protected $table;

    const FEATURE_MAP = [
        'certificate' => 'Certificate support',
        'custom_branding' => 'Custom branding',
        'custom_domain_ssl' => 'Custom domain + SSL',
        'mobile_access' => 'Mobile access',
        'api_access' => 'API access',
        'sso' => 'SSO integration',
        'custom_homepage' => 'Homepage customization',
        'success_manager' => 'Success manager',
    ];

    const REQUIRED_PACKAGE_PLUGINS = [
        'Tangerine365Auth',
        'SupportDesk'
    ];

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    private function validateBillingCycle($billingCycle)
    {
        $billingCycle = strtolower(trim((string)$billingCycle));
        if ($billingCycle === 'yearly') {
            $billingCycle = 'annual';
        }

        if (!in_array($billingCycle, ['monthly', 'annual'], true)) {
            throw new \InvalidArgumentException("Invalid billing cycle. Must be 'monthly' or 'annual'");
        }

        return $billingCycle;
    }

    private function normalizeLimitValue($value)
    {
        $value = (int)$value;
        return $value === 0 ? -1 : $value;
    }

    private function normalizePackageLimits(array $package)
    {
        foreach (['active_users_limit', 'admin_accounts_limit', 'course_limit'] as $field) {
            if (isset($package[$field])) {
                $package[$field] = $this->normalizeLimitValue($package[$field]);
            }
        }

        return $package;
    }

    public function getRequiredPackagePlugins()
    {
        return self::REQUIRED_PACKAGE_PLUGINS;
    }

    private function normalizePackagePlugins($plugins)
    {
        if (!is_array($plugins)) {
            $plugins = [];
        }

        $plugins = array_merge($plugins, self::REQUIRED_PACKAGE_PLUGINS);

        return array_values(array_unique(array_filter(array_map('strval', $plugins), static function ($plugin) {
            return trim($plugin) !== '';
        })));
    }

    private function normalizePluginList($plugins)
    {
        if (!is_array($plugins)) {
            $plugins = [];
        }

        return array_values(array_unique(array_filter(array_map('strval', $plugins), static function ($plugin) {
            return trim($plugin) !== '';
        })));
    }

    private function getTenantPluginSetting($tenantId, $paramName)
    {
        $tenantId = (int)$tenantId;
        $paramName = sanitizeData($paramName);

        if ($tenantId <= 0 || $paramName === '') {
            return [];
        }

        $query = "SELECT param_value FROM core_setting WHERE tenant_id = " . $tenantId . " AND param_name = '" . $paramName . "' LIMIT 1";
        $res = sql_query($query);

        if (!$res || sql_num_rows($res) <= 0) {
            return [];
        }

        $row = sql_fetch_assoc($res);
        $value = (string)($row['param_value'] ?? '');
        if ($value === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            return $this->normalizePluginList($decoded);
        }

        return $this->normalizePluginList(array_map('trim', explode(',', $value)));
    }

    private function saveTenantPluginSetting($tenantId, $paramName, array $plugins)
    {
        $tenantId = (int)$tenantId;
        $paramName = sanitizeData($paramName);

        if ($tenantId <= 0 || $paramName === '') {
            return false;
        }

        $plugins = $this->normalizePluginList($plugins);
        $value = sanitizeData(json_encode($plugins));
        $now = date('Y-m-d H:i:s');

        $existing = sql_query("SELECT id FROM core_setting WHERE tenant_id = " . $tenantId . " AND param_name = '" . $paramName . "' LIMIT 1");
        if ($existing && sql_num_rows($existing) > 0) {
            $row = sql_fetch_assoc($existing);
            $id = (int)($row['id'] ?? 0);

            return (bool)sql_query("UPDATE core_setting SET param_value = '" . $value . "', updated_at = '" . $now . "' WHERE id = " . $id);
        }

        return (bool)sql_query("INSERT INTO core_setting (
            param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info, tenant_id, created_at, updated_at
        ) VALUES (
            '" . $paramName . "', '" . $value . "', 'string', 65535, 'tenant_plugins', 0, 0, 1, 1, '', " . $tenantId . ", '" . $now . "', '" . $now . "'
        )");
    }

    public function getTenantExtraPlugins($tenantId)
    {
        return $this->getTenantPluginSetting($tenantId, 'tenant_extra_plugins');
    }

    public function saveTenantExtraPlugins($tenantId, array $plugins)
    {
        $availablePlugins = array_keys($this->getAvailablePlugins([], false, false));
        $plugins = array_intersect($this->normalizePluginList($plugins), $availablePlugins);

        return $this->saveTenantPluginSetting($tenantId, 'tenant_extra_plugins', $plugins);
    }

    public function getTenantDisabledPlugins($tenantId)
    {
        return $this->getTenantPluginSetting($tenantId, 'tenant_disabled_plugins');
    }

    public function saveTenantDisabledPlugins($tenantId, array $plugins)
    {
        $plugins = array_diff($this->normalizePluginList($plugins), self::REQUIRED_PACKAGE_PLUGINS);

        return $this->saveTenantPluginSetting($tenantId, 'tenant_disabled_plugins', $plugins);
    }

    public function getTenantPackagePlugins($tenantId)
    {
        $activeSubscription = $this->getActiveSubscription($tenantId);
        if (!$activeSubscription || empty($activeSubscription['package_id'])) {
            return [];
        }

        $package = $this->getPackageById((int)$activeSubscription['package_id']);
        if (empty($package)) {
            return [];
        }

        return $this->normalizePackagePlugins($package['plugins'] ?? []);
    }

    public function getTenantEntitledPlugins($tenantId)
    {
        return $this->normalizePackagePlugins(array_merge(
            $this->getTenantPackagePlugins($tenantId),
            $this->getTenantExtraPlugins($tenantId)
        ));
    }

    public function getAvailablePlugins(array $selectedPlugins = [], $installedOnly = false, $limitForCurrentTenant = true)
    {
        $plugins = [];
        $limitToSelectedPlugins = $limitForCurrentTenant
            && function_exists('isCloudInstance')
            && isCloudInstance()
            && function_exists('isTenantInstance')
            && isTenantInstance();

        $query = "SELECT name, title FROM core_plugin WHERE active = 1 ORDER BY priority ASC, title ASC";
        if ($limitToSelectedPlugins) {
            $selectedPlugins = array_values(array_unique(array_filter(array_map('strval', $selectedPlugins), static function ($name) {
                return trim($name) !== '';
            })));

            if (empty($selectedPlugins)) {
                return [];
            }

            $quotedPlugins = array_map(static function ($name) {
                return "'" . sanitizeData($name) . "'";
            }, $selectedPlugins);

            $query = "SELECT name, title FROM core_plugin WHERE active = 1 AND name IN (" . implode(',', $quotedPlugins) . ") ORDER BY priority ASC, title ASC";
        }

        $res = sql_query($query);

        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $name = (string)($row['name'] ?? '');
                if ($name === '') {
                    continue;
                }

                $title = trim((string)($row['title'] ?? ''));
                $plugins[$name] = $title !== '' ? $title : $name;
            }
        }

        if (!$installedOnly) {
            // Keep legacy/disabled saved plugins selectable when editing a package.
            foreach ($selectedPlugins as $name) {
                $name = (string)$name;
                if ($name !== '' && !isset($plugins[$name])) {
                    $plugins[$name] = $name;
                }
            }
        }

        return $plugins;
    }

    private function validateUserPricingRanges(array $userRanges, int $activeUsersLimit): bool
    {
        foreach ($userRanges as $range) {
            $minUsers = intval($range['min_users'] ?? 0);
            $maxUsers = intval($range['max_users'] ?? 0);
            $price = floatval($range['monthly_price'] ?? 0);

            if ($minUsers < 1 || $maxUsers < $minUsers || $price < 0) {
                return false;
            }

            if ($activeUsersLimit != -1 && $maxUsers > $activeUsersLimit) {
                return false;
            }
        }

        return true;
    }


    public function savePackage($post)
    {
        $res = false;

        $name = sanitizeData($post['name']);
        $description = sanitizeData($post['description']);
        $label = !empty($post['label']) ? "'" . sanitizeData($post['label']) . "'" : 'NULL';
        $hide_price = $post['hide_price'] ? 1 : 0;
        $monthly_price = !empty($post['monthly_price']) ? floatval($post['monthly_price']) : 'NULL';
        $annual_discount = !empty($post['annual_discount']) ? floatval($post['annual_discount']) : 'NULL';
        $active_users_limit = isset($post['unlimited_active_users']) ? -1 : intval($post['active_users_limit']);
        $admin_accounts_limit = isset($post['unlimited_admin_accounts']) ? -1 : intval($post['admin_accounts_limit']);
        $course_limit = isset($post['unlimited_courses']) ? -1 : intval($post['course_limit']);
        $support_level = isset($post['support_level']) ? sanitizeData($post['support_level']) : 'basic';
        $call_to_action = isset($post['call_to_action']) ? sanitizeData($post['call_to_action']) : 'free_trial';
        $is_active = isset($post['is_active']) ? intval($post['is_active']) : 1;
        $is_trial = isset($post['is_trial']) ? intval($post['is_trial']) : 0;
        $trial_days = isset($post['trial_days']) ? intval($post['trial_days']) : 'NULL';

        $features = [];
        $checked_features = isset($post['features']) ? $post['features'] : [];
        foreach (self::FEATURE_MAP as $key => $val) {
            $features[$key] = in_array($key, $checked_features) ? true : false;
        }
        $features_json = sanitizeData(json_encode($features));

        $plugins = $this->normalizePackagePlugins($post['plugins'] ?? []);
        $plugins_json = sanitizeData(json_encode($plugins));

        $userRanges = $post['user_ranges'] ?? [];
        if (!$this->validateUserPricingRanges($userRanges, $active_users_limit)) {
            return false;
        }
        $now = date('Y-m-d H:i:s');

        try {
            sql_query('START TRANSACTION');

            $query = "
                INSERT INTO core_subscription_packages (
                    name, description, label, hide_price, monthly_price, annual_discount,
                    active_users_limit, admin_accounts_limit, course_limit,
                    support_level, call_to_action, features, plugins, is_active, is_trial, trial_days, created_at
                ) VALUES (
                    '" . $name . "',
                    '" . $description . "',
                " . $label . ",
                " . $hide_price . ",
                " . $monthly_price . ",
                " . $annual_discount . ",
                " . $active_users_limit . ",
                " . $admin_accounts_limit . ",
                " . $course_limit . ",
                    '" . $support_level . "',
                    '" . $call_to_action . "',
                '" . $features_json . "',
                '" . $plugins_json . "',
                " . $is_active . ",
                " . $is_trial . ",
                " . $trial_days . ",
                    '" . date('Y-m-d H:i:s') . "'
                )
            ";

            if (!sql_query($query)) {
                sql_query('ROLLBACK');
                return false;
            }

           $packageId = sql_insert_id();

            foreach ($userRanges as $range) {
                $query = "
                    INSERT INTO core_subscription_package_user_ranges (
                        package_id, min_users, max_users, monthly_price, created_at, updated_at
                    ) VALUES (
                        " . intval($packageId) . ",
                        " . intval($range['min_users']) . ",
                        " . intval($range['max_users']) . ",
                        " . floatval($range['monthly_price']) . ",
                        '" . $now . "',
                        '" . $now . "'
                    )
                ";

                if (!sql_query($query)) {
                    sql_query('ROLLBACK');
                    return false;
                }
            }
            sql_query('COMMIT');

            return true;
        } catch (Exception $e) {
            sql_query('ROLLBACK');
            return false;
        }
    }

    public function updatePackage($id, $post)
    {
        if (empty($id)) {
            return false;
        }

        $name = sanitizeData($post['name']);
        $description = sanitizeData($post['description']);
        $label = !empty($post['label']) ? "'" . sanitizeData($post['label']) . "'" : 'NULL';
        $hide_price = $post['hide_price'] ? 1 : 0;
        $monthly_price = !empty($post['monthly_price']) ? floatval($post['monthly_price']) : 'NULL';
        $annual_discount = !empty($post['annual_discount']) ? floatval($post['annual_discount']) : 'NULL';
        $active_users_limit = isset($post['unlimited_active_users']) ? -1 : intval($post['active_users_limit']);
        $admin_accounts_limit = isset($post['unlimited_admin_accounts']) ? -1 : intval($post['admin_accounts_limit']);
        $course_limit = isset($post['unlimited_courses']) ? -1 : intval($post['course_limit']);
        $support_level = isset($post['support_level']) ? sanitizeData($post['support_level']) : 'basic';
        $call_to_action = isset($post['call_to_action']) ? sanitizeData($post['call_to_action']) : 'free_trial';
        $is_active = isset($post['is_active']) ? intval($post['is_active']) : 1;
        $is_trial = isset($post['is_trial']) ? intval($post['is_trial']) : 0;
        $trial_days = isset($post['trial_days']) ? intval($post['trial_days']) : 'NULL';

        $features = [];
        $checked_features = isset($post['features']) ? $post['features'] : [];
        foreach (self::FEATURE_MAP as $key => $val) {
            $features[$key] = in_array($key, $checked_features) ? true : false;
        }
        $features_json = sanitizeData(json_encode($features));

        $plugins = $this->normalizePackagePlugins($post['plugins'] ?? []);
        $plugins_json = sanitizeData(json_encode($plugins));
        $userRanges = $post['user_ranges'] ?? [];

        if (!$this->validateUserPricingRanges($userRanges, $active_users_limit)) {
            return false;
        }

        try {
            sql_query('START TRANSACTION');
            $query = "
            UPDATE core_subscription_packages SET
                name = '" . $name . "',
                description = '" . $description . "',
                label = " . $label . ",
                hide_price = " . $hide_price . ",
                monthly_price = " . $monthly_price . ",
                annual_discount = " . $annual_discount . ",
                active_users_limit = " . $active_users_limit . ",
                admin_accounts_limit = " . $admin_accounts_limit . ",
                course_limit = " . $course_limit . ",
                support_level = '" . $support_level . "',
                call_to_action = '" . $call_to_action . "',
                features = '" . $features_json . "',
                plugins = '" . $plugins_json . "',
                is_active = " . $is_active . ",
                is_trial = " . $is_trial . ",
                trial_days = " . $trial_days . ",
                updated_at = '" . date('Y-m-d H:i:s') . "'
            WHERE id = " . $id;

            if (!sql_query($query)) {
                sql_query('ROLLBACK');
                return false;
            }

            if (!empty($post['user_ranges_saved'])) {
                $retainedRangeIds = [];
                foreach ($userRanges as $range) {
                    $rangeId = (int)($range['id'] ?? 0);
                    if ($rangeId > 0) {
                        $retainedRangeIds[] = $rangeId;
                    }
                }

                $removedRangeScope = 'package_id = ' . $id;
                if (!empty($retainedRangeIds)) {
                    $removedRangeScope .= ' AND id NOT IN (' . implode(',', $retainedRangeIds) . ')';
                }
                $activeSubscription = $this->activeUserRangeSubscriptionCondition('core_subscription_package_user_ranges.id');
                $usedRanges = sql_query('SELECT min_users, max_users FROM core_subscription_package_user_ranges WHERE '
                    . $removedRangeScope . ' AND ' . $activeSubscription);
                if (!$usedRanges) {
                    sql_query('ROLLBACK');
                    return false;
                }
                $usedRange = sql_fetch_assoc($usedRanges);
                if ($usedRange) {
                    sql_query('ROLLBACK');
                    Notification::error('Cannot delete user range ' . (int)$usedRange['min_users'] . ' - ' . (int)$usedRange['max_users']
                        . ': it is used by an active subscription.');
                    return false;
                }
                $deleteRanges = 'DELETE FROM core_subscription_package_user_ranges WHERE ' . $removedRangeScope
                    . ' AND NOT ' . $activeSubscription;
                if (!sql_query($deleteRanges)) {
                    sql_query('ROLLBACK');
                    return false;
                }
            }

            $now = date('Y-m-d H:i:s');

            foreach ($userRanges as $range) {
                $rangeId = intval($range['id'] ?? 0);
                $minUsers = intval($range['min_users'] ?? 0);
                $maxUsers = intval($range['max_users'] ?? 0);
                $rangePrice = floatval($range['monthly_price'] ?? 0);

                if ($rangeId > 0) {
                    $range_query = "
                        UPDATE core_subscription_package_user_ranges SET
                            min_users = " . $minUsers . ",
                            max_users = " . $maxUsers . ",
                            monthly_price = " . $rangePrice . ",
                            updated_at = '" . $now . "'
                        WHERE id = " . $rangeId . "
                        AND package_id = " . $id;

                    if (!sql_query($range_query)) {
                        sql_query('ROLLBACK');
                        return false;
                    }
                } else {
                    $range_query = "
                        INSERT INTO core_subscription_package_user_ranges (
                            package_id,
                            min_users,
                            max_users,
                            monthly_price,
                            created_at,
                            updated_at
                        ) VALUES (
                            " . $id . ",
                            " . $minUsers . ",
                            " . $maxUsers . ",
                            " . $rangePrice . ",
                            '" . $now . "',
                            '" . $now . "'
                        )
                    ";

                    if (!sql_query($range_query)) {
                        sql_query('ROLLBACK');
                        return false;
                    }
                }
            }

        sql_query('COMMIT');

        return true;
        } catch (Exception $e) {
            sql_query('ROLLBACK');
            return false;
        }
    }

    public function getAllPackages($onlyActive = false, $excludeTrial = false)
    {
        $where = 'WHERE 1';

        if ($onlyActive) {
            $where .= " AND is_active = 1";
        }

        if ($excludeTrial) {
            $where .= " AND is_trial = 0";
        }

        $result = sql_query("SELECT * FROM core_subscription_packages $where ORDER BY id ASC");
        $packages = [];

        while ($row = sql_fetch_assoc($result)) {
            $row['features'] = json_decode($row['features'], true);
            $row['plugins'] = $this->normalizePackagePlugins(json_decode($row['plugins'], true));
            $row = $this->normalizePackageLimits($row);
            $row['user_ranges'] = [];

            $rangeResult = sql_query("
                SELECT id, min_users, max_users, monthly_price
                FROM core_subscription_package_user_ranges
                WHERE package_id = " . intval($row['id']) . "
                ORDER BY min_users ASC
            ");

            while ($range = sql_fetch_assoc($rangeResult)) {
                $row['user_ranges'][] = $range;
            }
            $packages[] = $row;
        }

        return $packages;
    }

    public function getPackageById($id)
    {
        if (empty($id)) {
            return [];
        }

        $result = sql_query("SELECT * FROM core_subscription_packages WHERE id = '$id'");
        $package = [];

        if ($result && sql_num_rows($result) > 0) {
            $package = sql_fetch_assoc($result);
            $package['features'] = json_decode($package['features'], true);
            $package['plugins'] = $this->normalizePackagePlugins(json_decode($package['plugins'], true));
            $package = $this->normalizePackageLimits($package);
            $package['user_ranges'] = [];

            $activeSubscription = $this->activeUserRangeSubscriptionCondition('r.id');
            $rangesResult = sql_query("SELECT r.*, CASE WHEN $activeSubscription THEN 1 ELSE 0 END AS has_active_subscription
                FROM core_subscription_package_user_ranges r WHERE r.package_id = '$id' ORDER BY r.min_users ASC");
            while ($rangesResult && $range = sql_fetch_assoc($rangesResult)) {
                $package['user_ranges'][] = $range;
            }
        }

        return $package;
    }

    public function deletePackage($id)
    {
        try {
            $id = (int)$id;

            $package = $this->getPackageById($id);
            if (!$package) {
                throw new Exception('Package not found');
            }

            $inUse = $this->checkPackageInUse($id);
            if ($inUse) {
                Notification::error('Cannot delete package - it is currently in use');
                throw new Exception('Cannot delete package - it is currently in use');
            }

            sql_start_transaction();  
            $range_query = "DELETE FROM core_subscription_package_user_ranges WHERE package_id = " . $id;
            $range_result = sql_query($range_query);

            if (!$range_result) {
                throw new Exception('Failed to delete package ranges');
            }

            $query = "DELETE FROM core_subscription_packages WHERE id = " . $id;
            $result = sql_query($query);

            if (!$result) {
                throw new Exception('Failed to delete package');
            }
            
            sql_commit();

            return (bool)$result;
        } catch (Exception $e) {
            sql_rollback();
            return false;
        }
    }

    public function checkPackageInUse($packageId)
    {
        $inUse = 0;

        $res = sql_query("SELECT COUNT(*) as count FROM core_tenant_subscriptions WHERE package_id = '" . (int)$packageId . "' AND status IN ('active', 'pending', 'suspended') LIMIT 1");

        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $inUse = (int)$row['count'];
        }

        return $inUse > 0;
    }


    public function getExistingTrialPackage($excludeId = null)
    {
        $query = "SELECT id, name FROM core_subscription_packages WHERE is_trial = 1";
        if ($excludeId) {
            $query .= " AND id != " . (int)$excludeId;
        }
        $result = sql_query($query);
        return sql_fetch_assoc($result);
    }

    public function getTrialPackage()
    {
        $query = "SELECT * FROM core_subscription_packages WHERE is_trial = 1 AND is_active = 1 LIMIT 1";
        $result = sql_query($query);
        $package = sql_fetch_assoc($result);

        if ($package) {
            $package['features'] = json_decode($package['features'], true);
            $package['plugins'] = $this->normalizePackagePlugins(json_decode($package['plugins'], true));
        }

        return $package;
    }

    public function getPaymentSettings()
    {
        $query = "SELECT * FROM core_subscription_payment_settings LIMIT 1";
        $result = sql_query($query);
        return sql_fetch_assoc($result);
    }

    public function formatCurrency($amount)
    {
        $settings = $this->getPaymentSettings();
        $formatted = '';

        $number = number_format((float)$amount, 2);

        if (!empty($settings['currency_icon'])) {
            $formatted .= $settings['currency_icon'];
        }

        $formatted .= $number;

        return $formatted;
    }

    public function getCurrencyIcon()
    {
        $settings = $this->getPaymentSettings();
        return $settings['currency_icon'] ?? '$';
    }

    public function getFeatureLabel($featureKey)
    {
        return self::FEATURE_MAP[$featureKey] ?? ucfirst(str_replace('_', ' ', $featureKey));
    }

    public function saveSettings($data)
    {
        $current = $this->getPaymentSettings();
        $id = $current ? $current['id'] : null;

        $currencyIcon = sql_encodeStringForDB($data['currency_icon']);
        $currencyCode = sanitizeData($data['currency_code']);
        $flutterwaveEnabled = isset($data['flutterwave_payment']) ? 1 : 0;
        $flutterwavePublicKey = isset($data['flutterwave_public_key']) ? sanitizeData($data['flutterwave_public_key']) : null;
        $flutterwaveSecretKey = isset($data['flutterwave_secret_key']) ? sanitizeData($data['flutterwave_secret_key']) : null;
        $paystackEnabled = isset($data['paystack_payment']) ? 1 : 0;
        $paystackPublicKey = isset($data['paystack_public_key']) ? sanitizeData($data['paystack_public_key']) : null;
        $paystackSecretKey = isset($data['paystack_secret_key']) ? sanitizeData($data['paystack_secret_key']) : null;

        if ($id) {
            $query = "UPDATE core_subscription_payment_settings SET
                currency_icon = " . $currencyIcon . ",
                currency_code = '" . $currencyCode . "',
                flutterwave_enabled = " . $flutterwaveEnabled . ",
                flutterwave_public_key = " . ($flutterwavePublicKey ? "'" . $flutterwavePublicKey . "'" : "NULL") . ",
                flutterwave_secret_key = " . ($flutterwaveSecretKey ? "'" . $flutterwaveSecretKey . "'" : "NULL") . ",
                paystack_enabled = " . $paystackEnabled . ",
                paystack_public_key = " . ($paystackPublicKey ? "'" . $paystackPublicKey . "'" : "NULL") . ",
                paystack_secret_key = " . ($paystackSecretKey ? "'" . $paystackSecretKey . "'" : "NULL") . ",
                updated_at = '" . date('Y-m-d H:i:s') . "'
                WHERE id = " . $id;
        } else {
            $query = "INSERT INTO core_subscription_payment_settings (
                currency_icon, currency_code,
                flutterwave_enabled, flutterwave_public_key, flutterwave_secret_key,
                paystack_enabled, paystack_public_key, paystack_secret_key
            ) VALUES (
                " . $currencyIcon . ",
                '" . $currencyCode . "',
                " . $flutterwaveEnabled . ",
                " . ($flutterwavePublicKey ? "'" . $flutterwavePublicKey . "'" : "NULL") . ",
                " . ($flutterwaveSecretKey ? "'" . $flutterwaveSecretKey . "'" : "NULL") . ",
                " . $paystackEnabled . ",
                " . ($paystackPublicKey ? "'" . $paystackPublicKey . "'" : "NULL") . ",
                " . ($paystackSecretKey ? "'" . $paystackSecretKey . "'" : "NULL") . "
            )";
        }

        return sql_query($query);
    }

    public function installDefaultPackage($clean = true)
    {
        $defaultPlugins = $this->normalizePackagePlugins(array_keys($this->getAvailablePlugins()));

        $packages = [
            [
                'name' => '14 days Trial',
                'description' => 'Try all features for 14 days with no commitment',
                'label' => 'Free Trial',
                'hide_price' => 1,
                'monthly_price' => 0,
                'annual_discount' => 0,
                'active_users_limit' => 10,
                'admin_accounts_limit' => 2,
                'course_limit' => 50,
                'support_level' => 'basic',
                'call_to_action' => 'free_trial',
                'features' => [
                    'certificate' => true,
                    'custom_branding' => true,
                    'custom_domain_ssl' => false,
                    'mobile_access' => true,
                    'api_access' => true,
                    'sso' => true,
                    'custom_homepage' => true,
                    'success_manager' => false
                ],
                'plugins' => $defaultPlugins,
                'is_active' => 1,
                'is_trial' => 1,
                'trial_days' => 14
            ],
            [
                'name' => 'Starter',
                'description' => 'Perfect for small teams getting started',
                'label' => 'Popular',
                'hide_price' => 0,
                'monthly_price' => 49,
                'annual_discount' => 10,
                'active_users_limit' => 100,
                'admin_accounts_limit' => 5,
                'course_limit' => 1000,
                'support_level' => 'basic',
                'call_to_action' => 'free_trial',
                'features' => [
                    'certificate' => true,
                    'custom_branding' => false,
                    'custom_domain_ssl' => false,
                    'mobile_access' => true,
                    'api_access' => false,
                    'sso' => false,
                    'custom_homepage' => false,
                    'success_manager' => false
                ],
                'plugins' => $defaultPlugins,
                'is_active' => 1,
                'is_trial' => 0,
                'trial_days' => null
            ],
            [
                'name' => 'Growth',
                'description' => 'For growing organizations with multiple teams',
                'label' => 'Best Value',
                'hide_price' => 0,
                'monthly_price' => 149,
                'annual_discount' => 15,
                'active_users_limit' => 500,
                'admin_accounts_limit' => 10,
                'course_limit' => 0,
                'support_level' => 'priority',
                'call_to_action' => 'free_trial',
                'features' => [
                    'certificate' => true,
                    'custom_branding' => true,
                    'custom_domain_ssl' => true,
                    'mobile_access' => true,
                    'api_access' => true,
                    'sso' => false,
                    'custom_homepage' => true,
                    'success_manager' => false
                ],
                'plugins' => $defaultPlugins,
                'is_active' => 1,
                'is_trial' => 0,
                'trial_days' => null
            ],
            [
                'name' => 'Scale',
                'description' => 'For large organizations with advanced needs',
                'label' => null,
                'hide_price' => 0,
                'monthly_price' => 499,
                'annual_discount' => 20,
                'active_users_limit' => 1000,
                'admin_accounts_limit' => 25,
                'course_limit' => 0,
                'support_level' => 'priority',
                'call_to_action' => 'free_trial',
                'features' => [
                    'certificate' => true,
                    'custom_branding' => true,
                    'custom_domain_ssl' => true,
                    'mobile_access' => true,
                    'api_access' => true,
                    'sso' => true,
                    'custom_homepage' => true,
                    'success_manager' => true
                ],
                'plugins' => $defaultPlugins,
                'is_active' => 1,
                'is_trial' => 0,
                'trial_days' => null
            ],
            [
                'name' => 'Enterprise',
                'description' => 'Custom solution for large enterprises with special requirements',
                'label' => null,
                'hide_price' => 1,
                'monthly_price' => null,
                'annual_discount' => null,
                'active_users_limit' => 0,
                'admin_accounts_limit' => 0,
                'course_limit' => 0,
                'support_level' => 'dedicated',
                'call_to_action' => 'contact_sales',
                'features' => [
                    'certificate' => true,
                    'custom_branding' => true,
                    'custom_domain_ssl' => true,
                    'mobile_access' => true,
                    'api_access' => true,
                    'sso' => true,
                    'custom_homepage' => true,
                    'success_manager' => true
                ],
                'plugins' => $defaultPlugins,
                'is_active' => 1,
                'is_trial' => 0,
                'trial_days' => null
            ]
        ];

        if ($clean) {
            sql_query("TRUNCATE TABLE core_subscription_packages");
        }

        foreach ($packages as $package) {
            // Use null coalescing and casting for safety
            $label = empty($package['label']) ? 'NULL' : "'" . sanitizeData($package['label']) . "'";
            $monthly_price = empty($package['monthly_price']) ? 'NULL' : (float)$package['monthly_price'];
            $annual_discount = empty($package['annual_discount']) ? 'NULL' : (float)$package['annual_discount'];
            $trial_days = empty($package['trial_days']) ? 'NULL' : (int)$package['trial_days'];

            $query = "
                INSERT INTO core_subscription_packages (
                    name, description, label, hide_price, monthly_price, annual_discount,
                    active_users_limit, admin_accounts_limit, course_limit,
                    support_level, call_to_action, features, plugins, is_active, is_trial, trial_days, created_at
                ) VALUES (
                    '" . sanitizeData($package['name']) . "',
                    '" . sanitizeData($package['description']) . "',
                    $label,
                    '" . (int)$package['hide_price'] . "',
                    $monthly_price,
                    $annual_discount,
                    '" . (int)$package['active_users_limit'] . "',
                    '" . (int)$package['admin_accounts_limit'] . "',
                    '" . (int)$package['course_limit'] . "',
                    '" . sanitizeData($package['support_level']) . "',
                    '" . sanitizeData($package['call_to_action']) . "',
                    '" . sanitizeData(json_encode($package['features'])) . "',
                    '" . sanitizeData(json_encode($this->normalizePackagePlugins($package['plugins']))) . "',
                    '" . (int)$package['is_active'] . "',
                    '" . (int)$package['is_trial'] . "',
                    $trial_days,
                    '" . date('Y-m-d H:i:s') . "'
                )
            ";

            sql_query($query);
        }

    }

    public function createSubscription(array $data)
    {
        $required = ['tenant_id', 'package_id', 'start_date', 'renewal_date', 'status'];
        foreach ($required as $field) {
            if (!isset($data[$field])) {
                throw new \InvalidArgumentException("Missing required field: {$field}");
            }
        }

        $defaults = [
            'billing_cycle' => 'monthly',
            'price_per_cycle' => 0.00,
            'end_date' => null,
            'is_trial' => 0,
            'trial_ends_at' => null,
            'user_range_id' => null,
            'course_library_enabled' => 0
        ];
        $data = array_merge($defaults, $data);

        $tenantId = (int)$data['tenant_id'];
        $packageId = (int)$data['package_id'];
        $billingCycle = $this->validateBillingCycle($data['billing_cycle']);
        $price = (float)$data['price_per_cycle'];
        $startDate = $data['start_date'];
        $endDate = !empty($data['end_date']) ? "'" . $data['end_date'] . "'" : 'NULL';
        $renewalDate = $data['renewal_date'];
        $status = $data['status'];
        $isTrial = (int)$data['is_trial'];
        $trialEndsAt = $data['trial_ends_at'] ? "'" . $data['trial_ends_at'] . "'" : 'NULL';
        $currentdate = date('Y-m-d H:i:s');
        $userRangeId = !empty($data['user_range_id']) ? (int)$data['user_range_id'] : 'NULL';
        $courseLibraryEnabled = !empty($data['course_library_enabled']) ? 1 : 0;

        $query = "INSERT INTO core_tenant_subscriptions
              (tenant_id, package_id, billing_cycle, price_per_cycle,
               start_date, end_date, renewal_date, status,
               is_trial, trial_ends_at, created_at,updated_at, user_range_id, course_library_enabled)
              VALUES
              ($tenantId, $packageId, '$billingCycle', $price,
               '$startDate', $endDate, '$renewalDate', '$status',
               $isTrial, $trialEndsAt, '$currentdate', '$currentdate', $userRangeId, $courseLibraryEnabled)";

        try {
            $result = sql_query($query);
            if (!$result) {
                throw new \RuntimeException("Failed to create subscription");
            }
            list($subscriptionId) = sql_fetch_row(sql_query(sql_get_last_id()));
            return $subscriptionId;
        } catch (\Exception $e) {
            throw new \RuntimeException("Error: " . $e->getMessage());
        }
    }

    public function applyTrial($tenantId, $startDate = null)
    {
        $trialPackage = $this->getTrialPackage();

        if (!$trialPackage) {
            throw new \Exception('No trial package configured');
        }

        $trialDays = $trialPackage['trial_days'];
        $startDate = $startDate ? new \DateTime($startDate) : new \DateTime();
        $endDate = (clone $startDate)->modify("+{$trialDays} days");


        $subscriptionData = [
            'tenant_id' => $tenantId,
            'package_id' => $trialPackage['id'],
            'is_trial' => 1,
            'trial_ends_at' => $endDate->format('Y-m-d H:i:s'),
            'start_date' => $startDate->format('Y-m-d H:i:s'),
            'end_date' => $endDate->format('Y-m-d H:i:s'),
            'renewal_date' => $endDate->format('Y-m-d H:i:s'),
            'status' => 'active',
            'price_per_cycle' => 0.00,
            'billing_cycle' => 'monthly',
        ];

        $subscriptionId = $this->createSubscription($subscriptionData);

        //$this->sendTrialWelcomeEmail($tenantId, $endDate);

        return $subscriptionId;
    }

    public function applySubscription($tenantId, $packageId, $billingCycle = 'monthly', $startDate = null, $userRangeId = null, $courseLibraryEnabled = 0)
    {
        $tenantId = (int)$tenantId;
        $packageId = (int)$packageId;
        $userRangeId = !empty($userRangeId) ? (int)$userRangeId : null;
        $courseLibraryEnabled = !empty($courseLibraryEnabled) ? 1 : 0;

        if ($tenantId <= 0 || $packageId <= 0) {
            throw new \InvalidArgumentException("Invalid tenant ID or subscription ID");
        }

        $billingCycle = $this->validateBillingCycle($billingCycle);

        $subscription = $this->getPackageById($packageId);
        if (!$subscription) {
            throw new \RuntimeException("Subscription package not found");
        }

        $existingSubscription = $this->getActiveSubscription($tenantId);

        $startDate = $startDate ? date('Y-m-d H:i:s', strtotime($startDate)) : date('Y-m-d H:i:s');
        $renewalDate = $this->calculateRenewalDate($startDate, $billingCycle);

        $userRange = null;
        if ($userRangeId) {
            $userRange = $this->getUserRangeById($userRangeId);
            if (empty($userRange)) {
                throw new \RuntimeException("Selected user range not found");
            }

            if ((int)$userRange['package_id'] !== $packageId) {
                throw new \RuntimeException( "Selected user range does not belong to this package");
            }
        }
        $courseLibraryPrice = 0.0;
        if ($courseLibraryEnabled) {
            $courseLibrary = $this->getCourseLibrary();

            if (empty($courseLibrary)) {
                throw new \RuntimeException("Course Library configuration not found");
            }

            if (empty($courseLibrary['active'])) {
                throw new \RuntimeException("Course Library is not currently available");
            }

            $courseLibraryPrice = (float)$courseLibrary['price'];
        }
        $price = $this->cyclePrice($subscription, $billingCycle, $userRange, $courseLibraryPrice);

        $subscriptionData = [
            'tenant_id' => $tenantId,
            'package_id' => $packageId,
            'billing_cycle' => $billingCycle,
            'price_per_cycle' => $price,
            'start_date' => $startDate,
            'end_date' => $renewalDate,
            'renewal_date' => $renewalDate,
            'status' => 'active',
            'is_trial' => 0,
            'user_range_id' => $userRangeId
        ];

        try {
            $newSubscriptionId = $this->createSubscription($subscriptionData);

            if ($newSubscriptionId && $existingSubscription) {
                sql_query("UPDATE core_tenant_subscriptions SET status = 'expired', end_date = '$startDate' WHERE id = " . (int)$existingSubscription['id']);
            }

            $this->logSubscriptionActivation($tenantId, $packageId, $billingCycle);

            return $newSubscriptionId;
        } catch (\Exception $e) {
            throw new \RuntimeException("Failed to apply subscription: " . $e->getMessage());
        }
    }

    /** What one billing cycle costs, the same sum the checkout page shows (views/multitenancy/packages.php). */
    private function cyclePrice(array $package, string $billingCycle, ?array $userRange, float $courseLibraryPrice): float
    {
        $monthly = (float)($userRange ? $userRange['monthly_price'] : $package['monthly_price']) + $courseLibraryPrice;
        if ($this->validateBillingCycle($billingCycle) === 'annual') {
            return round($monthly * 12 * (1 - (float)($package['annual_discount'] ?? 0) / 100), 2);
        }

        return round($monthly, 2);
    }

    /**
     * Applies the subscription a tenant paid for and records the payment, both or neither. The order comes from the
     * browser through the payment provider, so the price is worked out again here and compared with what was paid.
     *
     * @param array $order tenant_id, package_id, billing_cycle, start_date, user_range_id, course_library_enabled
     * @param array $paid  trx_ref, amount, currency, payment_date, payment_method, discount_amount (from the provider)
     *
     * @throws \RuntimeException when the payment does not cover the order or was used before
     */
    public function applyPayment(array $order, array $paid): int
    {
        $package = $this->getPackageById((int)$order['package_id']);
        if (!$package || !empty($package['is_trial']) || !empty($package['hide_price'])) {
            throw new \RuntimeException('This package cannot be bought online');
        }
        if (empty($order['user_range_id']) && !empty($package['user_ranges'])) {
            throw new \RuntimeException('No user range was selected for this package');
        }

        $currency = (string)($this->getPaymentSettings()['currency_code'] ?? '');
        if ($currency !== '' && strcasecmp($currency, (string)$paid['currency']) !== 0) {
            throw new \RuntimeException('The payment currency does not match');
        }

        sql_start_transaction();
        try {
            $used = sql_query("SELECT id FROM core_subscription_payments WHERE trx_ref = '" . sanitizeData($paid['trx_ref']) . "'");
            if ($used && sql_fetch_assoc($used)) {
                throw new \RuntimeException('This payment was already used');
            }

            // applySubscription checks the user range and the course library, and stores the price of the cycle
            $subscriptionId = (int)$this->applySubscription($order['tenant_id'], $order['package_id'], $order['billing_cycle'],
                $order['start_date'], $order['user_range_id'], $order['course_library_enabled']);
            // the browser rounds the price itself: allow a difference of 0.01
            if (round((float)$paid['amount'] + 0.01, 2) < $this->getSubscriptionPrice($subscriptionId)) {
                throw new \RuntimeException('The amount paid is less than the price of the subscription');
            }

            // trx_ref is unique in the database, so of two requests with the same reference only one gets past this
            $this->createSubscriptionPayment($paid + [
                'subscription_id' => $subscriptionId,
                'billing_period_start' => $order['start_date'],
                'billing_period_end' => $this->calculateRenewalDate($order['start_date'], $order['billing_cycle']),
                'status' => 'successful',
            ]);
            sql_commit();
        } catch (\Throwable $e) {
            sql_rollback();
            throw $e;
        }

        return $subscriptionId;
    }

    private function getSubscriptionPrice(int $subscriptionId): float
    {
        $row = sql_fetch_assoc(sql_query('SELECT price_per_cycle FROM core_tenant_subscriptions WHERE id = ' . $subscriptionId));
        if (!$row) {
            throw new \RuntimeException('The subscription was not saved');
        }

        return (float)$row['price_per_cycle'];
    }

    public function calculateRenewalDate($startDate, $billingCycle)
    {
        $billingCycle = $this->validateBillingCycle($billingCycle);
        $date = new \DateTime($startDate);
        $interval = ($billingCycle === 'annual') ? 'P1Y' : 'P1M';
        $date->add(new \DateInterval($interval));
        return $date->format('Y-m-d H:i:s');
    }

    public function getActiveSubscription($tenantId)
    {
        $currentDate = date('Y-m-d H:i:s');

        $query = "SELECT * FROM core_tenant_subscriptions
              WHERE tenant_id = " . (int)$tenantId . "
              AND status = 'active'
              AND (end_date IS NULL OR end_date > '$currentDate')";

        $result = sql_query($query);
        return sql_fetch_assoc($result);
    }

    private function logSubscriptionActivation($tenantId, $packageId, $billingCycle)
    {
        $currentDate = date('Y-m-d H:i:s');
        $storageBillingCycle = $this->validateBillingCycle($billingCycle);

        $query = "INSERT INTO core_subscription_activation_logs
              (tenant_id, subscription_id, billing_cycle, activation_date)
              VALUES
              (" . (int)$tenantId . ", " . (int)$packageId . ",
               '" . $storageBillingCycle . "', '$currentDate')";
        sql_query($query);
    }

    public function getSubscriptions(array $filters = [])
    {
        $currentDate = date('Y-m-d H:i:s');

        $query = "SELECT
                s.*,
                p.name as package_name,
                p.description as package_description,
                p.monthly_price as package_monthly_price,
                p.annual_discount as package_annual_discount,
                p.features as package_features,
                p.plugins as package_plugins,
                d.orgId,
                d.orgCode,
                d.title as org_name,
                d.domain as org_domain,
                ur.min_users,
                ur.max_users
              FROM core_tenant_subscriptions s
              JOIN core_subscription_packages p ON s.package_id = p.id
              JOIN core_domain_configs d ON s.tenant_id = d.orgId
              LEFT JOIN core_subscription_package_user_ranges ur  ON s.user_range_id = ur.id
              WHERE 1=1";

        if (!empty($filters['tenant_id'])) {
            $query .= " AND s.tenant_id = " . (int)$filters['tenant_id'];
        }

        if (!empty($filters['status'])) {
            $validStatuses = ['active', 'pending', 'canceled', 'expired', 'suspended'];
            if (in_array($filters['status'], $validStatuses)) {
                $query .= " AND s.status = '" . $filters['status'] . "'";
            }
        }

        if (!empty($filters['is_trial'])) {
            $query .= " AND s.is_trial = " . (int)(bool)$filters['is_trial'];
        }

        if (!empty($filters['active_only'])) {
            $query .= " AND s.status = 'active' AND (s.end_date IS NULL OR s.end_date > '$currentDate')";
        }

        $query .= " ORDER BY s.start_date DESC";

        $result = sql_query($query);

        $subscriptions = [];
        while ($row = sql_fetch_assoc($result)) {
            $row['package_features'] = json_decode($row['package_features'], true);
            $row['package_plugins'] = $this->normalizePackagePlugins(json_decode($row['package_plugins'], true));
            if ($row['is_trial']) {
                $now = time();
                $trialEnd = strtotime($row['trial_ends_at']);
                $daysRemaining = round(($trialEnd - $now) / (60 * 60 * 24));
                $row['trial_days_remaining'] = max(0, $daysRemaining);
            }

            $row['start_date_formatted'] = date('M j, Y', strtotime($row['start_date']));
            $row['renewal_date_formatted'] = date('M j, Y', strtotime($row['renewal_date']));
            if ($row['min_users'] !== null && $row['max_users'] !== null) {
                $row['user_range'] = $row['min_users'] . ' - ' . $row['max_users'];
            } else {
                $row['user_range'] = null;
            }

            $subscriptions[] = $row;
        }

        return $subscriptions;
    }

    public function getSubscriptionById($subscriptionId)
    {
        if (empty($subscriptionId)) {
            return [];
        }

        $query = "SELECT
                s.*,
                p.name as package_name,
                p.description as package_description,
                p.monthly_price as package_monthly_price,
                p.annual_discount as package_annual_discount,
                p.features as package_features,
                p.plugins as package_plugins,
                d.orgId,
                d.orgCode,
                d.title as org_name,
                d.domain as org_domain
              FROM core_tenant_subscriptions s
              JOIN core_subscription_packages p ON s.package_id = p.id
              JOIN core_domain_configs d ON s.tenant_id = d.orgId
              WHERE s.id = '$subscriptionId'";

        $result = sql_query($query);
        $subscription = [];

        if ($result && sql_num_rows($result) > 0) {
            $subscription = sql_fetch_assoc($result);
        }

        return $subscription;
    }

    public function updateSubscriptionStatus($subscriptionId, $status)
    {
        $currentDate = date('Y-m-d H:i:s');

        $query = "UPDATE core_tenant_subscriptions
              SET status = '$status', updated_at = '$currentDate'
              WHERE id = '$subscriptionId'";
        $res = sql_query($query);

        return (bool)$res;
    }

    public function createSubscriptionPayment(array $paymentData)
    {
        $query = "INSERT INTO core_subscription_payments (subscription_id,trx_ref,amount,currency,payment_date,billing_period_start,billing_period_end,status,discount_amount,payment_method,created_at) VALUES (
            '" . $paymentData['subscription_id'] . "',
            '" . sanitizeData($paymentData['trx_ref']) . "',
            '" . $paymentData['amount'] . "',
            '" . sanitizeData($paymentData['currency']) . "',
            '" . $paymentData['payment_date'] . "',
            '" . $paymentData['billing_period_start'] . "',
            '" . $paymentData['billing_period_end'] . "',
            '" . $paymentData['status'] . "',
            '" . (float)$paymentData['discount_amount'] . "',
            '" . $paymentData['payment_method'] . "',
            '" . date('Y-m-d H:i:s') . "')";

        try {
            $result = sql_query($query);
            if (!$result) {
                throw new \RuntimeException("Failed to create subscription payment");
            }
            list($paymentId) = sql_fetch_row(sql_query(sql_get_last_id()));
            return $paymentId;
        } catch (\Exception $e) {
            throw new \RuntimeException("Error: " . $e->getMessage());
        }
    }

    public function getSubscriptionPayments(array $filters = [])
    {
        $query = "SELECT
                p.*,
                s.tenant_id,
                t.title as tenant_name,
                t.domain as tenant_domain,
                pk.name as package_name,
                ur.min_users,
                ur.max_users
              FROM core_subscription_payments p
              JOIN core_tenant_subscriptions s ON p.subscription_id = s.id
              JOIN core_domain_configs t ON s.tenant_id = t.orgId
              JOIN core_subscription_packages pk ON s.package_id = pk.id
              LEFT JOIN core_subscription_package_user_ranges ur  ON s.user_range_id = ur.id
              WHERE 1=1";

        $params = [];

        if (!empty($filters['subscription_id'])) {
            $query .= " AND p.subscription_id = " . (int)$filters['subscription_id'];
        }

        if (!empty($filters['tenant_id'])) {
            $query .= " AND s.tenant_id = " . (int)$filters['tenant_id'];
        }

        if (!empty($filters['status'])) {
            $validStatuses = ['pending', 'completed', 'failed', 'refunded', 'disputed'];
            if (in_array($filters['status'], $validStatuses)) {
                $query .= " AND p.status = '" . $filters['status'] . "'";
            }
        }

        if (!empty($filters['date_from'])) {
            $query .= " AND p.payment_date >= '" . $filters['date_from'] . "'";
        }

        if (!empty($filters['date_to'])) {
            $query .= " AND p.payment_date <= '" . $filters['date_to'] . "'";
        }

        $query .= " ORDER BY p.payment_date DESC";

        if (!empty($filters['limit'])) {
            $query .= " LIMIT " . (int)$filters['limit'];
        }

        $res = sql_query($query);

        $payments = [];
        while ($row = sql_fetch_assoc($res)) {
            $row['payment_date_formatted'] = date('M j, Y', strtotime($row['payment_date']));
            $row['period_formatted'] = date('M j, Y', strtotime($row['billing_period_start'])) . ' - ' .
                date('M j, Y', strtotime($row['billing_period_end']));

            $row['net_amount'] = $row['amount'] - ($row['discount_amount'] ?? 0);
            if ($row['min_users'] !== null && $row['max_users'] !== null) {
                $row['user_range'] = $row['min_users'] . ' - ' . $row['max_users'];
            } else {
                $row['user_range'] = null;
            }

            $payments[] = $row;
        }

        return $payments;
    }


    public function getAllTenants()
    {
        $tenants = [];

        $currentDate = date('Y-m-d H:i:s');
        $query = "SELECT d.orgId, d.title, d.domain, d.orgCode, d.created_at,
                  COUNT(u.idst) as user_count,
                  MAX(u.lastenter) as last_activity,
                  p.name as package_name,
                  CASE WHEN EXISTS (
                      SELECT 1 FROM core_setting cs
                      WHERE cs.tenant_id = d.orgId
                        AND cs.param_name = 'tenant_unmanaged'
                        AND LOWER(COALESCE(cs.param_value, '')) IN ('1', 'true', 'yes')
                  ) THEN 1 ELSE 0 END as is_unmanaged
                  FROM core_domain_configs d
                  LEFT JOIN core_user u ON u.tenant_id = d.orgId
                  LEFT JOIN (
                      SELECT s1.tenant_id, s1.package_id
                      FROM core_tenant_subscriptions s1
                      INNER JOIN (
                          SELECT tenant_id, MAX(start_date) AS max_start_date
                          FROM core_tenant_subscriptions
                          WHERE status = 'active'
                            AND (end_date IS NULL OR end_date > '" . $currentDate . "')
                          GROUP BY tenant_id
                      ) latest ON latest.tenant_id = s1.tenant_id AND latest.max_start_date = s1.start_date
                      WHERE s1.status = 'active'
                        AND (s1.end_date IS NULL OR s1.end_date > '" . $currentDate . "')
                  ) s ON s.tenant_id = d.orgId
                  LEFT JOIN core_subscription_packages p ON p.id = s.package_id
                  GROUP BY d.orgId, d.title, d.domain, d.orgCode, d.created_at, p.name
                  ORDER BY d.created_at DESC";

        $res = sql_query($query);

        if ($res) {
            while ($row = sql_fetch_assoc($res)) {
                $row['tenant_url'] = TenantContext::getTenantDomainUrl($row['domain']);
                $tenants[] = $row;
            }
        }

        return $tenants;
    }

    public function getTenantDetails(int $orgId)
    {
        $tenantData = [];

        $query = "SELECT
                d.orgId,
                d.orgCode,
                d.title,
                d.domain,
                d.created_at,
                u.idst as admin_idst,
                u.userid as admin_userid,
                u.firstname as admin_firstname,
                u.lastname as admin_lastname,
                u.email as admin_email
             FROM core_domain_configs d
             LEFT JOIN core_user u ON d.admin_idst = u.idst
             WHERE d.orgId = " . (int)$orgId;

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $tenantData = sql_fetch_assoc($res);
            $tenantData['tenant_url'] = TenantContext::getTenantDomainUrl($tenantData['domain']);

            if (!empty($tenantData['admin_idst'])) {
                $tenantData['admin_user'] = [
                    'idst' => $tenantData['admin_idst'],
                    'userid' => $tenantData['admin_userid'],
                    'firstname' => $tenantData['admin_firstname'],
                    'lastname' => $tenantData['admin_lastname'],
                    'email' => $tenantData['admin_email']
                ];

                $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
                $tenantData['admin_user']['username'] = $aclManager->relativeId($tenantData['admin_user']['userid']);

                unset(
                    $tenantData['admin_idst'],
                    $tenantData['admin_userid'],
                    $tenantData['admin_firstname'],
                    $tenantData['admin_lastname'],
                    $tenantData['admin_email']
                );
            }
        }

        $query = "SELECT
                s.id,
                p.name as package_name,
                s.status,
                s.start_date,
                s.end_date,
                r.min_users,
                r.max_users
             FROM core_tenant_subscriptions s
             JOIN core_subscription_packages p ON s.package_id = p.id
             LEFT JOIN core_subscription_package_user_ranges r ON s.user_range_id = r.id
             WHERE s.tenant_id = " . (int)$orgId . "
             ORDER BY s.start_date DESC
             LIMIT 1";

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $tenantData['subscription'] = sql_fetch_assoc($res);
        }

        $query = "SELECT idCatalogue, name
             FROM learning_catalogue
             WHERE tenant_id = " . (int)$orgId . "
             LIMIT 1";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $tenantData['catalogue'] = sql_fetch_assoc($res);
        }

        $query = "SELECT COUNT(idst) as user_count
             FROM core_user
             WHERE tenant_id = " . (int)$orgId;
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $countData = sql_fetch_assoc($res);
            $tenantData['user_count'] = $countData['user_count'];
        }

        //get total courses counts
        $query = "SELECT COUNT(idCourse) as total_courses
             FROM learning_course
             WHERE tenant_id = " . (int)$orgId;
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $countData = sql_fetch_assoc($res);
            $tenantData['total_courses'] = $countData['total_courses'];
        }

        $query = "SELECT MAX(lastenter) as last_activity
             FROM core_user
             WHERE tenant_id = " . (int)$orgId;
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $activityData = sql_fetch_assoc($res);
            $tenantData['last_activity'] = $activityData['last_activity'];
        }

        return $tenantData;
    }

    /**
     * Tenant details page extras: learning activity, admins and sub-nodes, 1Gov sign-ins, and recent audit events.
     */
    public function getTenantInsights(int $orgId): array
    {
        $one = static function (string $q) { $r = sql_query($q); return ($r && ($row = sql_fetch_assoc($r))) ? $row : []; };
        $all = static function (string $q) { $r = sql_query($q); $rows = []; while ($r && ($row = sql_fetch_assoc($r))) { $rows[] = $row; } return $rows; };
        $since = date('Y-m-d H:i:s', strtotime('-30 days'));

        // learning_courseuser.status 2 = completed
        $learning = $one("SELECT COUNT(*) AS enrolments, SUM(CASE WHEN cu.status = 2 THEN 1 ELSE 0 END) AS completions
            FROM learning_courseuser cu JOIN core_user u ON u.idst = cu.idUser WHERE u.tenant_id = " . $orgId);
        $learning += $one("SELECT COUNT(*) AS certificates FROM learning_certificate_assign ca JOIN core_user u ON u.idst = ca.id_user WHERE u.tenant_id = " . $orgId);
        $learning += $one("SELECT COUNT(*) AS active_30d FROM core_user WHERE tenant_id = " . $orgId . " AND lastenter >= '" . $since . "'");

        $sso = $one("SELECT COUNT(*) AS sso_users, MAX(lastenter) AS last_sso FROM core_user WHERE tenant_id = " . $orgId . " AND onegov_id IS NOT NULL AND onegov_id <> ''");

        if (is1Gov()) { // the role each user last signed in with through 1Gov
            $admins = $all("SELECT idst, userid, firstname, lastname, email, onegov_permission AS role FROM core_user
                WHERE tenant_id = " . $orgId . " AND onegov_permission IN ('Administrator', 'Super Administrator', 'Designated Super Administrator')
                ORDER BY onegov_permission DESC, firstname, lastname");
        } else { // the platform's admin levels
            $admins = $all("SELECT u.idst, u.userid, u.firstname, u.lastname, u.email,
                    CASE WHEN g.groupid = '" . ADMIN_GROUP_GODADMIN . "' THEN 'Super Administrator' ELSE 'Administrator' END AS role
                FROM core_user u
                JOIN core_group_members m ON m.idstMember = u.idst
                JOIN core_group g ON g.idst = m.idst AND g.groupid IN ('" . ADMIN_GROUP_GODADMIN . "', '" . ADMIN_GROUP_ADMIN . "')
                WHERE u.tenant_id = " . $orgId . "
                ORDER BY role DESC, u.firstname, u.lastname");
        }

        $base = $one("SELECT path FROM core_org_chart_tree WHERE idOrg = " . $orgId);
        $subNodes = empty($base['path']) ? 0 : (int) ($one("SELECT COUNT(*) AS n FROM core_org_chart_tree WHERE path LIKE '" . sql_escape_string($base['path']) . "/%'")['n'] ?? 0);

        $audit = $all("SELECT id, userid, action, detail, severity, created_at FROM core_auditlogs WHERE tenant_id = " . $orgId . " ORDER BY id DESC LIMIT 10");

        return [
            'enrolments' => (int) ($learning['enrolments'] ?? 0),
            'completions' => (int) ($learning['completions'] ?? 0),
            'certificates' => (int) ($learning['certificates'] ?? 0),
            'active_30d' => (int) ($learning['active_30d'] ?? 0),
            'sso_users' => (int) ($sso['sso_users'] ?? 0),
            'last_sso' => $sso['last_sso'] ?? null,
            'admins' => $admins,
            'sub_nodes' => $subNodes,
            'audit' => $audit,
        ];
    }

    public function deleteTenant($orgId)
    {
        if (!$orgId) {
            throw new Exception("Invalid tenant ID");
        }

        sql_start_transaction();

        try {
            $tenantData = TenantContext::getTenantByOrgId($orgId);

            $this->deleteTenantCourses($orgId);

            $this->deleteTenantUsers($orgId);

            sql_query("DELETE FROM core_setting WHERE tenant_id = " . (int)$orgId);

            sql_query("UPDATE core_tenant_subscriptions SET status='expired' WHERE tenant_id = " . (int)$orgId . " AND status IN('active','pending')");

            sql_query("DELETE FROM core_domain_configs WHERE orgId = " . (int)$orgId);

            require_once _adm_ . '/models/UsermanagementAdm.php';
            $adm = new UsermanagementAdm();
            $adm->deleteFolder((int)$orgId);

            sql_query("DELETE FROM core_org_chart_tree WHERE idOrg = " . (int)$orgId);
            sql_query("DELETE FROM %adm_org_chart WHERE id_dir = " . (int)$orgId);

            sql_commit();

            return true;
        } catch (Exception $e) {
            sql_rollback();
            throw $e;
        }
    }

    private function deleteTenantCourses($orgId)
    {
        $catalogues = [];
        $res = sql_query("SELECT idCatalogue FROM learning_catalogue WHERE tenant_id = " . (int)$orgId);
        while ($row = sql_fetch_assoc($res)) {
            $catalogues[] = $row['idCatalogue'];
        }

        if (!empty($catalogues)) {
            sql_query("DELETE FROM learning_catalogue_entry WHERE idCatalogue IN (" . implode(',', $catalogues) . ")");
            sql_query("DELETE FROM learning_catalogue_member WHERE idCatalogue IN (" . implode(',', $catalogues) . ")");
            sql_query("DELETE FROM learning_catalogue WHERE idCatalogue IN (" . implode(',', $catalogues) . ")");
        }

        $courses = [];
        $res = sql_query("SELECT idCourse FROM learning_course WHERE tenant_id = " . (int)$orgId);
        while ($row = sql_fetch_assoc($res)) {
            $courses[] = $row['idCourse'];
        }

        if (!empty($courses)) {
            require_once _lms_ . '/lib/lib.course.php';
            foreach ($courses as $courseId) {
                $course = new CourseAlms($courseId);
                $course->delCourse($courseId);
            }
        }
    }

    private function deleteTenantUsers($orgId)
    {
        $users = [];
        $res = sql_query("SELECT idst FROM core_user WHERE tenant_id = " . (int)$orgId);
        while ($row = sql_fetch_assoc($res)) {
            $users[] = $row['idst'];
        }

        if (!empty($users)) {
            $aclManager = new \Tangerine365ACLManager();
            foreach ($users as $userId) {
                $aclManager->deleteUser($userId);
            }
        }
    }

    private function activeUserRangeSubscriptionCondition(string $rangeReference): string
    {
        $currentDate = date('Y-m-d H:i:s');

        return "EXISTS (SELECT 1 FROM core_tenant_subscriptions s WHERE s.user_range_id = $rangeReference
            AND s.status = 'active' AND (s.end_date IS NULL OR s.end_date > '$currentDate'))";
    }

    public function getUserRangeById($rangeId)
    {
        $rangeId = (int)$rangeId;
        if ($rangeId <= 0) {
            return [];
        }
        $result = sql_query("SELECT * FROM core_subscription_package_user_ranges WHERE id = " . $rangeId);

        if (!$result || sql_num_rows($result) === 0) {
            return [];
        }

        return sql_fetch_assoc($result);
    }

    public function getCourseLibrary(): ?array
    {
        $query = "SELECT id, price, course_count, description, active FROM core_course_library ORDER BY id ASC";

        $result = sql_query($query);

        if (!$result) {
            return null;
        }

        $courseLibrary  = sql_fetch_assoc($result);

        return $courseLibrary  ?: null;
    }

    public function saveCourseLibrary($post)
    {
        $price = !empty($post['price']) ? floatval($post['price']) : 0;
        $course_count = isset($post['course_count']) ? intval($post['course_count']) : 0;
        $description = !empty($post['description']) ? sanitizeData($post['description']) : '';
        $active = isset($post['active']) ? intval($post['active']) : 0;

        $courseLibrary = $this->getCourseLibrary();
        $now = date('Y-m-d H:i:s');

        sql_start_transaction();

        try {
            if ($courseLibrary) {
                $query = "
                    UPDATE core_course_library
                    SET
                        price = " . $price . ",
                        course_count = " . $course_count . ",
                        description = '" . $description . "',
                        active = " . $active . ",
                        updated_at = '" . $now . "'
                    WHERE id = " . intval($courseLibrary['id']);

                if (!sql_query($query)) {
                    sql_rollback();
                    return false;
                }
            } else {
                $query = "
                    INSERT INTO core_course_library (
                        price,
                        course_count,
                        description,
                        active,
                        created_at,
                        updated_at
                    ) VALUES (
                        " . $price . ",
                        " . $course_count . ",
                        '" . $description . "',
                        " . $active . ",
                        '" . $now . "',
                        '" . $now . "'
                    )
                ";

                if (!sql_query($query)) {
                    sql_rollback();
                    return false;
                }
            }

            sql_commit();

            return true;
        } catch (Exception $e) {
            sql_rollback();
            return false;
        }
    }
}
