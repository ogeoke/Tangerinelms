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

use Tangerine365\lib\Helpers\HelperTool;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class HomepageAdmController extends AdmController
{
    /** @var HomepageAdm */
    public $model;

    protected $json = null;

    public function init()
    {
        $this->model = new HomepageAdm();
        $this->json = new Services_JSON();
    }

    public function landing()
    {
        $instance = strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '');
        $excludedInstances = ['humanmanager', '1gov'];

        if (in_array($instance, $excludedInstances, true)) {
            self::redirect();
        }

        $multitenancyModel = new MultitenancyAdm();
        $packages = $multitenancyModel->getAllPackages(true, true);
        $currencyIcon = $multitenancyModel->getCurrencyIcon();
        $courseLibrary = $multitenancyModel->getCourseLibrary();
        $params = [
            'packages' => $packages,
            'currencyIcon' => $currencyIcon,
            'multitenancyModel' => $multitenancyModel,
            'exchangeRate' => $this->fetchExchangeRate(),
            'isNigeria' => $this->isVisitorFromNigeria(),
            'courseLibrary' => $courseLibrary
        ];

        $this->render('landing', $params);
    }

    private function isVisitorFromNigeria(): bool
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (!$ip) {
            return false;
        }

        $url = 'https://free.freeipapi.com/api/json/' . urlencode($ip);

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json'
            ]
        ]);

        $response = curl_exec($ch);

        if ($response === false) {
            curl_close($ch);
            return false;
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($httpCode !== 200) {
            return false;
        }

        $data = json_decode($response, true);

        return isset($data['countryCode'])
            && strtoupper($data['countryCode']) === 'NG';
    }

    private function fetchExchangeRate(): float
    {
        $url = 'https://open.er-api.com/v6/latest/USD';

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json'
            ]
        ]);

        $response = curl_exec($ch);

        if ($response === false) {
            curl_close($ch);
            return 1;
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($httpCode !== 200) {
            return 1;
        }

        $data = json_decode($response, true);

        if (!isset($data['rates']['NGN'])) {
            return 1;
        }

        return (float) $data['rates']['NGN'];
    }

    public function privacy_policy()
    {
        $params = [];
        $this->render('privacy_policy', $params);
    }

    public function terms()
    {
        $params = [];
        $this->render('terms', $params);
    }

    public function verifycert()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');

        $submittedRaw = Tangerine365\lib\Get::req('cert_number', DOTY_STRING, '');
        $submitted = trim((string)$submittedRaw) !== '';
        $certNumber = strtoupper(trim((string)$submittedRaw));

        $result = null;
        if ($submitted) {
            $failed = false;
            try {
                $verified = (new Certificate())->verifyCertificateNumber($certNumber);
            } catch (\Throwable $ex) {
                // never show internal errors on this public page: treat it as not found (1Gov says the service failed)
                $verified = null;
                $failed = true;
            }
            if ($verified) {
                $result = [
                    'valid' => $verified['status'] === 'valid',
                    'revoked' => $verified['status'] === 'revoked',
                    'certNumber' => $verified['certNumber'],
                    'certificateName' => $verified['certificateName'],
                    'courseName' => $verified['courseName'],
                    'recipientName' => $verified['recipientName'],
                    'issueDate' => $verified['issueDate'] ? Format::date($verified['issueDate'], 'date') : null,
                    'completionDate' => $verified['completionDate'] ? Format::date($verified['completionDate'], 'date') : null,
                    'status' => $verified['status'],
                ];
            } else {
                $result = ['valid' => false, 'error' => $failed];
            }
        }

        // a public page about a person: never cached, never indexed
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow, noarchive');

        $t = static function (string $key, string $english): string {
            return Lang::t($key, 'certificate', [], false, $english);
        };
        $text = [
            'title' => $t('_CERT_VERIFY_TITLE', 'Certificate Verification'),
            'subtitle' => $t('_CERT_VERIFY_SUBTITLE', 'Verify the authenticity of a certificate issued through our learning platform.'),
            'valid' => $t('_CERT_VERIFY_VALID', 'Certificate Verified'),
            'validHint' => $t('_CERT_VERIFY_VALID_HINT', 'This certificate number matches a genuinely issued certificate.'),
            'notFound' => $t('_CERT_VERIFY_NOT_FOUND', 'Certificate Not Verified'),
            'notFoundHint' => $t('_CERT_VERIFY_NOT_FOUND_HINT', 'We could not verify a certificate with the supplied certificate number. Check the number and try again.'),
            'enter' => $t('_CERT_VERIFY_ENTER', 'Verify a Certificate'),
            'code' => $t('_CERT_VERIFY_CODE', 'Certificate Number'),
            'awardedTo' => $t('_CERT_VERIFY_AWARDED_TO', 'Recipient'),
            'certificate' => $t('_CERT_VERIFY_CERT', 'Certificate'),
            'course' => $t('_CERT_VERIFY_COURSE', 'Course'),
            'date' => $t('_CERT_VERIFY_DATE', 'Date Issued'),
            'completed' => $t('_CERT_VERIFY_COMPLETED', 'Completion Date'),
            'status' => $t('_CERT_VERIFY_STATUS', 'Status'),
            'statusValid' => $t('_CERT_VERIFY_STATUS_VALID', 'Valid'),
            'button' => $t('_CERT_VERIFY_BUTTON', 'Verify Certificate'),
            'another' => $t('_CERT_VERIFY_ANOTHER', 'Verify Another Certificate'),
            'home' => $t('_CERT_VERIFY_HOME', 'Go to Homepage'),
            'support' => $t('_CERT_VERIFY_SUPPORT', 'Contact Support'),
            'revoked' => $t('_CERT_VERIFY_REVOKED', 'Certificate Revoked'),
            'revokedHint' => $t('_CERT_VERIFY_REVOKED_HINT', 'This certificate was issued but has since been revoked and is no longer valid.'),
            'statusRevoked' => $t('_CERT_VERIFY_STATUS_REVOKED', 'Revoked'),
            'required' => $t('_CERT_VERIFY_REQUIRED', 'Enter a certificate number.'),
            'format' => $t('_CERT_VERIFY_FORMAT', 'Use letters, numbers and hyphens only, for example TNG-XXXX-XXXX-XXXX.'),
            'loading' => $t('_CERT_VERIFY_LOADING', 'Verifying...'),
            'copy' => $t('_CERT_VERIFY_COPY', 'Copy certificate number'),
            'copied' => $t('_CERT_VERIFY_COPIED', 'Copied'),
            'failed' => $t('_CERT_VERIFY_FAILED', 'Verification Unavailable'),
            'failedHint' => $t('_CERT_VERIFY_FAILED_HINT', 'We could not check certificates just now. Please try again in a few minutes.'),
        ];

        // the preview LinkedIn and others show for a shared link: the certificate, never the learner
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate_share.php');
        $issuer = CertificateShare::issuer();
        $ogTitle = $text['title'] . ' - ' . $issuer;
        $ogDescription = ($result['valid'] ?? false) ? $text['valid'] . ': ' . $result['certificateName'] : $text['subtitle'];
        $e = static function (string $v): string {
            return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        };
        $GLOBALS['page']->add('<meta property="og:type" content="website" />'
            . '<meta property="og:title" content="' . $e($ogTitle) . '" />'
            . '<meta property="og:description" content="' . $e($ogDescription) . '" />'
            . '<meta property="og:site_name" content="' . $e($issuer) . '" />', 'page_head');

        $params = [
            'submitted' => $submitted,
            'certNumberInput' => $certNumber,
            'result' => $result,
            'text' => $text,
            'placeholder' => Certificate::certificateNumberPrefix() . '-XXXX-XXXX-XXXX',
            'verifyAction' => Tangerine365\lib\Get::rel_path('base') . '/verify-certificate.php',
        ];

        $this->showSupportModal();
        $this->render('verifycert', $params);
    }

    public function show()
    {
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
            self::redirect();
        }

        // 1Gov instances with a token cookie: redirect back to 1Gov (SSO expected)
        // No token cookie: allow the normal login page to display
        if (file_exists(_base_ . '/lib/OneGov/OneGovAuthService.php')) {
            require_once _base_ . '/lib/OneGov/OneGovAuthService.php';
            if (\Tangerine365\lib\OneGov\OneGovAuthService::is1Gov() && \Tangerine365\lib\OneGov\OneGovAuthService::hasToken()) {
                \Tangerine365\lib\OneGov\OneGovAuthService::renderErrorAndRedirect(
                    'Please log in through the 1Gov portal.'
                );
            }
        }

        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/sjcl/sjcl.js?v=' . filemtime(_base_ . '/templates/modern/assets/vendor_components/sjcl/sjcl.js'), true, true, 'text/javascript', 'defer');
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/js/form-utils.js?v=' . filemtime(_base_ . '/templates/modern/assets/js/form-utils.js'), true, true, 'text/javascript', 'defer');

        $params = [];
        if(!isCloudInstance() || !isTenantInstance()){
            $params['login_hint'] = \Tangerine365\lib\Get::sett('login_hint');
        }
        $done = Tangerine365\lib\Get::req('done', DOTY_MIXED, null);
        $params['done'] = $this->_translateDone($done);

        $msg = Tangerine365\lib\Get::req('msg', DOTY_MIXED, null);
        $params['msg'] = $this->_translateMsg($msg);

        if (Tangerine365\lib\Get::req('cancel_social', DOTY_BOOL, false)) {
            $this->session->remove('social');
            $this->session->save();
        }

        $params['block_attempts'] = false;
        $params['lock_seconds'] = 0;

        $block_attempts = $this->loginLockStatus();
        if (!$block_attempts['allowed']) {
            $params['lock_seconds'] = (int) $block_attempts['wait_seconds'];
            $wait = $block_attempts['wait_for'] >= 1 ? (string)$block_attempts['wait_for'] : ' < 1';

            $params['block_attempts'] = Lang::t('_REACH_NUMBERS_OF_ATTEMPT', 'user_managment', [
                '[attempt]' => $block_attempts['max_attempt'],
                //'[attempt]' => $block_attempts['max_login_attempt'],
                '[time]' => $wait,
            ]);
        }

        $params['under_maintenence'] = $this->model->isUnderMaintenence();
        $params['isCatalogToShow'] = $this->model->isCatalogToShow();
        $params['isSelfRegistrationActive'] = $this->model->isSelfRegistrationActive();

        foreach ($this->model->getLoginGUI() as $loginGUI) {
            $params[$loginGUI['type']][] = $loginGUI;
        }

        $external_pages = $this->model->getExternalPages();
        $params['externalPages'] = [];
        if (!empty($external_pages)) {
            foreach ($external_pages as $id_page => $title) {
                $externalPage = ['id' => $id_page, 'link' => Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _homewebpage_ . '&page=' . $id_page, 'title' => $title];

                $params['externalPages'][] = $externalPage;
            }
        }

        $params['lostPwdAction'] = Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _lostpwd_;
        $params['register'] = Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _register_;

        // translations
        $params['intro_text_body'] = Lang::t('_INTRO_STD_TEXT', 'login');
        $params['intro_text_header'] = Lang::t('_INTRO_STD_TEXT_TITLE', 'login');
        $params['read_all'] = Lang::t('_READ_ALL', 'login');
        $params['close'] = Lang::t('_CLOSE', 'standard');

        // force_standard mode
        if (isset($_REQUEST['notuse_plugin'])) {
            $params['notuse_plugin'] = true;
        }
        if (isset($_REQUEST['notuse_customscript'])) {
            $params['notuse_customscript'] = true;
        }
        if (isset($_REQUEST['notuse_template'])) {
            $params['notuse_template'] = true;
        }

        isSubdomainVerified();
        $this->showSupportModal();
        $this->render('show', $params);
    }

    public function validateotp()
    {
        $params = [];
        $redirection = [];
        Tangerine2FA::init();
        $twoFAConfig = Tangerine2FA::get2FAConfig();
        $action = Tangerine365\lib\Get::req('action', DOTY_MIXED, null);
        $curUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $msg = Tangerine365\lib\Get::req('msg', DOTY_MIXED, null);
        $params['msg'] = $this->_translateMsg($msg);
        $params['twofa_method'] = $twoFAConfig['twofa_method'];

        $external_pages = $this->model->getExternalPages();
        $params['externalPages'] = [];
        if (!empty($external_pages)) {
            foreach ($external_pages as $id_page => $title) {
                $externalPage = ['id' => $id_page, 'link' => Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _homewebpage_ . '&page=' . $id_page, 'title' => $title];

                $params['externalPages'][] = $externalPage;
            }
        }

        if ($this->session->has('login_redirect') && !empty($this->session->get('login_redirect'))) {
            $redirection['url'] = $this->session->get('login_redirect');
        }

        if (!$this->session->get('validateotp', false) || $curUser->isAnonymous()) {
            self::redirect($redirection);
        }

        $useridst = $curUser->getIdSt();
        $useremail = $curUser->getEmail();
        $resendotp = false;

        switch ($action) {
            case 'setup':
                $otpDigits = Tangerine365\lib\Get::req('otpcode', DOTY_MIXED, []);
                $otpcode = implode('', array_filter($otpDigits, fn($d) => ctype_digit($d)));

                $user_secret = Tangerine365\lib\Get::req('twofa_secret', DOTY_MIXED, null);
                $qrcode_url = Tangerine365\lib\Get::req('qrcode_url', DOTY_MIXED, null);
                $setupRes = Tangerine2FA::verifyFirstTime2FA($useridst, $otpcode, $user_secret);
                if ($setupRes['success']) {
                    // the sign-in is complete only now that the second factor is verified
                    Events::trigger('core.user.logged_in', ['user' => $curUser, 'authenticated' => true, 'method' => 'otp']);
                    \Tangerine365\lib\Auth\LoginDeviceNotifier::onSignIn((int)$curUser->getIdSt());
                    $pcm = new PrecompileLms();

                    $this->session->remove('validateotp');
                    $redirection['req'] = _otp_url_;
                    if ($pcm->compileRequired()) {
                        $this->session->set('request_mandatory_fields_compilation', 1);
                        $redirection['req'] = 'index.php?r=lms/precompile/show';
                    }
                    $this->session->save();
                } else {
                    $params['msg'] = $this->_translateMsg($setupRes['message']);
                    $params['twofa_secret'] = $user_secret;
                    $params['qrcode_url'] = $qrcode_url;
                    $this->showSupportModal();
                    $this->render('authenticator-setup', $params);
                    return;
                }
                self::redirect($redirection);
                return;
            case 'validate':
                $otpDigits = Tangerine365\lib\Get::req('otpcode', DOTY_MIXED, []);
                $otpcode = implode('', array_filter($otpDigits, fn($d) => ctype_digit($d)));

                if (in_array($twoFAConfig['twofa_method'], ['both', 'authenticator'])) {
                    $otpres = Tangerine2FA::verifyAuthenticatorOTP($otpcode, $useridst);
                } else {
                    $otpres = Tangerine2FA::validateOtp($otpcode, $useremail);
                }

                if ($otpres['success']) {
                    Tangerine2FA::deleteOtp($useridst, $useremail);
                    // the sign-in is complete only now that the second factor is verified
                    Events::trigger('core.user.logged_in', ['user' => $curUser, 'authenticated' => true, 'method' => 'otp']);
                    \Tangerine365\lib\Auth\LoginDeviceNotifier::onSignIn((int)$curUser->getIdSt());
                    $pcm = new PrecompileLms();

                    $this->session->remove('validateotp');
                    $redirection['req'] = _otp_url_;
                    if ($pcm->compileRequired()) {
                        $this->session->set('request_mandatory_fields_compilation', 1);
                        $redirection['req'] = 'index.php?r=lms/precompile/show';
                    }
                    $this->session->save();
                } else {
                    $redirection['req'] = _otp_url_;
                    $redirection['query'] = [
                        'msg' => INVALID_OTP,
                    ];
                }

                self::redirect($redirection);
                return;
            case 'resend':
                $this->session->remove('auth_otp');
                $resendotp = true;
                break;
            case 'cancel':
                if ($curUser->isLoggedIn()) {
                    $this->session->invalidate();
                }
                $this->session->remove('validateotp');
                $this->session->remove('auth_otp');
                $this->session->remove('tennat');
                setcookie('tenant_data', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);

                $redirection['req'] = _login_;

                $this->session->save();
                self::redirect($redirection);
                return;
        }

        //check session for auth_otp
        if (!$this->session->get('auth_otp', false)) {
            if (($twoFAConfig['twofa_method'] == 'authenticator' || $twoFAConfig['twofa_method'] == 'both') && empty($twoFAConfig['twofa_secret'])) {
                $authDetails = Tangerine2FA::getQRCode($useridst, $useremail);
                $params['twofa_secret'] = $authDetails['secret'];
                $params['qrcode_url'] = $authDetails['qrCode'];
                $this->showSupportModal();
                $this->render('authenticator-setup', $params);
                return;
            } else {
                if ($twoFAConfig['twofa_method'] == 'authenticator') {
                    $this->session->set('auth_otp', true);
                } else {
                    $otp = Tangerine2FA::generateAndSendOtp($useridst);
                    if ($otp['success'] == false) {
                        if ($curUser->isLoggedIn()) {
                            $this->session->invalidate();
                        }
                        $this->session->remove('validateotp');
                        $this->session->remove('auth_otp');

                        $redirection['req'] = _login_;
                        $redirection['query'] = [
                            'msg' => OTP_ERROR,
                        ];

                        $this->session->save();
                        self::redirect($redirection);
                        return;
                    } else {
                        $this->session->set('auth_otp', true);
                        if ($resendotp) {
                            $redirection['req'] = _otp_url_;
                            $redirection['query'] = [
                                'msg' => OTP_RESENT,
                            ];
                            self::redirect($redirection);
                            return;
                        }
                    }
                }
            }
        }

        $this->showSupportModal();
        $this->render('validate-otp', $params);
    }

    /**
     * Second login step for the vendor service account: identify which team member is signing in
     * (personal operator code), then confirm it with that operator's own second factor: an email code and/or
     * their authenticator app, following the account's configured 2FA method. Operators enrol their own
     * authenticator on first use. DISABLE_2FA is honoured like everywhere else.
     * A verified operator replaces the account's own 2FA (the shared mailbox/secret is not asked again).
     */
    public function operatorcode()
    {
        $curUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$this->session->get('validateoperator', false) || $curUser->isAnonymous()) {
            self::redirect([]);
            return;
        }

        $svc = \Tangerine365\lib\ServiceAccount\ServiceOperator::class;
        $idst = (int)$curUser->getIdSt();
        $account = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($curUser->getUserId());
        $pending = $this->session->get($svc::SESSION_PENDING_OPERATOR);
        $action = Tangerine365\lib\Get::req('action', DOTY_MIXED, null);
        $here = 'adm/homepage/operatorcode';
        $digits = implode('', array_filter((array)Tangerine365\lib\Get::req('otpcode', DOTY_MIXED, []), 'ctype_digit'));

        if ($action === 'cancel') {
            AuthenticationManager::logout();
            self::redirect(['req' => _login_]);
            return;
        }

        // base-account sign-in instead of an operator: only offered when the account's own 2FA applies,
        // so it can never be a way around a second factor
        if ($action === 'base' && !$pending && $curUser->required2FA()) {
            $this->session->remove('validateoperator');
            $this->session->remove('operator_attempts');
            $this->session->set($svc::SESSION_OPERATOR, ['id' => 0, 'name' => 'Base account (no operator)']);
            $this->session->set('validateotp', 1);
            $this->session->save();
            \Tangerine365\lib\Audit\AuditLog::record('Service Account Base Login', [
                'summary' => 'Service account signed in as the base account (no operator); account 2FA required',
                'event_type' => 'auth.service_account_base_login',
                'category' => 'security',
                'severity' => 'warning',
                'userid' => $account,
            ]);
            self::redirect(['req' => _otp_url_]);
            return;
        }

        if ($action === 'validate' && !$pending) {
            $operator = $svc::verify((string)Tangerine365\lib\Get::req('operator_code', DOTY_MIXED, ''), $idst);
            if (!$operator) {
                $this->operatorFailure($account, 'Invalid operator code for service account', INVALID_OPERATOR_CODE);
                return;
            }
            $this->session->remove('operator_attempts');
            if (!$svc::secondFactorRequired()) {
                $this->completeOperatorLogin($operator, $curUser, $account);
                return;
            }
            $this->session->set($svc::SESSION_PENDING_OPERATOR, $operator);
            $this->session->save();
            $query = [];
            if ($svc::usesEmail($idst) && !$svc::needsAuthenticatorSetup($idst, $operator)) {
                $query['msg'] = $svc::sendOtp($idst, $operator)['success'] ? OPERATOR_OTP_SENT : OPERATOR_OTP_ERROR;
            }
            self::redirect(['req' => $here, 'query' => $query]);
            return;
        }

        if ($pending && $action === 'resend' && $svc::usesEmail($idst)) {
            self::redirect(['req' => $here, 'query' => ['msg' => $svc::sendOtp($idst, $pending)['success'] ? OPERATOR_OTP_SENT : OPERATOR_OTP_ERROR]]);
            return;
        }

        if ($pending && $action === 'setup') {
            if ($svc::needsAuthenticatorSetup($idst, $pending) && $svc::finishSetup($pending, $digits)) {
                $this->completeOperatorLogin($pending, $curUser, $account, 'Operator code + authenticator app (enrolled)');
                return;
            }
            $this->operatorFailure($account, 'Invalid authenticator code during setup for operator ' . $pending['name'], INVALID_OPERATOR_OTP);
            return;
        }

        if ($pending && $action === 'validate_otp') {
            if ($svc::verifySecondFactor($idst, $pending, $digits)) {
                $this->completeOperatorLogin($pending, $curUser, $account);
                return;
            }
            $this->operatorFailure($account, 'Invalid or expired second-factor code for operator ' . $pending['name'], INVALID_OPERATOR_OTP);
            return;
        }

        $email = $pending['email'] ?? '';
        $step = !$pending ? 'code' : ($svc::needsAuthenticatorSetup($idst, $pending) ? 'setup' : 'otp');
        $params = [
            'msg' => $this->_translateMsg(Tangerine365\lib\Get::req('msg', DOTY_MIXED, null)),
            'externalPages' => [],
            'step' => $step,
            'msg_ok' => Tangerine365\lib\Get::req('msg', DOTY_MIXED, null) === OPERATOR_OTP_SENT,
            'method' => $step === 'code' ? '' : $svc::method($idst),
            'allow_base' => !$pending && $curUser->required2FA(),
            'email_hint' => $email !== '' ? preg_replace('/^(.).*(@.*)$/', '$1***$2', $email) : '',
        ];
        if ($step === 'setup') {
            $setup = $svc::startSetup($pending);
            $params['twofa_secret'] = $setup['secret'];
            $params['qrcode_url'] = $setup['qrCode'];
        }
        $this->showSupportModal();
        $this->render('operator-code', $params);
    }

    private function completeOperatorLogin(array $operator, $curUser, string $account, string $verification = ''): void
    {
        $svc = \Tangerine365\lib\ServiceAccount\ServiceOperator::class;
        $this->session->remove('validateoperator');
        $this->session->remove('operator_attempts');
        $this->session->remove($svc::SESSION_PENDING_OPERATOR);
        $this->session->set($svc::SESSION_OPERATOR, ['id' => $operator['id'], 'name' => $operator['name']]);
        $this->session->save();
        \Tangerine365\lib\Audit\AuditLog::record('Service Operator Verified', [
            'summary' => 'Service account used by ' . $operator['name'],
            'event_type' => 'auth.operator_verified',
            'category' => 'security',
            'context' => ['Verification' => $verification !== '' ? $verification : ($svc::secondFactorRequired() ? 'Operator code + second factor (' . $svc::method((int)$curUser->getIdSt()) . ')' : 'Operator code (2FA disabled)')],
            'userid' => $account,
        ]);
        // the operator just proved their own second factor, so the shared account's 2FA is not asked again
        self::redirect(['req' => _homepage_]);
    }

    /** Counts a failed code/OTP attempt, audits it, and signs the session out after too many. */
    private function operatorFailure(string $account, string $reason, string $msg): void
    {
        $audit = \Tangerine365\lib\Audit\AuditLog::class;
        $attempts = (int)$this->session->get('operator_attempts', 0) + 1;
        $this->session->set('operator_attempts', $attempts);
        $this->session->save();
        $audit::record('Service Operator Rejected', [
            'summary' => $reason,
            'event_type' => 'auth.operator_rejected',
            'category' => 'security',
            'result' => $audit::RESULT_FAILED,
            'severity' => 'warning',
            'userid' => $account,
        ]);
        if ($attempts >= \Tangerine365\lib\ServiceAccount\ServiceOperator::MAX_ATTEMPTS) {
            AuthenticationManager::logout();
            self::redirect(['req' => _login_, 'query' => ['msg' => $msg]]);
            return;
        }
        self::redirect(['req' => 'adm/homepage/operatorcode', 'query' => ['msg' => $msg]]);
    }

    private function _translateMsg($msg)
    {
        switch ($msg) {
            case INVALID_OPERATOR_CODE:
                $msg_output = 'Invalid operator code';
                break;
            case INVALID_OPERATOR_OTP:
                $msg_output = 'The email code is invalid or has expired';
                break;
            case OPERATOR_OTP_SENT:
                $msg_output = 'A code was sent to your email. Enter it below.';
                break;
            case OPERATOR_OTP_ERROR:
                $msg_output = 'The email code could not be sent. Use "Resend code" to try again.';
                break;
            case INVALID_REQUEST:
                $msg_output = Lang::t('_INVALID_REQUEST', 'login');
                break;
            case USER_CONCURRENCY:
                $msg_output = Lang::t('_TWO_USERS_LOGGED_WITH_SAME_USERNAME', 'login');
                break;
            case SESSION_EXPIRED:
                $msg_output = Lang::t('_SESSION_EXPIRED', 'login');
                break;
            case INCORRECT_IP:
                $msg_output = Lang::t('_INCORRECT_IP', 'login');
                break;
            case EMPTY_USERID:
                $msg_output = Lang::t('_NOACCESS', 'login');
                break;
            // Same text for every credential failure, including suspended accounts, so the
            // login page can't be used to enumerate valid usernames or their status.
            // The real reason is kept in the audit log.
            case ACCESS_FAILURE:
            case ACCOUNT_SUSPENDED:
                $msg_output = 'Invalid username or password';
                break;
            case INVALID_CODE:
                $msg_output = Lang::t('_INVALID_RANDOM_CODE', 'register');
                break;
            case USER_NOT_FOUND:
                $msg_output = Lang::t('_USER_NOT_FOUND', 'login');
                break;
            case INVALID_OTP:
                $msg_output = 'The OTP you entered is invalid or has expired';
                break;
            case OTP_ERROR:
                $msg_output = 'Unable to generate OTP please try again';
                break;
            case OTP_RESENT:
                $msg_output = 'The OTP has been resent to your email. Please check your inbox.';
                break;
            case 'auth_ok':
                $msg_output = "2FA Set up successfully. You can now login";
                break;
            case 'auth_err':
                $msg_output = "There was an error setting up your 2FA Please try again";
                break;
            case 'err':
                $msg_output = "An error has occured Please try again";
                break;
            case 'invalid_code':
                $msg_output = "The code you entered is incorrect Please try again";
                break;
            case EMAIL_NOT_VERIFIED:
                $msg_output = 'Access Denied, Email not verified: Please check your email to verify your account';
                break;
            case LOGIN_NOT_ALLOWED:
                $msg_output = "You are not allowed to login through this interface. <br>Please contact your administrator.";
                break;
            case DOMAIN_NOT_VERIFIED:
                $msg_output = "This domain has not been verified. Please contact support or try again later.";
                break;
            default:
                $msg_output = false;
                break;
        }

        return $msg_output;
    }

    private function _translateDone($done)
    {
        switch ($done) {
            case LOGGED_OUT:
                $msg_output = Lang::t('_UNLOGGED', 'login');
                break;
            case LOST_PWD:
                $msg_output = Lang::t('_MAIL_SEND_SUCCESSFUL', 'login');
                break;
            case NEW_PWD:
                $msg_output = Lang::t('_OPERATION_SUCCESSFUL', 'login');
                break;
            default:
                $msg_output = false;
                break;
        }

        return $msg_output;
    }

    public function register()
    {
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous() || (isCloudInstance() && !isTenantInstance())) {
            self::redirect();
        }

        if (!$this->model->isSelfRegistrationActive()) {
            self::redirect();
        }
        $dataView = [];

        $registerResultForm = $this->model->getRegisterForm();

        $registerForm1 = '<a href="index.php" class="auth-page__logo"></a>
    <div class="auth-page__content">
      <div class="auth-page__content-box">
        <div class="custom-design"></div>
      </div>
      <div class="auth-page__content-box">
        <div class="auth-page__container">
          <div class="auth-page__title | mb-4 mt-2 text-left ">
            <h1>Sign Up</h1>
            <div>Follow the instructions below and fill in the fields properly.</div>
          </div>';

        $baseUrl = Tangerine365\lib\Get::rel_path('base');
        $clientName = Layout::getClientName();

        if ($clientName === 'wema') {
            $logoSrc = Layout::path() . 'images/wings_logo.png';
            $logoAlt = 'Wings logo';
        } else {
            $logoSrc = Layout::getAppLogo();
            $logoAlt = $clientName . ' logo';
        }

        $clientLogo = sprintf(
            '<a href="%s"><img src="%s" class="login_logo" alt="%s" /></a>',
            $baseUrl,
            htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($logoAlt, ENT_QUOTES, 'UTF-8')
        );

        $registerForm = '
        <div class="w-100 h-100 mx-auto flex-grow-1 d-flex flex-column justify-content-center" style="max-width: 90%;">
            <div class="d-flex justify-content-center text-center mb-3">
                ' . $clientLogo . '
            </div>
            <h3 class="primary-color mb-2 mt-1">
                Sign Up
                <span class="border-bottom border-3 primary-border d-block mt-1" style="width: 3.5rem;"></span>
            </h3>
            <h6 class="fw-medium mb-4 fs-4">
                Follow the instructions below and fill in the fields properly.
            </h6>';


        $registerForm .= Form::openForm('register', Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _register_, 'std_form', null, 'multipart/form-data')
            . $registerResultForm
            . Form::closeForm();
        // $registerForm .= '</div>';
        $registerForm .= '</div>';

        $dataView['form'] = $registerForm;
        $dataView['loginAction'] = Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _login_;
        $dataView['lostPwdAction'] = Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _lostpwd_;

        $external_pages = $this->model->getExternalPages();
        $dataView['externalPages'] = [];
        if (!empty($external_pages)) {
            foreach ($external_pages as $id_page => $title) {
                $externalPage = ['id' => $id_page, 'link' => Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _homewebpage_ . '&page=' . $id_page, 'title' => $title];

                $dataView['externalPages'][] = $externalPage;
            }
        }

        if (is_array($registerResultForm) && (isset($registerResultForm['registration']))) {
            $dataView['message'] = $registerResultForm['msg'];
            $dataView['registration'] = $registerResultForm['registration'];

            return $this->render('register-typ', $dataView);
        }

        $this->showSupportModal();
        $this->render('register', $dataView);
    }

    public function lostPwd()
    {
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
            self::redirect();
        }

        $action = Tangerine365\lib\Get::req('action', DOTY_MIXED, null);
        $params = [];
        $res = null;

        $ldapEnabled = Tangerine365\lib\Get::sett('ldap_used') == 'on';

        $mand_symbol = '*';

        $error = false;
        $errorMessage = '';

        switch ($action) {
            case 'lost_user':
                $email = Tangerine365\lib\Get::req('email', DOTY_STRING);
                if (preg_match("\r", $email) || preg_match("\n", $email)) {
                    $error = true;
                    $errorMessage = Lang::t('_INVALID_EMAIL', 'register');
                    break;
                }
                $res = $this->model->sendLostUserId($email);
                break;
            case 'lost_pwd':
                $userid = Tangerine365\lib\Get::req('userid', DOTY_STRING);
                $res = $this->model->sendLostPwd($userid);
                break;
        }

        switch ($res) {
            case FAILURE_SEND_LOST_PWD:
                $error = true;
                $errorMessage = Lang::t('_OPERATION_FAILURE', 'register');
                break;
            // Unknown users get the same confirmation as real ones so this form can't be used
            // to check whether a username or email exists.
            case USER_NOT_FOUND:
            case SUCCESS_SEND_LOST_PWD:
                $dataView['loginAction'] = Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _login_;

                switch ($action) {
                    case 'lost_user':
                        $dataView['message'] = Lang::t('_MAIL_SEND_SUCCESSFUL', 'register');
                        break;
                    case 'lost_pwd':
                        $dataView['message'] = Lang::t('_MAIL_SEND_SUCCESSFUL_PWD', 'register');
                        break;
                }

                $this->render('lostpwd-typ', $dataView);

                return;
                break;
        }

        $lostUsernameForm =
            Form::openForm('lost_user', Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _lostpwd_)
            . Form::getHidden('lost_user_action', 'action', 'lost_user')
            . '
            <div class="auth-page__input-container">
              <label>Enter Your Email </label>
              <input
                class="' . (($error && $action === 'lost_user') ? 'has-error' : '') . '"
                id="lost_user_email"
                name="email"
                alt="' . strip_tags(Lang::t('_EMAIL', 'register')) . '"
                placeholder="' . Lang::t('_EMAIL', 'register') . ' ' . $mand_symbol . '"
              />
            </div>';
        if (($error && $action === 'lost_user')) {
            $lostUsernameForm .= '<div class="my-3"><small class="auth-page__error">* ' . $errorMessage . '</small></div>';
        }
        $lostUsernameForm .= '
          <input type="submit" id="lost_user_send" name="send" value="' . Lang::t('_LOST_USERID_TITLE', 'register') . '" class="forma-button"/>'
            . Form::closeForm();

        $lostPwdForm =
            Form::openForm('lost_pwd', Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _lostpwd_)
            . Form::getHidden('lost_pwd_action', 'action', 'lost_pwd')
            . '
        <div class="auth-page__input-container">
          <label>Enter Your Username </label>
          <input
            class="' . (($error && $action === 'lost_user') ? 'has-error' : '') . '"
            id="lost_pwd_userid"
            name="userid"
            alt="' . strip_tags(Lang::t('_USERNAME', 'register')) . '"
            placeholder="' . Lang::t('_USERNAME', 'register') . ' ' . $mand_symbol . '"
          />
        </div>';
        if (($error && $action === 'lost_pwd')) {
            $lostPwdForm .= '<div class="my-3"><small class="auth-page__error">' . $errorMessage . '</small></div>';
        }
        $lostPwdForm .= '
          <input type="submit" id="lost_pwd_send" name="send" value="' . Lang::t('_SEND_LINK_RESET_PASSWORD', 'register') . '" class="forma-button"/>'
            . Form::closeForm();

        $params['back']['title'] = Lang::t('_BACK', 'standard');
        $params['back']['link'] = './index.php';
        $params['titleArea'] = Lang::t('_LOGIN', 'login');

        $params['lost_username'] = [
            'title' => Lang::t('_LOST_TITLE_USER', 'register'),
            'istruction' => Lang::t('_LOST_INSTRUCTION_USER', 'register'),
            'ldap' => $ldapEnabled,
            'ldap_title' => Lang::t('_LDAPACTIVE', 'register'),
            'form' => $lostUsernameForm,
        ];

        $params['lost_pwd'] = [
            'title' => Lang::t('_LOST_TITLE_PWD', 'register'),
            'istruction' => Lang::t('_LOST_INSTRUCTION_PWD', 'register'),
            'form' => $lostPwdForm,
        ];

        $this->render('lostpwd', $params);
    }

    public function newpwd()
    {
        $code = Tangerine365\lib\Get::req('code', DOTY_STRING, '');

        $params = [];
        $params['msg'] = '';

        $redirection = ['req' => _homepage_];

        if (!$user_info = $this->model->checkCode($code)) {
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                echo json_encode(['error' => true, 'message' => 'Invalid reset code']);
                exit;
            }
            $redirection['query'] = [
                'msg' => INVALID_CODE,
            ];
            self::redirect($redirection);
        }

        if (Tangerine365\lib\Get::req('ajax_check', DOTY_BOOL, false)) {
            $newpwd = Tangerine365\lib\Get::req('new_password', DOTY_STRING, '');
            $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
            $encrypted = $acl_man->encrypt($newpwd);
            
            $is_same = false;
            // Check current password
            if ($user_info[ACL_INFO_PASS] == $encrypted) {
                $is_same = true;
            } else {
                // Check password history if length is configured
                $history_length = (int)Tangerine365\lib\Get::sett('user_pwd_history_length', 0);
                if ($history_length > 0) {
                    $re_pwd = sql_query('SELECT passw '
                        . ' FROM ' . $GLOBALS['prefix_fw'] . '_password_history'
                        . ' WHERE idst_user = ' . (int)$user_info[ACL_INFO_IDST]
                        . ' ORDER BY pwd_date DESC');
                    for ($i = 0; $i < $history_length; ++$i) {
                        $row = sql_fetch_row($re_pwd);
                        if (!$row) break;
                        if ($row[0] == $encrypted) {
                            $is_same = true;
                            break;
                        }
                    }
                }
            }
            
            echo json_encode(['is_same' => $is_same]);
            exit;
        }

        if (Tangerine365\lib\Get::req('send', DOTY_BOOL, false)) {
            $newpwd = Tangerine365\lib\Get::req('new_password', DOTY_STRING, null);
            $retype_newpwd = Tangerine365\lib\Get::req('retype_new_password', DOTY_STRING, null);

            switch ($this->model->checkNewPwdValidity($newpwd, $retype_newpwd)) {
                case PASSWORD_MISMATCHING:
                    $params['msg'] = Lang::t('_ERR_PASSWORD_NO_MATCH', 'register');
                    break;
                case PASSWORD_TOO_SHORT:
                    $params['msg'] = Lang::t('_PASSWORD_TOO_SHORT', 'register');
                    break;
                case PASSWORD_MUST_BE_ALPHA:
                    $params['msg'] = Lang::t('_ERR_PASSWORD_MUSTBE_ALPHA', 'register');
                    break;
                default:
                    // Check if same as old password or in password history
                    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
                    $encrypted = $acl_man->encrypt($newpwd);
                    $is_same = false;
                    
                    if ($user_info[ACL_INFO_PASS] == $encrypted) {
                        $is_same = true;
                    } else {
                        $history_length = (int)Tangerine365\lib\Get::sett('user_pwd_history_length', 0);
                        if ($history_length > 0) {
                            $re_pwd = sql_query('SELECT passw '
                                . ' FROM ' . $GLOBALS['prefix_fw'] . '_password_history'
                                . ' WHERE idst_user = ' . (int)$user_info[ACL_INFO_IDST]
                                . ' ORDER BY pwd_date DESC');
                            for ($i = 0; $i < $history_length; ++$i) {
                                $row = sql_fetch_row($re_pwd);
                                if (!$row) break;
                                if ($row[0] == $encrypted) {
                                    $is_same = true;
                                    break;
                                }
                            }
                        }
                    }

                    if ($is_same) {
                        $params['msg'] = Lang::t('_REG_PASS_MUST_DIFF', 'register');
                        if (empty($params['msg']) || $params['msg'] == '_REG_PASS_MUST_DIFF') {
                            $params['msg'] = "The new password must be different from previous passwords.";
                        }
                    } else {
                        if ($this->model->setNewPwd($newpwd, $user_info[ACL_INFO_IDST], $code)) {
                            $redirection['query'] = [
                                'done' => NEW_PWD,
                            ];
                            self::redirect($redirection);
                        } else {
                            $params['msg'] = Lang::t('_OPERATION_FAILURE', 'register');
                        }
                    }
                    break;
            }
        }

        $params['code'] = $code;
        $params += $this->model->getNewPwdOptions();

        $this->render('newpwd', $params);
    }

    public function signup()
    {
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
            self::redirect();
        }
        if (!$this->model->isSelfRegistrationActive()) {
            self::redirect();
        }

        $this->render('signup');
    }

    /** Whether the login is locked for this client; max_log_attempt = 0 turns the lock off. */
    private function loginLockStatus(): array
    {
        $maxAttempt = (int) \Tangerine365\lib\Get::sett('max_log_attempt', 3);
        if ($maxAttempt <= 0) {
            return ['allowed' => true, 'wait_seconds' => 0, 'wait_for' => 0, 'max_attempt' => $maxAttempt];
        }

        return (new LMSRateLimiter(LMSRateLimiter::LOGIN_LOCK_MINUTES, $maxAttempt))->check('login');
    }

    public function login()
    {
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
            self::redirect();
        }

        $redirection = [];
        $plugin = Tangerine365\lib\Get::req('plugin', DOTY_STRING, '');
        // login forms and apps built before the rename still post the old plugin name
        if ($plugin === 'FormaAuth') {
            $plugin = 'Tangerine365Auth';
        }
        $loginRedirect = Tangerine365\lib\Get::req('login_redirect', DOTY_URL, null);
        if (is_string($loginRedirect)) {
            $loginRedirect = html_entity_decode($loginRedirect, ENT_QUOTES, 'UTF-8');
        }
        $loginRedirect = self::resolveLoginRedirect(self::restoreLegacyLoginRedirectQuery($loginRedirect));

        $autoRedirectAdmin = \Tangerine365\lib\Get::sett('auto_redirect_admin', 'off') === 'on';
        if ($autoRedirectAdmin) {
            $this->session->set('auto_redirect_admin', $autoRedirectAdmin);
        }

        // the lock applies to the login request itself, not just to the page: hiding the form alone does not stop a direct POST
        if (!$this->loginLockStatus()['allowed']) {
            self::redirect(['req' => _homepage_]);

            return;
        }

        $res = $this->model->login($plugin);

        // a successful sign-in clears the failed attempts, so earlier typos do not count towards the next lock
        if (in_array($res, [USER_SAVED, PWD_ELAPSED, MANDATORY_FIELDS, FIRST_TIME_LDAP_USER, REQUIRE_OPERATOR_CODE, REQUIRE_2FA], true)) {
            (new LMSRateLimiter(LMSRateLimiter::LOGIN_LOCK_MINUTES))->resetRateLimit('login');
        }

        if (!empty($loginRedirect)) {
            $this->session->set('login_redirect', $loginRedirect);
        }

        switch ($res) {
            case PWD_ELAPSED:
                $this->session->set('must_renew_pwd', 1);
                $redirection['req'] = 'lms/profile/renewalpwd';
                break;
            case MANDATORY_FIELDS:
                $this->session->set('request_mandatory_fields_compilation', 1);
                $redirection['req'] = 'lms/precompile/show';
                break;
            case USER_SAVED:
                if (!empty($loginRedirect)) {
                    $redirection['url'] = $loginRedirect;
                } else {
                    $redirection['req'] = _homepage_;
                }
                break;
            case FIRST_TIME_LDAP_USER:
                $this->session->set('first_time_ldap_user', 1);
                $redirection['req'] = 'lms/ldapuser/setup';
                break;
            case REQUIRE_OPERATOR_CODE:
                $this->session->set('validateoperator', 1);
                $redirection['req'] = 'adm/homepage/operatorcode';
                break;
            case REQUIRE_2FA:
                $this->session->set('validateotp', 1);
                $redirection['req'] = _otp_url_;
                break;
            default:
                $redirection['req'] = _homepage_;
                $redirection['query'] = [
                    'msg' => $res,
                ];
                if (!empty($loginRedirect)) {
                    $redirection['query']['login_redirect'] = $loginRedirect;
                }
                break;
        }
        $this->session->save();
        self::redirect($redirection);
    }

    /**
     * Validate an untrusted `login_redirect` value and normalize it into a safe,
     * site-root-relative path (always starting with '/', never a scheme/host).
     * Returns null when the value is missing, malformed, or points outside the LMS,
     * so callers fall back to the LMS's normal default post-login destination.
     */
    private static function resolveLoginRedirect($loginRedirect)
    {
        if (!is_string($loginRedirect) || $loginRedirect === '') {
            return null;
        }

        if (strpos($loginRedirect, '\\') !== false) {
            return null;
        }

        $parts = parse_url($loginRedirect);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])
            || empty($parts['path']) || $parts['path'][0] !== '/'
        ) {
            return null;
        }

        $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
        if ($basePath !== '' && strpos($loginRedirect, $basePath . '/') === 0) {
            $loginRedirect = substr($loginRedirect, strlen($basePath));
        }

        return $loginRedirect;
    }

    /**
     * Backward compatibility for `login_redirect` links generated before the
     * destination's query string was urlencoded as a whole: PHP would have already
     * split the value at its first unescaped '&', leaking the remaining destination
     * params (e.g. op, idCourse) into the login request's own query string. Re-attach
     * them here so old/bookmarked links keep working.
     */
    private static function restoreLegacyLoginRedirectQuery($loginRedirect)
    {
        if (empty($loginRedirect) || strpos($loginRedirect, '?') === false || strpos($loginRedirect, '&') !== false) {
            return $loginRedirect;
        }

        $reserved = ['r', 'plugin', 'login_redirect', 'login_userid', 'login_pwd', 'org_code',
            'notuse_plugin', 'notuse_customscript', 'notuse_template', ];

        parse_str($_SERVER['QUERY_STRING'] ?? '', $allParams);
        $leftover = array_diff_key($allParams, array_flip($reserved));

        if (!empty($leftover)) {
            $loginRedirect .= '&' . http_build_query($leftover);
        }

        return $loginRedirect;
    }

    public function logout()
    {
        $msg = Tangerine365\lib\Get::req('msg', DOTY_MIXED, null);

        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
            self::redirect();
        }

        // 1Gov SSO: call logout API before session invalidation
        $returnUrl = null;
        if (file_exists(_base_ . '/lib/OneGov/OneGovAuthService.php')) {
            require_once _base_ . '/lib/OneGov/OneGovAuthService.php';
            if (\Tangerine365\lib\OneGov\OneGovAuthService::is1Gov() || is1GovSource()) {
                $oneGovAuth = \Tangerine365\lib\OneGov\OneGovAuthService::getInstance();
                $returnUrl = $oneGovAuth->callLogoutApi();
                $oneGovAuth->clearTokenFromSession();
            }
        }

        AuthenticationManager::logout();

        // 1Gov SSO: redirect to the returnUrl from the 1Gov API
        if ($returnUrl !== null) {
            Util::jump_to($returnUrl,'',false,true);
            exit;
        }

        $redirection = [];

        $redirection['req'] = _homepage_;
        if ($msg) {
            $redirection['query'] = [
                'msg' => $msg,
            ];
        } else {
            $redirection['query'] = [
                'done' => LOGGED_OUT,
            ];
        }
        self::redirect($redirection);
    }

    public function stopconcurrency()
    {
        $redirection = [];
        $redirection['req'] = _logout_;
        $redirection['query'] = [
            'msg' => USER_CONCURRENCY,
        ];
        self::redirect($redirection);
    }

    public function webpage()
    {
        $id_page = Tangerine365\lib\Get::req('page', DOTY_INT, null);

        $params = [];
        [$currentPageId, $params['title'], $params['description']] = $this->model->getWebPage($id_page);

        $external_pages = $this->model->getExternalPages();
        $params['externalPages'] = [];
        $pageIds = [];

        if (!empty($external_pages)) {
            foreach ($external_pages as $id_page => $title) {
                $externalPage = ['id' => $id_page, 'link' => Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _homewebpage_ . '&page=' . $id_page, 'title' => $title];

                $pageIds[] = $id_page;
                $params['externalPages'][] = $externalPage;
            }
        }

        $params['pageId'] = $currentPageId;
        $navigation = $this->getNextAndPrevPageIds($pageIds, $currentPageId);
        $baseLink = Tangerine365\lib\Get::abs_path('base') . 'index.php?r=' . _homewebpage_ . '&page=';

        $params['prevPageNav'] = [
            'title' => $external_pages[$navigation['prev']] ?? '',
            'link' => isset($navigation['prev']) && !empty($navigation['prev']) ? $baseLink . $navigation['prev'] : ''
        ];

        $params['nextPageNav'] = [
            'title' => $external_pages[$navigation['next']] ?? '',
            'link' => isset($navigation['next']) && !empty($navigation['next']) ? $baseLink . $navigation['next'] : ''
        ];

        $this->render('webpage', $params);
    }

    public function getNextAndPrevPageIds(array $pages, $currentPageId)
    {
        $currentIndex = array_search($currentPageId, $pages);

        if ($currentIndex === false) {
            return [
                'prev' => null,
                'next' => null
            ];
        }

        $prev = $currentIndex > 0 ? $pages[$currentIndex - 1] : null;
        $next = $currentIndex < count($pages) - 1 ? $pages[$currentIndex + 1] : null;

        return [
            'prev' => $prev,
            'next' => $next
        ];
    }


    public function signinSupport()
    {
        $params = [];
        $this->render('supportmodal', $params);
    }

    public function showSupportModal()
    {
        $params = [];
        $zone = 'supportmodal';
        $GLOBALS['page']->addZone($zone);
        $template = getTemplate();
        $viewPath = _templates_ . '/' . $template . '/layout/' . _folder_adm_ . '/homepage';
        cout(\Tangerine365\appCore\Template\TwigManager::getInstance()->render("supportmodal.html.twig", $params, $viewPath), $zone);
    }

    public function sendsupport($username = "", $usermail = "", $content = "")
    {
        $result = [
            'success' => false,
            'message' => 'Sorry there was an error sending your message! please try again',
        ];

        $sender = NULL;
        if (empty($username)) {
            $username = Tangerine365\lib\Get::req('userid', DOTY_MIXED, null);
        }
        if (empty($usermail)) {
            $usermail = Tangerine365\lib\Get::req('email', DOTY_MIXED, null);
        }
        if (empty($content)) {
            $content = nl2br(Tangerine365\lib\Get::req('msg', DOTY_MIXED, null));
        }

        $subject = "SUPPORT REQUEST";

        $headers = "From: \"$username\" <" . strip_tags($usermail) . ">\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html;charset=utf-8 \r\n";

        $br_char = '<br>';

        $msg = "<h2 style='font-weight:bold;border-bottom:1px dotted #ccc;'>Support Request</h2>\r\n";
        $msg .= '<p><strong>' . Lang::t('_USER', 'standard') . ':</strong> ' . $username . "</p>\r\n";
        $msg .= '<p><strong>' . Lang::t('_EMAIL', 'menu') . ':</strong> ' . $usermail . "</p>\r\n";

        $msg .= '<p><strong>Message Content:</strong> ' . $content . "</p>\r\n";

        $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
        $superAdminEmails = $this->getSuperAdminEmails();

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        if (!empty($acl_man->getUserByEmail($usermail))) {
            $mailer->addReplyTo(strip_tags($usermail));
        }
        if ($mailer->SendMail($superAdminEmails, $subject, $msg, $sender, [], [MAIL_HEADERS => $headers])) {
            $result = [
                'success' => true,
                'message' => 'Your message has been sent successfully! We will get back to you shortly',
            ];
        }

        $data = $this->json->encode($result);
        echo $data;
        exit;
    }

    public function getnewsitem()
    {
        $newsid = Tangerine365\lib\Get::req('id', DOTY_MIXED, null);
        $newsContent = $this->model->getNewsItem($newsid);

        if (!$newsContent || empty($newsContent['current'])) {
            http_response_code(404);
            echo json_encode(['error' => 'News item not found']);
            exit;
        }

        $response = [
            'title' => $newsContent['current']['title'],
            'content' => Layout::cleanSlashes($newsContent['current']['description']),
            'prev' => $newsContent['prev'],
            'next' => $newsContent['next'],
        ];

        echo json_encode($response);
        exit;
    }


    private function getSuperAdminEmails()
    {
        $acl = \Tangerine365\lib\Tangerine365::getAcl();

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $idst_admin = $acl_man->getGroupMembers($acl->getGroupST(ADMIN_GROUP_GODADMIN));

        $superAdminEmails = [];
        $user_manager = new \Tangerine365ACLManager();
        foreach ($idst_admin as $idst) {
            $userInfo = $user_manager->getUser($idst, false);
            $superAdminEmails[] = $userInfo[ACL_INFO_EMAIL];
        }

        if (empty($superAdminEmails) || !in_array('info@tangerine365.com', $superAdminEmails)) {
            $superAdminEmails[] = 'info@tangerine365.com';
        }

        return $superAdminEmails;
    }

    public function sso()
    {
        $ssoConfig = Tangerine365\lib\Get::getSSOConfig();
        $tokenEnabled = $ssoConfig['sso_enabled'];

        $token = \Tangerine365\lib\Get::req('token', DOTY_MIXED, false);

        if (!$tokenEnabled) {
            return self::redirect([
                'req' => _homepage_,
                'query' => ['msg' => ACCESS_FAILURE],
            ]);
        }

        /**
         * Validate and decrypt SSO token
         */
        try {

            $validatedToken = validateSSOToken($token);

            if (
                empty($validatedToken['success']) ||
                empty($validatedToken['payload'])
            ) {
                throw new Exception('Invalid SSO token');
            }

            $tokenData = $validatedToken['payload'];

        } catch (\Throwable $e) {

            logError('[SSO VALIDATION ERROR] ' . $e->getMessage());

            return self::redirect([
                'req' => _homepage_,
                'query' => ['msg' => ACCESS_FAILURE],
            ]);
        }

        $login_user = isset($tokenData['login_user'])
            ? stripslashes($tokenData['login_user'])
            : false;

        $login_idst = isset($tokenData['use_user_idst'])
            ? stripslashes($tokenData['use_user_idst'])
            : false;

        if (!$login_user) {
            return self::redirect([
                'req' => _homepage_,
                'query' => ['msg' => ACCESS_FAILURE],
            ]);
        }
        $tenant_id = isset($tokenData['tenant_id']) ? (int)$tokenData['tenant_id'] : false;

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $redirection = [];

        if ($tenant_id && isCloudInstance()) {
            $tenantData = TenantContext::getTenantByOrgId($tenant_id);

            if (!$tenantData) {
                return self::redirect([
                    'req' => _homepage_,
                    'query' => ['msg' => 'Invalid tenant'],
                ]);
            }

            define('CURRENT_TENANT', $tenantData['orgId']);
            $session->set('tenant', $tenantData);
            $session->save();
        }

        /**
         * Handle already logged in users
         */
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isLoggedIn()) {
            $currentId = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId(
                \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId()
            );
            if ($login_user != $currentId) {
                AuthenticationManager::logout();
                $target = safe_request_uri($_SERVER['REQUEST_URI'] ?? '/', '/');
                header('Location: ' . $target, true, 302);
                exit;
            }
        }

        // A still-valid session of the same user is not a new sign-in.
        $alreadySignedIn = \Tangerine365\lib\Tangerine365User::getCurrentUser()->isLoggedIn();

        $user_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        /**
         * Load user
         */
        if (!$login_idst) {
            $username = '/' . $login_user;
            $user_info = $user_manager->getUser(false, $username);
        } else {
            $user_info = $user_manager->getUser($login_user);
            $username = !empty($user_info) ? $user_info[ACL_INFO_USERID] : null;
        }

        /**
         * User not found
         */
        if (empty($user_info)) {
            return self::redirect([
                'req' => _homepage_,
                'query' => ['msg' => ACCESS_FAILURE],
            ]);
        }

        /**
         * Suspended account
         */
        if (($user_info[ACL_INFO_VALID] ?? 0) == 0) {
            return self::redirect([
                'req' => _homepage_,
                'query' => ['msg' => ACCESS_FAILURE],
            ]);
        }

        /**
         * Authenticate user session
         */
        $user = new \Tangerine365\lib\Tangerine365User($username, 'public_area');
        Lang::set($user->getUserPreference()->getLanguage());

        $saved = $this->model->saveUser($user);
        if (!$alreadySignedIn) {
            Events::trigger('core.user.logged_in', ['user' => $user, 'authenticated' => true, 'method' => 'sso']);
        }

        switch ($saved) {
            case PWD_ELAPSED:
                $session->set('must_renew_pwd', 1);
                $redirection['req'] = 'lms/profile/renewalpwd';
                break;
            case MANDATORY_FIELDS:
                $session->set('request_mandatory_fields_compilation', 1);
                $redirection['req'] = 'lms/precompile/show';
                break;
            case USER_SAVED:
            default:
                $redirection = [];
                break;
        }

        /**
         * Optional course login
         */
        $id_course = isset($tokenData['id_course']) ? (int)$tokenData['id_course'] : 0;
        $next_action = Tangerine365\lib\Get::req('act', DOTY_STRING, 'none');
        $module = Tangerine365\lib\Get::req('module', DOTY_STRING, 'none');
        $id_item = Tangerine365\lib\Get::req('id_item', DOTY_INT, '');
        $chapter = Tangerine365\lib\Get::req('chapter', DOTY_MIXED, false);

        if ($id_course) {
            define('LMS', true);

            require_once _lms_ . '/lib/lib.course.php';

            logIntoCourse($id_course, ($next_action == false || $next_action == 'none'));

            $url = str_replace(['act=', 'module=', 'chapter='], ['op=', 'modname=', 'start_from_chapter='], $_SERVER['REQUEST_URI']);
            $url_components = parse_url($url);

            parse_str(
                $url_components['query'] ?? '',
                $params
            );

            $loginRedirect = '/' . _folder_lms_ . '/index.php?' . http_build_query($params, '', '&');
            $session->set('login_redirect', $loginRedirect);

            if ($next_action === 'custom_playitem') {
                $session->set('login_redirect', $loginRedirect . '&collapse_menu=1');
            }
        }

        $session->save();
        self::redirect($redirection ?? []);
    }

    private static function makeQueryUrl($redirection = [])
    {
        $query = [];
        if (isset($redirection['modname'])) {
            $query['modname'] = $redirection['modname'];
        }
        if (isset($redirection['op'])) {
            $query['op'] = $redirection['op'];
        }
        if (isset($redirection['req'])) {
            $query['r'] = $redirection['req'];
        }

        if (isset($redirection['query'])) {
            $query = $query + $redirection['query'];
        }

        if (!empty($query)) {
            $query = '?' . http_build_query($query);
        } else {
            $query = '';
        }

        return $query;
    }

    public static function redirect($redirection = [])
    {
        if (!empty($redirection['url'])) {
            Util::jump_to(rtrim(Tangerine365\lib\Get::site_url(), '/') . $redirection['url'], '', false, true);
            return;
        }

        $query = self::makeQueryUrl($redirection);
        Util::jump_to('index.php' . $query);
    }

    public function enableHighContrast()
    {
        $enabled = Tangerine365\lib\Get::req('enabled', DOTY_INT, 0);
        $cookieName = "high_contrast";
        $path = "/";
        $domain = NULL;
        if ($enabled) {
            $expiryDate = 0;
            $cookieValue = $enabled;
        } else {
            $cookieValue = '';
            $expiryDate = time() - 3600;
        }
        setcookie($cookieName, $cookieValue, ['expires' => $expiryDate, 'path' => $path, 'domain' => $domain ?? '', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        self::redirect();
    }

    public function create_instance()
    {
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous() || !isCloudInstance() || is1Gov()) {
            self::redirect();
        }
        $dataView = [];
        $this->showSupportModal();
        $this->render('create_instance', $dataView);
    }

    public function store_instance()
    {
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous() || !isCloudInstance() || is1Gov()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Invalid request']);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Invalid request method']);
            exit;
        }

        try {
            $data = $_POST;
            $result = TenantHelper::createTenant($data);
            \Tangerine365\lib\Audit\AuditLog::record('Tenant Creation', [
                'summary' => 'Tenant instance created through the public sign-up form',
                'event_type' => 'tenant.created',
                'category' => 'tenant',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('tenant', is_array($result) ? ($result['orgId'] ?? null) : null, $data['company_name'] ?? null, ['label' => 'Tenant']),
                'context' => ['Domain' => (string) ($data['domain'] ?? ''), 'Admin Username' => (string) ($data['username'] ?? '')],
                'userid' => (string) ($data['username'] ?? ''),
            ]);
            echo json_encode(['success' => true, 'message' => 'Instance created successfully', 'data' => $result]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function verify_instance()
    {
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous() || !isCloudInstance()) {
            self::redirect();
        }
        $token = Tangerine365\lib\Get::req('token', DOTY_STRING, '');

        $result = TenantHelper::verifyToken($token);

        $dataView = [
            'token' => $token,
            'verified' => $result['verified'] ?? false,
            'redirect' => $result['redirect'] ?? '/'
        ];

        $this->showSupportModal();
        $this->render('verify_instance', $dataView);
    }

    public function resend_verification()
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $default_message = "If your email is registered and unverified, a new link has been sent.";
        $token = \Tangerine365\lib\Get::req('token', DOTY_STRING, '');
        $orgId = \Tangerine365\lib\Get::req('orgId', DOTY_INT, 0);

        // Validate request source
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous() && isCloudInstance()) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'This action is not allowed for authenticated users'
            ]);
            exit;
        }

        try {
            if ($orgId > 0) {
                $domainData = TenantContext::getTenantByOrgId($orgId);

                if (empty($domainData)) {
                    throw new Exception('Tenant not found');
                }

                if (empty($domainData['admin_idst']) || empty($domainData['admin_email'])) {
                    throw new Exception('Admin user not found for this tenant');
                }

                $fullName = trim($domainData['admin_firstname'] . ' ' . $domainData['admin_lastname']);

                $sent = TenantHelper::sendVerificationEmail(
                    $domainData['admin_idst'],
                    $domainData['admin_email'],
                    $fullName,
                    $orgId
                );

                if (!$sent) {
                    throw new Exception('Failed to send verification email');
                }

                echo json_encode([
                    'success' => true,
                    'message' => $default_message
                ]);
                exit;
            }

            // Handle token-based resend
            if (empty($token)) {
                throw new Exception('Missing verification token');
            }

            $decryptedToken = TenantHelper::decryptToken($token);

            if (empty($decryptedToken)) {
                throw new Exception('Invalid verification token');
            }

            if (empty($decryptedToken['email'])) {
                throw new Exception('Email not found in verification token');
            }

            $email = $decryptedToken['email'];
            $orgId = $decryptedToken['orgId'] ?? 0;
            $user = $acl_man->getUserByEmail($email);

            if (empty($user)) {
                throw new Exception('User not found');
            }

            $fullName = trim($user['firstname'] . ' ' . $user['lastname']);

            $sent = TenantHelper::sendVerificationEmail(
                $user['idst'],
                $email,
                $fullName,
                $orgId
            );

            if (!$sent) {
                throw new Exception('Failed to send verification email');
            }

            echo json_encode([
                'success' => true,
                'message' => $default_message
            ]);
            exit;

        } catch (Exception $e) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => $e->getMessage()
            ]);
            exit;
        }
    }

    public function track_time()
    {
        $response = trackUserTime();

        echo json_encode($response);
        exit;
    }

    public function check_inactivity()
    {
        // Feature toggle
        $enabled = \Tangerine365\lib\Get::sett('enable_session_inactivity_timeout', 'off');
        if ($enabled !== 'on') {
            echo json_encode(['status' => 'disabled']);
            exit;
        }

        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        // Guest / anonymous users
        if (!$user->isLoggedIn() || $user->isAnonymous()) {
            echo json_encode(['status' => 'guest']);
            exit;
        }

        // Get remaining inactivity time (server-authoritative)
        $remaining = getInactivityRemainingSeconds();

        // Session already expired → force logout
        if ($remaining === 0) {
            if (file_exists(_base_ . '/lib/OneGov/OneGovAuthService.php')) {
                require_once _base_ . '/lib/OneGov/OneGovAuthService.php';
                if (\Tangerine365\lib\OneGov\OneGovAuthService::is1Gov() || is1GovSource()) {
                    $oneGovAuth = \Tangerine365\lib\OneGov\OneGovAuthService::getInstance();
                    $oneGovAuth->callLogoutApi();
                    $oneGovAuth->clearTokenFromSession();
                }
            }
            AuthenticationManager::logout();
            echo json_encode(['status' => 'expired']);
            exit;
        }

        // Warning window (≤ 60 seconds)
        if ($remaining > 0 && $remaining <= 60) {
            echo json_encode([
                'status' => 'warning',
                'remaining' => $remaining
            ]);
            exit;
        }

        // Session still active
        echo json_encode(['status' => 'active']);
        exit;
    }

    public function keep_alive()
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set('last_interaction_at', time());

        echo json_encode(['status' => 'ok']);
        exit;
    }

    public function request_demo()
    {
        header('Content-Type: application/json');

        $hcaptchaSecret = \EnvUtil::getEnv('HCAPTCHA_SECRET_KEY');
        if (!empty($hcaptchaSecret)) {
            $hcaptchaToken = (string)Tangerine365\lib\Get::req('h-captcha-response', DOTY_MIXED, '');
            if (!$this->verifyHcaptcha($hcaptchaToken, $hcaptchaSecret)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Captcha verification failed. Please complete the captcha and try again.'
                ]);
                exit;
            }
        }

        $name = Tangerine365\lib\Get::req('name', DOTY_MIXED, null);
        $email = Tangerine365\lib\Get::req('email', DOTY_MIXED, null);
        $phone = Tangerine365\lib\Get::req('phone', DOTY_MIXED, null);
        $organization = Tangerine365\lib\Get::req('organization', DOTY_MIXED, null);
        $message = nl2br(Tangerine365\lib\Get::req('message', DOTY_MIXED, null));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid email address!'
            ]);
            exit;
        }

        $blocked_mails = blocked_mails();
        $email_domain = strtolower(substr(strrchr($email, "@"), 1));
        if (isBlockedEmail($email)) {
            echo json_encode([
                'success' => false,
                'message' => 'Please use a valid business or organization email address.'
            ]);
            exit;
        }

//        $limit = $this->model->emailRateLimit($email) ?? false;

        $lmsRateLimiter = new \LMSRateLimiter(10, 3);
        $lmsRateLimiter->createRateLimitRecord('request_demo');

        $limit = $lmsRateLimiter->check('request_demo');


        if (!$limit['allowed']) {
            echo json_encode([
                'success' => false,
                'message' => 'You have reached the maximum number of demo requests allowed per time period. Please wait ' . $limit['wait_for'] . ' minutes before sending another.'
            ]);
            exit;
        }
        $subject = "REQUEST A DEMO";

        $msg = "<h2 style='font-weight:bold;border-bottom:1px dotted #ccc;'>Demo Request</h2>";
        $msg .= "<p><strong>Name:</strong> " . htmlspecialchars($name) . "</p>";
        $msg .= "<p><strong>Email:</strong> " . htmlspecialchars($email) . "</p>";
        $msg .= "<p><strong>Phone:</strong> " . htmlspecialchars($phone) . "</p>";
        $msg .= "<p><strong>Organization:</strong> " . htmlspecialchars($organization) . "</p>";
        $msg .= "<p><strong>Message:</strong> {$message}</p>";

        $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
        $superAdminEmails = $this->getSuperAdminEmails();

        if (!empty($email)) {
            $mailer->addReplyTo(strip_tags($email));
        }

        if ($mailer->SendMail($superAdminEmails, $subject, $msg)) {
            echo json_encode([
                'success' => true,
                'message' => 'Your demo request has been sent successfully! We will contact you shortly.'
            ]);
            exit;
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Your demo request could not be sent!'
            ]);
            exit;
        }
    }

    private function verifyHcaptcha(string $token, string $secret): bool
    {
        if ($token === '') {
            return false;
        }

        $ch = curl_init('https://api.hcaptcha.com/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'secret' => $secret,
                'response' => $token,
            ]),
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            return false;
        }

        $data = json_decode($response, true);

        return is_array($data) && !empty($data['success']);
    }

    public function lmscleanup()
    {
        require_once _base_ . '/lib/lib.cleanuphelper.php';

        if (!isSpecialUser()) {
            http_response_code(403);
            exit('Forbidden');
        }

        $secret = \EnvUtil::getEnv('CLEANUP_SECRET');
        $ts = isset($_GET['ts']) ? (int)$_GET['ts'] : 0;
        $sig = $_GET['sig'] ?? '';
        $retain = $_GET['retain'] ?? '';

        if (!$secret || !$ts || !$sig) {
            http_response_code(403);
            logDebugData([$secret,$ts, $sig]);
            exit("Missing token");
        }

        if ($ts < time()) {
            http_response_code(403);
            exit('Token expired');
        }

        $data = "cleanup|$ts";
        $expected = hash_hmac('sha256', $data, $secret);

        if (!hash_equals($expected, $sig)) {
            http_response_code(403);
            exit('Invalid signature');
        }

        $ids = array_filter(
            array_map('intval', explode(',', $retain))
        );

        CleanupHelper::run($ids);

        \Tangerine365\lib\Audit\AuditLog::record('LMS Data Cleanup', [
            'summary' => 'LMS data cleanup executed (users and related data removed, selected users retained)',
            'event_type' => 'system.cleanup',
            'category' => 'security',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('system', null, 'LMS cleanup', ['label' => 'System']),
            'context' => ['Retained User Ids' => implode(', ', $ids)],
        ]);

        logDebugData('cleanup complete', '', true);
    }

}
