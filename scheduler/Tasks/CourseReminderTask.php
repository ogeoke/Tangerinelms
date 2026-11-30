<?php

/**
 * The Course Reminder plugin's two jobs, which needed their own OS cron before: queue the reminders that are due
 * (login, course start, course end), then send a batch of the queue (coursereminder_reminder_batch_size).
 */
class CourseReminderTask extends AbstractTask
{
    protected int $intervalMinutes = 5;

    public function getName(): string
    {
        return 'Course Reminder Task';
    }

    public function run(): array
    {
        $response = ['success' => true, 'message' => 'The Course Reminder plugin is not active'];
        if (\PluginManager::is_plugin_active('Coursereminder')) {
            try {
                $cron = dirname(__DIR__, 2) . '/plugins/Coursereminder/Cron/';
                require_once $cron . 'cron.queue_coursereminders.php';
                require_once $cron . 'cron.process_coursereminders_queue.php';
                queueCourseReminders();
                processCourseRemindersQueue();
                $response['message'] = 'Reminders queued and a batch sent';
            } catch (\Throwable $e) {
                $response = ['success' => false, 'message' => 'Course reminders failed: ' . $e->getMessage()];
            }
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
