<?php

/*
 * Proctoring
 *
 * Who may write or read the proctoring data of a test attempt (a "track"): the learner who made the attempt may record into it and read its violations;
 * a teacher of the course the test belongs to, or an administrator, may read it. Nobody else. Every number that reaches a query is made a whole number here.
 */

defined('IN_TANGERINE365') or defined('PROCTORING_TEST') or exit('Direct access is forbidden.');

final class ProctoringGuard
{
    /** the violations the browser may report; anything else is refused */
    public const VIOLATIONS = [
        'NOISE_DETECTED' => 'Excessive noise detected.',
        'NO_FACE_DETECTED' => 'No face detected.',
        'MULTIPLE_FACES' => 'Multiple faces detected.',
        'EXITED_FULL_SCREEN' => 'Exited fullscreen mode.',
        'TAB_SWITCHED' => 'Tab switching detected.',
        'MULTIPLE_MONITORS' => 'Multiple monitors detected.',
    ];

    /** the lowest level in a course that may review (tutor); students are 3 */
    public const REVIEW_LEVEL = 4;

    /** @return int the id of an attempt as a whole number, 0 when it is not one */
    public static function trackId($value): int
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) ? (int) $value : 0;
    }

    /** @return bool true when the attempt is the learner's own */
    public static function ownsTrack(int $idTrack, int $userId): bool
    {
        if ($idTrack <= 0 || $userId <= 0) {
            return false;
        }
        $row = self::first('SELECT idUser FROM learning_testtrack WHERE idTrack = ' . $idTrack);

        return $row !== null && (int) $row['idUser'] === $userId;
    }

    /**
     * @param string $levelId the platform level of the user ("/framework/level/godadmin", "/framework/level/admin", ...)
     *
     * @return bool true for an administrator, or for a teacher of a course that holds the test of the attempt; always inside the tenant of the learner
     */
    public static function canReview(int $idTrack, int $userId, string $levelId): bool
    {
        if ($idTrack <= 0 || $userId <= 0) {
            return false;
        }
        $tenant = function_exists('getTenantQuery') ? (string) getTenantQuery('core_user', 'u') : '';
        $from = ' FROM learning_testtrack tt JOIN core_user u ON u.idst = tt.idUser' . $tenant . ' WHERE tt.idTrack = ' . $idTrack;
        if (in_array($levelId, ['/framework/level/godadmin', '/framework/level/admin'], true)) {
            return self::first('SELECT tt.idTrack' . $from) !== null;
        }

        return self::first('SELECT tt.idTrack FROM learning_testtrack tt JOIN core_user u ON u.idst = tt.idUser'
            . " JOIN learning_organization o ON o.objectType = 'test' AND o.idResource = tt.idTest"
            . ' JOIN learning_courseuser cu ON cu.idCourse = o.idCourse AND cu.idUser = ' . $userId . ' AND cu.level >= ' . self::REVIEW_LEVEL
            . $tenant . ' WHERE tt.idTrack = ' . $idTrack) !== null;
    }

    /** the learner, or a reviewer, may read the violations of an attempt */
    public static function canRead(int $idTrack, int $userId, string $levelId): bool
    {
        return self::ownsTrack($idTrack, $userId) || self::canReview($idTrack, $userId, $levelId);
    }

    private static function first(string $sql): ?array
    {
        $result = sql_query($sql);
        $row = $result ? sql_fetch_assoc($result) : false;

        return is_array($row) ? $row : null;
    }
}
