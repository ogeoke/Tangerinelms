<?php

namespace FormaLms\db\queries\mysqli;

class FormaConnectorCourseExportQuery
{
    public static function connect($params = [])
    {
        extract($params, EXTR_SKIP);

        return 'SELECT code, `name`, description, lang_code, `status`, subscribe_method, mediumTime, permCloseLO, difficult, show_progress, show_time, show_extra_info, show_rules, date_begin, date_end, valid_time, max_num_subscribe, min_num_subscribe, selling, prize, create_date, idCourse, course_type, course_edition'
        . ' FROM %lms_course'
        . ' ORDER BY name';

    }

}
