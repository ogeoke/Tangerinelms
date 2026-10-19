<?php

require_once __DIR__ . '/Plugin.php';

/*
 * The course help touches the application only through this event, which the LMS already triggers on every page.
 * On a course page, for a learner who is enrolled in that course, it adds a small panel; nothing else is changed.
 */
Events::listen('knowledge.repository.widget', static function (): void {
    try {
        if (!defined('LMS') || LMS !== true || !\Plugin\CourseAssistant\Plugin::isAvailable() || !\Plugin\CourseAssistant\Support\Settings::enabled()
            || !\Plugin\KnowledgeAssistant\Core\Support\Settings::enabled()) {
            return;
        }
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous()) {
            return;
        }
        $route = trim((string)($GLOBALS['req'] ?? ''), '/');
        if (strpos($route, 'lms/courseassistant') === 0) {
            return;
        }
        // not shown on the test player or on the platform's quizzes and polls
        if (\Plugin\CourseAssistant\Assessment\AssessmentGuard::isAssessmentPage((string)($_REQUEST['modname'] ?? ''), (string)($_REQUEST['r'] ?? $route))) {
            return;
        }
        $courseId = (int)\FormaLms\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');
        if ($courseId <= 0 || (new \Plugin\CourseAssistant\Content\CourseAccess())->course((int)$user->getIdSt(), $courseId) === null) {
            return;
        }
        $widget = [
            'courseId' => $courseId,
            'authenticRequest' => \Util::getSignature(),
            'askUrl' => 'index.php?r=lms/courseassistant/ask',
            'statusUrl' => 'index.php?r=lms/courseassistant/status',
            'historyUrl' => 'index.php?r=lms/courseassistant/history',
            'clearUrl' => 'index.php?r=lms/courseassistant/clear',
            'privacyUrl' => \Plugin\KnowledgeAssistant\Core\Support\Settings::privacyUrl(),
            'basePath' => \FormaLms\lib\Get::rel_path('base'),
        ];
        $esc = static function ($value): string {
            return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
        };
        $asset = static function (string $file) use ($widget, $esc): string {
            return $esc($widget['basePath']) . '/plugins/CourseAssistant/assets/' . $file . '?v=' . (int)@filemtime(_plugins_ . '/CourseAssistant/assets/' . $file);
        };
        echo '<link rel="stylesheet" href="' . $asset('courseassistant.css') . '">'
            . '<div class="ca-widget" data-course-id="' . (int)$widget['courseId'] . '" data-authentic-request="' . $esc($widget['authenticRequest']) . '"'
            . ' data-ask-url="' . $esc($widget['askUrl']) . '" data-status-url="' . $esc($widget['statusUrl']) . '" data-history-url="' . $esc($widget['historyUrl']) . '"'
            . ' data-clear-url="' . $esc($widget['clearUrl']) . '" data-privacy-url="' . $esc($widget['privacyUrl']) . '"></div>'
            . '<script src="' . $asset('courseassistant.js') . '" defer></script>';
    } catch (\Throwable $e) {
        // the course help must never break a page
    }
});
