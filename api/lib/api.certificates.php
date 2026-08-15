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

/**
 * Certificates API for mobile applications.
 */
class Certificates_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
    }

    /**
     * Get the list of certificates attained by the authenticated user.
     *
     * Route: GET /api/certificates
     *
     * Reuses the existing Certificate model
     * (Certificate::getAssignment, Certificate::certificateAvailableForUser,
     * MycertificateLms::countMyCertificates).
     *
     * @param array $params Request parameters
     * @return array Certificates data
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

            require_once _lms_ . '/lib/lib.certificate.php';
            require_once _lms_ . '/models/MycertificateLms.php';

            $certificate = new Certificate();

            $assignments = $certificate->getAssignment(['id_user' => $idst]);
            $assignments = is_array($assignments) ? $assignments : [];

            $list = [];
            foreach ($assignments as $cert) {
                if (!$certificate->certificateAvailableForUser($cert['id_certificate'], $cert['id_course'], $idst)) {
                    continue;
                }

                $list[] = [
                    'id_certificate' => (int)$cert['id_certificate'],
                    'id_course' => isset($cert['id_course']) ? (int)$cert['id_course'] : null,
                    'code' => $cert['code'] ?? '',
                    'cert_name' => $cert['cert_name'] ?? '',
                    'course_name' => $cert['course_name'] ?? '',
                    'date_complete' => !empty($cert['date_complete']) ? $cert['date_complete'] : null,
                    'on_date' => !empty($cert['on_date']) ? $cert['on_date'] : null,
                    'downloadable' => !empty($cert['on_date']),
                ];
            }

            $myCertificates = new MycertificateLms($idst);

            return [
                'success' => true,
                'message' => 'Certificates fetched successfully',
                'data' => [
                    'total' => count($list),
                    'assignments_count' => $myCertificates->countMyCertificates(),
                    'certificates' => $list,
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred: ' . $e->getMessage()];
        }
    }
}
