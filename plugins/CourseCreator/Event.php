<?php

/*
 * Course Creator: where the AI help sits in the LMS. It has no menu and no entry of its own; it is a button inside the screens the LMS already has.
 *  - the question list of a test: the AI symbol creates questions and adds them to that test;
 *  - the list of an FAQ: the AI symbol creates answers (from questions learners asked) and adds them to that FAQ;
 *  - the SCORM upload: the AI symbol builds a package from video, documents and pictures;
 *  - the New course form: the AI symbol opens the planner of a whole new course.
 */

require_once __DIR__ . '/Plugin.php';

/** @return bool true when the signed-in administrator may use the Course Creator */
$courseCreatorAllowed = static function (): bool {
    try {
        return \Plugin\CourseCreator\Plugin::isAvailable()
            && \Plugin\CourseCreator\Support\Settings::enabled()
            && \Plugin\KnowledgeAssistant\Core\Support\Settings::enabled()
            && checkPerm('view', true, 'coursecreator', 'lms');
    } catch (\Throwable $e) {
        return false; // the AI help must never break a course page
    }
};

/** the text of a button, in the language of the LMS (Language management, module coursecreator) */
$courseCreatorText = static function (string $text): string {
    return htmlspecialchars(\Plugin\KnowledgeAssistant\Core\Support\Text::t($text, [], 'coursecreator'), ENT_QUOTES, 'UTF-8');
};

// The AI help is a button inside the screens the LMS already has: the question list of a test, the list of an FAQ, and the SCORM upload.
Events::listen('lms.test.questions.actions', static function ($event) use ($courseCreatorAllowed, $courseCreatorText): void {
    $courseId = (int)($event['idCourse'] ?? 0);
    $testId = (int)($event['idTest'] ?? 0);
    if ($courseId <= 0 || $testId <= 0 || !$courseCreatorAllowed()) {
        return;
    }
    $event->setArgument('actions', (string)($event['actions'] ?? '') . '<a class="forma-button forma-button-v1 btn-sm test-btn-outline" href="index.php?r=alms/coursecreator/show&amp;course_id=' . $courseId . '&amp;section=questions&amp;test_id=' . $testId .  '" title="' . $courseCreatorText('Add questions to this test with AI') . '" aria-label="' . $courseCreatorText('Add questions to this test with AI') . '"><i data-lucide="sparkles" class="icon-sm"></i></a>');
});

Events::listen('lms.faq.list.actions', static function ($event) use ($courseCreatorAllowed, $courseCreatorText): void {
    $courseId = (int)($event['idCourse'] ?? 0);
    $faqId = (int)($event['idFaq'] ?? 0);
    if ($courseId <= 0 || $faqId <= 0 || !$courseCreatorAllowed()) {
        return;
    }
    $event->setArgument('actions', (string)($event['actions'] ?? '') . ' &nbsp; <a href="index.php?r=alms/coursecreator/show&amp;course_id=' . $courseId . '&amp;section=faqs&amp;faq_id=' . $faqId .  '" title="' . $courseCreatorText('Create FAQ answers with AI') . '" aria-label="' . $courseCreatorText('Create FAQ answers with AI') . '"><i data-lucide="sparkles" class="icon-sm"></i></a>');
});

Events::listen('lms.scorm.create.actions', static function ($event) use ($courseCreatorText): void {
    $courseId = (int)($event['idCourse'] ?? 0);
    try {
        $on = $courseId > 0 && \Plugin\CourseCreator\Plugin::isAvailable() && \Plugin\CourseCreator\Scorm\Support\Settings::enabled() && checkPerm('view', true, 'coursecreator', 'lms');
    } catch (\Throwable $e) {
        $on = false;
    }
    if (!$on) {
        return;
    }
    $event->setArgument('actions', (string)($event['actions'] ?? '') . '<a class="si-back" style="margin-right:8px" href="index.php?r=alms/scormconverter/show&amp;course_id=' . $courseId . '" title="' . $courseCreatorText('Make a SCORM package from files') . '" aria-label="' . $courseCreatorText('Make a SCORM package from files') . '"><i data-lucide="sparkles" class="icon-sm"></i></a>');
});

Events::listen('lms.course.new.actions', static function ($event) use ($courseCreatorAllowed, $courseCreatorText): void {
    if (!$courseCreatorAllowed() || !checkPerm('add', true, 'course', 'lms')) {
        return;
    }
    $event->setArgument('actions', (string)($event['actions'] ?? '') . '<a class="forma-button t365-cf-btn t365-cf-btn--secondary" href="index.php?r=alms/coursecreator/show" title="' . $courseCreatorText('Create the course with AI') . '" aria-label="' . $courseCreatorText('Create the course with AI') . '"><i data-lucide="sparkles" class="icon-sm"></i></a>');
});

// The stylesheet of a lesson made in the lesson editor (colours, tabs, flip cards, accordions) is a file of this plugin and not a <style> block in the lesson:
// the LMS's own text editor (TinyMCE) drops a <style> block when a lesson is saved in the course administration. The LMS page event below fires on every page
// just before the page is shown; the file is small, cached by the browser and every rule starts with .cc-lesson, so it changes nothing else.
Events::listen('core.ai.widget', static function (): void {
    if (!defined('LMS') || LMS !== true) {
        return;
    }
    try {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous()) {
            return;
        }
        $file = __DIR__ . '/assets/cc-lesson.css';
        if (is_file($file)) {
            \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/CourseCreator/assets/cc-lesson.css?v=' . (int)@filemtime($file), true, true);
        }
        // the script of the activities of a lesson (fill in the blanks, put in order, match pairs): it does nothing on a page that has none, and is not part of the lesson,
        // so the LMS's text editor cannot take it out
        $script = __DIR__ . '/assets/cc-activities.js';
        if (is_file($script)) {
            \Util::get_js(\Tangerine365\lib\Get::rel_path('base') . '/plugins/CourseCreator/assets/cc-activities.js?v=' . (int)@filemtime($script), true, true, 'text/javascript', 'defer');
        }
    } catch (\Throwable $e) {
        // a stylesheet must never break a page
    }
});

// The "Create new" list of the course's own content (the teacher's area): one entry, "SCORM Builder". It opens the planner for lessons of THIS course; what is built is added to
// the course as a SCORM package. The LMS has no place in that list for a plugin, so it triggers this event (three small lines in LomanagerLmsController and its templates).
Events::listen('lms.lomanager.create_menu', static function ($event) use ($courseCreatorAllowed, $courseCreatorText): void {
    // the list of learning objects shows, once, the message of what the SCORM Builder just added to the course
    try {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $flash = (string)$session->get('cc_flash');
        if ($flash !== '') {
            $session->remove('cc_flash');
            \UIFeedback::info(htmlspecialchars($flash, ENT_QUOTES, 'UTF-8'));
        }
    } catch (\Throwable $e) {
        // a message must never break the list
    }
    $courseId = (int)($event['idCourse'] ?? 0);
    if ($courseId <= 0 || !$courseCreatorAllowed() || !checkPerm('mod', true, 'course', 'lms')) {
        return;
    }
    $items = (array)($event['items'] ?? []);
    $items[] = [
        'title' => $courseCreatorText('SCORM Builder'),
        'url' => 'index.php?r=alms/coursecreator/show&into=' . $courseId,
        'type' => 'scormorg',
        'hint' => $courseCreatorText('Plan lessons with the AI, edit them like a course authoring tool, and add them to this course as a SCORM package'),
    ];
    $event->setArgument('items', $items);
});

// The page of a SCORM item in the learning objects of a course (the one that opens from its Edit button, with Update Scorm Content and Export Scorm Content): an item made
// by the SCORM Builder gets a third button, Edit lessons, that opens its lessons again in the lesson editor. The item itself changes only when the author updates it there.
Events::listen('lms.scorm.edit.actions', static function ($event) use ($courseCreatorAllowed, $courseCreatorText): void {
    $courseId = (int)($event['idCourse'] ?? 0);
    $itemId = (int)($event['idReference'] ?? 0);
    if ($courseId <= 0 || $itemId <= 0 || !$courseCreatorAllowed() || !checkPerm('mod', true, 'course', 'lms')) {
        return;
    }
    try {
        if ((new \Plugin\CourseCreator\Service\CourseCreatorService())->draftOfItem($courseId, $itemId) === null) {
            return;
        }
    } catch (\Throwable $e) {
        return; // a button must never break the page
    }
    $event->setArgument('actions', (string)($event['actions'] ?? '') . ' <a class="forma-button" href="index.php?r=alms/coursecreator/reopen&amp;into=' . $courseId . '&amp;item=' . $itemId . '" title="'
        . $courseCreatorText('Open the lessons of this item again in the SCORM Builder editor. The item changes only when you update it there.') . '">' . $courseCreatorText('Edit lessons') . '</a>');
});
