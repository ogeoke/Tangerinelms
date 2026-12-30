<?php

/**
 * core.notifications.deadlines  the bell: the learner's approved reminders, and for a manager or administrator how many wait for approval
 */
require_once __DIR__ . '/Plugin.php';

Events::listen('core.notifications.deadlines', static function ($event): void {
    try {
        $data = ['html' => (string)$event->getArgument('html'), 'count' => (int)$event->getArgument('count')];
        $user = \Plugin\AtRiskNudges\Access::userId();
        if ($user <= 0 || !\Plugin\AtRiskNudges\Support\Settings::enabled()) {
            return;
        }
        $lms = \Tangerine365\lib\Get::rel_path('lms');
        foreach (\Plugin\AtRiskNudges\Nudges::forLearner($user) as $n) {
            $data['html'] .= \Layout::notifyItem('clock', 'warning', (string)$n['subject'], \Plugin\AtRiskNudges\Text::t('Due {date}', ['{date}' => date('j M Y', strtotime($n['due_date']))]), $lms . '/index.php?modname=course&op=aula&idCourse=' . (int)$n['course_id']);
            $data['count']++;
        }
        $team = \Plugin\AtRiskNudges\Access::team();
        if ($team) {
            $waiting = \Plugin\AtRiskNudges\Nudges::count('suggested', \Plugin\AtRiskNudges\Access::manager($team));
            if ($waiting > 0) {
                $data['html'] .= \Layout::notifyItem('users', 'primary', \Plugin\AtRiskNudges\Text::t('Team reminders to approve'), \Plugin\AtRiskNudges\Text::t('{n} waiting', ['{n}' => $waiting]), $lms . '/index.php?r=lms/atrisknudges/show');
                $data['count']++;
            }
        }
        $event->setArgument('html', $data['html']);
        $event->setArgument('count', $data['count']);
    } catch (\Throwable $e) {
        // the bell never breaks a page
    }
});
