<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Support\Audit;
use Plugin\TalentMarketplace\Support\TalentEvents;

/**
 * Once a day the administrators of each client get ONE e-mail (an event of the Event Manager) that lists the courses employees added to their development plan
 * since the last one: who, which course, for which competence or vacancy. Never one message for each click. An item is in one summary only
 * (tm_plan_item.notified_at); when the event is switched off in the Event Manager the items are counted as told, so no backlog is mailed when it is switched on
 * again; when the mail could not be sent they wait for the next run.
 *
 * Whether the employee is enrolled is not said here: it is read from the course when the administrator opens "Development plans".
 */
final class PlanSummary
{
    /** lines in one e-mail; the rest is said in a sentence and is on the page */
    public const MAX_LINES = 40;

    /** @return array ['emails' => int, 'items' => int] */
    public static function run(): array
    {
        $out = ['emails' => 0, 'items' => 0];
        if (!self::ensureColumn()) {
            return $out;
        }
        // an item removed before it was told needs no message
        sql_query("UPDATE tm_plan_item SET notified_at = " . self::now() . " WHERE notified_at IS NULL AND status = 'removed'");

        $byTenant = [];
        foreach (self::pending() as $row) {
            $byTenant[(int)$row['tenant_id']][] = $row;
        }
        foreach ($byTenant as $tenant => $rows) {
            $result = self::tell($tenant, $rows);
            if ($result === \PluginEventNotifier::FAILED) {
                continue;   // tried again next time
            }
            sql_query('UPDATE tm_plan_item SET notified_at = ' . self::now() . ' WHERE id IN (' . implode(',', array_map(static function (array $r): int {
                return (int)$r['id'];
            }, $rows)) . ')');
            if ($result === \PluginEventNotifier::SENT) {
                $out['emails']++;
                $out['items'] += count($rows);
            }
            Audit::record('talent.plan_summary_sent', 'Development plan summary for the administrators', 'talent.plan_summary', 'plan_summary', $tenant, ['Courses' => (string)count($rows), 'Result' => $result]);
        }

        return $out;
    }

    /** the column is added by the Plugin Manager's update and by a migration; a site that has not run them yet gets it here */
    public static function ensureColumn(): bool
    {
        try {
            if (!function_exists('sql_column_exists') || sql_column_exists('tm_plan_item', 'notified_at')) {
                return true;
            }
            sql_query('ALTER TABLE tm_plan_item ADD notified_at DATETIME NULL');
            // the choices made before this existed count as told: nobody gets a message about old ones
            sql_query('UPDATE tm_plan_item SET notified_at = ' . self::now());

            return sql_column_exists('tm_plan_item', 'notified_at');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @return array[] the items nobody was told of yet, of every client, oldest first */
    public static function pending(): array
    {
        $rows = [];
        $result = sql_query(
            'SELECT p.id, p.tenant_id, p.added_at, c.name AS course_name, u.userid, u.firstname, u.lastname, cl.name AS competence_name, o.title AS vacancy_title'
            . ' FROM tm_plan_item p'
            . ' JOIN learning_course c ON c.idCourse = p.id_course'
            . ' JOIN core_user u ON u.idst = p.id_user'
            . " LEFT JOIN learning_competence_lang cl ON cl.id_competence = p.id_competence AND cl.lang_code = 'english'"
            . ' LEFT JOIN tm_opportunity o ON o.id = p.id_opportunity'
            . " WHERE p.notified_at IS NULL AND p.status = 'planned' ORDER BY p.tenant_id, p.id"
        );
        while ($result && ($row = sql_fetch_assoc($result))) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return string PluginEventNotifier::SENT | DISABLED | NOBODY | FAILED */
    private static function tell(int $tenant, array $rows): string
    {
        $users = \PluginEventNotifier::adminIds($tenant > 0 ? $tenant : null);
        $facts = [];
        foreach (array_slice($rows, 0, self::MAX_LINES) as $r) {
            $name = trim($r['firstname'] . ' ' . $r['lastname']) ?: ltrim((string)$r['userid'], '/');
            $why = (string)($r['vacancy_title'] ?? '') !== '' ? 'for the vacancy "' . $r['vacancy_title'] . '"' : ((string)($r['competence_name'] ?? '') !== '' ? 'to build "' . $r['competence_name'] . '"' : '');
            $facts[] = $name . ': ' . $r['course_name'] . ($why !== '' ? ' (' . $why . ')' : '');
        }
        $count = count($rows);
        $paragraphs = ['Employees added these courses to their development plan. Adding a course does not enrol anybody: if the course does not allow self-enrolment, an administrator has to enrol them.'];
        if ($count > self::MAX_LINES) {
            $paragraphs[] = 'And ' . ($count - self::MAX_LINES) . ' more. The whole list is on the Development plans page.';
        }
        $headline = $count === 1 ? 'An employee chose a course for their development plan' : $count . ' courses were chosen for development plans';

        return TalentEvents::send(
            TalentEvents::PLAN_SUMMARY,
            $users,
            $headline,
            $paragraphs,
            $facts,
            rtrim((string)\Tangerine365\lib\Get::site_url(), '/') . '/appCore/index.php?r=adm/talentmarketplace/plans',
            'Open the Development plans'
        );
    }

    private static function now(): string
    {
        return function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql' ? 'GETDATE()' : 'NOW()';
    }
}
