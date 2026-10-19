<?php

/*
 * Course Creator: where the AI help sits in the LMS. It has no menu and no entry of its own; it is a button inside the screens the LMS already has.
 *  - the question list of a test: "Draft with AI" adds questions to that test;
 *  - the list of an FAQ: "Draft with AI" adds answers (from questions learners asked) to that FAQ;
 *  - the SCORM upload: "Make from files" builds a package from video, documents and pictures;
 *  - on the course list, next to "New": an "AI" action that plans a whole new course.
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
    $event->setArgument('actions', (string)($event['actions'] ?? '') . '<a class="forma-button forma-button-v1 btn-sm test-btn-outline" href="index.php?r=alms/coursecreator/show&amp;course_id=' . $courseId . '&amp;section=questions&amp;test_id=' . $testId . '" title="' . $courseCreatorText('Draft test questions from this course with AI') . '"><i data-lucide="sparkles" class="icon-sm"></i> <span>' . $courseCreatorText('Draft with AI') . '</span></a>');
});

Events::listen('lms.faq.list.actions', static function ($event) use ($courseCreatorAllowed, $courseCreatorText): void {
    $courseId = (int)($event['idCourse'] ?? 0);
    $faqId = (int)($event['idFaq'] ?? 0);
    if ($courseId <= 0 || $faqId <= 0 || !$courseCreatorAllowed()) {
        return;
    }
    $event->setArgument('actions', (string)($event['actions'] ?? '') . ' &nbsp; <a href="index.php?r=alms/coursecreator/show&amp;course_id=' . $courseId . '&amp;section=faqs&amp;faq_id=' . $faqId . '" title="' . $courseCreatorText('Draft answers from the questions learners asked, with AI') . '">' . $courseCreatorText('Draft with AI') . '</a>');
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
    $event->setArgument('actions', (string)($event['actions'] ?? '') . '<a class="si-back" style="margin-right:8px" href="index.php?r=alms/scormconverter/show&amp;course_id=' . $courseId . '" title="' . $courseCreatorText('Turn video, audio, PDF, Word, PowerPoint, pictures or text files into a SCORM package for this course') . '">' . $courseCreatorText('Make from files') . '</a>');
});

Events::listen('lms.course.list.actions', static function ($event) use ($courseCreatorAllowed): void {
    if (empty($event['permissions']['add']) || !$courseCreatorAllowed()) {
        return;
    }
    $event->setArgument('actions', (string)($event['actions'] ?? '') . ' <a href="index.php?r=alms/coursecreator/show" title="Plan a whole new course with AI"><i data-lucide="sparkles" class="me-5"></i><span>AI</span></a>');
});
