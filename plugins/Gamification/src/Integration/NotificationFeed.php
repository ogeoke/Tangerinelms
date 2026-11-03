<?php

namespace Plugin\Gamification\Integration;

use Plugin\Gamification\Services\NotificationService;
use Plugin\Gamification\Services\SettingsService;

/**
 * Reward notifications on every LMS learner page (not only the Gamification
 * area), without a core change.
 *
 * Event.php calls inject() from Tangerine365's existing `lms.layout.selecting`
 * event. appLms/index.php fires it once per full learner page, from
 * LMSTemplateController::getInstance(), after the request's controller has
 * run and before Layout::render() writes the page; AJAX / JSON actions exit
 * earlier and never reach it. The listener never changes the layout: it only
 * adds the toast stylesheet, gamification-core.js + gamification-notify.js
 * (page head) and the toast container (the layouts' `scripts` zone). The
 * delivery itself stays the plugin's: the container's endpoint is
 * lms/gamification/notifications (NotificationService: own learner, own
 * tenant, CSRF, once-only).
 *
 * Nothing is added for a guest, a user without the Gamification `view`
 * permission, before the schema is ready, while celebrations are not
 * delivered (NotificationService::active), or on Gamification's own pages
 * (they render their own container). Any failure is logged and the LMS page
 * renders as if the plugin were absent.
 */
final class NotificationFeed
{
    public const EVENT = 'lms.layout.selecting';

    /**
     * Whether a page gets the feed.
     *
     * @param array<string, mixed>|null $settings the tenant's settings (null: not readable)
     */
    public static function wanted(string $route, bool $signedIn, bool $canView, bool $schemaReady, ?array $settings): bool
    {
        $route = trim($route, '/');
        if (!$signedIn || !$canView || !$schemaReady || $settings === null) {
            return false;
        }
        if (strpos($route, 'lms/gamification') === 0) {
            return false; // the Gamification learner pages have their own container and poller
        }
        return NotificationService::active($settings);
    }

    /** The lms.layout.selecting listener: adds the feed to this page when wanted. Never throws. */
    public static function inject(): void
    {
        try {
            if (!defined('LMS') || LMS !== true || !function_exists('cout')) {
                return;
            }
            $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            $signedIn = $user->isLoggedIn() && !$user->isAnonymous();
            $route = (string)($GLOBALS['req'] ?? '');
            if (!$signedIn || strpos(trim($route, '/'), 'lms/gamification') === 0) {
                return; // cheap exits before any query
            }
            // The public role (/lms/course/public/gamification/view): inside a course, checkPerm would otherwise ask for a course-private one.
            $canView = (bool)checkPerm('view', true, 'gamification', true);
            $ready = $canView && \Plugin\Gamification\Install\SchemaGuard::readyForLms();
            $settings = null;
            if ($ready) {
                try {
                    $settings = SettingsService::current()->all();
                } catch (\Plugin\Gamification\Infrastructure\TenantScopeException $e) {
                    $settings = null; // the tenant context does not match the user: no feed
                }
            }
            if (!self::wanted($route, $signedIn, $canView, $ready, $settings)) {
                return;
            }
            require_once dirname(__DIR__) . '/Support/gamification-view-helpers.php';
            $base = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Gamification/assets/';
            $dir = _plugins_ . '/Gamification/assets/';
            \Util::get_css($base . 'css/gamification-toast.css?v=' . (int)@filemtime($dir . 'css/gamification-toast.css'), true, true);
            foreach (['js/gamification-core.js', 'js/gamification-notify.js'] as $file) {
                \Util::get_js($base . $file . '?v=' . (int)@filemtime($dir . $file), true, true, 'text/javascript', 'defer');
            }
            cout(gmf_toast_container_html(true), 'scripts');
        } catch (\Throwable $e) {
            error_log('[Gamification] Notification feed not added: ' . get_class($e) . ': ' . $e->getMessage());
        }
    }
}
