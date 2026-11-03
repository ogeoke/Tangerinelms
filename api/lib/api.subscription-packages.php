<?php
/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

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
    
    public function index($params)
    {
        /* Lets the tangerinelms.com pricing page read this from the browser. */
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if (in_array($origin, ['https://tangerinelms.com', 'https://www.tangerinelms.com', 'http://localhost:3000'], true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
        }
        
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
