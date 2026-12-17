<?php

/* The app manifest and icon, and turning notifications on and off for the current browser. */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

require_once _plugins_ . '/Webapp/Features/lib/lib.webpush.php';

use Plugin\Webapp\WebPush;

class WebappLmsController extends LmsController
{
    public function manifest()
    {
        $name = trim((string) \Tangerine365\lib\Get::sett('page_title', '')) ?: 'LMS';
        $icon = static fn (int $size) => ['src' => "index.php?r=lms/webapp/icon&size=$size", 'sizes' => "{$size}x{$size}", 'type' => 'image/png'];
        // addresses are relative to this one (appLms/index.php)
        $this->respond(json_encode([
            'id' => '../',
            'name' => $name,
            'short_name' => $name,
            'start_url' => 'index.php',
            'scope' => '../',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#ffffff',
            'icons' => [$icon(192), $icon(512)],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'application/manifest+json');
    }

    /** The site's own logo on a white square: favicons are too small for a home screen. */
    public function icon()
    {
        $size = (int) ($_GET['size'] ?? 0) === 512 ? 512 : 192;
        $canvas = imagecreatetruecolor($size, $size);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        foreach ([Layout::getAppLogo('main', true), _base_ . '/templates/standard/images/company_logo.png'] as $file) {
            $logo = ($bytes = @file_get_contents($file)) ? @imagecreatefromstring($bytes) : false; // an SVG logo cannot be read
            if ($logo) {
                $scale = $size * 0.8 / max(imagesx($logo), imagesy($logo));
                $w = max(1, (int) round(imagesx($logo) * $scale));
                $h = max(1, (int) round(imagesy($logo) * $scale));
                imagecopyresampled($canvas, $logo, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, imagesx($logo), imagesy($logo));
                break;
            }
        }
        ob_start();
        imagepng($canvas);
        $this->respond((string) ob_get_clean(), 'image/png');
    }

    public function subscribe()
    {
        $idUser = $this->guardPost();
        [$endpoint, $p256dh, $auth] = [$this->posted('endpoint'), $this->posted('p256dh'), $this->posted('auth')];
        if (!WebPush::validSubscription($endpoint, $p256dh, $auth)) {
            $this->json(['ok' => false, 'error' => 'This browser is not supported.'], 422);
        }
        $result = WebPush::subscribe($idUser, $endpoint, $p256dh, $auth);
        if ($result === 'full' || $result === 'failed') {
            $this->json(['ok' => false, 'error' => $result === 'full' ? 'Notifications are already on for too many of your devices.' : 'Notifications could not be turned on. Please try again.'], 409);
        }
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set('webapp_device', hash('sha256', $endpoint)); // forgotten again at sign-out
        $session->save();
        $this->json(['ok' => true]);
    }

    public function unsubscribe()
    {
        $idUser = $this->guardPost();
        WebPush::unsubscribe(hash('sha256', $this->posted('endpoint')), $idUser);
        $this->json(['ok' => true]);
    }

    private function guardPost(): int
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $user->isAnonymous() || (int) $user->getIdSt() <= 0
            || !hash_equals((string) Util::getSignature(), (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? ''))) {
            $this->json(['ok' => false, 'error' => 'Please reload the page and try again.'], 403);
        }

        return (int) $user->getIdSt();
    }

    private function posted(string $name): string
    {
        return is_string($_POST[$name] ?? null) ? html_entity_decode(stripslashes($_POST[$name]), ENT_QUOTES, 'UTF-8') : '';
    }

    private function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        $this->respond(json_encode($data), 'application/json');
    }

    private function respond(string $body, string $type): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $type);
        echo $body;
        exit;
    }
}
