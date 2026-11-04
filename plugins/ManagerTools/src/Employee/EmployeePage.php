<?php

namespace Plugin\ManagerTools\Employee;

use Plugin\ManagerTools\Skills\SkillsService;
use Plugin\ManagerTools\Support\Settings;
use Plugin\ManagerTools\Team\People;
use Plugin\ManagerTools\Team\TeamResolver;
use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * Everything about one person that a manager needs for a development conversation, in one place: skills against the role, learning time, courses and
 * progress, badges, certificates, and the courses already recommended. Read only. The caller has checked that the person is in the manager's team.
 */
class EmployeePage extends SqlRepository
{
    private $skills;
    private $people;
    private $resolver;

    public function __construct(?SkillsService $skills = null, ?People $people = null, ?TeamResolver $resolver = null)
    {
        $this->skills = $skills ?: new SkillsService();
        $this->people = $people ?: new People();
        $this->resolver = $resolver ?: new TeamResolver();
    }

    /** the day a window of $days days started, as the database keeps dates (Y-m-d) */
    public static function sinceDay(int $days, ?int $now = null): string
    {
        return gmdate('Y-m-d', ($now ?? time()) - $days * 86400);
    }

    public function build(int $userId, ?int $now = null): array
    {
        $person = $this->people->names([$userId])[$userId] ?? ['name' => '#' . $userId, 'userid' => '', 'email' => '', 'initials' => '?'];
        $roleIds = $this->skills->rolesOf([$userId])[$userId] ?? [];
        $roleNames = [];
        foreach ($roleIds as $rid) {
            $role = $this->skills->role($rid);
            if ($role !== null) {
                $roleNames[] = $role['name'];
            }
        }
        $requirements = $this->skills->requirements($roleIds);
        $assessed = $requirements ? $this->skills->assess($userId, $requirements) : [];
        $profile = $this->skills->profile($userId);
        $managerIds = $this->resolver->managersOf($userId);
        $days = Settings::hoursDays();
        $courses = $this->courses($userId, $now);

        return [
            'person' => $person + ['id' => $userId],
            'roles' => $roleNames,
            'managers' => array_values(array_map(static function (array $m): string {
                return $m['name'];
            }, $this->people->names($managerIds))),
            'shared' => (bool)($profile['shared'] ?? false),
            'skills' => $assessed,
            'skills_summary' => self::summary($assessed),
            'hours' => ['days' => $days, 'seconds' => $this->seconds($userId, $days, $now)],
            'courses' => $courses,
            'certificates' => $this->certificates($userId),
            'badges' => $this->badges($userId),
            'recommendations' => $this->recommendations($userId),
        ];
    }

    /** @return array state => count, and the number of requirements */
    public static function summary(array $assessed): array
    {
        $by = [SkillsService::MET => 0, SkillsService::SELF => 0, SkillsService::CLOSE => 0, SkillsService::GAP => 0, SkillsService::UNKNOWN => 0];
        foreach ($assessed as $a) {
            ++$by[$a['state']];
        }

        return ['total' => count($assessed), 'by_state' => $by, 'met' => $by[SkillsService::MET] + $by[SkillsService::SELF]];
    }

    /** seconds of learning time in the last $days days (the time the LMS keeps for the "Hours learned" charts) */
    public function seconds(int $userId, int $days, ?int $now = null): int
    {
        $row = $this->row(
            'SELECT SUM(time_spent) AS s FROM core_user_time_tracking WHERE useridst = ' . $userId . ' AND ' . $this->dateColumn() . " >= '" . self::sinceDay($days, $now) . "'"
        );

        return $row && $row['s'] !== null ? (int)$row['s'] : 0;
    }

    private function dateColumn(): string
    {
        return self::isMssql() ? '[date]' : '`date`';
    }

    private static function isMssql(): bool
    {
        return function_exists('isMssql') && isMssql();
    }

    /**
     * @return array ['in_progress' => [[name, since]], 'subscribed' => [name], 'completed_year' => int, 'completed_total' => int, 'completed_hours_note' => null]
     */
    private function courses(int $userId, ?int $now): array
    {
        $rows = $this->rows(
            'SELECT c.name, cu.status, cu.date_inscr, cu.date_first_access, cu.date_complete FROM learning_courseuser cu'
            . ' JOIN learning_course c ON c.idCourse = cu.idCourse WHERE cu.idUser = ' . $userId . TenantScope::lmsAnd('learning_course', 'c') . ' ORDER BY cu.date_first_access DESC'
        );
        $year = gmdate('Y', $now ?? time());
        $out = ['in_progress' => [], 'subscribed' => [], 'completed_year' => 0, 'completed_total' => 0];
        foreach ($rows as $r) {
            switch ((int)$r['status']) {
                case 1:
                    $out['in_progress'][] = ['name' => (string)$r['name'], 'since' => $this->day($r['date_first_access'] ?: $r['date_inscr'])];
                    break;
                case 2:
                    ++$out['completed_total'];
                    if (substr((string)$r['date_complete'], 0, 4) === $year) {
                        ++$out['completed_year'];
                    }
                    break;
                case 0:
                    $out['subscribed'][] = (string)$r['name'];
                    break;
            }
        }

        return $out;
    }

    private function day($value): string
    {
        $v = (string)$value;

        return $v === '' || strpos($v, '0000') === 0 ? '' : substr($v, 0, 10);
    }

    /** @return array [['name' => string, 'course' => string, 'on' => 'Y-m-d']] newest first, at most 20 */
    private function certificates(int $userId): array
    {
        $rows = $this->rows(
            'SELECT ce.name, co.name AS course, ca.on_date FROM learning_certificate_assign ca'
            . ' JOIN learning_certificate ce ON ce.id_certificate = ca.id_certificate LEFT JOIN learning_course co ON co.idCourse = ca.id_course'
            . ' WHERE ca.id_user = ' . $userId . ' ORDER BY ca.on_date DESC ' . sql_get_limit(20, 0, true)
        );

        return array_map(function (array $r): array {
            return ['name' => (string)$r['name'], 'course' => (string)($r['course'] ?? ''), 'on' => $this->day($r['on_date'])];
        }, $rows);
    }

    /** @return array ['available' => bool, 'items' => [['name' => string, 'on' => 'Y-m-d']]] badges from the Gamification plugin (when it is active) */
    private function badges(int $userId): array
    {
        $none = ['available' => false, 'items' => []];
        try {
            if (!class_exists('PluginManager') || !\PluginManager::is_plugin_active('Gamification')) {
                return $none;
            }
            require_once _plugins_ . '/Gamification/src/bootstrap.php';
            if (!\Plugin\Gamification\Install\SchemaGuard::readyForLms()) {
                return $none;
            }
            $db = \Plugin\Gamification\Infrastructure\Db::current();
            $held = (new \Plugin\Gamification\Repositories\UserBadgeRepository($db))->heldBy($userId);
            $names = array_column((new \Plugin\Gamification\Repositories\BadgeRepository($db))->all(), 'name', 'id');
            $items = [];
            foreach ($held as $badgeId => $h) {
                $items[] = ['name' => (string)($names[$badgeId] ?? ''), 'on' => substr((string)($h['earned_at'] ?? ''), 0, 10)];
            }
            usort($items, static function (array $a, array $b): int {
                return strcmp($b['on'], $a['on']);
            });

            return ['available' => true, 'items' => array_values(array_filter($items, static function (array $i): bool {
                return $i['name'] !== '';
            }))];
        } catch (\Throwable $e) {
            return $none;
        }
    }

    /** @return array [['id' => int, 'course' => string, 'status' => 'pending'|'accepted'|'rejected', 'on' => 'Y-m-d']] newest first */
    private function recommendations(int $userId): array
    {
        $rows = $this->rows(
            'SELECT r.id, c.name, r.status, r.created_at FROM learning_course_recommendations r JOIN learning_course c ON c.idCourse = r.course_id'
            . ' WHERE r.user_id = ' . $userId . TenantScope::lmsAnd('learning_course', 'c') . ' ORDER BY r.created_at DESC ' . sql_get_limit(20, 0, true)
        );

        return array_map(function (array $r): array {
            return ['id' => (int)$r['id'], 'course' => (string)$r['name'], 'status' => (string)$r['status'], 'on' => $this->day($r['created_at'])];
        }, $rows);
    }
}
