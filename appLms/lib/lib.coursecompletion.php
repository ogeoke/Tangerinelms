<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.subscribe.php';

/**
 * Course completion rules for courses completed by "end object" (permCloseLO = 0).
 *
 * - If the course has an end object marker (isTerminator), completing that object completes the course.
 * - If the course has no end object marker, completing every learning object the user can access
 *   completes the course.
 * - When an admin sets the end object marker, users who already completed that object can be
 *   marked as completed retroactively.
 * - When an admin adds objects to a course with completed learners, those learners can be sent
 *   back to "in progress" to take them; completing them completes the course again.
 */
class CourseCompletion
{
    const DONE_STATUSES = "'completed', 'passed'";

    const PUBLISH_FOR_TEACHER = '-2';

    const LEVEL_STUDENT = 3;

    const SESSION_NEW_OBJECTS = 'course_completion_new_objects';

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
        // getUserGroupsST() is on Tangerine365ACL, not on Tangerine365ACLManager
        $idsts = \Tangerine365\lib\Tangerine365::getAcl()->getUserGroupsST($idUser);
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
     * Called when a user completes or passes a learning object of the course.
     */
    public static function onObjectCompleted($idCourse, $idUser, $isEndObject)
    {
        if ($isEndObject) {
            // a learner sent back to take new objects must complete them too
            if (self::hasPendingNewObjects($idCourse, $idUser)) {
                return false;
            }

            return self::completeCourse($idUser, $idCourse);
        }

        return self::completeIfAllObjectsDone($idCourse, $idUser);
    }

    /**
     * Complete the course when the user is done with it although the object just
     * completed is not the end object marker:
     * - no end object marker in the course: every object is completed, like eFront did;
     * - learner sent back to take new objects: end object and new objects are completed.
     */
    public static function completeIfAllObjectsDone($idCourse, $idUser)
    {
        if (!self::isEndObjectMode($idCourse)) {
            return false;
        }

        if (!in_array(self::getCourseStatus($idCourse, $idUser), [_CUS_SUBSCRIBED, _CUS_BEGIN], true)) {
            return false;
        }

        if (self::hasEndObject($idCourse)) {
            if (self::getLastCompletionDate($idCourse, $idUser) === null
                || !self::hasCompletedEndObject($idCourse, $idUser)
                || self::hasPendingNewObjects($idCourse, $idUser)) {
                return false;
            }
        } elseif (!self::hasCompletedAllObjects($idCourse, $idUser)) {
            return false;
        }

        return self::completeCourse($idUser, $idCourse);
    }

    /**
     * @return int|null null if the user is not subscribed to the course
     */
    public static function getCourseStatus($idCourse, $idUser)
    {
        list($status) = sql_fetch_row(sql_query(
            'SELECT status FROM %lms_courseuser'
            . ' WHERE idUser = ' . (int) $idUser . ' AND idCourse = ' . (int) $idCourse
        ));

        return $status === null ? null : (int) $status;
    }

    public static function isCourseCompleted($idCourse, $idUser)
    {
        return self::getCourseStatus($idCourse, $idUser) === _CUS_END;
    }

    public static function hasCompletedEndObject($idCourse, $idUser)
    {
        list($count) = sql_fetch_row(sql_query(
            'SELECT COUNT(*) FROM %lms_organization o'
            . ' JOIN %lms_commontrack t ON t.idReference = o.idOrg AND t.idUser = ' . (int) $idUser
            . ' WHERE o.idCourse = ' . (int) $idCourse
            . " AND o.objectType <> '' AND o.isTerminator = 1"
            . ' AND t.status IN (' . self::DONE_STATUSES . ')'
        ));

        return (int) $count > 0;
    }

    /**
     * Last time the user completed the course, from the status history (kept when the learner is sent back).
     */
    public static function getLastCompletionDate($idCourse, $idUser)
    {
        list($date) = sql_fetch_row(sql_query(
            'SELECT MAX(when_do) FROM %lms_statuschangelog'
            . ' WHERE status_user = ' . _CUS_END
            . ' AND idUser = ' . (int) $idUser . ' AND idCourse = ' . (int) $idCourse
        ));

        return $date ?: null;
    }

    /**
     * Objects added to the course after the user last completed it, that the user has not completed yet.
     */
    public static function hasPendingNewObjects($idCourse, $idUser)
    {
        if (self::getLastCompletionDate($idCourse, $idUser) === null) {
            return false;
        }

        $required = self::getRequiredObjects($idCourse, $idUser);
        if (empty($required)) {
            return false;
        }

        list($pending) = sql_fetch_row(sql_query(
            'SELECT COUNT(*) FROM %lms_organization o'
            . ' WHERE o.idOrg IN (' . implode(',', $required) . ')'
            . ' AND o.dateInsert > (SELECT MAX(l.when_do) FROM %lms_statuschangelog l'
            . '   WHERE l.status_user = ' . _CUS_END
            . '   AND l.idUser = ' . (int) $idUser . ' AND l.idCourse = ' . (int) $idCourse . ')'
            . ' AND NOT EXISTS (SELECT 1 FROM %lms_commontrack t'
            . '   WHERE t.idReference = o.idOrg AND t.idUser = ' . (int) $idUser
            . '   AND t.status IN (' . self::DONE_STATUSES . '))'
        ));

        return (int) $pending > 0;
    }

    /**
     * Remember objects just added to a course with completed learners, so the admin
     * can be asked whether those learners must take them.
     */
    public static function rememberNewObject($idOrg, $idCourse)
    {
        if ((int) $idOrg <= 0 || (int) $idCourse <= 0 || !self::isEndObjectMode($idCourse)) {
            return;
        }

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $pending = $session->get(self::SESSION_NEW_OBJECTS, []);
        $pending[(int) $idCourse][] = (int) $idOrg;
        $session->set(self::SESSION_NEW_OBJECTS, $pending);
        $session->save();
    }

    /**
     * @return int[] ids of the new objects of the course still waiting for the admin's answer
     */
    public static function getRememberedNewObjects($idCourse)
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $pending = $session->get(self::SESSION_NEW_OBJECTS, []);

        return array_values(array_unique($pending[(int) $idCourse] ?? []));
    }

    public static function forgetNewObjects($idCourse)
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $pending = $session->get(self::SESSION_NEW_OBJECTS, []);
        unset($pending[(int) $idCourse]);
        $session->set(self::SESSION_NEW_OBJECTS, $pending);
        $session->save();
    }

    /**
     * Learners who completed the course but have not completed some of the given new objects.
     *
     * @return int[]
     */
    public static function getCompletedLearnersMissingObjects($idCourse, array $idOrgs)
    {
        $idOrgs = array_map('intval', $idOrgs);
        if (empty($idOrgs)) {
            return [];
        }

        $res = sql_query(
            'SELECT idUser FROM %lms_courseuser'
            . ' WHERE idCourse = ' . (int) $idCourse
            . ' AND level = ' . self::LEVEL_STUDENT
            . ' AND status = ' . _CUS_END
        );

        $users = [];
        while (list($idUser) = sql_fetch_row($res)) {
            // only the new objects this learner can access
            $required = array_intersect($idOrgs, self::getRequiredObjects($idCourse, $idUser));
            if (empty($required)) {
                continue;
            }

            list($done) = sql_fetch_row(sql_query(
                'SELECT COUNT(DISTINCT idReference) FROM %lms_commontrack'
                . ' WHERE idUser = ' . (int) $idUser
                . ' AND idReference IN (' . implode(',', $required) . ')'
                . ' AND status IN (' . self::DONE_STATUSES . ')'
            ));
            if ((int) $done < count($required)) {
                $users[] = (int) $idUser;
            }
        }

        return $users;
    }

    /**
     * Send learners who completed the course back to "in progress" so they take the new objects.
     * Certificates already issued are kept; the completion stays in the status history.
     *
     * @return int number of learners sent back
     */
    public static function reopenForNewObjects($idCourse, array $idOrgs)
    {
        $reopened = 0;
        foreach (self::getCompletedLearnersMissingObjects($idCourse, $idOrgs) as $idUser) {
            if (self::reopenCourse($idUser, $idCourse)) {
                ++$reopened;
            }
        }

        return $reopened;
    }

    public static function reopenCourse($idUser, $idCourse)
    {
        $new_data = ['status' => _CUS_BEGIN, 'prev_status' => _CUS_END];

        if (!sql_query(
            'UPDATE %lms_courseuser SET status = ' . _CUS_BEGIN . ', date_complete = NULL'
            . ' WHERE idUser = ' . (int) $idUser . ' AND idCourse = ' . (int) $idCourse
            . ' AND status = ' . _CUS_END
        )) {
            return false;
        }

        $where = ' WHERE status_user = ' . _CUS_BEGIN
            . ' AND idUser = ' . (int) $idUser . ' AND idCourse = ' . (int) $idCourse;
        if (sql_num_rows(sql_query('SELECT when_do FROM %lms_statuschangelog' . $where))) {
            sql_query('UPDATE %lms_statuschangelog SET when_do = GETDATE()' . $where);
        } else {
            sql_query(
                'INSERT INTO %lms_statuschangelog (status_user, idUser, idCourse, when_do)'
                . ' VALUES (' . _CUS_BEGIN . ', ' . (int) $idUser . ', ' . (int) $idCourse . ', GETDATE())'
            );
        }

        // the course is counted again in its course paths when it is completed again
        sql_query(
            'UPDATE %lms_coursepath_user SET course_completed = course_completed - 1'
            . ' WHERE idUser = ' . (int) $idUser . ' AND course_completed > 0'
            . ' AND id_path IN (SELECT id_path FROM %lms_coursepath_courses WHERE id_item = ' . (int) $idCourse . ')'
        );

        Events::trigger('lms.course_user.updated', [
            'id_user' => (int) $idUser,
            'id_course' => (int) $idCourse,
            'new_data' => $new_data,
        ]);

        \Tangerine365\lib\Audit\AuditLog::record('Course Reopened', [
            'summary' => 'Completed course reopened for the user (new learning objects to complete)',
            'event_type' => 'enrollment.reopened',
            'category' => 'enrollment',
            'resource' => \Tangerine365\lib\Audit\AuditLog::course((int) $idCourse),
            'related' => [\Tangerine365\lib\Audit\AuditLog::user((int) $idUser)],
            'related_label' => 'User',
        ]);

        return true;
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
     * Re-applies the rules above to the learners of a course whose completion was missed
     * (manual recheck from the course subscription page). Completed learners are not touched,
     * so running it again changes nothing.
     *
     * @param int[]|null $idUsers only these users (sub-admin scope); null for every learner
     *
     * @return array|false false when the course is not closed by end object (no rule to apply);
     *                     otherwise ['completed' => int[], 'not_met' => int[], 'failed' => [idUser => reason], 'already' => int]
     */
    public static function recheckCourse($idCourse, ?array $idUsers = null)
    {
        $idCourse = (int) $idCourse;
        if (!self::isEndObjectMode($idCourse)) {
            return false;
        }

        $where = ' WHERE idCourse = ' . $idCourse . ' AND level = ' . self::LEVEL_STUDENT;
        if ($idUsers !== null) {
            $where .= ' AND idUser IN (' . implode(',', array_map('intval', $idUsers) ?: [0]) . ')';
        }

        list($already) = sql_fetch_row(sql_query('SELECT COUNT(*) FROM %lms_courseuser' . $where . ' AND status = ' . _CUS_END));
        $out = ['completed' => [], 'not_met' => [], 'failed' => [], 'already' => (int) $already];

        // waiting, suspended, overbooked... subscriptions are not active: never evaluated
        $pending = [];
        $res = sql_query('SELECT idUser FROM %lms_courseuser' . $where . ' AND status IN (' . _CUS_SUBSCRIBED . ', ' . _CUS_BEGIN . ')');
        while (list($idUser) = sql_fetch_row($res)) {
            $pending[] = (int) $idUser;
        }

        $hasEndObject = self::hasEndObject($idCourse);
        // ponytail: a few indexed queries per not-yet-completed learner, through the same per-user
        // checks the live triggers use; add a bulk pre-filter if courses reach tens of thousands of learners
        foreach ($pending as $idUser) {
            try {
                // the rules of onObjectCompleted() (end object marker) and completeIfAllObjectsDone() (no marker)
                $qualifies = $hasEndObject
                    ? self::hasCompletedEndObject($idCourse, $idUser) && !self::hasPendingNewObjects($idCourse, $idUser)
                    : self::hasCompletedAllObjects($idCourse, $idUser);
                if (!$qualifies) {
                    $out['not_met'][] = $idUser;
                    continue;
                }
                $completedOn = self::getObjectsCompletionDate($idCourse, $idUser, $hasEndObject);
                if (self::completeCourse($idUser, $idCourse, $completedOn)) {
                    $out['completed'][] = $idUser;
                } else {
                    $out['failed'][$idUser] = 'Not marked as completed: something still holds it (e.g. a mandatory attestation), or the database update failed (see the SQL system log)';
                }
            } catch (\Throwable $e) {
                error_log('Course completion recheck, course ' . $idCourse . ', user ' . $idUser . ': ' . $e);
                $reason = get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
                // the status may already be saved when a completion side effect (alert, competences, events...) fails
                if (self::isCourseCompleted($idCourse, $idUser)) {
                    $reason = 'Status saved as Completed, but a completion side effect failed: ' . $reason;
                }
                $out['failed'][$idUser] = $reason;
            }
        }

        return $out;
    }

    /**
     * When the user met the completion rule: the end object marker was completed, or the last
     * required object was. Null (now) for learners sent back to take new objects.
     */
    protected static function getObjectsCompletionDate($idCourse, $idUser, $hasEndObject)
    {
        if ($hasEndObject) {
            if (self::getLastCompletionDate($idCourse, $idUser) !== null) {
                return null;
            }
            $objects = 'SELECT idOrg FROM %lms_organization WHERE idCourse = ' . (int) $idCourse
                . " AND objectType <> '' AND isTerminator = 1";
        } else {
            $objects = implode(',', self::getRequiredObjects($idCourse, $idUser) ?: [0]);
        }

        list($date) = sql_fetch_row(sql_query(
            'SELECT MAX(COALESCE(first_complete, last_complete, dateAttempt)) FROM %lms_commontrack'
            . ' WHERE idUser = ' . (int) $idUser
            . ' AND idReference IN (' . $objects . ')'
            . ' AND status IN (' . self::DONE_STATUSES . ')'
        ));

        // never a date in the future
        return $date && strtotime($date) !== false && strtotime($date) <= time() ? $date : null;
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
        // a listener may hold the completion (e.g. a mandatory attestation is still open): it is not announced yet
        if (!self::isCourseCompleted($idCourse, $idUser)) {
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
