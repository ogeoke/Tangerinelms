```php
<?php
/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once _adm_ . '/models/MultitenancyAdm.php';

/**
 * Subscription Packages API for landing page.
 */
class Subscription_packages_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = false;
    }

    /**
     * Get subscription packages and course library for the landing page.
     *
     * Route: GET /api/packages
     *
     * @param array $params Request parameters
     * @return array Subscription packages and course library
     */
    public function index($params)
    {
        try {
            $model = new MultitenancyAdm();

            $packages = $model->getAllPackages(true, true);
            $courseLibrary = $model->getCourseLibrary();

            return [
                'success' => true,
                'message' => 'Subscription packages fetched successfully',
                'data' => [
                    'packages' => $packages,
                    'courseLibrary' => $courseLibrary,
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);

            return [
                'success' => false,
                'message' => 'An unexpected error occurred. Please try again later.',
            ];
        }
    }
}
