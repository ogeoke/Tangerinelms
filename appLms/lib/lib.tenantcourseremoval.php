<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Tenant copies of a base default course, when the base Super Administrator takes the course off the default list or
 * deletes it. A copy is a tenant course whose source_course_id is the base course (set by CourseDuplicator when a
 * default course is copied to a tenant; copies made before that were linked by the migration where the code was
 * unambiguous). Unlinked courses are never removed. The choice for the copies:
 *   keep   - the tenants keep their copy
 *   notice - the tenant administrators are told, and the copy is deleted after the notice (TenantCourseRemovalTask)
 *   now    - the copy is deleted at once and the tenant administrators are told
 */
final class TenantCourseRemoval
{
    public const TABLE = 'learning_course_tenant_removal';
    public const EVENT = 'DefaultCourseTenantRemoval';
    public const DEFAULT_NOTICE_DAYS = 7;

    /** who may choose: the base Super Administrator of a site with tenants */
    public static function allowed(): bool
    {
        return isCloudInstance() && isBaseSuperAdmin();
    }

    /** @return array[] the tenants' copies of a base course (linked by source_course_id): idCourse, tenant_id, name */
    public static function copies(int $baseCourseId): array
    {
        $copies = [];
        $res = sql_query('SELECT idCourse, tenant_id, name FROM %lms_course WHERE source_course_id = ' . $baseCourseId . ' AND tenant_id > 0');
        while ($res && ($r = sql_fetch_assoc($res))) {
            $copies[] = ['idCourse' => (int) $r['idCourse'], 'tenant_id' => (int) $r['tenant_id'], 'name' => (string) $r['name']];
        }

        return $copies;
    }

    /** @return int[] base course id => number of tenant copies (base courses that have any), for the course list */
    public static function copyCounts(): array
    {
        $out = [];
        $res = sql_query('SELECT source_course_id, COUNT(*) AS n FROM %lms_course WHERE source_course_id > 0 AND tenant_id > 0 GROUP BY source_course_id');
        while ($res && ($r = sql_fetch_assoc($res))) {
            $out[(int) $r['source_course_id']] = (int) $r['n'];
        }

        return $out;
    }

    /**
     * Applies the choice to the copies of a base course.
     *
     * @param string $why 'undefault' (taken off the default list) or 'deleted'
     *
     * @return int the copies affected
     */
    public static function apply(int $baseCourseId, string $mode, int $days, string $why): int
    {
        if (!self::allowed() || !in_array($mode, ['notice', 'now'], true)) {
            return 0;
        }
        $copies = self::copies($baseCourseId);
        if (!$copies) {
            return 0;
        }
        $days = max(1, min(365, $days));
        $removeAt = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        $by = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        // every copy is handled before any notice is sent, and the request runs to the end even when the browser stops
        // waiting: a slow mail service must never leave the copies half removed
        ignore_user_abort(true);
        set_time_limit(0);

        require_once _lms_ . '/admin/models/CourseAlms.php';
        foreach ($copies as $copy) {
            if ($mode === 'notice') {
                sql_query('INSERT INTO ' . self::TABLE . ' (id_course, tenant_id, course_name, remove_at, created_by, created_at)'
                    . ' VALUES (' . $copy['idCourse'] . ', ' . $copy['tenant_id'] . ", '" . sql_escape_string($copy['name']) . "', '" . $removeAt . "', " . $by . ", '" . date('Y-m-d H:i:s') . "')");
            } else {
                (new CourseAlms())->delCourse($copy['idCourse']);
            }
        }

        \Tangerine365\lib\Audit\AuditLog::record('Default Course Tenant Copies', [
            'summary' => ($mode === 'notice' ? 'Tenant copies scheduled for removal' : 'Tenant copies removed') . ' (' . count($copies) . ')',
            'event_type' => 'course.tenant_copies_removed',
            'category' => 'course',
            'context' => ['Course' => $baseCourseId, 'Reason' => $why, 'Remove on' => $mode === 'notice' ? $removeAt : 'Now'],
        ]);

        foreach ($copies as $copy) {
            self::notify($copy, $mode === 'notice' ? $removeAt : null, $why);
        }

        return count($copies);
    }

    /** deletes the copies whose notice has run out (the scheduler task); @return int copies deleted */
    public static function runDue(): int
    {
        require_once _lms_ . '/admin/models/CourseAlms.php';
        $done = 0;
        $now = date('Y-m-d H:i:s');
        $res = sql_query('SELECT id, id_course FROM ' . self::TABLE . " WHERE done_at IS NULL AND remove_at <= '" . $now . "'");
        $due = [];
        while ($res && ($r = sql_fetch_assoc($res))) {
            $due[(int) $r['id']] = (int) $r['id_course'];
        }
        foreach ($due as $id => $courseId) {
            // a copy the tenant already deleted counts as done
            (new CourseAlms())->delCourse($courseId);
            sql_query('UPDATE ' . self::TABLE . " SET done_at = '" . $now . "' WHERE id = " . $id);
            ++$done;
        }

        return $done;
    }

    /**
     * The choice for the copies (posted as tenant_action and notice_days), for the course form and the course list
     * dialogs. $count is the number of copies, or a placeholder the list's script replaces.
     */
    public static function choiceHtml($count): string
    {
        $count = htmlspecialchars((string) $count, ENT_QUOTES, 'UTF-8');
        $days = '<input type="number" name="notice_days" value="' . self::DEFAULT_NOTICE_DAYS . '" min="1" max="365" class="form-control t365-tenant-choice__days" aria-label="Notice in days">';

        return '<fieldset class="t365-tenant-choice">'
            . '<legend>' . $count . ' tenant site(s) have a copy of this course. What should happen to their copies?</legend>'
            . '<label><input type="radio" name="tenant_action" value="keep" checked> Keep the tenants\' copies</label>'
            . '<label><input type="radio" name="tenant_action" value="notice"> Notify the tenant administrators, then remove the copies after ' . $days . ' days</label>'
            . '<label><input type="radio" name="tenant_action" value="now"> Remove the copies now and notify the tenant administrators</label>'
            . '<small>Removing a copy deletes it from the tenant site with its enrolments and learner progress.</small>'
            . '</fieldset>';
    }

    /** the tenant administrators of the copy are told (Event Manager event, so it can be reworded or switched off) */
    private static function notify(array $copy, ?string $removeAt, string $why): void
    {
        require_once _base_ . '/lib/lib.plugineventnotifier.php';
        $esc = static function (string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
        $reason = $why === 'deleted' ? 'has been deleted from the platform' : 'is no longer a default course of the platform';
        $when = $removeAt === null
            ? 'It has been removed from your site, with its enrolments and learner progress.'
            : 'It will be removed from your site on <strong>' . $esc(date('j F Y, H:i', strtotime($removeAt))) . '</strong>, with its enrolments and learner progress. Export any records you need before then.';
        PluginEventNotifier::fire(self::event(), PluginEventNotifier::adminIds($copy['tenant_id']), [
            'course' => $esc($copy['name']),
            'reason' => $reason,
            'when' => $when,
        ]);
    }

    /** @return array the Event Manager notification (see PluginEventNotifier::registrationSql) */
    public static function event(): array
    {
        return [
            'class' => self::EVENT,
            'name' => 'Default courses: a course copied to your site is being removed (to the tenant administrators)',
            'platform' => 'lms-a', 'module' => 'course', 'section' => 'notify',
            'recipients' => '_EVENT_RECIPIENTS_TENANT_ADMINS',
            'recipients_label' => ['_EVENT_RECIPIENTS_TENANT_ADMINS', 'The administrators of the tenant'],
            'show_level' => 'godadmin,admin',
            'code' => '_DEFAULT_COURSE_TENANT_REMOVAL_TEXT',
            'title' => 'Default courses: course removal',
            'subject' => 'The course [course] is being removed from your site',
            'body' => '<h2 style="margin:0 0 14px;font-size:20px;color:#1f2933;">A platform course is being removed</h2>'
                . '<p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#36414c;">The course <strong>[course]</strong>, which the platform added to your site, [reason].</p>'
                . '<p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#36414c;">[when]</p>',
        ];
    }
}
