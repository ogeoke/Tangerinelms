<?php

/**
 * Once a day: the approvers of the enrollment-rule requests that still wait (for 3 days since the request or the last reminder) get a reminder, an event of the
 * Event Manager (so it can be switched off or reworded there). Switch the task off in the scheduler settings to stop the reminders. Only counts go in the scheduler log.
 */
class EnrollmentApprovalReminderTask extends AbstractTask
{
    protected int $intervalMinutes = 1440;

    public function getName(): string
    {
        return 'Enrollment Approval Reminder Task';
    }

    public function run(): array
    {
        $response = ['success' => true, 'message' => 'The approval step of the enrollment rules is not installed'];
        try {
            require_once dirname(__DIR__, 2) . '/appLms/admin/models/EnrollrulesAlms.php';
            if (\EnrollrulesApprovalAlms::ready()) {
                $count = (new \EnrollrulesAlms())->approval()->remind();
                $response['message'] = 'Requests reminded: ' . $count;
            }
        } catch (\Throwable $e) {
            $response['success'] = false;
            $response['message'] = 'Reminder failed: ' . $e->getMessage();
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
