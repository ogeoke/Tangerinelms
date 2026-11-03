<?php

namespace Tangerine365\db\queries\mysqli;

use Tangerine365\lib\Tangerine365User;

class CourseQuery
{
  public static function userCourseList($params = [])
  {
    extract($params, EXTR_SKIP);

    $select_course = ''
      . ' SELECT c.idCourse, c.course_type, c.idCategory, c.code, c.name, c.description, c.lang_code, c.difficult, '
      . '	c.subscribe_method, c.date_begin, c.date_end, c.max_num_subscribe, '
      . '	c.selling, c.prize, c.create_date, COALESCE(c.`status`,0) AS status, c.course_edition, '
      . '	c.classrooms, c.img_othermaterial, c.course_demo, c.course_vote, '
      . '	c.can_subscribe, c.sub_start_date, c.sub_end_date, c.valid_time, c.userStatusOp, c.show_result, COALESCE(u.`status`,0) AS user_status, u.level '
      . ', c.use_logo_in_courselist, c.img_course, c.direct_play ';

    $from_course = ' FROM %lms_course AS c '
      . '	 JOIN %lms_courseuser AS u on c.idCourse = u.idCourse';

    $where_course = ' c.idCourse = u.idCourse '
      . " AND u.idUser = '" . Tangerine365User::getCurrentUser()->getIdSt() . "' "
      . " AND ( COALESCE(c.`status`,0) <> '" . CST_PREPARATION . "' OR u.level > 3 )"
      . " AND c.course_type <> 'assessment' ";

    $selected_year = 0;
    $selected_search = '';

    if (isset($apply_filter)) {
      if ($year) {
        $where_course .= " AND c.create_date BETWEEN '" . $year . "-01-01 00:00:00' AND '" . $year . "-12-31 23:59:59'";
        $selected_year = $year;
      }

      if ($search !== '') {
        $where_course .= " AND c.name LIKE '%" . $search . "%'";
        $selected_search = $search;
      }
    }

    $group_by_course = ''; //' GROUP BY c.idCourse ';
    $order_course = ' ORDER BY ';

    $tablist = \Tangerine365\lib\Get::sett('tablist_mycourses', '');
    if ($tablist != '') {
      $arr_order_course = explode(',', $tablist);
      $arr_temp = [];
      $arr_temp[] = 'c.idCourse';
      foreach ($arr_order_course as $key => $value) {
        switch ($value) {
          case 'status':
            $arr_temp[] = ' u.`status` ';
            break;
          case 'code':
            $arr_temp[] = ' c.code ';
            break;
          case 'name':
            $arr_temp[] = ' c.name ';
            break;
        }
      }
      $order_course = $order_course . implode(', ', $arr_temp);
    }
    if ($order_course == ' ORDER BY ') { //default without parameter
      $order_course .= ' u.`status`, c.name ';
    }
    // apply search filter --------------------------------------------------------------

    $all_lang = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();

    $query = $select_course . $from_course . ' WHERE ' . $where_course . $group_by_course . $order_course;
    return $query;
  }

  public static function retrieveEditions($params = [])
  {
    extract($params, EXTR_SKIP);

    $select_edition = ' SELECT e.* ';
    $from_edition = ' FROM %lms_course_editions AS e '
      . ' JOIN %lms_courseuser AS cu ON e.id_edition = cu.edition_id';
    $where_edition = " WHERE COALESCE(e.`status`,0) <> '" . CST_PREPARATION . "' AND cu.idUser ='" . Tangerine365User::getCurrentUser()->getIdSt() . "'";

    return $select_edition . $from_edition . $where_edition;
  }

  public static function enrollList($params = [])
  {
    extract($params, EXTR_SKIP);

    return 'SELECT u.idCourse, u.edition_id, COUNT(*) as number '
      . ' FROM %lms_courseuser AS u'
      . ' WHERE u.idCourse IN (' . implode(',', $id_course_list) . ') '
      . " AND u.level = '3'"
      . " AND COALESCE(u.`status`,0) IN ('" . _CUS_CONFIRMED . "', '" . _CUS_SUBSCRIBED . "', '" . _CUS_BEGIN . "', '" . _CUS_END . "', '" . _CUS_SUSPEND . "', '" . _CUS_WAITING_LIST . "')"
      . " AND u.absent = '0'"
      . " AND u.idUser = '" . Tangerine365User::getCurrentUser()->getIdSt() . "'"
      . ' GROUP BY u.idCourse, u.edition_id ';
  }
  
  public static function selectAssess($params = [])
  {
    extract($params, EXTR_SKIP);

    $select_assess = ''
      . ' SELECT c.idCourse, c.course_type, c.idCategory, c.code, c.name, c.description, c.lang_code, c.difficult, '
      . '	c.subscribe_method, c.date_begin, c.date_end, c.max_num_subscribe, '
      . '	c.selling, c.prize, c.create_date, COALESCE(c.`status`,0) AS course_status, c.course_edition, '
      . '	c.classrooms, c.img_othermaterial, c.course_demo, c.course_vote, '
      . '	c.can_subscribe, c.sub_start_date, c.sub_end_date, c.valid_time, c.userStatusOp, '
      . '	u.level, u.date_inscr, u.date_first_access, u.date_complete, COALESCE(u.`status`,0) AS user_status, u.waiting, c.advance, u.waiting ';

    $from_assess = ' FROM %lms_course AS c '
      . '	 JOIN %lms_courseuser AS u on c.idCourse = u.idCourse';

    $where_assess = ' c.idCourse = u.idCourse '
      . " AND u.idUser = '" . Tangerine365User::getCurrentUser()->getIdSt() . "' "
      . " AND c.course_type = 'assessment' "
      . " AND  ( COALESCE(c.`status`,0) <> '" . CST_PREPARATION . "' OR u.level > 3 ) "
      . ($filter == 'level' ? " AND level = '" . $filter_level . "'" : '');
    //." AND ( u.status <> '"._CUS_END."' OR u.level > 3 ) ";

    return $select_assess . $from_assess . ' WHERE ' . $where_assess . ' ORDER BY c.name ';
  }
  
  public static function subCourseList($params = [])
  {
    extract($params, EXTR_SKIP);

    return ' SELECT u.idCourse, u.edition_id, u.level, u.date_inscr, u.date_first_access, u.date_complete, COALESCE(u.`status`,0) AS user_status, u.waiting, u.edition_id  FROM %lms_courseuser AS u'
      . " WHERE idUser = '" . Tangerine365User::getCurrentUser()->getIdSt() . "'";
  }
}
