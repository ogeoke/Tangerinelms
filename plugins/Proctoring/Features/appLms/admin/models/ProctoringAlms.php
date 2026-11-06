<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/../../../lib/ProctoringGuard.php';
require_once __DIR__ . '/../../../lib/ProctoringRetention.php';

class ProctoringAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getConfig(){
        $config = [];
        $regroup = null;
        $query = "SELECT param_name, param_value, value_type, regroup FROM core_setting WHERE pack='Proctoring'";
        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0){
            while($row = sql_fetch_assoc($res)){
                $config[$row['param_name']] = $row;
                if ($regroup === null) {
                    $regroup = $row['regroup'];
                }
            }
        }

        return ['regroup' => $regroup,'configs' => $config];
    }

    public const PER_PAGE = 20;

    /**
     * The proctored attempts the signed-in administrator may see, with their violations and review status.
     *
     * @param array $filter risk (none|medium|high), status (flagged|failed|cleared|open), course (id), q (part of a name or user name)
     *
     * @return array rows, total, page, pages
     */
    public function getAttempts(array $filter, int $page): array
    {
        require_once __DIR__ . '/../../../lib/ProctoringReview.php';
        ProctoringReview::ensureTable();
        ProctoringRetention::ensureTables();
        $settings = ProctoringReview::settings();
        $retention = ProctoringRetention::settings(ProctoringRetention::currentTenant());

        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $where = ' WHERE (EXISTS (SELECT 1 FROM proctoring_violations pv0 WHERE pv0.testtrack_id = tt.idTrack) OR rv.testtrack_id IS NOT NULL)';
        $from = ' FROM learning_testtrack tt'
            . ' JOIN core_user u ON u.idst = tt.idUser' . getTenantQuery('core_user', 'u')
            . ' JOIN learning_test t ON t.idTest = tt.idTest'
            . " LEFT JOIN learning_organization o ON o.objectType = 'test' AND o.idResource = tt.idTest"
            . ' LEFT JOIN learning_course c ON c.idCourse = o.idCourse'
            . ' LEFT JOIN proctoring_review rv ON rv.testtrack_id = tt.idTrack'
            . ' LEFT JOIN proctoring_media pm ON pm.testtrack_id = tt.idTrack'
            . ' LEFT JOIN proctoring_consent pc ON pc.testtrack_id = tt.idTrack';
        $extra = '';
        if ($user->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $extra .= ' AND ' . $adminManager->getAdminUsersQuery($user->getIdSt(), 'tt.idUser');
        }
        $course = ProctoringGuard::trackId((string) ($filter['course'] ?? ''));
        if ($course > 0) {
            $extra .= ' AND o.idCourse = ' . $course;
        }
        $status = (string) ($filter['status'] ?? '');
        if (in_array($status, [ProctoringReview::FLAGGED, ProctoringReview::FAILED, ProctoringReview::CLEARED], true)) {
            $extra .= " AND rv.status = '" . $status . "'";
        } elseif ($status === 'open') {
            $extra .= ' AND rv.testtrack_id IS NULL';
        }
        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $like = "'%" . sql_escape_string(str_replace(['%', '_'], ['\\%', '\\_'], $q)) . "%'";
            $extra .= ' AND (u.userid LIKE ' . $like . ' OR u.firstname LIKE ' . $like . ' OR u.lastname LIKE ' . $like . ' OR t.title LIKE ' . $like . ' OR c.name LIKE ' . $like . ')';
        }

        $sql = 'SELECT tt.idTrack, tt.date_attempt, tt.score_status, u.userid, u.firstname, u.lastname, t.title AS test_title, c.name AS course_name, c.idCourse,'
            . ' rv.status AS review_status, tt.proctoring_video_path, pm.bytes AS video_bytes, pm.held AS video_held, pm.deleted_at AS video_deleted_at, pm.deleted_reason AS video_deleted_reason, pc.consented_at,'
            . ' COALESCE(tt.date_end_attempt, tt.date_attempt) AS ended,'
            . ' (SELECT COUNT(*) FROM proctoring_violations pv WHERE pv.testtrack_id = tt.idTrack) AS violations'
            . $from . $where . $extra;

        // risk is worked out from the number of violations and the limit, so it is filtered after the query
        $risk = (string) ($filter['risk'] ?? '');
        $rows = [];
        $result = sql_query($sql . ' ORDER BY tt.idTrack DESC');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $row['violations'] = (int) $row['violations'];
            $row['risk'] = ProctoringReview::risk($row['violations'], $settings['limit']);
            $row['has_video'] = (string) ($row['proctoring_video_path'] ?? '') !== '';
            $row['expires'] = ($row['has_video'] && (int) $row['video_held'] !== 1 && !empty($row['ended'])) ? ProctoringRetention::expiresAt((string) $row['ended'], $retention['days']) : null;
            $row['name'] = trim(($row['lastname'] ?? '') . ' ' . ($row['firstname'] ?? '')) ?: ltrim((string) $row['userid'], '/');
            if ($risk === '' || $row['risk'] === $risk) {
                $rows[] = $row;
            }
        }
        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, $page));

        return ['rows' => array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), 'total' => $total, 'page' => $page, 'pages' => $pages, 'settings' => $settings, 'retention' => $retention, 'can_keep' => ProctoringRetention::canKeep(ProctoringRetention::currentTenant()), 'soon' => ProctoringRetention::expiringSoon(ProctoringRetention::currentTenant())];
    }

    /** @return array id => name of the courses that have a proctored attempt, for the filter */
    public function getCourses(): array
    {
        $out = [];
        $result = sql_query('SELECT DISTINCT c.idCourse, c.name FROM learning_testtrack tt'
            . ' JOIN core_user u ON u.idst = tt.idUser' . getTenantQuery('core_user', 'u')
            . " JOIN learning_organization o ON o.objectType = 'test' AND o.idResource = tt.idTest"
            . ' JOIN learning_course c ON c.idCourse = o.idCourse'
            . ' JOIN proctoring_violations pv ON pv.testtrack_id = tt.idTrack ORDER BY c.name');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $out[(int) $row['idCourse']] = $row['name'];
        }

        return $out;
    }

    public function printSelectBox($name, $selectedValue = null) {
        $select = "<select name=\"option[$name]\" id=\"$name\" class=\"form-control\"";
        $select .= ">\n";

        $options = [
            'on' => 'on',
            'off' => 'off'
        ];

        foreach ($options as $value => $label) {
            $isSelected = ($selectedValue == $value) ? 'selected' : '';
            $select .= "<option value=\"$value\" $isSelected>$label</option>\n";
        }
        $select .= "</select>";

        return $select;
    }


}



