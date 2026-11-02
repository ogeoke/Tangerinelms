<?php
declare(strict_types=1);

use Tangerine365\lib\Encryption\SSLEncryption;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once _base_. '/appCore/models/AppsettingAdm.php';



class App_API extends API
{
    protected AppsettingAdm $model;
    public function __construct()
    {
        //do not request auth code or won't log user at beginning
        parent::__construct();
        $this->needAuthentication = false;
        $this->model = new AppsettingAdm();
    }
    public function settings(): array
    {
        try {
            $appSettings = $this->model->getSettings();
            http_response_code(200);
            return [
                "success" => true,
                "message" => "App Settings retrieved successfully",
                "data" => $appSettings
            ];
        } catch (\Exception $e) {
            http_response_code(500);
            return [
                "success" => false,
                "message" => $e->getMessage()
            ];
        }

    }

    public function banners(): array
    {
        try {
            $banners = $this->model->getBanners('active');
            http_response_code(200);
            return [
                "success" => true,
                "message" => "Banners retrieved successfully",
                "data" => $banners
            ];
        } catch (\Exception $e) {
            http_response_code(500);
            return [
                "success" => false,
                "message" => $e->getMessage()
            ];
        }
    }
}