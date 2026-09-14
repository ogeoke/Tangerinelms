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
     * Reuses FormaUser, FormaACLManager::getUserProfileDetail() and
     * UsermanagementAdm data.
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

            $profileDetailDefaults = [
                'date_of_birth' => null,
                'marital_status' => null,
                'department' => null,
                'education_level' => null,
                'discipline' => null,
                'professional_cert' => null,
                'learning_interest' => null,
                'hobby' => null,
                'organization_grade' => null,
                'years_in_org' => null,
            ];
            $storedProfileDetail = $this->aclManager->getUserProfileDetail((int)$idst);
            $profileDetail = array_merge(
                $profileDetailDefaults,
                is_array($storedProfileDetail) ? $storedProfileDetail : []
            );

            unset(
                $profileDetail['id'],
                $profileDetail['user_idst'],
                $profileDetail['created_at'],
                $profileDetail['updated_at']
            );
            $customFields = [];
            $userApi = new User_API();
            $details = $userApi->call('userdetailsbyuserid', ['userid' => $userid]);
            if (!empty($details['success']) && !empty($details['details']['custom_fields'])) {
                $customFields = $details['details']['custom_fields'];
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

            $avatarPath = $this->normalizeWebPath($currentUser->getAvatar());

            return [
                'success' => true,
                'message' => 'Profile fetched successfully',
                'data' => array_merge([
                    'idst' => (int)$idst,
                    'userid' => $this->aclManager->relativeId($userid),
                    'firstname' => $currentUser->getFirstName(),
                    'lastname' => $currentUser->getLastName(),
                    'fullname' => $currentUser->getFullName(),
                    'email' => $currentUser->getEmail(),
                    'avatar' => $this->normalizeWebUrl($avatarPath),
                    'avatarPath' => $avatarPath,
                    'valid' => (bool)($user_data[ACL_INFO_VALID] ?? true),
                    'register_date' => $user_data['register_date'] ?? null,
                    'last_enter' => $user_data[ACL_INFO_LASTENTER] ?? null,
                    'language' => $language,
                    'language_code' => $languageCode,
                    'timezone' => Get::cfg('timezone', date_default_timezone_get()),
                ], $profileDetail, [
                    'custom_fields' => $customFields,
                ]),
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }
}
