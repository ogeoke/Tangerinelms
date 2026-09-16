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
     * Reuses Certificate::getAssignment() and
     * Certificate::certificateAvailableForUser().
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
            $certificate = new Certificate();

            // getAssignment() intentionally returns both already assigned and
            // currently assignable certificates, as used by "My Certificates".
            $certificates = (array)$certificate->getAssignment(['id_user' => $idst]);
            $assigned = [];
            foreach ((array)$certificate->getAssigned(['id_user' => $idst]) as $assignment) {
                $assigned[$this->assignmentKey($assignment['id_certificate'], $assignment['id_course'])] = $assignment;
            }

            $list = [];
            foreach ($certificates as $cert) {
                if (!$certificate->certificateAvailableForUser($cert['id_certificate'], $cert['id_course'], $idst)) {
                    continue;
                }

                $assignment = $assigned[$this->assignmentKey($cert['id_certificate'], $cert['id_course'])] ?? null;
                $generated = $assignment !== null;

                $list[] = [
                    'id' => (int)$cert['id_certificate'],
                    'courseId' => isset($cert['id_course']) ? (int)$cert['id_course'] : null,
                    'course' => $cert['course_name'] ?? '',
                    'title' => $cert['cert_name'] ?? '',
                    'identifier' => $cert['cert_code'] ?? null,
                    'issueDate' => !empty($assignment['on_date']) ? date(DATE_ATOM, strtotime($assignment['on_date'])) : null,
                    'completionDate' => !empty($cert['date_complete']) ? date(DATE_ATOM, strtotime($cert['date_complete'])) : null,
                    'available' => true,
                    'generated' => $generated,
                    'downloadable' => $generated,
                ];
            }

            return [
                'success' => true,
                'message' => 'Certificates fetched successfully',
                'data' => [
                    'total' => count($list),
                    'certificates' => $list,
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /**
     * Return the existing Fabric.js design and Forma substitutions for mobile.
     * Route: GET /api/certificates/render/{certificateId}/{courseId}
     */
    public function render($params)
    {
        try {
            $idCertificate = (int)($params['certificate_id'] ?? 0);
            $idCourse = (int)($params['course_id'] ?? 0);
            if ($idCertificate <= 0 || $idCourse <= 0) {
                http_response_code(422);
                return ['success' => false, 'message' => 'A valid certificate and course are required.'];
            }

            $idUser = (int)FormaUser::getCurrentUser()->getIdSt();
            require_once _lms_ . '/lib/lib.certificate.php';
            $certificate = new Certificate();
            if (!$certificate->certificateAvailableForUser($idCertificate, $idCourse, $idUser)) {
                http_response_code(404);
                return ['success' => false, 'message' => 'Certificate not found.'];
            }

            // getCertificate() is the certificate subsystem's existing
            // definition accessor and already decodes cert_structure JSON.
            $definition = $certificate->getCertificate($idCertificate);
            if (!$definition) {
                http_response_code(404);
                return ['success' => false, 'message' => 'Certificate not found.'];
            }

            $assignment = $this->findAssignment($certificate, $idCertificate, $idCourse, $idUser);
            $generated = !empty($assignment);
            $structure = $definition['cert_structure'] ?? null;
            if (!is_array($structure) && !is_object($structure)) {
                $structure = null;
            }

            $data = [
                'id' => $idCertificate,
                'courseId' => $idCourse,
                'course' => (string)($assignment['course_name'] ?? ''),
                'title' => (string)($definition['name'] ?? ($assignment['cert_name'] ?? '')),
                'identifier' => $definition['code'] ?? null,
                'issueDate' => !empty($assignment['on_date']) ? date(DATE_ATOM, strtotime($assignment['on_date'])) : null,
                'completionDate' => !empty($assignment['date_complete']) ? date(DATE_ATOM, strtotime($assignment['date_complete'])) : null,
                'available' => true,
                'generated' => $generated,
                'downloadable' => $generated,
            ];

            // The certificate design can contain personalized/generated data.
            // Do not expose it or its substitutions until this user owns the
            // matching generated certificate assignment.
            if ($generated) {
                $data['design'] = [
                    'structure' => $structure,
                    'orientation' => !empty($definition['orientation']) ? (string)$definition['orientation'] : 'P',
                    'backgroundImage' => $this->backgroundImageUrl($definition['bgimage'] ?? ''),
                ];
                $data['substitutions'] = $certificate->getSubstitutionArray($idUser, $idCourse, 0);
            }

            return [
                'success' => true,
                'message' => 'Certificate fetched successfully',
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /**
     * Stream an already generated certificate PDF.
     * Route: GET /api/certificates/download/{certificateId}/{courseId}
     */
    public function download($params)
    {
        $idCertificate = isset($params[0]) ? (int)$params[0] : (int)($params['certificate_id'] ?? 0);
        $idCourse = isset($params[1]) ? (int)$params[1] : (int)($params['course_id'] ?? 0);
        if ($idCertificate <= 0 || $idCourse <= 0) {
            http_response_code(422);
            return ['success' => false, 'message' => 'A valid certificate and course are required.'];
        }

        $idUser = (int)FormaUser::getCurrentUser()->getIdSt();
        require_once _lms_ . '/lib/lib.certificate.php';
        $certificate = new Certificate();
        if (!$certificate->certificateAvailableForUser($idCertificate, $idCourse, $idUser)) {
            http_response_code(404);
            return ['success' => false, 'message' => 'Certificate not found.'];
        }

        if (!$this->findAssignment($certificate, $idCertificate, $idCourse, $idUser)) {
            // The availability check includes the same course enrollment/status,
            // user-release and requirement rules used by "My Certificates".
            if (!$this->isAvailableForUser($certificate, $idCertificate, $idCourse, $idUser)) {
                http_response_code(404);
                return ['success' => false, 'message' => 'Certificate not found.'];
            }

            http_response_code(409);
            return [
                'success' => false,
                'message' => 'Certificate has not been generated yet.',
                'data' => [
                    'available' => true,
                    'generated' => false,
                    'downloadable' => false,
                ],
            ];
        }

        // send_certificate() now receives only an owner-scoped existing assignment.
        $substitutions = $certificate->getSubstitutionArray($idUser, $idCourse, 0);
        $result = $certificate->send_certificate($idCertificate, $idUser, $idCourse, $substitutions);
        if ($result === false) {
            http_response_code(500);
            return ['success' => false, 'message' => 'The certificate could not be generated.'];
        }

        exit;
    }

    /**
     * Explicitly generate a certificate assignment without streaming a PDF.
     * Route: POST /api/certificates/generate/{certificateId}/{courseId}
     */
    public function generate($params)
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            return ['success' => false, 'message' => 'Method not allowed.'];
        }

        $idCertificate = isset($params['certificate_id']) ? (int)$params['certificate_id'] : (int)($params['certificate_id'] ?? 0);
        $idCourse = isset($params['course_id']) ? (int)$params['course_id'] : (int)($params['course_id'] ?? 0);
        if ($idCertificate <= 0 || $idCourse <= 0) {
            http_response_code(422);
            return ['success' => false, 'message' => 'A valid certificate and course are required.'];
        }

        $idUser = (int)FormaUser::getCurrentUser()->getIdSt();
        require_once _lms_ . '/lib/lib.certificate.php';
        $certificate = new Certificate();

        // Validate both the definition and its active course association before
        // considering eligibility. certificateAvailableForUser() alone does not
        // establish either relationship.
        if (!$certificate->getCertificate($idCertificate)
            || !in_array($idCourse, array_map('intval', $certificate->getCourseForCertificate($idCertificate)), true)) {
            http_response_code(404);
            return ['success' => false, 'message' => 'Certificate not found.'];
        }

        if ($this->findAssignment($certificate, $idCertificate, $idCourse, $idUser)) {
            return $this->generationResponse(
                $certificate,
                $idCertificate,
                $idCourse,
                $idUser,
                'Certificate has already been generated.'
            );
        }

        if (!$this->isAvailableForUser($certificate, $idCertificate, $idCourse, $idUser)) {
            http_response_code(403);
            return ['success' => false, 'message' => 'Certificate is not available for this user.'];
        }

        $substitutions = $certificate->getSubstitutionArray($idUser, $idCourse, 0);
        if (!$certificate->generate_certificate($idCertificate, $idUser, $idCourse, $substitutions)) {
            http_response_code(500);
            return ['success' => false, 'message' => 'The certificate could not be generated.'];
        }

        return $this->generationResponse(
            $certificate,
            $idCertificate,
            $idCourse,
            $idUser,
            'Certificate generated successfully.'
        );
    }

    private function findAssignment(Certificate $certificate, $idCertificate, $idCourse, $idUser)
    {
        $assignments = $certificate->getAssigned([
            'id_user' => (int)$idUser,
            'id_course' => (int)$idCourse,
            'id_certificate' => (int)$idCertificate,
        ]);

        foreach ((array)$assignments as $assignment) {
            if ((int)$assignment['id_certificate'] === (int)$idCertificate
                && (int)$assignment['id_course'] === (int)$idCourse) {
                return $assignment;
            }
        }

        return [];
    }

    private function isAvailableForUser(Certificate $certificate, $idCertificate, $idCourse, $idUser)
    {
        if (!$certificate->certificateAvailableForUser($idCertificate, $idCourse, $idUser)) {
            return false;
        }

        foreach ((array)$certificate->getAssignment([
            'id_user' => (int)$idUser,
            'id_course' => (int)$idCourse,
            'id_certificate' => (int)$idCertificate,
        ]) as $candidate) {
            if ((int)$candidate['id_certificate'] === (int)$idCertificate
                && (int)$candidate['id_course'] === (int)$idCourse
                && (int)$candidate['id_user'] === (int)$idUser) {
                return true;
            }
        }

        return false;
    }

    private function assignmentKey($idCertificate, $idCourse)
    {
        return (int)$idCertificate . ':' . (int)$idCourse;
    }

    private function generationResponse(Certificate $certificate, $idCertificate, $idCourse, $idUser, $message)
    {
        $definition = $certificate->getCertificate($idCertificate);
        $structure = $definition['cert_structure'] ?? null;
        if (!is_array($structure) && !is_object($structure)) {
            $structure = null;
        }

        return [
            'success' => true,
            'message' => $message,
            'data' => [
                'id' => (int)$idCertificate,
                'courseId' => (int)$idCourse,
                'available' => true,
                'generated' => true,
                'downloadable' => true,
                'design' => [
                    'structure' => $structure,
                    'orientation' => !empty($definition['orientation']) ? (string)$definition['orientation'] : 'P',
                    'backgroundImage' => $this->backgroundImageUrl($definition['bgimage'] ?? ''),
                ],
                'substitutions' => $certificate->getSubstitutionArray($idUser, $idCourse, 0),
            ],
        ];
    }

    private function backgroundImageUrl($backgroundImage)
    {
        $backgroundImage = trim((string)$backgroundImage);
        if ($backgroundImage === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $backgroundImage)) {
            return $this->normalizeWebUrl($backgroundImage);
        }

        // manageCertificateFile() stores backgrounds in this public Forma file
        // area. basename() prevents stored path fragments from being reflected.
        return $this->normalizeWebUrl(
            trim((string)_folder_files_, '/') . CERTIFICATE_PATH . rawurlencode(basename($backgroundImage))
        );
    }
}
