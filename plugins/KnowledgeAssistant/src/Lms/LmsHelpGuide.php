<?php

namespace Plugin\KnowledgeAssistant\Lms;

use Plugin\KnowledgeAssistant\Core\Support\Text;
use Plugin\KnowledgeAssistant\Learner\LearnerQuestionMatcher;

/**
 * Short, fixed answers to the problems a learner meets while using the LMS. No AI and no database, so it works
 * whether or not an AI provider is set up.
 */
final class LmsHelpGuide
{
    /** words that mean the question is about the organization's rules: those belong to the Knowledge Repository */
    private const RULES = '/\b(policy|policies|rules?|procedure|guideline)\b/u';

    private const TROUBLE = '(?:not (working|loading|opening|playing|starting|showing|saving|updating|downloading)|cannot|can\'t|cant|unable|won\'t|wont|will not|does not|doesn\'t|isn\'t|error|problem|issue|stuck|blank|frozen|fails|failing)';

    /** topic => patterns, first match wins */
    private const PATTERNS = [
        'password' => ['/\b(change|reset|forgot|forgotten|update)\b.*\bpassword\b/u', '/\bpassword\b.*\b(change|reset|forgot)\b/u'],
        'certificate' => ['/\b(download|print|get|find)\b.*\bcertificate/u', '/\bcertificate\b.*\b(download|print|missing|not)\b/u'],
        'progress' => ['/\b(progress|completion|status)\b.*\b(not|wrong|stuck)\b/u', '/\b(finished|completed)\b.*\b(still|not)\b.*\b(incomplete|in progress|completed|showing|marked)\b/u', '/\bcourse\b.*\bnot (marked|showing as) complete/u'],
        'content' => ['/\b(course|lesson|video|scorm|module|content|page|file|pdf)\b.*' . self::TROUBLE . '/u', '/' . self::TROUBLE . '.*\b(course|lesson|video|scorm|module|content|pdf)\b/u'],
        'test' => ['/\b(test|quiz|exam)\b.*' . self::TROUBLE . '/u', '/' . self::TROUBLE . '.*\b(test|quiz|exam)\b/u'],
        'enrol' => ['/\bhow (do|can) i\b.*\b(enrol|enroll|register|join|sign up)\b/u', '/\bhow (do|can) i (find|get) (a |new )?courses?\b/u'],
        'profile' => ['/\bhow (do|can) i\b.*\b(change|update|edit)\b.*\b(profile|photo|picture|email|name|language)\b/u'],
        'support' => ['/\b(contact|reach|call|email)\b.*\b(support|help ?desk|administrator|admin)\b/u', '/\b(i have|i am having|there is|i\'m having) (a|an) (problem|issue|error)\b/u', '/\b(report) (a|an) (problem|issue|error|bug)\b/u', '/^(help|i need help)$/u', '/\b(lms|platform|system|site)\b.*' . self::TROUBLE . '/u'],
    ];

    /** @return string|null the topic of the problem, or null when this guide has nothing for the question */
    public static function match(string $question): ?string
    {
        $text = LearnerQuestionMatcher::normalize($question);
        if ($text === '' || preg_match(self::RULES, $text)) {
            return null;
        }
        // the test pattern first: "the test will not open" is about the test, not about course content
        foreach (['password', 'certificate', 'progress', 'test', 'content', 'enrol', 'profile', 'support'] as $topic) {
            foreach (self::PATTERNS[$topic] as $pattern) {
                if (preg_match($pattern, $text)) {
                    return $topic;
                }
            }
        }

        return null;
    }

    public static function answer(string $topic): string
    {
        $help = Text::t('If it still does not work, open Request Help in the menu and describe the problem.', [], 'knowledgeassistant');
        $answers = [
            'password' => Text::t('To change your password, open Preferences in the menu. If you cannot sign in, use Forgot Password on the sign-in page.', [], 'knowledgeassistant'),
            'certificate' => Text::t('Open Achievements, then Certificates. Download it from there. A certificate appears only after you have completed the course, and only if the course gives one.', [], 'knowledgeassistant'),
            'progress' => Text::t('A course is completed when every required item is finished. Open the course, check which items are not marked done, finish them and close each one with its close button, then refresh the page.', [], 'knowledgeassistant'),
            'test' => Text::t('Check your internet connection, allow pop-ups for this site, then reload the page. A proctored test also needs permission to use your camera. I cannot help with the questions themselves.', [], 'knowledgeassistant'),
            'content' => Text::t('Reload the page, allow pop-ups for this site, check your internet connection and try another browser.', [], 'knowledgeassistant'),
            'enrol' => Text::t('Open Courses, then Course Catalogue, choose a course and enrol. Some courses need approval or a code.', [], 'knowledgeassistant'),
            'profile' => Text::t('Open Preferences in the menu to edit your profile, photo and language.', [], 'knowledgeassistant'),
            'support' => Text::t('Open Request Help in the menu and describe the problem: what you were doing, the course name and the message you saw.', [], 'knowledgeassistant'),
        ];
        $answer = $answers[$topic] ?? $answers['support'];

        return $topic === 'support' ? $answer : $answer . ' ' . $help;
    }
}
