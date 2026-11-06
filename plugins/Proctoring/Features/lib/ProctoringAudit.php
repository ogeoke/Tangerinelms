<?php

/*
 * Proctoring
 *
 * The audit-log events of the recordings: who watched or downloaded one, who kept or deleted one, what the job deleted, who changed a client's space.
 * What is recorded is the attempt, the size and the reason; never the video or what was seen in it.
 */

defined('IN_TANGERINE365') or defined('PROCTORING_TEST') or exit('Direct access is forbidden.');

final class ProctoringAudit
{
    /** @var callable|null fn(string $action, array $event): void, for tests */
    public static $sink = null;

    /**
     * @param int $idTrack the attempt (0 when the event is about many recordings or a client)
     */
    public static function record(string $type, string $summary, string $action, int $idTrack, array $context, ?int $by = null): void
    {
        $event = ['summary' => $summary, 'event_type' => $type, 'category' => 'proctoring', 'context' => $context];
        if (class_exists('\\Tangerine365\\lib\\Audit\\AuditLog')) {
            $event['result'] = \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS;
            if ($idTrack > 0) {
                $event['resource'] = \Tangerine365\lib\Audit\AuditLog::resource('test_attempt', $idTrack, 'Attempt ' . $idTrack);
            }
        }
        if (self::$sink !== null) {
            (self::$sink)($action, $event);

            return;
        }
        if (class_exists('\\Tangerine365\\lib\\Audit\\AuditLog')) {
            try {
                \Tangerine365\lib\Audit\AuditLog::record($action, $event);
            } catch (\Throwable $e) {
                // the audit log must never stop the work it describes
            }
        }
    }
}
