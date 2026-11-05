<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');


class LicmgrAlmsController extends AlmsController
{
    public const mod_name = 'licmgr';

    protected Services_JSON $json;
    protected LicmgrAlms $model;
    protected $queryString;
    protected $requestObj;

    public function init()
    {
        $this->model = new LicmgrAlms();
        $this->json = new Services_JSON();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();
        if(!isSpecialUser()){
            return;
        }
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/LicenseManager/Features/appLms/admin/views';
    }


    public function savelicense() {
        $serialKey = $this->requestObj['serial_key'] ?? '';
        $licenseKey = $this->requestObj['license_key'] ?? '';

        $output = [
            'success' => false,
            'message' => 'Invalid license key or serial number. Please check and try again!'
        ];

        if (empty($serialKey) || empty($licenseKey)) {
            echo $this->json->encode($output);
            exit;
        }

        $isValidLicense = \Plugin\LicenseManager\Licmgr::isLicenseValid($serialKey, $licenseKey);
        if (!$isValidLicense) {
            \Tangerine365\lib\Audit\AuditLog::record('License Update', [
                'summary' => 'Platform license update rejected: invalid license key or serial number (keys not logged)',
                'event_type' => 'license.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('license', null, 'Platform license', ['label' => 'License']),
                'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            ]);
        }
        if ($isValidLicense) {
            $res = $this->model->saveLicense($serialKey, $licenseKey);
            \Tangerine365\lib\Audit\AuditLog::record('License Update', [
                'summary' => $res ? 'Platform license updated (keys not logged)' : 'Platform license update failed (keys not logged)',
                'event_type' => 'license.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('license', null, 'Platform license', ['label' => 'License']),
                'result' => $res ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            ]);
            if ($res) {
                $output = [
                    'success' => true,
                    'message' => 'License has been updated successfully'
                ];
            } else {
                $output = [
                    'success' => false,
                    'message' => 'There was an error updating license. Please try again or contact support.'
                ];
            }
        }

        echo $this->json->encode($output);
        exit;
    }

    public function updatelicense(){
        echo \Plugin\LicenseManager\Licmgr::renderLicenseModal(true,true);
        exit;
    }

}
