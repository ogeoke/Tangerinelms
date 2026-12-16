<?php
/**
 * "Service temporarily unavailable" page, a single centred panel in the LMS look. DbConn includes it when the database cannot be
 * reached, so nothing here may read a setting or run a query: branding comes from files and .env only, not from the
 * logo and colours an admin saved.
 */
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

// Web root of the LMS, whichever entry point is running: /lms/appLms/index.php -> /lms/
$root = realpath(__DIR__);
$script = str_replace('\\', '/', substr((string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''), strlen($root)));
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$base = $script !== '' && substr($scriptName, -strlen($script)) === $script ? substr($scriptName, 0, -strlen($script)) : '';
$theme = $base . '/templates/standard/';

$client = function_exists('getClientName') ? strtolower((string) getClientName()) : '';
$client = preg_match('/^[a-z0-9_-]+$/', $client) ? $client : '';
$is1Gov = function_exists('use1GovBranding') && use1GovBranding();

$logo = 'images/company_logo.png';
if ($is1Gov) {
    $logo = 'images/onegov_logo.png';
} elseif ($client === 'wema') {
    $logo = 'images/wings_logo.png';
} elseif ($client !== '' && is_file($root . '/templates/standard/custom/images/' . $client . '/logo.png')) {
    $logo = 'custom/images/' . $client . '/logo.png';
}

$clientStyle = $client !== '' && is_file($root . '/templates/standard/custom/' . $client . '.css') ? 'custom/' . $client . '.css' : '';

$envColors = '';
foreach (['COLOR_PRIMARY' => '--color-primary', 'COLOR_PRIMARY_TEXT' => '--color-primary-text'] as $key => $variable) {
    $color = class_exists('EnvUtil', false) ? (string) \EnvUtil::getEnv($key) : '';
    if (preg_match('/^[#a-z0-9(),.%\s\/-]+$/i', $color)) {
        $envColors .= $variable . ':' . $color . ';';
    }
}
$e = static function ($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Service temporarily unavailable</title>
    <link rel="icon" href="<?= $e($theme . ($is1Gov ? 'images/onegov_favicon.png' : 'images/favicon.png')) ?>">
    <link rel="stylesheet" href="<?= $e($theme . 'static/fonts/google/fonts.css') ?>">
    <style>:root { --color-primary: hsl(100, 36%, 29%); --color-primary-text: #fff; }</style>
    <?php if ($clientStyle !== '') { ?>
    <link rel="stylesheet" href="<?= $e($theme . $clientStyle) ?>">
    <?php } ?>
    <style>
        <?= $envColors !== '' ? ':root{' . $envColors . '}' : '' ?>

        <?php if ($is1Gov) { ?>

        @font-face {
            font-family: 'Geist';
            src: url("<?= $e($theme . 'custom/1gov/fonts/Geist-Variable.woff2') ?>") format('woff2');
            font-weight: 100 900;
            font-display: swap;
        }
        <?php } ?>

        *, *::before, *::after { box-sizing: border-box; }

        html, body { margin: 0; padding: 0; }

        body.unavailable {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 32px 20px;
            background: #f5f6f8;
            color: #212529;
            font-family: <?= $is1Gov ? "'Geist', " : '' ?>'Plus Jakarta Sans', 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            font-size: 16px;
            line-height: 1.6;
            text-align: center;
        }

        .unavailable__logo {
            display: block;
            max-width: 190px;
            max-height: 96px;
            margin: 0 auto 32px;
        }

        .unavailable__card {
            width: 100%;
            max-width: 480px;
            padding: 48px 40px 40px;
            border: 1px solid #e6e9ef;
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 12px 32px rgba(16, 24, 40, .06);
        }

        .unavailable__icon {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 72px;
            height: 72px;
            margin: 0 auto 24px;
            color: var(--color-primary);
        }

        .unavailable__icon::before {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: 50%;
            background: currentColor;
            opacity: .1;
        }

        .unavailable__icon svg { position: relative; width: 32px; height: 32px; }

        .unavailable__card h1 {
            margin: 0 0 12px;
            color: #212529;
            font-family: inherit;
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1.3;
        }

        .unavailable__card p { margin: 0; color: #495057; }

        .unavailable__btn,
        .unavailable__btn:visited {
            display: block;
            margin: 28px 0 0;
            padding: 11px 16px;
            border-radius: 6px;
            background: var(--color-primary);
            color: var(--color-primary-text, #fff);
            font-weight: 600;
            text-decoration: none;
        }

        .unavailable__btn:hover { color: var(--color-primary-text, #fff); filter: brightness(.9); }

        .unavailable__btn:focus-visible { outline: 3px solid var(--color-primary); outline-offset: 3px; }

        .unavailable__card .unavailable__help { margin-top: 20px; font-size: .875rem; color: #5f6770; }

        @media (max-width: 480px) {
            .unavailable__card { padding: 36px 24px 28px; }
        }
    </style>
</head>
<body class="unavailable">
    <img class="unavailable__logo" src="<?= $e($theme . $logo) ?>" alt="">
    <main class="unavailable__card">
        <div class="unavailable__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <ellipse cx="12" cy="5" rx="8" ry="3"/>
                <path d="M4 5v14c0 1.66 3.13 3 7 3"/>
                <path d="M4 12c0 1.66 3.13 3 7 3"/>
                <path d="M20 5v6"/>
                <path d="M18.5 14.5v3.5"/>
                <path d="M18.5 21.5v.01"/>
            </svg>
        </div>
        <h1>Service temporarily unavailable</h1>
        <p>We cannot reach the database right now. Please try again in a few minutes.</p>
        <a class="unavailable__btn" href="">Try again</a>
        <p class="unavailable__help">If the problem continues, contact your administrator.</p>
    </main>
</body>
</html>
