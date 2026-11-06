<?php

/*
 * The public page where anyone can check that a certificate is genuine: appLms/verify.php?c=TNG-XXXX-XXXX-XXXX-XXXX
 * No sign-in is needed. It shows who got the certificate, for which course, from whom and when, and nothing else about the learner.
 */

define('IN_TANGERINE365', true);
define('_deeppath_', '../');
require dirname(__FILE__) . '/../base.php';

ob_start();

require _base_ . '/lib/lib.bootstrap.php';
Boot::init(CHECK_SYSTEM_STATUS);

require_once _lms_ . '/lib/lib.certificate_share.php';

$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$t = static function (string $key) {
    return Lang::t($key, 'certificate');
};

$code = isset($_GET['c']) ? substr(trim((string)$_GET['c']), 0, 60) : '';
$found = null;
if ($code !== '') {
    try {
        $found = CertificateShare::find($code);
    } catch (\Throwable $ex) {
        $found = null;
    }
}
$issuer = CertificateShare::issuer();

ob_end_clean();
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$title = $found ? $found['certificate'] . ' - ' . $found['name'] : $t('_CERT_VERIFY_TITLE');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $e($t('_CERT_VERIFY_TITLE') . ' - ' . $issuer) ?></title>
<meta property="og:type" content="website">
<meta property="og:title" content="<?= $e($title) ?>">
<meta property="og:description" content="<?= $e($found ? $t('_CERT_VERIFY_VALID') . ' - ' . $issuer : $t('_CERT_VERIFY_ENTER_HINT')) ?>">
<style>
:root { --green: #3f6b2d; --green-soft: #eaf3e6; --line: #dce3df; --muted: #5f6b66; --ink: #1c2a22; --bad: #9b1c1c; --bad-soft: #fde6e6; }
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px 16px; background: #f1f3f2; color: var(--ink); font-family: "Inter", "Segoe UI", system-ui, -apple-system, sans-serif; line-height: 1.5; }
.card { width: 100%; max-width: 560px; background: #fff; border: 1px solid var(--line); border-radius: 14px; padding: 28px; box-shadow: 0 6px 24px rgba(20, 40, 28, .06); }
.issuer { margin: 0 0 18px; color: var(--muted); font-size: 14px; letter-spacing: .02em; text-transform: uppercase; }
.badge { display: flex; gap: 12px; align-items: center; padding: 14px 16px; border-radius: 10px; background: var(--green-soft); color: var(--green); font-weight: 600; font-size: 18px; }
.badge.bad { background: var(--bad-soft); color: var(--bad); }
.badge svg { flex: none; }
dl { margin: 22px 0 0; display: grid; grid-template-columns: 150px 1fr; gap: 12px 16px; }
dt { color: var(--muted); font-size: 14px; }
dd { margin: 0; font-weight: 600; word-break: break-word; }
.hint { margin: 14px 0 0; color: var(--muted); }
form { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 18px; }
input[type="text"] { flex: 1 1 220px; min-width: 0; height: 42px; padding: 0 12px; border: 1px solid var(--line); border-radius: 8px; font-size: 15px; }
button { height: 42px; padding: 0 20px; border: 0; border-radius: 8px; background: var(--green); color: #fff; font-size: 15px; cursor: pointer; }
h1 { margin: 0 0 6px; font-size: 22px; }
@media (max-width: 520px) { .card { padding: 20px; } dl { grid-template-columns: 1fr; gap: 2px; } dt { margin-top: 10px; } }
</style>
</head>
<body>
<main class="card">
    <p class="issuer"><?= $e($issuer) ?></p>
    <?php if ($found) { ?>
        <div class="badge"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg> <?= $e($t('_CERT_VERIFY_VALID')) ?></div>
        <dl>
            <dt><?= $e($t('_CERT_VERIFY_AWARDED_TO')) ?></dt><dd><?= $e($found['name']) ?></dd>
            <dt><?= $e($t('_CERT_VERIFY_CERT')) ?></dt><dd><?= $e($found['certificate']) ?></dd>
            <dt><?= $e($t('_CERT_VERIFY_COURSE')) ?></dt><dd><?= $e($found['course']) ?></dd>
            <dt><?= $e($t('_CERT_VERIFY_ISSUED_BY')) ?></dt><dd><?= $e($found['issuer']) ?></dd>
            <dt><?= $e($t('_CERT_VERIFY_DATE')) ?></dt><dd><?= $e($found['issued']) ?></dd>
            <dt><?= $e($t('_CERT_VERIFY_CODE')) ?></dt><dd><?= $e($found['code']) ?></dd>
        </dl>
    <?php } else { ?>
        <?php if ($code !== '') { ?>
            <div class="badge bad"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/></svg> <?= $e($t('_CERT_VERIFY_NOT_FOUND')) ?></div>
            <p class="hint"><?= $e($t('_CERT_VERIFY_NOT_FOUND_HINT')) ?></p>
        <?php } else { ?>
            <h1><?= $e($t('_CERT_VERIFY_ENTER')) ?></h1>
            <p class="hint"><?= $e($t('_CERT_VERIFY_ENTER_HINT')) ?></p>
        <?php } ?>
        <form method="get" action="verify.php">
            <input type="text" name="c" value="<?= $e($code) ?>" maxlength="60" placeholder="TNG-XXXX-XXXX-XXXX-XXXX" aria-label="<?= $e($t('_CERT_VERIFY_CODE')) ?>" autocomplete="off">
            <button type="submit"><?= $e($t('_CERT_VERIFY_BUTTON')) ?></button>
        </form>
    <?php } ?>
</main>
</body>
</html>
<?php
Boot::finalize();
