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

if (!defined('IN_TANGERINE365')) {
    exit('You cannot access this file directly');
}

require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
require_once \Tangerine365\lib\Tangerine365::inc(_base_ .  '/lib/lib.upload.php');

$json = new Services_JSON();
$op = importVar('op', false, '');

// who may call what: a learner only gets their own certificates, issuing and previewing are for administrators
$me = \Tangerine365\lib\Tangerine365User::getCurrentUser();
if (in_array($op, ['downloadcert', 'downloadmetacert', 'downloadlegacycert'], true)) {
    $allowed = certificateAccessAllowed((int)importVar('user_id', true, 0));
} elseif (in_array($op, ['print', 'previewcert', 'ajax_preview'], true)) {
    $allowed = $me->isLoggedIn() && $me->isAdmin();
} else {
    $allowed = true;
}
if (!$allowed) {
    http_response_code(403);
    aout($json->encode(['success' => false, 'message' => 'Not allowed.']));

    return;
}

switch ($op) {
    case 'getpopup':
        $output = ['success' => true];

        $lang = Tangerine365Language::createInstance('certificate', 'lms');
        $head = Lang::t('_CERTIFICATES_GENERATION', 'certificate');
        $body = '<div><p>' . Lang::t('_PROGRESS', 'standard') . '</p><div class="box_progress_bar" id="load_line">'
            . '<div id="print_progressbar" class="bar_complete" style="width:0%"></div>'
            . '<div class="no_float"></div></div>'
            . '<p>' . Lang::t('_GENERATE', 'certificate') . '&nbsp;<span id="actual_num">'
            . '</span>&nbsp;' . Lang::t('_OF', 'certificate') . '&nbsp;<span id="total_num">' . '</span>'
            . '</p></div><div id="print_result" class="error_frame"></div>';

        $output['head'] = $head;
        $output['body'] = $body;

        aout($json->encode($output));
        break;

    case 'print':
        $output = ['success' => false];
        $id_certificate = Tangerine365\lib\Get::req('id_certificate', DOTY_INT, -1);
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, -1);
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, -1);
        requireTenantAccess('%lms_course', 'idCourse', $id_course);
        requireTenantAccess('%adm_user', 'idst', $id_user);
        ob_start();
        $cert = new Certificate();
        if ($id_user > 0 && $id_course > 0 && $id_certificate > 0 && !$cert->heldByEcms($id_certificate, $id_course, $id_user)) {
            $subs = $cert->getSubstitutionArray($id_user, $id_course, 0, $id_certificate);
            $cert->generate_certificate($id_certificate, $id_user, $id_course, $subs, true );

            $output['success'] = true;
            $output['printed'] = $id_user;
        } else {
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            $user_info = $acl_man->getUser($id_user, false);

            if ($user_info[ACL_INFO_FIRSTNAME] !== '' && $user_info[ACL_INFO_LASTNAME] !== '') {
                $username = $user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME] . ' (' . $acl_man->relativeId($user_info[ACL_INFO_USERID]) . ')';
            } elseif ($user_info[ACL_INFO_LASTNAME] !== '') {
                $username = $user_info[ACL_INFO_LASTNAME] . ' (' . $acl_man->relativeId($user_info[ACL_INFO_USERID]) . ')';
            } elseif ($user_info[ACL_INFO_FIRSTNAME] !== '') {
                $username = $user_info[ACL_INFO_FIRSTNAME] . ' (' . $acl_man->relativeId($user_info[ACL_INFO_USERID]) . ')';
            } else {
                $username = $acl_man->relativeId($user_info[ACL_INFO_USERID]);
            }

            $output['message'] = $username . ' - ' . Lang::t('_CERTIFICATE_PRINT_ERROR', 'certificate');
        }
        ob_clean();
        ob_start();
        aout($json->encode($output));
        break;
    case 'previewcert':
        $cert = new Certificate();
        $certId = $_POST['certId'];
        $newBgImage = filter_var($_POST['newBgImage'], FILTER_VALIDATE_BOOLEAN);
        $oldBgImage = $_POST['oldBgImage'] ?? '';
        $templateContent = $_POST['templateContent'] ?? '';
        $orientation = $_POST['orientation'] ?? 'P';
        $uploadDir = '/appLms/certificate/';
        $output = ['success' => false];
        $unlinkFile = '';

        $certImage = $oldBgImage;

        if ($newBgImage && isset($_FILES['bgImageFile'])) {
            $bgImageFile = $_FILES['bgImageFile'];
            $file_extension = strtolower(pathinfo($bgImageFile['name'], PATHINFO_EXTENSION));

            if (empty($bgImageFile['name'])) {
                $certImage = '';
            } elseif (!in_array($file_extension, ['jpg', 'jpeg', 'png', 'gif'], true)) {
                $output['message'] = 'Error: The file type is not allowed. Please upload a valid file.';
                aout($json->encode($output));
                break;
            } else {
                if (($rejection = Validator::imageUploadRejection($bgImageFile['tmp_name'], $bgImageFile['name'])) !== null) {
                    $output['message'] = "Error: The file type is not allowed. Please upload a valid file. ($rejection)";
                    aout($json->encode($output));
                    break;
                }

                sl_open_fileoperations();

                $filename = 'previewcert.'.$file_extension;
                $uploaded = sl_upload($bgImageFile['tmp_name'], $uploadDir . $filename);

                sl_close_fileoperations();

                if (!$uploaded) {
                    \Tangerine365\lib\Tangerine365::removeErrors(); // reported here, must not resurface on a later page
                    $output['message'] = Lang::t('_ERROR_UPLOAD', 'standard');
                    aout($json->encode($output));
                    break;
                }

                $unlinkFile = _files_. $uploadDir . $filename;
                $certImage = $filename;
            }
        }
        $output['certImage'] = $certImage;

        if(!empty($templateContent)){
            $templateContent = stripslashes($templateContent);
            ob_start();
                $cert = new Certificate();
                $pdfContent = $cert->show_certificate_preview($templateContent, $orientation,$certImage);
                $output['success'] = true;
                $output['pdf'] = base64_encode($pdfContent);
                if (!empty($unlinkFile) && file_exists($unlinkFile)) {
                    unlink($unlinkFile);
                }
            ob_clean();
            ob_start();
        }

        aout($json->encode($output));
        break;
    case 'ajax_preview':
        $output = ['success' => false];

        $id_certificate = (int)Tangerine365\lib\Get::req('id_certificate', DOTY_INT, 0);

        if (!$id_certificate) {
            $output['message'] = 'Missing certificate ID.';
            aout($json->encode($output)); // Use aout to output the response
        }

        $query = "
        SELECT cert_structure, orientation
        FROM %lms_certificate
        WHERE id_certificate = " . $id_certificate . "
        LIMIT 1";

        $res = sql_query($query);

        if (!$res || sql_num_rows($res) === 0) {
            $output['message'] = 'Certificate not found.';
            aout($json->encode($output));
        }

        $row = sql_fetch_assoc($res);

        $output = [
            'success' => true,
            'template' => json_decode($row['cert_structure'], true),
            'orientation' => $row['orientation']
        ];

        aout($json->encode($output));
        break;
    case 'downloadcert':
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.download.php');

        $id_certificate = importVar('certificate_id', true, 0);
        $id_course = importVar('course_id', true, 0);
        $id_user = importVar('user_id', true, 0);
        requireTenantAccess('%lms_course', 'idCourse', $id_course);
        requireTenantAccess('%adm_user', 'idst', $id_user);

        $certificate = new Certificate();
        $output = ['success' => false];
        $data = [];

        try {
            // issued before the designer: hand back the saved PDF instead of a design to draw
            if (($legacy = legacyCertificateDownload((int)$id_certificate, (int)$id_course, (int)$id_user, 0)) !== null) {
                aout($json->encode($legacy));
                break;
            }
            $report_info = $certificate->getInfoForCourseCertificate($id_course, $id_certificate, $id_user);
            $info_report = current($report_info);

            $cert_download_name = substr($info_report[ASSIGN_CERT_SENDNAME],0,-3);
            // certificates issued before the current designer have no stored design (only the old PDF file name)
            if (!is_array($info_report) || trim((string) ($info_report[ASSIGN_CERT_TEMPLATE] ?? '')) === '') {
                throw new Exception('This certificate was issued with an older certificate format and has no stored design, so it cannot be generated again. Please ask your administrator to reissue it.');
            }
            $template = json_decode($info_report[ASSIGN_CERT_TEMPLATE], true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($template)) {
                throw new Exception('Invalid certificate template data.');
            }

            $output = [
                'success' => true,
                'template' => $template,
                'cert_download_name' => $cert_download_name,
                'store_formats' => certificateStoreFormats((int)$id_certificate, (int)$id_course, (int)$id_user, 0),
            ];
            \Tangerine365\lib\Audit\AuditLog::record('Certificate Download', [
                'summary' => 'Issued certificate downloaded',
                'event_type' => 'certificate.downloaded',
                'category' => 'certificate',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', $id_certificate, $info_report[CERT_NAME] ?? null),
                'related' => [\Tangerine365\lib\Audit\AuditLog::user((int)$id_user), \Tangerine365\lib\Audit\AuditLog::course((int)$id_course)],
                'related_label' => 'User and course',
            ]);
        } catch (Exception $e) {
            $output = ['success' => false, 'error' => $e->getMessage()];
        }

        aout($json->encode($output));
        break;

        case 'downloadmetacert':
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.aggregated_certificate.php');
            require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.download.php');

            $id_certificate = importVar('certificate_id', true, 0);
            $id_association = importVar('id_association', true, 0);
            $id_user = importVar('user_id', true, 0);

            $aggCertificate = new AggregatedCertificate();
            $output = ['success' => false];

            try {
                if (($legacy = legacyCertificateDownload((int)$id_certificate, 0, (int)$id_user, (int)$id_association)) !== null) {
                    aout($json->encode($legacy));
                    break;
                }

                $report_info = $aggCertificate->getInfoForMetaCertificate(
                    $id_certificate,
                    $id_association,
                    $id_user
                );

                $info_report = current($report_info);

                if (!$info_report) {
                    throw new Exception('Meta certificate not found.');
                }

                $cert_download_name = substr($info_report['cert_send_name'], 0, -4);

                $template = json_decode($info_report['cert_template'], true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new Exception('Invalid meta certificate template data.');
                }

                if (!empty($template['objects']) && is_array($template['objects'])) {

                    $newObjects = [];

                    foreach ($template['objects'] as $object) {

                        if (
                            isset($object['type']) &&
                            $object['type'] === 'textbox' &&
                            !empty($object['text']) &&
                            stripos($object['text'], '<table') !== false
                        ) {

                            // Replace HTML table with Fabric objects
                            $newObjects = array_merge(
                                $newObjects,
                                $aggCertificate->convertHtmlTableToFabricObjects($object)
                            );

                        } else {
                            // Normal HTML cleanup
                            if (
                                isset($object['type']) &&
                                $object['type'] === 'textbox' &&
                                !empty($object['text']) &&
                                strpos($object['text'], '<') !== false
                            ) {

                                $text = html_entity_decode($object['text'], ENT_QUOTES | ENT_HTML5);

                                $text = preg_replace('/<br\s*\/?>/i', "\n", $text);

                                $text = strip_tags($text);

                                $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);

                                $text = preg_replace("/[ \t]+/", " ", $text);

                                $text = preg_replace("/\n{2,}/", "\n", $text);

                                $object['text'] = trim($text);
                            }

                            $newObjects[] = $object;
                        }
                    }

                    $template['objects'] = array_values($newObjects);
                }

                $output = [
                    'success' => true,
                    'template' => $template,
                    'cert_download_name' => $cert_download_name,
                    'store_formats' => certificateStoreFormats((int)$id_certificate, 0, (int)$id_user, (int)$id_association),
                ];
                \Tangerine365\lib\Audit\AuditLog::record('Aggregated Certificate Download', [
                    'summary' => 'Issued aggregated certificate downloaded',
                    'event_type' => 'aggregated_certificate.downloaded',
                    'category' => 'certificate',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('aggregated_certificate', $id_certificate),
                    'related' => [\Tangerine365\lib\Audit\AuditLog::user((int)$id_user)],
                    'related_label' => 'User',
                    'context' => ['Association ID' => $id_association],
                ]);

            } catch (Exception $e) {

                $output = [
                    'success' => false,
                    'error' => $e->getMessage(),
                ];
            }

            aout($json->encode($output));
            break;
    // the PDF of a certificate issued before the designer, exactly as the learner received it
    case 'downloadlegacycert':
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.download.php');

        $id_certificate = (int)importVar('certificate_id', true, 0);
        $id_course = (int)importVar('course_id', true, 0);
        $id_user = (int)importVar('user_id', true, 0);
        $id_association = (int)importVar('id_association', true, 0);
        if ($id_course > 0) {
            requireTenantAccess('%lms_course', 'idCourse', $id_course);
        }
        requireTenantAccess('%adm_user', 'idst', $id_user);

        $file = Certificate::legacyCertificateFile($id_certificate, $id_association > 0 ? 0 : $id_course, $id_user, $id_association);
        if ($file === null) {
            http_response_code(404);
            aout($json->encode(['success' => false, 'error' => 'The certificate file was not found.']));
            break;
        }
        \Tangerine365\lib\Audit\AuditLog::record('Certificate Download', [
            'summary' => 'Issued certificate downloaded (original PDF)',
            'event_type' => 'certificate.downloaded',
            'category' => 'certificate',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', $id_certificate),
            'related' => array_filter([\Tangerine365\lib\Audit\AuditLog::user($id_user), $id_course > 0 ? \Tangerine365\lib\Audit\AuditLog::course($id_course) : null]),
            'related_label' => 'User and course',
            'context' => array_filter(['Association ID' => $id_association]),
        ]);
        sendFile(CERTIFICATE_PATH, $file, 'pdf', Certificate::legacyCertificateSendName($file));
        exit;

    // a file the browser made of an issued certificate (certificate-store.js), kept as set in Configuration > LMS > Certificate storage
    case 'storecert':
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate_storage.php');

        $id_certificate = Tangerine365\lib\Get::req('certificate_id', DOTY_INT, 0, 'post');
        $id_course = Tangerine365\lib\Get::req('course_id', DOTY_INT, 0, 'post');
        $id_user = Tangerine365\lib\Get::req('user_id', DOTY_INT, 0, 'post');
        $id_association = Tangerine365\lib\Get::req('id_association', DOTY_INT, 0, 'post');
        $format = Tangerine365\lib\Get::req('format', DOTY_ALPHANUM, '', 'post');
        $file = $_FILES['file'] ?? null;

        // this ajax entry point does not check the request signature itself, so a page on another site could post here with the user's cookies
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $signature = (string)Tangerine365\lib\Get::req('authentic_request', DOTY_STRING, '', 'post');
        $signed = $signature !== '' && $session->has('mdsign') && hash_equals((string)$session->get('mdsign'), $signature);

        $error = null;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$signed || !certificateAccessAllowed($id_user)) {
            http_response_code(403);
            $error = 'Not allowed.';
        } elseif (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $error = 'No file was received.';
        } else {
            if ($id_course > 0) {
                requireTenantAccess('%lms_course', 'idCourse', $id_course);
            }
            requireTenantAccess('%adm_user', 'idst', $id_user);
            $name = issuedCertificateName($id_certificate, $id_course, $id_user, $id_association);
            $error = $name === null
                ? 'This certificate has not been issued.'
                : CertificateStorage::store($id_certificate, $id_association > 0 ? 0 : $id_course, $id_user, $id_association, $format, $file['tmp_name'], $name);
        }

        aout($json->encode(['success' => $error === null, 'message' => $error]));
        break;
    default:
}

/**
 * For a certificate issued before the designer (a saved PDF and no design snapshot): the answer that tells the download
 * scripts to fetch that PDF from downloadlegacycert. Null for any other certificate.
 */
function legacyCertificateDownload(int $id_certificate, int $id_course, int $id_user, int $id_association): ?array
{
    $file = Certificate::legacyCertificateFile($id_certificate, $id_course, $id_user, $id_association);
    if ($file === null) {
        return null;
    }
    $url = 'ajax.adm_server.php?' . http_build_query([
        'mn' => 'certificate', 'plf' => 'lms', 'op' => 'downloadlegacycert',
        'certificate_id' => $id_certificate, 'course_id' => $id_course, 'user_id' => $id_user,
        'id_association' => $id_association, 'authentic_request' => Util::getSignature(),
    ], '', '&'); // the bootstrap sets arg_separator.output to &amp;, which a script cannot follow

    return ['success' => true, 'legacy_url' => $url, 'cert_download_name' => pathinfo(Certificate::legacyCertificateSendName($file), PATHINFO_FILENAME)];
}

/** the user themselves, or an administrator */
function certificateAccessAllowed(int $id_user): bool
{
    $me = \Tangerine365\lib\Tangerine365User::getCurrentUser();
    if (!$me->isLoggedIn() || $id_user <= 0) {
        return false;
    }

    return (int)$me->getIdSt() === $id_user || $me->isAdmin();
}

/** the formats the browser should send after drawing this certificate (empty when storage is off, all is stored, or it is not the caller's) */
function certificateStoreFormats(int $id_certificate, int $id_course, int $id_user, int $id_association): array
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate_storage.php');
    if (!certificateAccessAllowed($id_user)) {
        return [];
    }
    try {
        return CertificateStorage::missing($id_certificate, $id_course, $id_user, $id_association);
    } catch (\Throwable $e) {
        return [];
    }
}

/** @return string|null a name for the stored file of an issued certificate, null when it was not issued */
function issuedCertificateName(int $id_certificate, int $id_course, int $id_user, int $id_association): ?string
{
    if ($id_association > 0) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.aggregated_certificate.php');
        $agg = new AggregatedCertificate();
        $row = sql_fetch_row(sql_query('SELECT cert_template FROM ' . $agg->table_assign_agg_cert
            . ' WHERE idUser = ' . $id_user . ' AND idCertificate = ' . $id_certificate . ' AND idAssociation = ' . $id_association));

        return is_array($row) && (string)$row[0] !== '' ? 'meta_certificate' : null;
    }
    $row = sql_fetch_row(sql_query('SELECT cert_template FROM %lms_certificate_assign'
        . ' WHERE id_certificate = ' . $id_certificate . ' AND id_course = ' . $id_course . ' AND id_user = ' . $id_user));
    if (!is_array($row) || (string)$row[0] === '') {
        return null;
    }

    return (new Certificate())->getOrCreateCertificateNumber($id_certificate, $id_course, $id_user);
}
