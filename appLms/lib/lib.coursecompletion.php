<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.subscribe.php';

/**
 * Course completion rules for courses completed by "end object" (permCloseLO = 0).
 *
 * - If the course has an end object marker (isTerminator), completing that object completes the course.
 * - If the course has no end object marker, completing every learning object the user can access
 *   completes the course.
 * - When an admin sets the end object marker, users who already completed that object can be
 *   marked as completed retroactively.
 */
class CourseCompletion
{
    const DONE_STATUSES = "'completed', 'passed'";

    const PUBLISH_FOR_TEACHER = '-2';

    const LEVEL_STUDENT = 3;

    /**
     * True when the course is closed by end object rather than by manual action.
     */
    public static function isEndObjectMode($idCourse)
    {
        list($permCloseLO) = sql_fetch_row(sql_query(
            'SELECT permCloseLO FROM %lms_course WHERE idCourse = ' . (int) $idCourse
        ));

        return (int) $permCloseLO === 0;
    }

    public static function hasEndObject($idCourse)
    {
        list($count) = sql_fetch_row(sql_query(
            'SELECT COUNT(*) FROM %lms_organization'
            . ' WHERE idCourse = ' . (int) $idCourse
            . " AND objectType <> '' AND isTerminator = 1"
        ));

        return (int) $count > 0;
    }

    /**
     * Learning objects of the course that count towards completion for this user:
     * visible, not reserved to teachers, and not restricted to other users or groups.
     */
    public static function getRequiredObjects($idCourse, $idUser)
    {
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $idsts = $acl_man->getUserGroupsST($idUser);
        $idsts = is_array($idsts) ? $idsts : [];
        $idsts[] = (int) $idUser;
        $idsts = array_map('intval', $idsts);

        $query = 'SELECT o.idOrg FROM %lms_organization o'
            . ' WHERE o.idCourse = ' . (int) $idCourse
            . " AND o.objectType <> ''"
            . ' AND o.visible = 1'
            . " AND (o.publish_for IS NULL OR o.publish_for <> '" . self::PUBLISH_FOR_TEACHER . "')"
            . ' AND ('
            . '   NOT EXISTS (SELECT 1 FROM %lms_organization_access a WHERE a.idOrgAccess = o.idOrg)'
            . '   OR EXISTS (SELECT 1 FROM %lms_organization_access a WHERE a.idOrgAccess = o.idOrg'
            . "      AND a.kind IN ('user', 'group') AND a.value IN (" . implode(',', $idsts) . '))'
            . ' )';

        $objects = [];
        $res = sql_query($query);
        while (list($idOrg) = sql_fetch_row($res)) {
            $objects[] = (int) $idOrg;
        }

        return $objects;
    }

    public static function hasCompletedAllObjects($idCourse, $idUser)
    {
        $required = self::getRequiredObjects($idCourse, $idUser);
        if (empty($required)) {
            return false;
        }

        list($done) = sql_fetch_row(sql_query(
            'SELECT COUNT(DISTINCT idReference) FROM %lms_commontrack'
            . ' WHERE idUser = ' . (int) $idUser
            . ' AND idReference IN (' . implode(',', $required) . ')'
            . ' AND status IN (' . self::DONE_STATUSES . ')'
        ));

        return (int) $done >= count($required);
    }

    /**
     * Fallback for courses without an end object marker: complete the course
     * once the user has completed every learning object, like eFront did.
     */
    public static function completeIfAllObjectsDone($idCourse, $idUser)
    {
        if (!self::isEndObjectMode($idCourse) || self::hasEndObject($idCourse)) {
            return false;
        }

        list($status) = sql_fetch_row(sql_query(
            'SELECT status FROM %lms_courseuser'
            . ' WHERE idUser = ' . (int) $idUser . ' AND idCourse = ' . (int) $idCourse
        ));
        if ($status === null || !in_array((int) $status, [_CUS_SUBSCRIBED, _CUS_BEGIN], true)) {
            return false;
        }

        if (!self::hasCompletedAllObjects($idCourse, $idUser)) {
            return false;
        }

        return self::completeCourse($idUser, $idCourse);
    }

    /**
     * Learners who completed the given object but whose course is not completed.
     *
     * @return array idUser => date the object was first completed
     */
    public static function getUsersPendingForEndObject($idOrg, $idCourse)
    {
        $query = 'SELECT t.idUser, MIN(COALESCE(t.first_complete, t.last_complete, t.dateAttempt))'
            . ' FROM %lms_commontrack t'
            . ' JOIN %lms_courseuser cu ON cu.idUser = t.idUser AND cu.idCourse = ' . (int) $idCourse
            . ' WHERE t.idReference = ' . (int) $idOrg
            . ' AND t.status IN (' . self::DONE_STATUSES . ')'
            . ' AND cu.level = ' . self::LEVEL_STUDENT
            . ' AND cu.status IN (' . _CUS_SUBSCRIBED . ', ' . _CUS_BEGIN . ')'
            . ' GROUP BY t.idUser';

        $users = [];
        $res = sql_query($query);
        while (list($idUser, $completedOn) = sql_fetch_row($res)) {
            $users[(int) $idUser] = $completedOn;
        }

        return $users;
    }

    /**
     * Mark as completed the course of every learner who already completed the end object.
     *
     * @return int number of learners updated
     */
    public static function backfillEndObject($idOrg, $idCourse)
    {
        $updated = 0;
        foreach (self::getUsersPendingForEndObject($idOrg, $idCourse) as $idUser => $completedOn) {
            if (self::completeCourse($idUser, $idCourse, $completedOn)) {
                ++$updated;
            }
        }

        return $updated;
    }

    /**
     * @param string|null $completedOn keep the real completion date instead of now
     */
    public static function completeCourse($idUser, $idCourse, $completedOn = null)
    {
        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.stats.php';

        if (!saveTrackStatusChange((int) $idUser, (int) $idCourse, _CUS_END)) {
            return false;
        }

        if ($completedOn && ($time = strtotime($completedOn)) !== false) {
            sql_query(
                "UPDATE %lms_courseuser SET date_complete = '" . date('Y-m-d H:i:s', $time) . "'"
                . ' WHERE idUser = ' . (int) $idUser . ' AND idCourse = ' . (int) $idCourse
            );
        }

        Events::trigger('core.tiga.course_completion', ['courseId' => (int) $idCourse, 'userIdst' => (int) $idUser]);

        return true;
    }
}
