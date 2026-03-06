<?php
declare(strict_types=1);

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

class Roles_data_API extends API
{
    public function __construct()
    {
        parent::__construct();
        // Set to false if you don't want to require authentication
        $this->needAuthentication = false;
    }

    /**
     * Get list of available roles
     *
     * @return array
     */
    public function index(): array
    {
        try {
            $roles = $this->getRoles();

            http_response_code(200);
            return [
                'success' => true,
                'roles' => $roles
            ];
        } catch (\Exception $e) {
            http_response_code(500);
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get available roles in the system
     *
     * @return array
     */
    private function getRoles(): array
    {
        return [
            'Super Administrator',
            'Administrator',
            'User'
        ];
    }
}

