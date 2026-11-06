<?php

namespace Tangerine365\db\queries\mssql;

class CourseAlmsQuery
{
    public static function getFirstOverbooked($params = [])
    {
        extract($params, EXTR_SKIP);

        return "SELECT TOP 1 idUser FROM %lms_courseuser  WHERE [status]=4 AND idCourse = " . $id_course . " ORDER BY date_inscr ASC";

    }

    public static function upCourse($params = [])
    {
        extract($params, EXTR_SKIP);

        $description = sql_encodeStringForDB($data_params['course_descr']);
        $box_description = sql_encodeStringForDB($data_params['course_box_descr']);

        $query_course = "
        UPDATE %lms_course
        SET code                = '" . $data_params['course_code'] . "',
            name                = '" . $data_params['course_name'] . "',
            idCategory          = '" . (int)$data_params['idCategory'] . "',
            description         = " .  $description . ",
            box_description     = " .  $box_description . ",
            lang_code           = '" . $array_lang[$data_params['course_lang']] . "',
            [status]            = '" . (int)$data_params['course_status'] . "',
            level_show_user     = '" . $show_level . "',
            subscribe_method    = '" . (int)$data_params['course_subs'] . "',
            credits             = '" . $data_params['credits'] . "',

            linkSponsor         = '" . $data_params['course_sponsor_link'] . "',

            imgSponsor          = '" . $file_sponsor . "',
            img_course          = '" . $file_logo . "',
            img_material        = '" . $file_material . "',
            img_othermaterial   = '" . $file_othermaterial . "',
            course_demo         = '" . $file_demo . "',

            mediumTime          = '" . (isset($data_params['course_medium_time']) && !empty($data_params['course_medium_time']) ? $data_params['course_medium_time'] : 0) . "',
            sendCalendar        = '" . (isset($data_params['send_calendar']) ? 1 : 0) . "',
            permCloseLO         = '" . $data_params['course_em'] . "',
            userStatusOp        = '" . $user_status . "',
            difficult           = '" . $data_params['course_difficult'] . "',

            show_progress       = '" . (isset($data_params['course_progress']) ? 1 : 0) . "',
            show_time           = '" . (isset($data_params['course_time']) ? 1 : 0) . "',

            show_who_online     = '" . $data_params['show_who_online'] . "',

            show_extra_info     = '" . (isset($data_params['course_advanced']) ? 1 : 0) . "',
            show_rules          = '" . (int)$data_params['course_show_rules'] . "',

            direct_play         = '" . (isset($data_params['direct_play']) ? 1 : 0) . "',

            date_begin          = " . $date_begin . ",
            date_end            = " . $date_end . ",
            hour_begin          = '" . $hour_begin . "',
            hour_end            = '" . $hour_end . "',

            valid_time          = '" . (int)$data_params['course_day_of'] . "',

            min_num_subscribe   = '" . (int)$data_params['min_num_subscribe'] . "',
            max_num_subscribe   = '" . (int)$data_params['max_num_subscribe'] . "',

            course_type         = '" . $data_params['course_type'] . "',
            point_to_all        = '" . (isset($data_params['point_to_all']) ? $data_params['point_to_all'] : 0) . "',
            course_edition      = '" . (isset($data_params['course_edition']) ? $data_params['course_edition'] : 0) . "',
            selling             = '" . (isset($data_params['course_sell']) ? 1 : 0) . "',
            prize               = '" . (isset($data_params['course_prize']) ? $data_params['course_prize'] : 0) . "',
            policy_point        = '" . $policy_point . "',

            course_quota        = '" . $data_params['course_quota'] . "',

            allow_overbooking   = '" . (isset($data_params['allow_overbooking']) ? 1 : 0) . "',
            can_subscribe       = '" . (int)$data_params['can_subscribe'] . "',
            sub_start_date      = " . ($data_params['can_subscribe'] == '2' ? "'" . $sub_start_date . "'" : 'NULL') . ',
            sub_end_date        = ' . ($data_params['can_subscribe'] == '2' ? "'" . $sub_end_date . "'" : 'NULL') . ",

            advance             = '" . $data_params['advance'] . "',
            show_result         = '" . (isset($data_params['show_result']) ? 1 : 0) . "',


            use_logo_in_courselist = '" . (isset($data_params['use_logo_in_courselist']) ? '1' : '0') . "',

            auto_unsubscribe = '" . (int)$data_params['auto_unsubscribe'] . "',
            unsubscribe_date_limit = " . (isset($data_params['use_unsubscribe_date_limit']) && $data_params['use_unsubscribe_date_limit'] > 0 ? "'" . \Format::dateDb($data_params['unsubscribe_date_limit'], 'date') . "'" : 'NULL') . '';

        if (isset($data_params['random_course_autoregistration_code'])) {
            $control = 1;
            $str = '';

            while ($control) {
                for ($i = 0; $i < 10; ++$i) {
                    $seed = mt_rand(0, 10);
                    if ($seed > 5) {
                        $str .= mt_rand(0, 9);
                    } else {
                        $str .= chr(mt_rand(65, 90));
                    }
                }

                $control_query = 'SELECT COUNT(*) FROM' .
                    ' %lms_course' .
                    " WHERE autoregistration_code = '" . $str . "'" .
                    " AND idCourse <> '" . $id_course . "'";

                $control_result = sql_query($control_query);
                list($result) = sql_fetch_row($control_result);
                $control = $result;
            }

            $query_course .= ", autoregistration_code = '" . $str . "'";
        } else {
            $query_course .= ", autoregistration_code = '" . $data_params['course_autoregistration_code'] . "'";
        }

        if(sql_column_exists('%lms_course','is_default_course')){
            $query_course .= ", is_default_course = " . (int)$data_params['is_default_course'] ?:0;
        }
        if(sql_column_exists('%lms_course','enable_recommendation')){
            $query_course .= ", enable_recommendation = " . (int)$data_params['enable_recommendation'] ?:0;
        }

        $query_course .= " WHERE idCourse = '" . $id_course . "'";

        return $query_course;

    }

    public static function getCoursesStudentsNumber($params =[]){
        extract($params, EXTR_SKIP);

        $class_real_count = "SELECT cu.idCourse as idCourse,COUNT(*) as count FROM learning_courseuser AS cu JOIN learning_course_date AS cd ON cd.id_course = cu.idCourse JOIN learning_course_date_user AS cdu ON cd.id_date = cdu.id_date AND cd.id_course = cu.idCourse AND cu.idUser = cdu.id_user
        WHERE cu.idCourse IN (" . implode(",", $courses) . ") AND cu.level = 3 and COALESCE(cu.[status],0) >= 0 and COALESCE(cu.[status],0) < 4 ";

        if (count($usersFilterIds)) {
            $class_real_count .= 'AND cu.idUser in (' . implode(',', $usersFilterIds) . ')';
        }

        $class_real_count .= 'GROUP BY cu.idCourse';

        return $class_real_count;
    }

    public static function updateFolderStatus($params = []){
        extract($params, EXTR_SKIP);

       return "UPDATE %lms_category SET [status] = '$status' WHERE idCategory ='$id'";
    }

    public static function dupcourse($params = []){
        extract($params, EXTR_SKIP);

        // Get the new course name from params or default to "Copy of [original name]"
        $newCourseName = isset($new_name) && !empty($new_name) ? sanitizeData($new_name) : 'Copy of ' . sanitizeData($courseData['name']);
        $tenantId = isset($tenant_id) && !empty($tenant_id) ? (int)$tenant_id : (!empty($courseData['tenant_id']) ? (int)$courseData['tenant_id'] : 'null');

        $insertQuery = "INSERT INTO %lms_course
            ( idCategory, code, [name], [description], lang_code, [status], level_show_user,
            subscribe_method, linkSponsor, imgSponsor, img_course, img_material, img_othermaterial,
            course_demo, mediumTime, permCloseLO, userStatusOp, difficult, show_progress, show_time, show_extra_info,
            show_rules, valid_time, max_num_subscribe, min_num_subscribe,
            max_sms_budget, selling, prize, course_type, policy_point, point_to_all, course_edition, classrooms, certificates,
            create_date, security_code, imported_from_connection, course_quota, used_space, course_vote, allow_overbooking, can_subscribe,
            sub_start_date, sub_end_date, advance, show_who_online, direct_play, autoregistration_code, use_logo_in_courselist, is_default_course,tenant_id )
            VALUES
            ( '" . $courseData['idCategory'] . "', '" . $courseData['code'] . "', '" . $newCourseName . "', '" . $courseData['description'] . "', '" . $courseData['lang_code'] . "', '" . $courseData['status'] . "', '" . $courseData['level_show_user'] . "',
            '" . $courseData['subscribe_method'] . "', '" . $courseData['linkSponsor'] . "', '" . $courseData['imgSponsor'] . "', '" . $courseData['img_course'] . "', '" . $courseData['img_material'] . "', '" . $courseData['img_othermaterial'] . "',
            '" . $courseData['course_demo'] . "', '" . $courseData['mediumTime'] . "', '" . $courseData['permCloseLO'] . "', '" . $courseData['userStatusOp'] . "', '" . $courseData['difficult'] . "', '" . $courseData['show_progress'] . "', '" . $courseData['show_time'] . "', '" . $courseData['show_extra_info'] . "',
            '" . $courseData['show_rules'] . "', '" . $courseData['valid_time'] . "', '" . $courseData['max_num_subscribe'] . "', '" . $courseData['min_num_subscribe'] . "',
            '" . $courseData['max_sms_budget'] . "', '" . $courseData['selling'] . "', '" . $courseData['prize'] . "', '" . $courseData['course_type'] . "', '" . $courseData['policy_point'] . "', '" . $courseData['point_to_all'] . "', '" . $courseData['course_edition'] . "', '" . $courseData['classrooms'] . "', '" . $courseData['certificates'] . "',
            '" . date('Y-m-d H:i:s') . "', '" . $courseData['security_code'] . "', '" . $courseData['imported_from_connection'] . "', '" . $courseData['course_quota'] . "', '" . $courseData['used_space'] . "', '" . $courseData['course_vote'] . "', '" . $courseData['allow_overbooking'] . "', '" . $courseData['can_subscribe'] . "',
            '" . $courseData['sub_start_date'] . "', '" . $courseData['sub_end_date'] . "', '" . $courseData['advance'] . "', '" . $courseData['show_who_online'] . "', '" . $courseData['direct_play'] . "', '" . $courseData['autoregistration_code'] . "', '" . $courseData['use_logo_in_courselist'] . "', '" . 0 . "', $tenantId )";

        return $insertQuery;

    }

    public static function autoUserRegister($params = []){
        $idst = (int)$params['idst'];
        $idMember = (int)$params['idMember'];

        return "IF NOT EXISTS (SELECT 1 FROM %adm_group_members 
                          WHERE idst = {$idst} AND idstMember = {$idMember})
            INSERT INTO %adm_group_members (idst, idstMember, [filter]) 
            VALUES ($idst, $idMember, '')";
    }



}
