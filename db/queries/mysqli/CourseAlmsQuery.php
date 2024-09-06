<?php

namespace FormaLms\db\queries\mysqli;

class CourseAlmsQuery
{
    public static function getFirstOverbooked($params = [])
    {
        extract($params, EXTR_SKIP);

        return "SELECT TOP 1 idUser FROM %lms_courseuser  WHERE `status`=4 AND idCourse = " . $id_course . " ORDER BY date_inscr ASC";

    }

    public static function upCourse($params = [])
    {
        extract($params, EXTR_SKIP);

        $query_course = "
        UPDATE %lms_course
        SET code                = '" . $data_params['course_code'] . "',
            name                = '" . $data_params['course_name'] . "',
            idCategory          = '" . (int)$data_params['idCategory'] . "',
            description         = '" . sanitizeData($data_params['course_descr']) . "',
            box_description     = '" . sanitizeData($data_params['course_box_descr']) . "',
            lang_code           = '" . $array_lang[$data_params['course_lang']] . "',
            `status`            = '" . (int)$data_params['course_status'] . "',
            level_show_user     = '" . $show_level . "',
            subscribe_method    = '" . (int)$data_params['course_subs'] . "',
            credits             = '" . $data_params['credits'] . "',

            linkSponsor         = '" . $data_params['course_sponsor_link'] . "',

            imgSponsor          = '" . $file_sponsor . "',
            img_course          = '" . $file_logo . "',
            img_material        = '" . $file_material . "',
            img_othermaterial   = '" . $file_othermaterial . "',
            course_demo         = '" . $file_demo . "',

            mediumTime          = '" . $data_params['course_medium_time'] . "',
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

        $query_course .= " WHERE idCourse = '" . $id_course . "'";

        return $query_course;

    }

    public static function getCoursesStudentsNumber($params =[]){
        extract($params, EXTR_SKIP);

        $class_real_count = "SELECT cu.idCourse as idCourse,COUNT(*) as count FROM learning_courseuser AS cu JOIN learning_course_date AS cd ON cd.id_course = cu.idCourse JOIN learning_course_date_user AS cdu ON cd.id_date = cdu.id_date AND cd.id_course = cu.idCourse AND cu.idUser = cdu.id_user
        WHERE cu.idCourse IN (" . implode(",", $courses) . ") AND cu.level = 3 and COALESCE(cu.`status`,0) >= 0 and COALESCE(cu.`status`,0) < 4 ";

        if (count($usersFilterIds)) {
            $class_real_count .= 'AND cu.idUser in (' . implode(',', $usersFilterIds) . ')';
        }

        $class_real_count .= 'GROUP BY cu.idCourse';

        return $class_real_count;
    }

    public static function updateFolderStatus($params = []){
        extract($params, EXTR_SKIP);

       return "UPDATE %lms_category SET `status` = '$status' WHERE idCategory ='$id'";
    }

}
