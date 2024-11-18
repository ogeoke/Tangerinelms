<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2022 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');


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

        if (\Plugin\LicenseManager\Licmgr::isLicenseValid($serialKey, $licenseKey)) {
            $res = $this->model->saveLicense($serialKey, $licenseKey);
            if ($res) {
                $output = [
                    'success' => true,
                    'message' => 'License has been activated successfully'
                ];
            } else {
                $output = [
                    'success' => false,
                    'message' => 'There was an error activating the license. Please try again or contact support.'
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
