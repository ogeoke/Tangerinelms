<?php

/*
 * Course Creator: where the AI help sits in the LMS. It has no menu of its own; it is offered where the work is done.
 *  - in a course's content ("Learning object management"), in the "Create new" list: test questions, a FAQ from learner questions, a description and outline;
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

Events::listen('lms.lomanager.create_menu', static function ($event) use ($courseCreatorAllowed): void {
    $courseId = (int)($event['idCourse'] ?? 0);
    if ($courseId <= 0 || !$courseCreatorAllowed()) {
        return;
    }
    $base = 'index.php?r=alms/coursecreator/show&course_id=' . $courseId;
    $items = (array)($event['items'] ?? []);
    $items[] = ['title' => 'Test questions (AI)', 'hint' => 'Draft test questions from this course with AI', 'url' => $base . '#cc-questions', 'type' => 'test'];
    $items[] = ['title' => 'Outline (AI)', 'hint' => 'Draft a description, objectives and an outline for this course with AI', 'url' => $base . '#cc-outline', 'type' => 'htmlpage'];
    $items[] = ['title' => 'FAQ (AI)', 'hint' => 'Draft a FAQ from the questions learners asked that the course could not answer', 'url' => $base . '#cc-faqs', 'type' => 'faq'];
    if (\Plugin\CourseCreator\Scorm\Support\Settings::enabled()) {
        $items[] = ['title' => 'SCORM from files', 'hint' => 'Turn video, audio, PDF, Word, PowerPoint, pictures or text files into a SCORM package for this course', 'url' => 'index.php?r=alms/scormconverter/show&course_id=' . $courseId, 'type' => 'scormorg'];
    }
    $event->setArgument('items', $items);
});

Events::listen('lms.course.list.actions', static function ($event) use ($courseCreatorAllowed): void {
    if (empty($event['permissions']['add']) || !$courseCreatorAllowed()) {
        return;
    }
    $event->setArgument('actions', (string)($event['actions'] ?? '') . ' <a href="index.php?r=alms/coursecreator/show" title="Plan a whole new course with AI"><i data-lucide="sparkles" class="me-5"></i><span>AI</span></a>');
});
