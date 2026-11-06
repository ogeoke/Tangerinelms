<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class TigaAlms extends Model
{
    protected $db;
    protected $acl_man;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        parent::__construct();
    }

    public function getPerm()
    {
        return ['view' => 'standard/view.png'];
    }

    public function getSettings($tab_name = null, $field_name = null)
    {
        // Build the SQL query based on parameters
        $tenant_query = getTenantQuery('learning_tiga_settings');
        $sql = "SELECT id,tab_name,field_name,field_value FROM learning_tiga_settings WHERE 1 $tenant_query";
        $params = array();
        if (!empty($tab_name)) {
            $sql .= " AND tab_name = '$tab_name'";
            if (!empty($field_name)) {
                $sql .= " AND field_name = '$field_name'";
            }
        }

        $res = sql_query($sql);
        // Fetch the results into an associative array
        $settings = null;
        if ($res && $this->db->num_rows($res) > 0) {
            while ($row = $this->db->fetch_assoc($res)) {
                $field_value = $row['field_value'];
                // Convert "true" or "false" strings to boolean values
                if ($field_value === "true") {
                    $field_value = true;
                } elseif ($field_value === "false") {
                    $field_value = false;
                }
                if (empty($tab_name)) {
                    $settings[$row['tab_name']][$row['field_name']] = $field_value;
                } elseif (!empty($field_name)) {
                    $settings = $field_value;
                } else {
                    $settings[$row['field_name']] = $field_value;
                }
            }
        }

        return $settings;
    }

    public function insertOrUpdateSettings($requestData)
    {
        $successCount = 0;
        foreach ($requestData as $tab_name => $fields) {
            foreach ($fields as $field_name => $field_value) {
                $existing_setting = $this->getSettings($tab_name, $field_name);

                if (!empty($existing_setting)) {
                    if ($this->updateSetting($tab_name, $field_name, $field_value)) {
                        $successCount++;
                    }
                } else {
                    if ($this->insertSetting($tab_name, $field_name, $field_value)) {
                        $successCount++;
                    }
                }
            }
        }

        return $successCount > 0;
    }
    private function updateSetting($tab_name, $field_name, $field_value)
    {
        $tenant_query = getTenantQuery('learning_tiga_settings');
        $sql = "UPDATE learning_tiga_settings SET field_value = '$field_value' WHERE tab_name = '$tab_name' AND field_name = '$field_name' $tenant_query";
        return sql_query($sql);
    }

    private function insertSetting($tab_name, $field_name, $field_value)
    {
        $sql = "INSERT INTO learning_tiga_settings (tab_name, field_name, field_value) VALUES ('$tab_name', '$field_name', '$field_value')";
        $res = sql_query($sql);
        if($res){
            updateTenantIdAfterInsert('learning_tiga_settings');
        }
        return $res;
    }

    public function isEnabled($field)
    {
        $settings = $this->getSettings("global");
        if (strpos($field, "enable_") === 0) {
            $field = $field;
        } else {
            $field = "enable_" . $field;
        }
        return isset($settings[$field]) && $settings[$field] === true;
    }

    /**
     * Return the configured point rules used by the gamification dashboard.
     *
     * @return array
     */
    public function getPointRules()
    {
        $settings = $this->getSettings();
        $pointSettings = $settings['points'] ?? [];
        $pointsEnabled = ($settings['global']['enable_points'] ?? false) === true;
        $definitions = [
            'login' => ['field' => 'login_points', 'label' => 'Each login'],
            'course_completion' => ['field' => 'course_points', 'label' => 'Each course completion'],
            'certificate' => ['field' => 'certificate_points', 'label' => 'Each certificate'],
            'test_completion' => ['field' => 'test_points', 'label' => 'Each successful test completion'],
            'discussion' => ['field' => 'discussion_points', 'label' => 'Each discussion topic or comment'],
            'competency' => ['field' => 'competence_points', 'label' => is1Gov() ? 'Each skill gained' : 'Each competency attained'],
        ];

        $rules = [];
        foreach ($definitions as $action => $definition) {
            $field = $definition['field'];
            if (!array_key_exists($field, $pointSettings) || !is_numeric($pointSettings[$field])) {
                continue;
            }

            $points = (int)$pointSettings[$field];
            $rules[] = [
                'action' => $action,
                'label' => $definition['label'],
                'points' => $points,
                'enabled' => $pointsEnabled && (($pointSettings['enable_' . $field] ?? false) === true),
                'displayText' => $definition['label'] . ' gives ' . $points . ' points',
            ];
        }

        return $rules;
    }

    /**
     * Return the configured level-up rules used by the gamification dashboard.
     *
     * @return array
     */
    public function getLevelUpRules()
    {
        $settings = $this->getSettings();
        $levelSettings = $settings['levels'] ?? [];
        $levelsEnabled = ($settings['global']['enable_levels'] ?? false) === true;
        $definitions = [
            'points' => [
                'field' => 'point_level',
                'label' => 'Points earned',
                'suffix' => 'points',
            ],
            'completed_courses' => [
                'field' => 'course_level',
                'label' => 'Completed courses',
                'suffix' => 'completed courses',
            ],
            'badges_received' => [
                'field' => 'badge_level',
                'label' => 'Badges received',
                'suffix' => 'badges received',
            ],
        ];

        $rules = [];
        foreach ($definitions as $type => $definition) {
            $field = $definition['field'];
            if (!array_key_exists($field, $levelSettings) || !is_numeric($levelSettings[$field])) {
                continue;
            }

            $threshold = (int)$levelSettings[$field];
            $rules[] = [
                'type' => $type,
                'label' => $definition['label'],
                'threshold' => $threshold,
                'enabled' => $levelsEnabled && (($levelSettings['enable_' . $field] ?? false) === true),
                'displayText' => 'Upgrade level for every ' . $threshold . ' ' . $definition['suffix'],
            ];
        }

        return $rules;
    }

    public function getBadges($badgeid = null, $type = null, $threshold = null)
    {
        $tenant_query = getTenantQuery('learning_tiga_badges');
        // Build the SQL query based on parameters
        $sql = "SELECT id,title,description,type,threshold,default_filename,filename FROM learning_tiga_badges WHERE 1=1 ". $tenant_query;

        if (!empty($badgeid)) {
            $sql .= " AND id = '$badgeid'";
        }
        if (!empty($type)) {
            $sql .= " AND type = '$type'";

            if (!empty($threshold)) {
                $sql .= " AND threshold = '$threshold'";
            }
        }
        $sql .= " ORDER BY id";
        // var_dump($sql);
        $res = sql_query($sql);
        // Fetch the results into an associative array
        $badges = [];
        $badgecount = 0;
        if ($res && $this->db->num_rows($res) > 0) {
            while ($row = $this->db->fetch_assoc($res)) {
                $badges[$badgecount] = $row;
                $badgefilename = $row['filename'];
                $defaultfilename = $row['default_filename'];
                $badgetype = $row['type'];
                $badgefilepath = _folder_plugins_ . "/Tiga/Features/appLms/admin/views/tiga/images/" . $badgetype . "/";
                $badgeuploadpath = "/tiga/badges/" . $badgetype . "/";
                $filename = $badgefilepath . $defaultfilename;
                if (!empty($badgefilename)) {
                    if (file_exists(_files_ . $badgeuploadpath . $badgefilename)) {
                        $filename = _folder_files_ . $badgeuploadpath . $badgefilename;
                    } else {
                        $filename = $badgefilepath . $defaultfilename;
                    }
                }
                $badges[$badgecount]['badgepath'] = Tangerine365\lib\Get::abs_path('') . $filename;
                $badgecount++;
            }
        }
        $new_badges = [];
        if (!empty($badges)) {
            foreach ($badges as $badge) {
                if (!empty($threshold) || !empty($badgeid)) {
                    $new_badges = $badge;
                } else {
                    if (!isset($new_badges[$badge['type']])) {
                        $new_badges[$badge['type']] = [];
                    }
                    $new_badges[$badge['type']][] = $badge;
                }
            }
            $badges = $new_badges;
        }

        return $badges;
    }

    public function updateBadge($data)
    {
        $fields = [];

        if (isset($data['title'])) {
            $fields[] = "title = '" . sanitizeData($data['title']) . "'";
        }
        if (array_key_exists('filename', $data)) {
            $fields[] = "filename = '" . sanitizeData($data['filename']) . "'";
        }
        $tenant_query = getTenantQuery('learning_tiga_badges');
        $query = "UPDATE learning_tiga_badges SET " . implode(',', $fields) . " WHERE id = " . (int)$data['id'] . $tenant_query;
        Events::trigger('core.logger.activitylog', [
            'action' => 'Badge Update',
            'details' => "Badge Info Updated: <br>" .
                "Badge Name: " . $data['title'] . "<br>" .
                "Badge File Name: " . $data['filename'] . "<br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
        ]);
        return sql_query($query);
    }

    public function getBadgeId($badgeType, $threshold)
    {
        $tenant_query = getTenantQuery('learning_tiga_badges');
        $sql = "SELECT id FROM learning_tiga_badges WHERE type = '$badgeType' AND threshold = '$threshold' " . $tenant_query;

        $res = sql_query($sql);
        if ($res && $this->db->num_rows($res) > 0) {
            return $this->db->fetch_assoc($res)['id'];
        }

        return false;
    }

    public function assignUserBadge($userIdst, $badgeType, $threshold, $year_received = null)
    {
        if (empty($userIdst) || empty($badgeType) || empty($threshold)) {
            return false;
        }

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $year_received = $year_received ?? date('Y');
        $badgeId = $this->getBadgeId($badgeType, $threshold);

        if (!$badgeId) {
            return false;
        }
        //check if badge exist
        $existQuery = "SELECT 1 FROM learning_tiga_userbadges WHERE user_idst='$userIdst' AND badge_id='$badgeId' AND year_received='$year_received' ";
        $existRes = sql_query($existQuery);
        if ($existRes && $this->db->num_rows($existRes) > 0) {
            //badge already assigned so ignore
            return true;
        } else {
            $query = "INSERT INTO learning_tiga_userbadges (user_idst, badge_id, year_received) VALUES('$userIdst','$badgeId','$year_received')";
            $res = sql_query($query);
            if ($res) {
                $session->set('badge_notify',['badgeId' => $badgeId, 'userIdst' => $userIdst]);
                $session->save();
                return true;
            } else {
                return false;
            }
        }

        return true;
    }

    public function getUserBadge($userIdst, $year_received = null)
    {
        if (empty($userIdst)) {
            return [];
        }
        $year_received = $year_received ?? date('Y');
        $tenant_query = getTenantQuery('learning_tiga_badges', 'b');
        // Build the SQL query based on parameters
        $sql = "SELECT b.*,
            CASE WHEN ub.user_idst IS NOT NULL THEN 1 ELSE 0 END AS user_has_badge
            FROM learning_tiga_badges b
            LEFT JOIN learning_tiga_userbadges ub ON b.id = ub.badge_id AND ub.user_idst = '$userIdst'
            AND  year_received='$year_received' WHERE 1=1 " . $tenant_query . " ORDER BY id;
        ";

        // var_dump($sql);
        $res = sql_query($sql);
        // var_dump($res);
        // Fetch the results into an associative array
        $badges = [];
        $badgecount = 0;
        $baseBadgePath = _folder_plugins_ . "/Tiga/Features/appLms/admin/views/tiga/images/";
        if ($res && $this->db->num_rows($res) > 0) {
            while ($row = $this->db->fetch_assoc($res)) {
                $badges[$badgecount] = $row;
                $badgeuploadpath = "/tiga/badges/" . $row['type'] . "/";
                $filename = $baseBadgePath . $row['type'] . "/" . $row['default_filename'];
                if (!empty($row['filename']) && file_exists(_files_ . $badgeuploadpath . $row['filename'])) {
                    $filename = _folder_files_ . $badgeuploadpath . $row['filename'];
                }
                $user_has_badge = $row['user_has_badge'] == 1 ? true : false;
                $badges[$badgecount]['badgepath'] = Tangerine365\lib\Get::abs_path('') . $filename;
                $badges[$badgecount]['user_has_badge'] = $user_has_badge;

                $badgecount++;
            }
        }
        $new_badges = [];
        $userBadgeCount = 0;
        if (!empty($badges)) {
            foreach ($badges as $badge) {
                if (!isset($new_badges[$badge['type']])) {
                    $new_badges[$badge['type']] = [];
                }
                $new_badges[$badge['type']][] = $badge;
            }
            $badges = $new_badges;
        }

        return $badges;
    }

    public function getUserBadgeCount($userIdst, $year_received = null)
    {
        if (empty($userIdst)) {
            return 0;
        }
        $year_received = $year_received ?? date('Y');
        $query = "SELECT COUNT(*) as badgeCount FROM learning_tiga_userbadges WHERE user_idst='$userIdst' AND year_received='$year_received' ";
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $badgeCount = $this->db->fetch_assoc($res)['badgeCount'];
            //badge already assigned so ignore
            return (int) $badgeCount;
        }

        return 0;
    }

    public function getUsersGamificationSummary(array $userIdsts, $year_received = null)
    {
        $userIdsts = array_values(array_filter(array_unique(array_map('intval', $userIdsts))));
        if (!$userIdsts) {
            return [];
        }

        $year_received = (int)($year_received ?? date('Y'));
        $query = 'SELECT cu.idst, COALESCE(tl.user_level, 1) AS user_level, COUNT(DISTINCT tub.id) AS badge_count'
            . ' FROM core_user cu'
            . ' LEFT JOIN learning_tiga_levels tl ON tl.user_idst=cu.idst AND tl.year_received=' . $year_received
            . ' LEFT JOIN learning_tiga_userbadges tub ON tub.user_idst=cu.idst AND tub.year_received=' . $year_received
            . ' WHERE cu.idst IN (' . implode(',', $userIdsts) . ')'
            . ' GROUP BY cu.idst, COALESCE(tl.user_level, 1)';
        $res = sql_query($query);
        $summary = [];
        while ($res && ($row = $this->db->fetch_assoc($res))) {
            $summary[(int)$row['idst']] = [
                'level' => (int)$row['user_level'],
                'badgeCount' => (int)$row['badge_count'],
            ];
        }

        return $summary;
    }

    public function userHasBadge($userId, $badgeId)
    {
        $sql = "SELECT id FROM learning_tiga_userbadges WHERE user_idst = $userId AND badge_id = $badgeId";
        $res = sql_query($sql);

        return $res && $this->db->num_rows($res) > 0;
    }

    public function getPoints($user_idst = null, $year_received = null)
    {
        $year_received = $year_received ?? date('Y');
        // Build the SQL query based on parameters
        $query = "SELECT * FROM learning_tiga_points WHERE year_received='$year_received' ";
        if (!empty($user_idst)) {
            $query .= " AND user_idst = '$user_idst'";
        }

        $res = sql_query($query);
        // Fetch the results into an associative array
        $userPointRecord = [];
        if ($res && $this->db->num_rows($res) > 0) {
            while ($row = $this->db->fetch_assoc($res)) {
                $userIdst = $row['user_idst'];

                if (!empty($user_idst)) {
                    $userPointRecord = $row;
                } else {
                    if (!isset($userPointRecord[$userIdst])) {
                        $userPointRecord[$userIdst] = [];
                    }
                    $userPointRecord[$userIdst] = $row;
                }
            }
        }

        return $userPointRecord;
    }
    public function setPoint($userData)
    {
        if (empty($userData) || empty($userData['type']) || empty($userData['user_idst'])) {
            return false;
        }

        $pointsConfig = $this->getSettings('points');

        $pointsEnabled = $this->getSettings('global', 'enable_points') ?? false;

        $pointType = $userData['type'];
        $userIdst = $userData['user_idst'];
        $year_received = $userData['year'] ?? date('Y');

        $pointTypeName = $pointType . '_points';
        $pointTypeCountName = $pointType . '_counts';
        $points = (isset($userData['points']) && (int)$userData['points'] > 0) ? (int)$userData['points'] : (isset($pointsConfig[$pointTypeName]) ? (int)$pointsConfig[$pointTypeName] : 0);
        $pointTypeEnabled = ($pointType == 'other') || ($pointsConfig['enable_' . $pointTypeName] ?? false);
        $userPointRecord = $this->getPoints($userIdst);

        $pointTypeCounts = 1;

        $pointQuery = "";
        $updateQuery = "";
        $insQueryFld = "";
        $insQueryVal = "";

        if ($pointType != 'login' && $pointType != 'other') {
            $columnName = 'last_' . $pointType . '_id';
            $columnValue = $userData[$columnName] ?? '';
            if (!empty($columnValue)) {
                $updateQuery = ", $columnName = '$columnValue' ";
                $insQueryFld = ", $columnName";
                $insQueryVal = ", '$columnValue' ";
            }
        }

        if ($pointsEnabled && $pointTypeEnabled) {
            $pointQuery = "INSERT INTO learning_tiga_points (user_idst, $pointTypeName, $pointTypeCountName, year_received $insQueryFld) VALUES ('$userIdst', '$points', '$pointTypeCounts', '$year_received' $insQueryVal)";

            if (!empty($userPointRecord)) {
                $pointQuery = "UPDATE learning_tiga_points
                    SET $pointTypeName = COALESCE($pointTypeName, 0) + $points,
                    $pointTypeCountName = COALESCE($pointTypeCountName, 0) + 1 $updateQuery
                    WHERE user_idst = '$userIdst' AND year_received = '$year_received'";
            }

            // Execute the query
            $res = sql_query($pointQuery);
            return $res ?? false;
        }

        return false;
    }
    public function getTotalUserPoints($userIdst = null, $year_received = null)
    {
        if (empty($userIdst)) {
            return 0;
        }
        $year_received = $year_received ?? date('Y');
        $totalUserPoints = 0;
        // Build the SQL query based on parameters
        $query = "SELECT (
            COALESCE(login_points, 0) +
            COALESCE(course_points, 0) +
            COALESCE(certificate_points, 0) +
            COALESCE(test_points, 0) +
            COALESCE(discussion_points, 0) +
            COALESCE(competence_points, 0) +
            COALESCE(other_points, 0)
            ) AS totalUserPoints FROM learning_tiga_points WHERE year_received='$year_received' AND user_idst = '$userIdst'";

        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $row = $this->db->fetch_assoc($res);
            $totalUserPoints = $row['totalUserPoints'];
        }

        return (int) $totalUserPoints;
    }

    public function getUserLevel($userIdst = null, $year_received = null)
    {
        if (empty($userIdst)) {
            return [];
        }
        $year_received = $year_received ?? date('Y');
        // Build the SQL query based on parameters
        $query = "SELECT id, user_idst, COALESCE(user_level,1) as user_level, prev_points, prev_badgecount, prev_coursecount, year_received, created_at, updated_at  FROM learning_tiga_levels WHERE user_idst = '$userIdst' AND year_received='$year_received'";

        $res = sql_query($query);
        $userLevel = [];
        if ($res && $this->db->num_rows($res) > 0) {
            $userLevel = $this->db->fetch_assoc($res);
        }

        return $userLevel;
    }

    public function handleUserLevelUpgrade($userIdst, $year_received)
    {
        $totalUserPoints = $this->getTotalUserPoints($userIdst, $year_received);
        $badgeCount = $this->getUserBadgeCount($userIdst, $year_received);
        $userPointRecord = $this->getPoints($userIdst);
        $courseCount = $userPointRecord['course_counts'];


        $levelConfig = $this->getSettings('levels');

        $userLevelRec = $this->getUserLevel($userIdst, $year_received);
        $prev_points = $userLevelRec['prev_points'] ?? 0;
        $prev_badgecount = $userLevelRec['prev_badgecount'] ?? 0;
        $prev_coursecount = $userLevelRec['prev_coursecount'] ?? 0;

        $upgrades = [
            'points' => [
                'enabled' => $levelConfig['enable_point_level'],
                'current' => $totalUserPoints,
                'previous' => $prev_points,
                'threshold' => $levelConfig['point_level'],
                'data' => ['userIdst' => $userIdst, 'prev_points' => $totalUserPoints, 'year_received' => $year_received]
            ],
            'badges' => [
                'enabled' => $levelConfig['enable_badge_level'],
                'current' => $badgeCount,
                'previous' => $prev_badgecount,
                'threshold' => $levelConfig['badge_level'],
                'data' => ['userIdst' => $userIdst, 'prev_badgecount' => $badgeCount, 'year_received' => $year_received]
            ],
            'courses' => [
                'enabled' => $levelConfig['enable_course_level'],
                'current' => $courseCount,
                'previous' => $prev_coursecount,
                'threshold' => $levelConfig['course_level'],
                'data' => ['userIdst' => $userIdst, 'prev_coursecount' => $courseCount, 'year_received' => $year_received]
            ]
        ];

        $results = [];
        foreach ($upgrades as $key => $upgrade) {
            if ($upgrade['enabled'] && ($upgrade['current'] > $upgrade['previous']) && ($upgrade['current'] >= $upgrade['threshold'])) {
                $newLevel = (int)(($upgrade['current'] - $upgrade['previous']) / $upgrade['threshold']);
                $upgrade['data']['newLevel'] = $newLevel;
                $results[] = $this->upgradeLevel($upgrade['data']);
            }
        }

        return in_array(true, $results, true);
    }

    public function upgradeLevel($requestData)
    {
        // echo "<pre>";var_dump($requestData);echo "</pre>";
        $userIdst = $requestData['userIdst'] ?? '';
        $newlevel = $requestData['newLevel'] ?? 1;
        $year_received = $requestData['year_received'] ?? date('Y');

        $prev_points = $requestData['prev_points'] ?? '';
        $prev_badgecount = $requestData['prev_badgecount'] ?? '';
        $prev_coursecount = $requestData['prev_coursecount'] ?? '';

        if (empty($userIdst)) {
            return false;
        }

        $curUserLevel = $this->getUserLevel($userIdst)['user_level'] ?? 1;
        $newUserLevel = $curUserLevel + $newlevel;
        if ($curUserLevel == $newUserLevel) {
            return true;
        }

        $updateQuery = '';
        $insertQuery1 = '';
        $insertQuery2 = '';
        if (!empty($prev_points)) {
            $updateQuery .= ", prev_points = '$prev_points' ";
            $insertQuery1 .= " , prev_points ";
            $insertQuery2 .= " , '$prev_points' ";
        }
        if (!empty($prev_badgecount)) {
            $updateQuery .= ", prev_badgecount = '$prev_badgecount' ";
            $insertQuery1 .= " , prev_badgecount ";
            $insertQuery2 .= " , '$prev_badgecount' ";
        }
        if (!empty($prev_coursecount)) {
            $updateQuery .= ", prev_coursecount = '$prev_coursecount' ";
            $insertQuery1 .= " , prev_coursecount ";
            $insertQuery2 .= " , '$prev_coursecount' ";
        }

        $checkQuery = "SELECT 1 FROM learning_tiga_levels WHERE user_idst = '$userIdst' AND year_received = '$year_received'";
        $checkRes = sql_query($checkQuery);
        if ($checkRes && $this->db->num_rows($checkRes) > 0) {
            $query = "UPDATE learning_tiga_levels SET user_level = '$newUserLevel' $updateQuery
            WHERE user_idst = '$userIdst' AND year_received = '$year_received'";
        } else {
            $query = "INSERT INTO learning_tiga_levels (user_idst, user_level, year_received $insertQuery1) VALUES ('$userIdst', '$newUserLevel', '$year_received' $insertQuery2)";
        }

        $res = sql_query($query);

        return $res ? true : false;
    }

    public function upgradeUserLevel($userIdst, $year_received = null)
    {
        if (empty($userIdst)) {
            return false;
        }
        $year_received = $year_received ?? date('Y');

        $levelEnabled = $this->getSettings('global', 'enable_levels') ?? false;

        if (!$levelEnabled) {
            return false;
        }

        $result = $this->handleUserLevelUpgrade($userIdst, $year_received);

        return $result;
    }

    public function getPointLeadersBoard($currentUserIdst)
    {
        $currentYear = (int)date('Y');

        $output = [
            'leaders' => [],
            'current_user' => null
        ];

        $pointsCalculation = "(COALESCE(tp.login_points, 0) +
                       COALESCE(tp.course_points, 0) +
                       COALESCE(tp.certificate_points, 0) +
                       COALESCE(tp.test_points, 0) +
                       COALESCE(tp.discussion_points, 0) +
                       COALESCE(tp.competence_points, 0) +
                       COALESCE(tp.other_points, 0))";
        $tenant_query = getTenantQuery("core_user", 'cu');
        // Fetch Top 10
        $queryTop10 = "SELECT cu.idst, cu.userid, COALESCE(cu.avatar, '') AS avatar,
                  CONCAT(cu.firstname, ' ', cu.lastname) AS fullname,
                  $pointsCalculation AS userpoints
              FROM core_user cu
              JOIN learning_tiga_points tp ON cu.idst=tp.user_idst
              WHERE tp.year_received = '$currentYear'
                AND cu.userid != ''
                AND cu.userid NOT IN('/Anonymous') $tenant_query
              ORDER BY userpoints DESC
              " . sql_get_limit(10, 0, true);

        $res = sql_query($queryTop10);

        if ($res && $this->db->num_rows($res) > 0) {
            $position = 1;
            $rowNumber = 0;
            $prevPoints = null;

            while ($row = $this->db->fetch_assoc($res)) {
                ++$rowNumber;
                $userid = $this->acl_man->relativeId($row['userid']);
                if ($prevPoints === null || (int)$row['userpoints'] !== (int)$prevPoints) {
                    $position = $rowNumber;
                }
                $output['leaders'][$row['idst']] = [
                    'useridst' => $row['idst'],
                    'fullname' => $row['fullname'],
                    'userpoints' => $row['userpoints'],
                    'userimage' => getUserProfilePicture($row['idst']),
                    'position' => $position,
                ];
                $prevPoints = $row['userpoints'];
            }
        }

        // Fetch current user's rank
        $queryCurrent = "SELECT user_rank, idst, userid, avatar, fullname, userpoints FROM (
            SELECT cu.idst, cu.userid, COALESCE(cu.avatar, '') AS avatar,
                   CONCAT(cu.firstname, ' ', cu.lastname) AS fullname,
                   $pointsCalculation AS userpoints,
           RANK() OVER (ORDER BY $pointsCalculation DESC) AS user_rank
            FROM core_user cu
            JOIN learning_tiga_points tp ON cu.idst=tp.user_idst
            WHERE tp.year_received = '$currentYear'
              AND cu.userid != ''
              AND cu.userid NOT IN('/Anonymous') $tenant_query
          ) AS ranked
          WHERE ranked.idst = " . (int)$currentUserIdst . ' ' . sql_get_limit(1, 0, true);


        $resCurrent = sql_query($queryCurrent);

        if ($resCurrent && $row = $this->db->fetch_assoc($resCurrent)) {
            $userid = $this->acl_man->relativeId($row['userid']);
            $output['current_user'] = [
                'useridst' => $row['idst'],
                'fullname' => $row['fullname'],
                'userpoints' => $row['userpoints'],
                'userimage' => getUserProfilePicture($row['idst']),
                'position' => $row['user_rank'],
            ];
        }

        return $output;
    }


    public function getLevelLeadersBoard()
    {
        $currentYear = (int)date('Y');

        $output = [];
        $tenant_query = getTenantQuery("core_user", 'cu');
        $query = "SELECT cu.idst,cu.userid,COALESCE(cu.avatar,'') AS avatar, CONCAT(cu.firstname, ' ',cu.lastname) AS fullname,
                COALESCE(tl.user_level,1) as userlevel
                FROM core_user cu
                LEFT JOIN learning_tiga_levels tl ON cu.idst=tl.user_idst
                WHERE tl.year_received = '$currentYear'
                AND cu.userid !=''
                AND cu.userid NOT IN('/Anonymous') $tenant_query
                ORDER BY userlevel DESC
                " . sql_get_limit(10, 0, true);


        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $position = 1;
            $prevLevel = null;
            while ($row = $this->db->fetch_assoc($res)) {
                $userid = $this->acl_man->relativeId($row['userid']);
                $output[$row['idst']] = [
                    'useridst' => $row['idst'],
                    'fullname' => $row['fullname'],
                    'userlevel' => $row['userlevel'],
                    'userimage' => getUserProfilePicture($row['idst']),
                    'position' => $row['userlevel'] !== $prevLevel ? $position++ : $position,
                ];
                $prevLevel = $row['userlevel'];
            }
        }
        return $output;
    }

    public function getBadgeLeadersBoard()
    {
        $currentYear = (int)date('Y');
        $tenant_query = getTenantQuery("core_user", 'cu');
        $output = [];
        $query = "SELECT cu.idst, cu.userid, COALESCE(cu.avatar,'') AS avatar, CONCAT(cu.firstname, ' ', cu.lastname) AS fullname,
                (SELECT COUNT(tub.badge_id) FROM learning_tiga_userbadges tub WHERE tub.year_received = '$currentYear' AND tub.user_idst = cu.idst) AS total_badges
                FROM core_user cu WHERE cu.userid != '' AND cu.userid NOT IN ('/Anonymous')  $tenant_query
                AND (SELECT COUNT(tub.badge_id) FROM learning_tiga_userbadges tub WHERE tub.user_idst = cu.idst) > 0
                ORDER BY total_badges DESC " . sql_get_limit(10, 0, true);

        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $position = 1;
            $prevBadgeCount = null;

            while ($row = $this->db->fetch_assoc($res)) {
                $userid = $this->acl_man->relativeId($row['userid']);
                $output[$row['idst']] = [
                    'useridst' => $row['idst'],
                    'fullname' => $row['fullname'],
                    'userbadgecount' => $row['total_badges'],
                    'userimage' => getUserProfilePicture($row['idst']),
                    'position' => $row['total_badges'] !== $prevBadgeCount ? $position++ : $position,
                ];
                $prevBadgeCount = $row['total_badges'];
            }
        }

        return $output;
    }

    public function getNumberOrdinal($number)
    {
        if ($number === 0 || $number == '') {
            return $number;
        }
        $b = $number % 10;
        $output = ((int) ($number % 100 / 10) === 1) ? 'th' : (($b === 1) ? 'st' : (($b === 2) ? 'nd' : (($b === 3) ? 'rd' : 'th')));
        return $number . $output;
    }

    public function getUsersList()
    {
        $query = "SELECT idst, CONCAT(firstname, ' ', lastname) AS fullname FROM core_user WHERE userid NOT IN ('/Anonymous') AND userid !='' ORDER BY firstname, lastname, idst";
        $rs = sql_query($query);
        $users_info = [];
        if (sql_num_rows($rs) > 0) {
            while ($info = sql_fetch_assoc($rs)) {
                $users_info[] = $info;
            }
        }

        return $users_info;
    }

    public function getUserCompletedCourseCount($userIdst)
    {
        if (empty($userIdst)) {
            return 0;
        }

        $query = "SELECT COUNT(*) as completed_courses FROM learning_courseuser WHERE idUser = '$userIdst' AND status = 2";
        $res = sql_query($query);

        if ($res && $this->db->num_rows($res) > 0) {
            $row = $this->db->fetch_assoc($res);
            return $row['completed_courses'];
        }

        return 0;
    }

    public function getUserCertificatesCount($userIdst)
    {
        if (empty($userIdst)) {
            return 0;
        }

        //query to get total user assigned certificates
        $query = "SELECT useridst, SUM(total_certificates) AS total_certificates FROM (SELECT id_user AS useridst, COUNT(*) AS total_certificates FROM learning_certificate_assign GROUP BY id_user UNION ALL SELECT idUser AS useridst, COUNT(*) AS total_certificates FROM learning_aggregated_cert_assign GROUP BY idUser) AS combined_certificates WHERE useridst = '$userIdst' GROUP BY useridst";

        $res = sql_query($query);

        if ($res && $this->db->num_rows($res) > 0) {
            $row = $this->db->fetch_assoc($res);
            return $row['total_certificates'];
        }

        return 0;
    }

    public function getCourseList()
    {
        $query = "SELECT idCourse,code, CONCAT(name, ' - [', code,']') AS course_title FROM %lms_course WHERE course_type <> 'assessment' ORDER BY name";
        $rs = sql_query($query);
        $course_info = [];
        if (sql_num_rows($rs) > 0) {
            while ($info = sql_fetch_assoc($rs)) {
                $course_info[] = $info;
            }
        }

        return $course_info;
    }

    public function savenotification($requestData)
    {
        $id = $requestData['id'];
        $title = $requestData['title'];
        $event = $requestData['event'];
        $recipent_type = $requestData['recipent_type'];
        $recipents = (isset($requestData['recipents']) && is_array($requestData['recipents'])) ? implode("¦", $requestData['recipents']) : '';
        $course_filter = (isset($requestData['course_filter']) && is_array($requestData['course_filter'])) ? implode("¦", $requestData['course_filter']) : '';
        $start_date = $requestData['start_date'] ?? '';
        $end_date = $requestData['end_date'] ?? '';
        $body = $this->db->real_escape_string($requestData['body']) ?? '';
        $status = $requestData['status'] ?? '0';
        $allow_comment = $requestData['allow_comment'] ?? '0';

        $start_date = empty($start_date) ? 'null' : "'" . substr(\Format::dateDb($start_date, 'date'), 0, 10) . "'";
        $end_date = empty($end_date) ? 'null' : "'" . substr(\Format::dateDb($end_date, 'date'), 0, 10) . "'";

        $query = "";
        if (!empty($id)) {
            $query = "UPDATE learning_tiga_notification SET
                title='$title',
                event='$event',
                recipient_type='$recipent_type',
                recipients='$recipents',
                course_filter='$course_filter',
                start_date=$start_date,
                end_date=$end_date,
                body='$body',
                " . sql_format_column('status') . "='$status',
                allow_comment='$allow_comment'
                WHERE id='$id'
            ";
        } else {
            $query = "INSERT INTO learning_tiga_notification (title,event,recipient_type,recipients,course_filter,start_date,end_date,body," . sql_format_column('status') . ",allow_comment)
            VALUES('$title','$event','$recipent_type','$recipents','$course_filter',$start_date,$end_date,'$body','$status','$allow_comment')";
        }

        return sql_query($query);
    }

    public function getnotifications($id = null)
    {
        $query = "SELECT * FROM learning_tiga_notification ";
        if (!empty($id)) {
            $query .= " WHERE id='$id' ";
        }

        $res = sql_query($query);
        $notifydata = [];
        if ($res && $this->db->num_rows($res) > 0) {
            while ($row = $this->db->fetch_assoc($res)) {
                $row['start_date'] = ($row['start_date'] == null || $row['start_date'] == '1900-01-01 00:00:00.000') ? '' : $row['start_date'];
                $row['end_date'] = ($row['end_date'] == null || $row['end_date'] == '1900-01-01 00:00:00.000') ? '' : $row['end_date'];
                if (!empty($id)) {
                    $notifydata = $row;
                } else {
                    $notifydata[] = $row;
                }
            }
        }

        return $notifydata;
    }

    public function deleteNotification($id)
    {
        if (empty($id)) {
            return false;
        }

        $query = "DELETE FROM learning_tiga_notification WHERE id='$id'";

        return sql_query($query);
    }

    public function clonePoll($poll_id, $created_by){
        $polldata = $this->getPoll($poll_id, true);
        $res = false;
        if(!$polldata){
            return false;
        }
        $options = [];
        if (!empty($polldata['options'])) {
            foreach ($polldata['options'] as  $option) {
                $options[] = $option['option_text'];
            }
        }
        $save_poll = $this->savepoll(null, $polldata['question'], $polldata['startdate'], $polldata['enddate'],$polldata['status'], $options,$created_by);
        if($save_poll){
            $this->triggerEvent("Poll Clone", $poll_id, $polldata['question']);
            return true;
        }else{
            return false;
        }
    }

    public function triggerEvent($operation, $id, $title){
        Events::trigger('core.logger.activitylog', [
            'action' => "$operation",
            'details' => "$operation: <br>" .
                "ID: $id: <br>" .
                "Title: $title <br>",
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
        ]);

    }

    public function getItemText($id, $type){
        $config = [
            'quiz' => [
                'table' => 'learning_tiga_quiz',
                'column' => 'title'
            ],
            'poll' => [
                'table' => 'learning_tiga_poll',
                'column' => 'question'
            ]
        ];

        $table  = $config[$type]['table'];
        $column = $config[$type]['column'];

        $id = intval($id);

        $query = "SELECT {$column} FROM {$table} WHERE id = {$id}";
        $res = $this->db->query($query);

        return $this->db->fetch_assoc($res);
    }


    public function savepoll($id, $question, $startdate, $enddate, $status, $option_texts, $created_by)
    {
        $res = false;
        try {
            $question = sanitizeData($question);
            $this->db->start_transaction();

            if ($id) {
                // Update existing poll
                $query = "UPDATE learning_tiga_poll SET question = '$question', startdate = '$startdate', enddate = '$enddate', status = $status, updated_at = GETDATE() WHERE id = $id";
                $stmt = sql_query($query);
            } else {
                // Insert new poll
                $query = "INSERT INTO learning_tiga_poll (question, startdate, enddate, status, created_by, created_at, updated_at) VALUES ('$question', '$startdate', '$enddate', $status, '$created_by', GETDATE(), GETDATE())";
                $stmt = sql_query($query);
                $id = $this->db->insert_id();
                if ($stmt && $id) {
                    updateTenantIdAfterInsert('learning_tiga_poll', $id);
                }
            }

            if ($stmt && $id) {
                // Delete existing options if updating
                if ($id) {
                    $query = "DELETE FROM learning_tiga_polloptions WHERE poll_id = $id";
                    $stmt2 = sql_query($query);
                }
                // Insert new options
                foreach ($option_texts as $option_text) {
                    if (!empty($option_text)) {
                        $query = "INSERT INTO learning_tiga_polloptions (poll_id, option_text, created_at, updated_at) VALUES ($id, '$option_text', GETDATE(), GETDATE())";
                        $stmt2 = sql_query($query);

                        // If any option insertion fails, roll back
                        if (!$stmt2) {
                            throw new Exception('Failed to insert poll option');
                        }
                    }
                }

                $this->db->commit();
                $res = true;
            } else {
                throw new Exception('Failed to insert/update poll');
            }
        } catch (Exception $e) {
            $this->db->rollback();
            $res = false;
        }

        return $res;
    }

    public function getPoll($pollId = null, $includeOptions = false, $limit = null, $filterParam = [])
    {
        $polls = [];
        try {
            $tenant_query = getTenantQuery("learning_tiga_poll");
            // Extract orderBy and direction from filterParam, with defaults
            $orderBy = isset($filterParam['orderBy']) ? $filterParam['orderBy'] : 'created_at';
            $direction = isset($filterParam['direction']) ? strtoupper($filterParam['direction']) : 'DESC';

            // Validate the direction parameter to ensure it's either ASC or DESC
            if (strtoupper($direction) !== 'ASC' && strtoupper($direction) !== 'DESC') {
                $direction = 'DESC'; // Default to ASC if invalid direction
            }

            // Base query
            if ($pollId) {
                $query = "SELECT * FROM learning_tiga_poll WHERE id = $pollId";
            } else {
                $query = "SELECT ";
                if ($limit !== null) {
                    $query .= "TOP $limit ";
                }
                $query .= "* FROM learning_tiga_poll";

                // Build dynamic filter conditions
                $conditions = [];
                if (!empty($filterParam)) {
                    // Handle filtering by status (can be an array)
                    if (isset($filterParam['status'])) {
                        if (is_array($filterParam['status'])) {
                            $statusList = implode(',', array_map('intval', $filterParam['status']));
                            $conditions[] = "status IN ($statusList)";
                        } else {
                            $conditions[] = "status = " . intval($filterParam['status']);
                        }
                    }

                    // Handle filtering by created_by
                    if (isset($filterParam['created_by'])) {
                        $conditions[] = "created_by = " . intval($filterParam['created_by']);
                    }

                    // Handle filtering by date range or specific dates
                    if (isset($filterParam['startdate'])) {
                        $conditions[] = "startdate >= '" . $filterParam['startdate'] . "'";
                    }
                    if (isset($filterParam['enddate'])) {
                        $conditions[] = "enddate <= '" . $filterParam['enddate'] . "'";
                    }
                    if (isset($filterParam['created_at'])) {
                        $conditions[] = "created_at = '" . $filterParam['created_at'] . "'";
                    }
                }

                // Append conditions to the query
                if (!empty($conditions)) {
                    $query .= " WHERE " . implode(' AND ', $conditions) . $tenant_query;
                } else {
                    $query .= " WHERE 1=1 " . $tenant_query;
                }

                // Order by the specified column and direction
                $query .= " ORDER BY " . $orderBy . " " . $direction;
            }

            // Execute query
            $res = sql_query($query);

            if ($res && $this->db->num_rows($res) > 0) {
                while ($poll = $this->db->fetch_assoc($res)) {
                    // Format startdate and enddate
                    $poll['startdate_formatted'] = $poll['startdate'] ? (new DateTime($poll['startdate']))->format('F j, Y g:i A') : null;
                    $poll['enddate_formatted'] = $poll['enddate'] ? (new DateTime($poll['enddate']))->format('F j, Y g:i A') : null;

                    // Get user details
                    $user = $this->acl_man->getUser($poll['created_by'], null);
                    $poll['created_by_user'] = $this->acl_man->relativeId($user['userid']);

                    if ($includeOptions) {
                        $pollId = $poll['id'];
                        $query = "SELECT * FROM learning_tiga_polloptions WHERE poll_id = $pollId";
                        $optres = sql_query($query);
                        if ($optres && $this->db->num_rows($optres) > 0) {
                            $options = [];
                            $optionsCount = 0;
                            while ($row = $this->db->fetch_assoc($optres)) {
                                $options[] = $row;
                                $optionsCount++;
                            }
                            $poll['options'] = $options;
                            $poll['optionsCount'] = $optionsCount;
                        } else {
                            $poll['options'] = [];
                        }
                    }

                    $polls[] = $poll;
                }
            }
        } catch (Exception $e) {
            error_log("Failed to fetch poll(s): " . $e->getMessage());
            $polls = [];
        }

        return $pollId ? ($polls ? $polls[0] : []) : $polls;
    }

    public function deletePoll($pollId)
    {
        $res = false;
        try {
            $tenant_query = getTenantQuery("learning_tiga_poll");
            $this->db->start_transaction();

            // Delete votes associated with the poll
            $query = "DELETE FROM learning_tiga_pollvotes WHERE poll_id = $pollId";
            $stmt1 = sql_query($query);

            // Delete options associated with the poll
            $query = "DELETE FROM learning_tiga_polloptions WHERE poll_id = $pollId";
            $stmt2 = sql_query($query);

            // Delete the poll itself
            $query = "DELETE FROM learning_tiga_poll WHERE id = $pollId" . $tenant_query;
            $stmt3 = sql_query($query);

            $this->db->commit();

            if ($stmt3) {
                $res = true;
            }
        } catch (Exception $e) {
            $this->db->rollBack();
            $res = false;
        }

        return $res;
    }


    public function resetPollVotes($pollId)
    {
        $res = false;
        try {
            // Delete all votes associated with the poll
            $query = "DELETE FROM learning_tiga_pollvotes WHERE poll_id = $pollId";
            $res = sql_query($query);
            if ($res) {
                $res = true;
            }
        } catch (Exception $e) {
            $res = false;
        }

        return $res;
    }

    public function saveVote($userId, $pollId, $optionId)
    {
        $res = false;
        try {
            $this->db->start_transaction();

            $stmt = false;
            if (!empty($userId)) {
                // Check if the user has already voted for the poll
                $query = "SELECT * FROM learning_tiga_pollvotes WHERE user_id = $userId AND poll_id = $pollId";
                $stmt = sql_query($query);
            }

            if ($stmt && $this->db->num_rows($stmt) > 0) {
                // User has already voted
                throw new Exception('User has already voted for this poll');
            } else {
                // Insert new vote
                $query = "INSERT INTO learning_tiga_pollvotes (user_id, poll_id, option_id, created_at, updated_at) VALUES ($userId, $pollId, $optionId, GETDATE(), GETDATE())";
                $stmt = sql_query($query);

                if ($stmt) {
                    $this->db->commit();
                    $res = true;
                } else {
                    throw new Exception('Failed to insert vote');
                }
            }
        } catch (Exception $e) {
            $this->db->rollback();
            $res = false;
        }

        return $res;
    }

    public function getPollVotes($pollId)
    {
        $votes = [];
        try {
            // Fetch poll details
            $query = "SELECT * FROM learning_tiga_poll WHERE id = $pollId";
            $res = sql_query($query);

            if ($res && $this->db->num_rows($res) > 0) {
                $poll = $this->db->fetch_assoc($res);

                // Format startdate and enddate
                $poll['startdate_formatted'] = $poll['startdate'] ? (new DateTime($poll['startdate']))->format('F j, Y g:i A') : null;
                $poll['enddate_formatted'] = $poll['enddate'] ? (new DateTime($poll['enddate']))->format('F j, Y g:i A') : null;

                // Get user details
                $user = $this->acl_man->getUser($poll['created_by'], null);
                $poll['created_by_user'] = $this->acl_man->relativeId($user['userid']);

                // Fetch total votes for the poll
                $query = "SELECT COUNT(id) as total_votes FROM learning_tiga_pollvotes WHERE poll_id = $pollId";
                $totalVotesRes = sql_query($query);
                $totalVotesRow = $this->db->fetch_assoc($totalVotesRes);
                $totalVotes = $totalVotesRow['total_votes'];

                // Fetch poll options with vote counts
                $query = "SELECT opt.id as option_id, opt.option_text, COUNT(vote.id) as vote_count FROM learning_tiga_polloptions opt LEFT JOIN learning_tiga_pollvotes vote ON opt.id = vote.option_id WHERE opt.poll_id = $pollId GROUP BY opt.id, opt.option_text";

                $optres = sql_query($query);
                if ($optres && $this->db->num_rows($optres) > 0) {
                    $options = [];
                    while ($row = $this->db->fetch_assoc($optres)) {
                        $voteCount = $row['vote_count'];
                        $votePercentage = $totalVotes > 0 ? ($voteCount / $totalVotes) * 100 : 0;
                        $row['vote_percentage'] = (int)$votePercentage;
                        $options[] = $row;
                    }
                    $poll['options'] = $options;
                } else {
                    $poll['options'] = [];
                }

                $votes = $poll;
            }
        } catch (Exception $e) {
            $votes = [];
        }

        return $votes;
    }

    public function getPollVotesWithChart($pollId)
    {
        $result = [
            'polldata' => [],
            'chartdata' => [
                'data' => [],
                'labels' => [],
                'colors' => []
            ]
        ];

        $usedColors = [];

        try {
            // Fetch poll details
            $query = "SELECT * FROM learning_tiga_poll WHERE id = $pollId";
            $res = sql_query($query);

            if ($res && $this->db->num_rows($res) > 0) {
                $poll = $this->db->fetch_assoc($res);

                // Format startdate and enddate
                $poll['startdate_formatted'] = $poll['startdate'] ? (new DateTime($poll['startdate']))->format('F j, Y g:i A') : null;
                $poll['enddate_formatted'] = $poll['enddate'] ? (new DateTime($poll['enddate']))->format('F j, Y g:i A') : null;

                // Get user details
                $user = $this->acl_man->getUser($poll['created_by'], null);
                $poll['created_by_user'] = $this->acl_man->relativeId($user['userid']);

                // Fetch total votes for the poll
                $query = "SELECT COUNT(vote.id) as total_votes FROM learning_tiga_pollvotes vote WHERE vote.poll_id = $pollId";
                $totalVotesRes = sql_query($query);
                $totalVotesRow = $this->db->fetch_assoc($totalVotesRes);
                $totalVotes = $totalVotesRow['total_votes'];

                // Fetch poll options with vote counts
                $query = "
                    SELECT
                        opt.id as option_id,
                        opt.option_text,
                        COUNT(vote.id) as vote_count
                    FROM learning_tiga_polloptions opt
                    LEFT JOIN learning_tiga_pollvotes vote ON opt.id = vote.option_id
                    WHERE opt.poll_id = $pollId
                    GROUP BY opt.id, opt.option_text
                ";
                $optres = sql_query($query);

                if ($optres && $this->db->num_rows($optres) > 0) {
                    $options = [];
                    while ($row = $this->db->fetch_assoc($optres)) {
                        $voteCount = $row['vote_count'];
                        $votePercentage = $totalVotes > 0 ? ($voteCount / $totalVotes) * 100 : 0;
                        $row['vote_percentage'] = (int)$votePercentage;

                        // Prepare chart data
                        $color = $this->generateUniqueColor($usedColors);
                        $result['chartdata']['data'][] = $voteCount;
                        $result['chartdata']['labels'][] = $row['option_text'];
                        $result['chartdata']['colors'][] = '#' . $color;

                        $options[] = $row;
                    }
                    $poll['options'] = $options;
                } else {
                    $poll['options'] = [];
                }

                $result['polldata'] = $poll;
            }
        } catch (Exception $e) {
            $result = [
                'polldata' => [],
                'chartdata' => [
                    'data' => [],
                    'labels' => [],
                    'colors' => []
                ]
            ];
        }

        return $result;
    }

    private function generateUniqueColor(&$usedColors)
    {
        do {
            $color = sprintf('%06X', mt_rand(0, 0xFFFFFF));
        } while (in_array($color, $usedColors) || $color === '000000' || $color === 'FFFFFF');

        $usedColors[] = $color;
        return $color;
    }

    public function translatePollStatus($status, $asLabel = false)
    {
        $statusMap = [
            0 => 'Pending',
            1 => 'In-Progress',
            2 => 'Completed',
            3 => 'Draft',
        ];

        $statusText = $statusMap[$status] ?? 'unknown';

        if ($asLabel) {
            $labelMap = [
                0 => 'label-warning',
                1 => 'label-primary',
                2 => 'label-success',
            ];
            $labelClass = $labelMap[$status] ?? 'label-default';
            return '<label class="label ' . $labelClass . '">' . ucwords($statusText) . '</label>';
        }

        return $statusText;
    }
    public function translateQuizStatus($status, $asLabel = false)
    {
        $statusMap = [
            0 => 'In-Progress',
            1 => 'Completed',
        ];

        $statusText = $statusMap[$status] ?? 'unknown';

        if ($asLabel) {
            $labelMap = [
                0 => 'label-warning',
                1 => 'label-success',
            ];
            $labelClass = $labelMap[$status] ?? 'label-default';
            return '<label class="label ' . $labelClass . '">' . ucwords($statusText) . '</label>';
        }

        return $statusText;
    }

    public function getPollToRender($userId)
    {
        if (empty($userId)) {
            return [];
        }
        $query = "SELECT TOP 1 id FROM learning_tiga_poll WHERE id NOT IN (SELECT poll_id FROM learning_tiga_pollvotes WHERE user_id = $userId) AND " . sql_format_column('status') . " = 1 ORDER BY created_at ASC";

        $res = sql_query($query);
        $polldata = $this->db->fetch_assoc($res);
        $pollId = $polldata['id'];

        return $pollId ? $this->getPoll($pollId, true) : [];
    }

    public function updatePollStatuses()
    {
        try {
            $filterParam = ['status' => [0, 1]];
            $polls = $this->getPoll(null, null, null, $filterParam);
            $currentDateTimeStamp = time();

            foreach ($polls as $poll) {
                $pollId = $poll['id'];
                $startdate = strtotime($poll['startdate']);
                $enddate = strtotime($poll['enddate']);
                $status = $poll['status'];

                if ($status != 2) { // If not already set to completed
                    if ($currentDateTimeStamp < $startdate) {
                        $status = 0; // Pending
                    } elseif ($currentDateTimeStamp >= $startdate && $currentDateTimeStamp <= $enddate) {
                        $status = 1; // In-progress
                    } else {
                        $status = 2; // Completed
                    }

                    $query = "UPDATE learning_tiga_poll SET status = $status, updated_at = GETDATE() WHERE id = $pollId";
                    sql_query($query);
                }
            }

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public function updateQuizStatuses()
    {
        try {
            $filterParam = ['status' => [0, 1]];
            $quizzes = $this->getQuiz(null, null, null, $filterParam);
            $currentDateTimeStamp = time();

            foreach ($quizzes as $quiz) {
                $quizId = $quiz['id'];
                $startdate = strtotime($quiz['startdate']);
                $enddate = strtotime($quiz['enddate']);
                $status = $quiz['status'];

                if ($status != 2 || $status != 3) { // If not already set to completed or its draft(no questions)
                    if ($currentDateTimeStamp < $startdate) {
                        $status = 0; // Pending
                    } elseif ($currentDateTimeStamp >= $startdate && $currentDateTimeStamp <= $enddate) {
                        $status = 1; // In-progress
                    } else {
                        $status = 2; // Completed
                    }

                    $query = "UPDATE learning_tiga_quiz SET status = $status, updated_at = GETDATE() WHERE id = $quizId";
                    sql_query($query);
                }
            }

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public function updateAllStatuses()
    {
        $pollsUpdated = $this->updatePollStatuses();
        $quizzesUpdated = $this->updateQuizStatuses();

        return $pollsUpdated && $quizzesUpdated;
    }
    public function cloneQuiz($quiz_id, $created_by){
        $quizdata = $this->getQuiz($quiz_id, true);
        $res = false;
        if(!$quizdata){
            return false;
        }
        $questions = $quizdata['questions'];
        $save_quiz = $this->savequiz(null, $quizdata['title'],$quizdata['description'],$quizdata['pass_mark'],$quizdata['point_incentive'], $quizdata['startdate'], $quizdata['enddate'], $quizdata['status'], $created_by);
        if(!$save_quiz){
            return false;
        }
        if(!empty($questions)){
            foreach($questions as $question){
                $options = [];
                if (!empty($question['options'])) {
                    foreach ($question['options'] as $index => $option) {
                        $options[] = $option['option_text'];
                        if($option['is_correct']){
                            $correct_option = $index + 1;
                        }
                    }
                }
                $save_question = $this->saveQuestion($save_quiz, null, $question['question_text'], $question['question_type'], $options, $correct_option);
                if($save_question){
                    $res = true;
                }
            }
        }elseif ($save_quiz){
            $res = true;
        }
        return $res;
    }

    public function determineQuizStatus($quizId){
        $status = 3;
        $currentDateTimeStamp = time();
        $quizData = $this->getQuiz($quizId, true);
        if (empty($quizData)) {
            return $status;
        }
        $questionCount = isset($quizData['questions']) ? count($quizData['questions']) : 0;
        if ($questionCount === 0) {
            return $status;
        }
        $startdate = strtotime($quizData['startdate']);
        $enddate = strtotime($quizData['enddate']);
        if ($currentDateTimeStamp < $startdate) {
            $status = 0; // Pending
        } elseif ($currentDateTimeStamp >= $startdate && $currentDateTimeStamp <= $enddate) {
            $status = 1; // In-progress
        } else {
            $status = 2; // Completed
        }
        return $status;
    }

    public function savequiz($id, $title, $description, $pass_mark, $point_incentive, $startdate, $enddate, $status, $created_by)
    {
        $res = false;
        try {
            $title = sanitizeData($title);
            $description = sanitizeData($description);
            $this->db->start_transaction();

            if ($id) {
                // Update existing quiz
                $query = "UPDATE learning_tiga_quiz SET title = '$title', description = '$description', pass_mark = $pass_mark, point_incentive = $point_incentive, startdate = '$startdate', enddate = '$enddate', status = $status, updated_at = GETDATE() WHERE id = $id";
                $stmt = sql_query($query);
            } else {
                // Insert new quiz
                $query = "INSERT INTO learning_tiga_quiz (title, description, pass_mark, point_incentive, startdate, enddate, status, created_by, created_at, updated_at) VALUES ('$title', '$description', $pass_mark, $point_incentive, '$startdate', '$enddate', $status, '$created_by', GETDATE(), GETDATE())";
                $stmt = sql_query($query);
                $id = $this->db->insert_id();
                if ($stmt && $id) {
                    updateTenantIdAfterInsert('learning_tiga_quiz', $id);
                }
            }

            if ($stmt && $id) {
                $this->db->commit();
                $res = $id;// true;
            } else {
                // If quiz insert/update failed, roll back
                throw new Exception('Failed to insert/update quiz');
            }
        } catch (Exception $e) {
            $this->db->rollback(); // Roll back the transaction on error
            $res = false;
        }

        return $res;
    }

    public function resetQuizScore($quiz_id)
    {
        $res = false;
        try {
            // Delete all user scores associated with the quiz
            $query = "DELETE FROM learning_tiga_user_quizzes WHERE quiz_id = $quiz_id";
            $res = sql_query($query);
            if ($res) {
                $res = true;
            }
        } catch (Exception $e) {
            $res = false;
        }

        return $res;
    }

    public function getQuiz($quizId = null, $includeQuestions = false, $limit = null, $filterParam = [])
    {
        $quizzes = [];
        $tenant_query = getTenantQuery("learning_tiga_quiz");
        try {
            // Extract orderBy and direction from filterParam, with defaults
            $orderBy = isset($filterParam['orderBy']) ? $filterParam['orderBy'] : 'created_at';
            $direction = isset($filterParam['direction']) ? strtoupper($filterParam['direction']) : 'DESC';

            // Validate the direction parameter to ensure it's either ASC or DESC
            if (strtoupper($direction) !== 'ASC' && strtoupper($direction) !== 'DESC') {
                $direction = 'DESC'; // Default to ASC if invalid direction
            }

            // Base query
            if ($quizId) {
                $query = "SELECT * FROM learning_tiga_quiz WHERE id = $quizId";
            } else {
                $query = "SELECT ";
                if ($limit !== null) {
                    $query .= "TOP $limit ";
                }
                $query .= "* FROM learning_tiga_quiz";

                // Build dynamic filter conditions
                $conditions = [];
                if (!empty($filterParam)) {
                    // Handle filtering by status (can be an array)
                    if (isset($filterParam['status'])) {
                        if (is_array($filterParam['status'])) {
                            $statusList = implode(',', array_map('intval', $filterParam['status']));
                            $conditions[] = "status IN ($statusList)";
                        } else {
                            $conditions[] = "status = " . intval($filterParam['status']);
                        }
                    }

                    // Handle filtering by created_by
                    if (isset($filterParam['created_by'])) {
                        $conditions[] = "created_by = " . intval($filterParam['created_by']);
                    }

                    // Handle filtering by date range or specific dates
                    if (isset($filterParam['startdate'])) {
                        $conditions[] = "startdate >= '" . $filterParam['startdate'] . "'";
                    }
                    if (isset($filterParam['enddate'])) {
                        $conditions[] = "enddate <= '" . $filterParam['enddate'] . "'";
                    }
                    if (isset($filterParam['created_at'])) {
                        $conditions[] = "created_at = '" . $filterParam['created_at'] . "'";
                    }
                }

                // Append conditions to the query
                if (!empty($conditions)) {
                    $query .= " WHERE " . implode(' AND ', $conditions)  . $tenant_query;
                }else {
                    $query .= " WHERE 1=1 " . $tenant_query;
                }

                // Order by the specified column and direction
                $query .= " ORDER BY " . $orderBy . " " . $direction;
            }

            // Execute query
            $res = sql_query($query);

            if ($res && $this->db->num_rows($res) > 0) {
                while ($quiz = $this->db->fetch_assoc($res)) {
                    // Format startdate and enddate
                    $quiz['startdate_formatted'] = $quiz['startdate'] ? (new DateTime($quiz['startdate']))->format('F j, Y g:i A') : null;
                    $quiz['enddate_formatted'] = $quiz['enddate'] ? (new DateTime($quiz['enddate']))->format('F j, Y g:i A') : null;

                    // Get user details
                    $user = $this->acl_man->getUser($quiz['created_by'], null);
                    $quiz['created_by_user'] = $this->acl_man->relativeId($user['userid']);


                    if ($includeQuestions) {
                        $questions = $this->getQuestions($quiz['id']);
                        $quiz['questions'] = $questions;
                    }

                    $quizzes[] = $quiz;
                }
            }
        } catch (Exception $e) {
            error_log("Failed to fetch quiz(s): " . $e->getMessage());
            $quizzes = [];
        }

        return $quizId ? ($quizzes ? $quizzes[0] : []) : $quizzes;
    }

    public function getQuestions($quizId, $includeOptions = true)
    {
        if ($includeOptions) {
            $query = "SELECT qq.id AS question_id, qq.question_text, qq.question_type, qo.id AS option_id, qo.option_text, qo.is_correct FROM learning_tiga_quizquest qq LEFT JOIN learning_tiga_quizoptions qo ON qq.id = qo.question_id WHERE qq.quiz_id = $quizId ORDER BY qq.id, qo.id";
        } else {
            $query = "SELECT qq.id AS question_id, qq.question_text, qq.question_type FROM learning_tiga_quizquest qq WHERE qq.quiz_id = $quizId ORDER BY qq.id";
        }

        $stmt = sql_query($query);
        $questions = [];
        while ($row = $this->db->fetch_assoc($stmt)) {
            $question_id = $row['question_id'];
            if (!isset($questions[$question_id])) {
                $questions[$question_id] = [
                    'question_id' => $row['question_id'],
                    'question_text' => $row['question_text'],
                    'question_type' => $row['question_type'],
                    'optionsCount' => 0
                ];
                if ($includeOptions) {
                    $questions[$question_id]['options'] = [];
                }
            }
            if ($includeOptions && $row['option_id']) {
                $questions[$question_id]['options'][] = [
                    'option_id' => $row['option_id'],
                    'option_text' => $row['option_text'],
                    'is_correct' => $row['is_correct']
                ];
                $questions[$question_id]['optionsCount']++;
            }
        }

        return array_values($questions);
    }

    public function getQuestion($questionId, $includeOptions = true)
    {
        if ($includeOptions) {
            $query = "SELECT qq.id AS question_id, qq.question_text, qq.question_type, qo.id AS option_id, qo.option_text, qo.is_correct
                      FROM learning_tiga_quizquest qq
                      LEFT JOIN learning_tiga_quizoptions qo ON qq.id = qo.question_id
                      WHERE qq.id = $questionId
                      ORDER BY qo.id";
        } else {
            $query = "SELECT qq.id AS question_id, qq.question_text, qq.question_type
                      FROM learning_tiga_quizquest qq
                      WHERE qq.id = $questionId";
        }

        $stmt = sql_query($query);
        $question = null;

        while ($row = $this->db->fetch_assoc($stmt)) {
            if ($question === null) {
                $question = [
                    'question_id' => $row['question_id'],
                    'question_text' => $row['question_text'],
                    'question_type' => $row['question_type'],
                    'optionsCount' => 0
                ];
                if ($includeOptions) {
                    $question['options'] = [];
                }
            }
            if ($includeOptions && $row['option_id']) {
                $question['options'][] = [
                    'option_id' => $row['option_id'],
                    'option_text' => $row['option_text'],
                    'is_correct' => $row['is_correct']
                ];
                $question['optionsCount']++;
            }
        }

        return $question;
    }

    public function saveQuestion($quizId, $questionId, $question, $questionType, $option_texts, $correctOption)
    {
        $res = false;
        try {
            $question = sanitizeData($question);
            $this->db->start_transaction();

            if ($questionId) {
                // Update existing question
                $query = "UPDATE learning_tiga_quizquest SET question_text = '$question', question_type = '$questionType', updated_at = GETDATE() WHERE id = $questionId";
                $stmt = sql_query($query);
            } else {
                // Insert the question
                $query = "INSERT INTO learning_tiga_quizquest (quiz_id, question_text, question_type, created_at, updated_at)
                VALUES ($quizId, '$question', '$questionType', GETDATE(), GETDATE())";
                $stmt = sql_query($query);
                $questionId = $this->db->insert_id();
            }
            if ($stmt && $questionId) {
                // Delete existing question options if updating
                if ($questionId) {
                    $query = "DELETE FROM learning_tiga_quizoptions WHERE question_id = $questionId";
                    $stmt2 = sql_query($query);
                }
                // Insert the options
                foreach ($option_texts as $index => $optionText) {
                    if (!empty($optionText)) {
                        $optionText = sanitizeData($optionText);
                        $isCorrect = ($index + 1 == $correctOption) ? 1 : 0;

                        $query = "INSERT INTO learning_tiga_quizoptions (question_id, option_text, is_correct, created_at, updated_at) VALUES ($questionId, '$optionText', $isCorrect, GETDATE(), GETDATE())";
                        $stmt2 = sql_query($query);

                        // If any option insertion fails, roll back
                        if (!$stmt2) {
                            throw new Exception('Failed to insert question option');
                        }
                    }
                }

                //change the status from draft to correct status based on time when questions are added
                $quizData = $this->getQuiz($quizId, false);
                if($quizData && $quizData['status'] == 3){
                    $newStatus = $this->determineQuizStatus($quizId);
                    $query = "UPDATE learning_tiga_quiz SET status = $newStatus, updated_at = GETDATE() WHERE id = $quizId";
                    sql_query($query);
                }

                $this->db->commit();
                $res = true;
            } else {
                throw new Exception('Failed to insert/update question');
            }
        } catch (Exception $e) {
            $this->db->rollback();
            $res = false;
        }
        return $res;
    }

    public function deleteQuiz($quizId)
    {
        $res = false;
        try {
            $tenant_query = getTenantQuery("learning_tiga_quiz");
            $this->db->start_transaction();

            // Delete options associated with the questions of the quiz
            $query = "DELETE qo FROM learning_tiga_quizoptions qo INNER JOIN learning_tiga_quizquest qq ON qo.question_id = qq.id WHERE qq.quiz_id = $quizId";
            $stmt1 = sql_query($query);

            // Delete questions associated with the quiz
            $query = "DELETE FROM learning_tiga_quizquest WHERE quiz_id = $quizId";
            $stmt2 = sql_query($query);

            // Delete the quiz itself
            $query = "DELETE FROM learning_tiga_quiz WHERE id = $quizId" . $tenant_query;
            $stmt3 = sql_query($query);

            $this->db->commit();

            if ($stmt3) {
                $res = true;
            }
        } catch (Exception $e) {
            $this->db->rollback();
            $res = false;
        }

        return $res;
    }

    public function deleteQuestion($questionId)
    {
        $res = false;
        try {
            $this->db->start_transaction();

            // Delete options associated with the questions
            $query = "DELETE FROM learning_tiga_quizoptions WHERE question_id = $questionId";
            $stmt1 = sql_query($query);

            // Delete the question itself
            $query = "DELETE FROM learning_tiga_quizquest WHERE id = $questionId";
            $stmt2 = sql_query($query);

            $this->db->commit();

            if ($stmt2) {
                $res = true;
            }
        } catch (Exception $e) {
            $this->db->rollback();
            $res = false;
        }

        return $res;
    }

    public function getQuizToRender($userId)
    {
        if (empty($userId)) {
            return [];
        }
        $tenant_query = getTenantQuery('learning_tiga_quiz');
        //check if user has an incomplete quiz
        $query = "SELECT TOP 1 id FROM learning_tiga_quiz WHERE id IN (SELECT quiz_id FROM learning_tiga_user_quizzes WHERE user_id = $userId AND " . sql_format_column('status') . " !=1) $tenant_query ORDER BY created_at ASC";

        $res = sql_query($query);
        $quizdata = $this->db->fetch_assoc($res);
        $quizId = $quizdata['id'] ?? null;
        if (empty($quizId)) {
            $query = "SELECT TOP 1 id FROM learning_tiga_quiz WHERE id NOT IN (SELECT quiz_id FROM learning_tiga_user_quizzes WHERE user_id = $userId) AND " . sql_format_column('status') . " = 1 $tenant_query ORDER BY created_at ASC";

            $res = sql_query($query);
            $quizdata = $this->db->fetch_assoc($res);
            $quizId = $quizdata['id'] ?? null;
        }

        return $quizId ? $this->getQuiz($quizId, false) : [];
    }

    public function getItemToRender($userId)
    {
        include_once _plugins_ . '/Tiga/Features/lib/lib.tiga.php';
        if (empty($userId)) {
            return [];
        }
        $pollModule = new TigaPollModule();
        $quizModule = new TigaQuizModule();
        $quizTenantQuery = getTenantQuery('learning_tiga_quiz');
        $pollTenantQuery = getTenantQuery('learning_tiga_poll');
        // First, check for incomplete quizzes
        $query = "SELECT TOP 1 id FROM learning_tiga_quiz WHERE id IN
        (SELECT quiz_id FROM learning_tiga_user_quizzes WHERE user_id = $userId AND " . sql_format_column('status') . " != 1)
                $quizTenantQuery
                ORDER BY created_at ASC";

        $res = sql_query($query);
        $quizdata = $this->db->fetch_assoc($res);
        $quizId = $quizdata['id'] ?? null;

        if ($quizId && $quizModule->userHasAccess($quizId)) {
            $quizData = $this->getQuiz($quizId, false);
            $quizData['item_type'] = 'quiz';
            return $quizData;
        }

        // If no incomplete quizzes, then fetch either a new quiz or poll
        $query = "
            SELECT TOP 1 id, 'poll' AS item_type, created_at FROM learning_tiga_poll
            WHERE id NOT IN (SELECT poll_id FROM learning_tiga_pollvotes WHERE user_id = $userId)
            AND " . sql_format_column('status') . " = 1
            $pollTenantQuery
            UNION

            SELECT TOP 1 id, 'quiz' AS item_type, created_at FROM learning_tiga_quiz
            WHERE id NOT IN (SELECT quiz_id FROM learning_tiga_user_quizzes WHERE user_id = $userId)
            AND " . sql_format_column('status') . " = 1
            $quizTenantQuery
            ORDER BY created_at ASC";

        $res = sql_query($query);
        $data = $this->db->fetch_assoc($res);

        if ($data) {
            if ($data['item_type'] == 'poll' && $pollModule->userHasAccess($data['id'])) {
                $pollData = $this->getPoll($data['id'], true);
                $pollData['item_type'] = 'poll';
                return $pollData;
            } elseif ($data['item_type'] == 'quiz' && $quizModule->userHasAccess($data['id'])) {
                $quizData = $this->getQuiz($data['id'], false);
                $quizData['item_type'] = 'quiz';
                return $quizData;
            }
        }

        return [];
    }


    public function loadUserQuiz($userId, $quizId)
    {
        $response = [
            'success' => false,
            'message' => 'An error occured while loading the quiz try again!'
        ];
        //first save/update the user quizes table
        $userQuizId = $this->saveUserQuiz($userId, $quizId);

        if ($userQuizId > 0) {
            //get the quiz questions
            $quizdata = $this->getQuiz($quizId, true);
            if (!empty($quizdata)) {
                $response = [
                    'success' => true,
                    'message' => 'Quiz load Successfully!',
                    'data' => [
                        'quizdata' => $quizdata,
                        'userQuizId' => $userQuizId,
                        'authentic_request' => Util::getSignature()
                    ]
                ];
            }
        }

        return $response;
    }
    public function saveUserQuiz($userId, $quizId)
    {
        if (empty($userId)) {
            return false;
        }
        // Check if the user quiz exists
        $sql = "SELECT id FROM learning_tiga_user_quizzes WHERE user_id = $userId AND quiz_id = $quizId";
        $stmt = sql_query($sql);
        $result = $this->db->fetch_assoc($stmt);
        $userQuizId = 0;

        if ($result) {
            // Update the existing record
            $userQuizId = $result['id'];
            $sql = "UPDATE learning_tiga_user_quizzes SET updated_at = GETDATE() WHERE id = $userQuizId";
            $stmt = sql_query($sql);
        } else {
            // Insert a new record
            $sql = "INSERT INTO learning_tiga_user_quizzes (user_id, quiz_id) VALUES ($userId, $quizId)";
            $stmt = sql_query($sql);
            if ($stmt) {
                $userQuizId = $this->db->insert_id();
            }
        }

        return $userQuizId;
    }

    public function updateUserQuiz($userId, $userQuizId, $score, $points, $status)
    {
        $sql = "UPDATE learning_tiga_user_quizzes
                SET score = $score, points = $points, status = $status, completed_at = GETDATE(), updated_at = GETDATE()
                WHERE id = $userQuizId";
        $res = sql_query($sql);

        $pointData = [
            'user_idst' => $userId,
            'type' => 'other',
            'points' => $points
        ];
        $this->setPoint($pointData);
        $this->upgradeUserLevel($userId);
        return $res !== false;
    }

    public function checkAnswer($questionId, $optionId)
    {
        // Query to check if the given option is the correct answer for the question
        $sql = "SELECT is_correct FROM learning_tiga_quizoptions WHERE question_id = $questionId AND id = $optionId";
        $res = sql_query($sql);
        $row = $this->db->fetch_assoc($res);

        // If the option is correct, return 1, otherwise return 0
        return $row && $row['is_correct'] == 1 ? 1 : 0;
    }

    public function saveQuizAnswers($userId, $quizId, $userQuizId, $quizAnswers)
    {
        $output = ['success' => false, 'message' => 'There was an error processing the quiz'];
        $score = 0;
        $score_percent = 0;
        $points = 0;
        $status = 1;
        $passed = false;
        try {
            $quizData = $this->getQuiz($quizId);
            $pass_mark = $quizData['pass_mark'] ?? 80;
            $point_incentive = $quizData['point_incentive'] ?? 0;
            $totalQuestions = count($quizAnswers);
            $this->db->start_transaction();
            foreach ($quizAnswers as $questionId => $optionId) {
                // Check if the user answer exists
                $sql = "SELECT id FROM learning_tiga_user_answers WHERE user_quiz_id = $userQuizId AND question_id = $questionId";
                $stmt = sql_query($sql);
                $res = $this->db->fetch_assoc($stmt);
                $isCorrect = $this->checkAnswer($questionId, $optionId);

                if ($isCorrect) {
                    $score++;
                }

                if ($stmt && !empty($res['id'])) {
                    // Update the existing record
                    $updateSql = "UPDATE learning_tiga_user_answers
                                SET option_id = $optionId, is_correct = $isCorrect, answered_at = GETDATE(), updated_at = GETDATE()
                                WHERE user_quiz_id = $userQuizId AND question_id = $questionId";
                    $updateStmt = sql_query($updateSql);
                    if (!$updateStmt) {
                        throw new Exception('Error updating user answer');
                    }
                } else {
                    // Insert a new record
                    $insertSql = "INSERT INTO learning_tiga_user_answers (user_quiz_id, question_id, option_id, is_correct)
                                VALUES ($userQuizId,$questionId, $optionId, $isCorrect)";
                    $insertStmt = sql_query($insertSql);
                    if (!$insertStmt) {
                        throw new Exception('Error saving user answer');
                    }
                }
            }
            $this->db->commit();

            $score_percent = ($score / $totalQuestions) * 100;
            if ($score_percent >= $pass_mark) {
                $points = $point_incentive;
                $passed = true;
            }

            $this->updateUserQuiz($userId, $userQuizId, $score, $points, $status);
            $output = [
                'success' => true,
                'message' => 'Quiz completed successfully',
                'passed' => $passed,
                'score' => $score,
                'score_percent' => $score_percent,
                'totalq_questions' => $totalQuestions
            ];
        } catch (Exception $e) {
            $this->db->rollback();
            $output = ['success' => false, 'message' => 'There was an error processing the quiz'];
        }

        return $output;
    }

    public function getQuizReport($quizId)
    {
        $report = [];
        try {
            // Fetch quiz details
            $quizData = $this->getQuiz($quizId);
            $report['quizData'] = $quizData;
            $quizQuestions = $this->getQuestions($quizId, false);
            $totalQuestions = count($quizQuestions) ?? 0;
            //query to fetch the quiz report
            $query = "SELECT uq.id, uq.user_id, uq.quiz_id, uq.completed_at, uq.score, uq.points, uq.status, uq.created_at, cu.firstname, cu.lastname, cu.avatar FROM learning_tiga_user_quizzes uq JOIN core_user cu ON uq.user_id = cu.idst";
            $res = sql_query($query);
            if ($res && $this->db->num_rows($res) > 0) {
                $report['record'] = [];
                while ($row = $this->db->fetch_assoc($res)) {
                    $row['completed_at_formatted'] = $row['completed_at'] ? (new DateTime($row['completed_at']))->format('F j, Y g:i A') : null;
                    $row['created_at_formatted'] = $row['created_at'] ? (new DateTime($row['created_at']))->format('F j, Y g:i A') : null;
                    $score = $row['score'];
                    $scorePercentage = $totalQuestions > 0 ? ($score / $totalQuestions) * 100 : 0;
                    $row['score_percentage'] = (int)$scorePercentage;
                    $report['record'][] = $row;
                }
            }
        } catch (Exception $e) {
            $report = [];
        }

        return $report;
    }

    public function createDefaultTigaBadgesForTenant($tenantId)
    {
        $tenantId = (int) $tenantId;

        $query = "INSERT INTO learning_tiga_badges
                    (title, description, type, threshold, default_filename, filename, tenant_id)
                    SELECT title, description, type, threshold, default_filename, NULL, " . $tenantId . "
                    FROM learning_tiga_badges
                    WHERE tenant_id IS NULL";

        return sql_query($query);
    }

}
