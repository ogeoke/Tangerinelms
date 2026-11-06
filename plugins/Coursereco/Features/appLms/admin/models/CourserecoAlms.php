<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class CourserecoAlms extends Model
{
    protected $db;
    protected $acl_man;
    protected $mailer;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
        parent::__construct();
    }

    public function addRecommendation($recommender_id, $user_ids, $course_ids)
    {
        if (!is_array($user_ids) || !is_array($course_ids)) {
            return false;
        }
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
        $values = [];
        $user_courses = [];
        foreach ($user_ids as $user_id) {
            foreach ($course_ids as $course_id) {
                if ($this->isUserSubscribed($user_id, $course_id)) {
                    $user = $this->acl_man->getUser($user_id, null);
                    $userid = $this->acl_man->relativeId($user[ACL_INFO_USERID]);

                    $courseInfo = Man_Course::getCourseInfo($course_id);
                    \Tangerine365\lib\Tangerine365::addError(Lang::t('_USER_ALREADY_SUBSCRIBED', 'course') . '-' . $courseInfo['name'] . ': ' . $userid);
                    continue;
                }
                $values[] = "($recommender_id, $user_id, $course_id)";
                $user_courses[$user_id][] = $course_id;
            }
        }

        if (empty($values)) {
            return false;
        }

        $query = "INSERT INTO learning_course_recommendations (recommender_id, user_id, course_id) VALUES " . implode(',', $values);

        $this->sendRecommendationEmails($user_courses);

        $inserted = sql_query($query) ? true : false;
        if ($inserted) {
            \Tangerine365\lib\Audit\AuditLog::record('Course Recommendation Creation', [
                'summary' => 'Courses recommended to users',
                'event_type' => 'course_recommendation.created',
                'category' => 'enrollment',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_recommendation', null, 'Course recommendations', ['label' => 'Course Recommendation']),
                'related' => \Tangerine365\lib\Audit\AuditLog::users(array_keys($user_courses)),
                'related_total' => count($user_courses),
                'related_label' => 'Recommended To',
                'context' => ['Courses' => implode(', ', array_map('intval', $course_ids)), 'Recommendations' => count($values)],
            ]);
        }

        return $inserted;
    }


    private function sendRecommendationEmails($user_courses)
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
        foreach ($user_courses as $user_id => $course_ids) {
            $user = $this->acl_man->getUser($user_id, null);
            $recipient = $user[ACL_INFO_EMAIL];
            $subject = "Course Recommendations for You";
            $sender = null;

            $message = "Hello " . htmlspecialchars($user[ACL_INFO_FIRSTNAME]) . ",<br/><br/>";
            $message .= "You have been recommended the following courses:<br/><br/>";

            foreach ($course_ids as $course_id) {
                $courseInfo = Man_Course::getCourseInfo($course_id);
                $message .= "- " . htmlspecialchars($courseInfo['name']) . "<br/><br/>";
            }

            $siteUrl = \Tangerine365\lib\Get::site_url();

            $message .= "Kindly <a href=\"$siteUrl\">login</a> to the LMS to view the recommendations<br/><br/>Best Regards,<br/>";
            $message .= "Your LMS Team";

            $this->mailer->SendMail([$recipient], $subject, $message, $sender);
        }
    }

    public function isUserSubscribed($id_user, $id_course = false)
    {
        require_once _lms_ . '/lib/lib.subscribe.php';
        $subscribe_man = new CourseSubscribe_Manager();

        return $subscribe_man->controlSubscription($id_user, $id_course);
    }

    public function getRecommendations($recommender = null, $page = 1, $limit = 20)
    {
        $output = [];


        $query = "SELECT r.id, r.status, u.firstname, u.lastname, c.name AS course_name, r.created_at
            FROM learning_course_recommendations r
            JOIN core_user u ON r.user_id = u.idst
            JOIN learning_course c ON r.course_id = c.idCourse
            WHERE 1=1";

        $filterQuery = "";

        if (!empty($recommender)) {
            $filterQuery .= ' AND r.recommender_id = ' . (int) $recommender . ' ';
        }

        //Calculate pagination OFFSET and LIMIT
        $limit = max(1, (int)$limit);
        $page = max(1, (int)$page);
        $offset = ($page - 1) * $limit;
        $paginationQuery = sql_get_limit($limit, $offset, true);

        $query .= $filterQuery . ' ORDER BY r.created_at DESC ' . $paginationQuery;

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $output[] = $row;
            }
        }

        //pagination metadata
        $metaQuery = "SELECT COUNT(*) as total FROM learning_course_recommendations r WHERE 1=1 ";
        $metaQuery .= $filterQuery;

        $totalRes = sql_query($metaQuery);
        $total = sql_fetch_assoc($totalRes)['total'];
        $totalPages = ceil($total / $limit);

        return [
            'records' => $output,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_records' => $total,
                'limit' => $limit
            ]
        ];
    }

    public function getRecommendationById($id)
    {
        if (empty($id)) {
            return [];
        }

        $query = 'SELECT * FROM learning_course_recommendations WHERE id=' . (int) $id . ' ';

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            return sql_fetch_assoc($res);
        }

        return [];
    }

    public function updateStatus($id, $status)
    {
        if (empty($id)) {
            return false;
        }
        // only the three statuses the table knows (a value from a request is never put in the query as it is)
        if (!in_array($status, ['pending', 'accepted', 'rejected'], true)) {
            return false;
        }
        $id = (int) $id;
        $currentDate = Date('Y-m-d H:i:s');
        $query = "UPDATE learning_course_recommendations SET status = '$status', updated_at = '$currentDate' WHERE id = $id";
        $res = sql_query($query);

        if ($res) {
            \Tangerine365\lib\Audit\AuditLog::record('Course Recommendation Status Change', [
                'summary' => 'Course recommendation status changed',
                'event_type' => 'course_recommendation.updated',
                'category' => 'enrollment',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_recommendation', (int) $id, null, ['label' => 'Course Recommendation']),
                'context' => ['New Status' => (string) $status],
            ]);
        }

        return $res ? true : false;
    }

    public function deleteRecommendation($ids)
    {
        if (empty($ids)) {
            return false;
        }

        $ids = is_array($ids) ? $ids : [$ids];

        $ids = array_map('intval', $ids);
        $idList = implode(',', $ids);

        $query = "DELETE FROM learning_course_recommendations WHERE id IN ($idList)";
        $deleted = sql_query($query) ? true : false;
        if ($deleted) {
            \Tangerine365\lib\Audit\AuditLog::record('Course Recommendation Deletion', [
                'summary' => 'Course recommendations deleted',
                'event_type' => 'course_recommendation.deleted',
                'category' => 'enrollment',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('course_recommendation', count($ids) === 1 ? $ids[0] : null, 'Course recommendations', ['label' => 'Course Recommendation']),
                'context' => ['Recommendation Ids' => $idList],
            ]);
        }

        return $deleted;
    }

    public function getUserRecommendations($user_id)
    {
        $query = "SELECT r.id as recomendation_id, r.created_at AS recommendation_created_at, r.status AS recommendation_status, c.*
                  FROM learning_course_recommendations r
                  JOIN learning_course c ON r.course_id = c.idCourse
                  WHERE r.user_id = " . (int)$user_id . " AND r.status='pending'
                  ORDER BY r.created_at DESC";

        $res = sql_query($query);

        $courselist = [];

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $course_data = $row;
                $course = CourseLms::getCourseParsedData($course_data);
                $course['courseBoxEnabled'] = CourseLms::isBoxEnabledForElearningAndClassroomInElearning($course);
                $courselist[$course_data['idCourse']] = $course;
            }
        }

        return ['courselist' => $courselist];
    }

    public function remindUser($id)
    {
        $user_courses = [];

        $recommendation = $this->getRecommendationById($id);

        if (empty($recommendation)) {
            return false;
        }

        $user_courses[$recommendation['user_id']][] = $recommendation['course_id'];

        $this->sendRecommendationEmails($user_courses);

        return true;
    }
}
