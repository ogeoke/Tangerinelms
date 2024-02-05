<?php

use Auth\Controllers\RegisterController;

const LMS = true;
const IN_FORMA = true;
const _deeppath_ = '../';
require __DIR__ . '/../base.php';
require_once './services/HttpService.php';
require_once './controllers/RegisterController.php';

require_once _base_ . '/vendor/autoload.php';

// // initialize
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(CHECK_SYSTEM_STATUS);

$regcontroller = new RegisterController();
$baseUrl = $regcontroller->getBaseUrl(true);


if(!isset($_GET['token']) || empty($_GET['token'])) {
    header("location:$baseUrl");
    exit;
}

$token = $_GET['token'];

$verified = $regcontroller->verifyToken($token);

?>
<link rel="stylesheet" href="../templates/standard/static/main.min.css"/>
<link rel="stylesheet" href="layout/styles/globals.twig.css"/>

<div style="display: flex;flex-direction: column;align-items: center;justify-content: center;">
<?php if($verified){ ?>
    <img src="layout/assets/email-verified.png" class="error-page" alt="error">
    <h2 style="margin-bottom: 5; margin-top:-20px; margin-bottom:10px;">Thank you for verifying your email.</h2>
    <h4>click on the button below to access your dashboard</h4>
    <a class="forma-login-button" style="width: 200px; margin-top:20px;" href="<?php echo $baseUrl; ?>">Back to Login</a>
<?php }else{ ?>
    <img src="layout/assets/email-not-verified.png" class="error-page" alt="error">
    <h2 style="margin-bottom: 5; margin-top:-20px; margin-bottom:10px;">Verification Failed</h2>
    <h4>It seems the link you are using has expired or invalid.</h4>
    <h4>Please request a new verification link or contact the administrator.</h4>
    <a class="forma-login-button" style="width: 200px; margin-top:20px;" href="<?php echo $baseUrl; ?>">Back to Login</a>
<?php } ?>
</div>
