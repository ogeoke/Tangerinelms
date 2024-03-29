<?php
declare(strict_types=1);

use FormaLms\lib\Encryption\SSLEncryption;

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.course.php');
require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.subscribe.php');


class Webpages_API extends API
{
    public function index()
    {
        try{
            $query = 'SELECT * FROM %lms_webpages WHERE publish = 1';
            $res = $this->db->query($query);

            $external_pages = [];
            while (list($id_page, $title, $description) = sql_fetch_row($res)) {
                $external_pages[] = ["id" => $id_page, "title" => $title, "description" => $description];
            }

            return ["success" => "true", "message" => "External pages retrieved successfully", "data" => $external_pages];

        } catch (\Exception $e){
            return ["success" => false, "message" => $e->getMessage()];
        }
        
    }

    public function assignedCourseList($params)
    {
        if(empty($params["idst"])){
            return ["success" => false, "message" => "User idst not provided"];
        }

        $idst = $params["idst"];

        
        try{
            $course = new Man_CourseUser();
            $result = $course->getUserCourses((int)$idst);
            // $query = "SELECT lc.*, lcu.* FROM %lms_courseuser AS lcu JOIN %lms_course AS lc ON lcu.idCourse = lc.idCourse WHERE lcu.idUser = '$idst'";
            
            // $res = $this->db->query($query);

            // $assignedCourseList = [];
            // while (sql_fetch_row($res)) {
            //     $course = $this->db->fetch_obj($res);
            //     $assignedCourseList[] = $course;
            // }
            return ["success" => "true", "message" => "Assigned courses retrieved successfully", "data" => $result];

        } catch (\Exception $e){
            return ["success" => false, "message" => $e->getMessage()];
        }
    }

    public function courseList()
    {
        try{
            $query = "SELECT * FROM %lms_course";
            
            $res = $this->db->query($query);

            $courseList = [];
            while ($course = sql_fetch_assoc($res)) {
                $courseList[$course['idCourse']] = $course;
            }
            return ["success" => "true", "message" => "Assigned courses retrieved successfully", "data" => $courseList];
        } catch (\Exception $e){
            return ["success" => false, "message" => $e->getMessage()];
        }
    }

    public function subScribeUserToCourse($params)
    {
        
    }
}