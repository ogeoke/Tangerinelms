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

use FormaLms\lib\FormaUser;
use FormaLms\lib\Get;

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once _base_ . '/api/lib/api.user.php';

/**
 * Profile API for mobile applications.
 */
class Profile_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
    }

    /**
     * Get the profile of the authenticated user.
     *
     * Route: GET /api/profile
     *
     * Reuses the existing FormaUser, User_API and UsermanagementAdm data.
     *
     * @param array $params Request parameters
     * @return array Profile data
     */
    public function index($params)
    {
        try {
            $currentUser = FormaUser::getCurrentUser();
            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return ['success' => false, 'message' => 'User is not authenticated'];
            }

            $idst = $currentUser->getIdSt();
            $userid = $currentUser->getUserId();

            $user_data = $this->aclManager->getUser($idst, false);

            // Custom fields (reuse existing userdetailsbyuserid logic)
            $customFields = [];
            $userApi = new User_API();
            $details = $userApi->call('userdetailsbyuserid', ['userid' => $userid]);
            if (!empty($details['success']) && !empty($details['details']['custom_fields'])) {
                $customFields = $details['details']['custom_fields'];
            }

            // Department / org chart folders
            $departments = [];
            try {
                require_once _adm_ . '/models/UsermanagementAdm.php';
                $userMan = new UsermanagementAdm();
                $folders = $userMan->getUserFolders($idst, \Lang::get());
                $departments = is_array($folders) ? array_values($folders) : [];
            } catch (\Throwable $e) {
                $departments = [];
            }

            // Language preference
            $language = '';
            $languageCode = '';
            try {
                require_once _base_ . '/lib/lib.preference.php';
                $userPrefs = new UserPreferences($idst);
                $language = $userPrefs->getLanguage();
                $languageCode = $userPrefs->getLanguageCode();
            } catch (\Throwable $e) {
                $language = \Lang::get();
            }

            return [
                'success' => true,
                'message' => 'Profile fetched successfully',
                'data' => [
                    'idst' => (int)$idst,
                    'userid' => $userid,
                    'firstname' => $currentUser->getFirstName(),
                    'lastname' => $currentUser->getLastName(),
                    'fullname' => $currentUser->getFullName(),
                    'email' => $currentUser->getEmail(),
                    'avatar' => $this->normalizeWebUrl($currentUser->getAvatar()),
                    'valid' => (bool)($user_data[ACL_INFO_VALID] ?? true),
                    'register_date' => $user_data[ACL_INFO_REGISTER_DATE] ?? null,
                    'last_enter' => $user_data[ACL_INFO_LASTENTER] ?? null,
                    'language' => $language,
                    'language_code' => $languageCode,
                    'timezone' => Get::cfg('timezone', date_default_timezone_get()),
                    'department' => count($departments) > 0 ? $departments[0] : null,
                    'departments' => $departments,
                    'custom_fields' => $customFields,
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred: ' . $e->getMessage()];
        }
    }
}
