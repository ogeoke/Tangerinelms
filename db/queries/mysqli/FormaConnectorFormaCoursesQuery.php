<?php

namespace FormaLms\db\queries\mysqli;

class FormaConnectorFormaCoursesQuery
{
    public static function add_row($params = [])
    {
        extract($params, EXTR_SKIP);

        return "
                INSERT INTO " . $GLOBALS['prefix_lms'] . "_course
                (idCategory,code,name,description,lang_code,subscribe_method,permCloseLO,difficult,show_progress,show_time,show_extra_info,show_rules,date_begin,date_end,valid_time,max_num_subscribe,prize,selling,course_type,course_edition,imported_from_connection,
                box_description,level_show_user,`status`,show_who_online,min_num_subscribe,point_to_all,create_date,can_subscribe,direct_play,use_logo_in_courselist,auto_unsubscribe,show_result,credits)
                VALUES(
                    '0',
                    '" . sanitizeData($row['code']) . "',
                    '" . sanitizeData($row['name']) . "',
                    '" . sanitizeData($row['description']) . "',
                    '" . $row['lang_code'] . "',
                    '" . $row['subscribe_method'] . "',
                    '" . $row['permCloseLO'] . "',
                    '" . $row['difficult'] . "',
                    '" . $row['show_progress'] . "',
                    '" . $row['show_time'] . "',
                    '" . $row['show_extra_info'] . "',
                    '" . $row['show_rules'] . "',
                    '" . $row['date_begin'] . "',
                    '" . $row['date_end'] . "',
                    '" . $row['valid_time'] . "',
                    '" . $row['max_num_subscribe'] . "',
                    '" . $row['prize'] . "',
                    '" . $row['selling'] . "',
                    '" . $row['course_type'] . "',
                    '" . $row['course_edition'] . "',
                    '" . $this->get_name() . "',
                    '','0','1','1','0','0',GETDATE(),'1','0','1','0','0','0'
                )";

    }

    public static function upd_row($params = [])
    {
        extract($params, EXTR_SKIP);

        return "
        UPDATE " . $GLOBALS['prefix_lms'] . "_course
        SET code = '" . sanitizeData($row['code']) . "',
            name = '" . sanitizeData($row['name']) . "',
            description = '" . sanitizeData($row['description']) . "',
            lang_code = '" . $row['lang_code'] . "',
            `status` = '" . $row['status'] . "',
            subscribe_method = '" . $row['subscribe_method'] . "',
            permCloseLO = '" . $row['permCloseLO'] . "',
            difficult = '" . $row['difficult'] . "',
            show_progress = '" . $row['show_progress'] . "',
            show_time = '" . $row['show_time'] . "',
            show_extra_info = '" . $row['show_extra_info'] . "',
            show_rules = '" . $row['show_rules'] . "',
            date_begin = '" . $row['date_begin'] . "',
            date_end = '" . $row['date_end'] . "',
            valid_time = '" . $row['valid_time'] . "',
            max_num_subscribe = '" . $row['max_num_subscribe'] . "',
            prize = '" . $row['prize'] . "',
            selling = '" . $row['selling'] . "',
                            course_type = '" . $row['course_type'] . "',
            course_edition = '" . $row['course_edition'] . "'
        WHERE idCourse = '" . $id_course . "'";

    }


    public static function _delete_by_id($params = [])
    {
        extract($params, EXTR_SKIP);

        return "UPDATE " . $GLOBALS['prefix_lms'] . "_course SET `status` = '0' WHERE idCourse = '" . $id_course . "'";

    }
}
