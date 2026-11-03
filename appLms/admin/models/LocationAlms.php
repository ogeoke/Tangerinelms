<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * The language model class.
 *
 * This Model is used to retrieve and manipulate all kind of
 * information about the classrooms and their locations (add-edit-delete).
 *
 * @since 4.0
 */
class LocationAlms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    /**
     * Retrun the permission list for this module.
     *
     * @return array
     */
    public function getPerm()
    {
        return [
            'view' => 'standard/view.png',
            'mod' => 'standard/edit.png',
        ];
    }

    public function getLocationList($startIndex = false, $results = false, $sort = false, $dir = false, $filter = false)
    {
        $tenant_query = getTenantQuery('%lms_class_location');
        $query = 'SELECT location_id AS id_location, location '
            . ' FROM  %lms_class_location '
            . ' WHERE 1 ' . $tenant_query;
        if ($filter != '') {
            $query .= " AND location LIKE '%" . $filter . "%'";
        }
        if ($sort && $dir) {
            $query .= " ORDER BY $sort $dir ";
        }
        if ($startIndex && $results) {
            $query .= ' LIMIT ' . (int) $startIndex . ', ' . (int) $results;
        }

        $rs = sql_query($query);
        $result = [];
        while ($location = $this->db->fetch_obj($rs)) {
            $result[] = $location;
        }

        return $result;
    }

    public function getLocationTotal($filter = false)
    {
        $tenant_query = getTenantQuery('%lms_class_location');
        $query = 'SELECT COUNT(*) '
            . ' FROM %lms_class_location '
            . ' WHERE 1 ' . $tenant_query;
        if ($filter != '') {
            $query .= " AND location LIKE '%" . $filter . "%'";
        }
        if (!$rs = sql_query($query)) {
            return 0;
        }
        list($tot) = $this->db->fetch_row($rs);

        return $tot;
    }

    public function getLocationAll()
    {
        $query = 'SELECT location_id FROM %lms_class_location';
        $rs = sql_query($query);
        if (!$rs) {
            return false;
        }
        $output = [];
        while (list($id_location) = $this->db->fetch_row($rs)) {
            $output[] = (int) $id_location;
        }

        return $output;
    }

    public function insertLocation($location)
    {
        $query = 'INSERT INTO %lms_class_location '
            . ' (location) VALUES ('
            . " '" . $location . "' "
            . ')';
        if (!$res = sql_query($query)) {
            return false;
        }
        $id_entry = sql_insert_id();
        updateTenantIdAfterInsert("%lms_class_location", $id_entry, 'location_id');

        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {

            $re = sql_query('
				INSERT INTO ' . $GLOBALS['prefix_fw'] . "_admin_course
				( id_entry, type_of_entry, idst_user ) VALUES
				( '" . $id_entry . "', 'classlocation', '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . "') ");                
        }

        return true;
    }

    public function delLocation($location)
    {
        $tenant_query = getTenantQuery('%lms_class_location');
        $query = "DELETE FROM %lms_class_location WHERE location_id = '" . $location . "' $tenant_query ";
        if (!sql_query($query)) {
            return false;
        }

        return true;
    }

    public function getLocation($location)
    {
        $query = 'SELECT * '
            . ' FROM %lms_class_location '
            . " WHERE location_id = '" . $location . "'";
        $rs = sql_query($query);

        return $this->db->fetch_obj($rs);
    }

    public function updateLocation($location_id, $location_new)
    {
        $tenant_query = getTenantQuery('%lms_classroom');
        $query = ' update %lms_class_location ';
        $query .= " set location = '" . $location_new . "' ";
        $query .= ' WHERE location_id = ' . (int) $location_id . ' ' . $tenant_query;

        if (!sql_query($query)) {
            return false;
        }

        return true;
    }

    public function getClassroomList($id_location, $startIndex, $results, $sort = false, $dir = false, $filter = false)
    {
        $tenant_query = getTenantQuery('%lms_classroom', 'lc');
        $query = 'SELECT lc.name, lc.idClassroom as id_classroom ';
        $query .= ' FROM %lms_classroom lc JOIN %lms_class_location lcl ';
        $query .= ' ON lc.location_id = lcl.location_id ';
        $query .= ' AND lc.location_id = ' . (int) $id_location . '' . $tenant_query;
        if ($sort && $dir) {
            $query .= " ORDER BY $sort $dir ";
        } else {
            $query .= ' ORDER BY lc.name';
        }

        $rs = sql_query($query);
        $result = [];

        while ($classroom = $this->db->fetch_obj($rs)) {
            $result[] = $classroom;
        }

        return $result;
    }

    public function getClassroomTotal($id_location, $filter = false)
    {
        $query = 'SELECT count(*) '
            . ' FROM %lms_classroom lc join %lms_class_location lcl on lc.location_id = lcl.location_id '
            . ' and lc.location_id = ' . (int) $id_location;

        if (!$rs = sql_query($query)) {
            return 0;
        }
        list($tot) = $this->db->fetch_row($rs);

        return $tot;
    }

    public function getLocationName($id_location)
    {
        $query = 'SELECT location FROM %lms_class_location WHERE location_id = ' . (int) $id_location;
        $res = sql_query($query);
        $output = '';
        if ($res && $this->db->num_rows($res) > 0) {
            list($output) = $this->db->fetch_row($res);
        }

        return $output;
    }

    public function getLocationClassrooms($id_location)
    {
        $query = 'SELECT lc.idClassroom, lc.name '
            . ' FROM %lms_classroom lc JOIN %lms_class_location lcl '
            . ' ON lc.location_id = lcl.location_id '
            . ' AND lc.location_id = ' . (int) $id_location
            . ' ORDER BY lc.name';

        $rs = sql_query($query);
        $result = [];
        while ($classroom = $this->db->fetch_obj($rs)) {
            $result[$classroom->idClassroom] = $classroom->name;
        }

        return $result;
    }

    public function delClassroom($classroom_id)
    {
        $tenant_query = getTenantQuery('%lms_classroom');
        $query = "DELETE FROM %lms_classroom WHERE idClassroom = '" . $classroom_id . "' $tenant_query ";
        if (!sql_query($query)) {
            return false;
        }

        return true;
    }

    public function getClassroomDetails($id_classroom)
    {
        // estrarre tutti i dettagli della classe che recupero tramite l'idclassroom

        $query_details =
            'SELECT name, description , location_id , room , street, city, state , zip_code,
				phone,fax, capacity, disposition, instrument, available_instrument,note,responsable, idClassroom
			FROM %lms_classroom WHERE idClassroom = ' . (int) $id_classroom . '';

        $rs = sql_query($query_details);
        $classroom = $this->db->fetch_obj($rs);
        $result = $classroom;

        return $result;
    }

    public function UpdateClassroomMod($name, $description, $id_location, $room, $street, $city, $state, $zip_code, $phone, $fax, $capacity, $disposition, $instrument, $available_instrument, $note, $responsable, $idClassroom)
    {
        $tenant_query = getTenantQuery('%lms_classroom');
        $query_update = "
		UPDATE %lms_classroom
		SET	name = '" . $name . "' ,
			description = '" . $description . "',
			location_id = " . $id_location . ",
			room = '" . $room . "',
			street = '" . $street . "',
			city = '" . $city . "',
			state = '" . $state . "' ,
			zip_code = '" . $zip_code . "' ,
			phone = '" . $phone . "' ,
			fax = '" . $fax . "' ,
			capacity = '" . $capacity . "' ,
			disposition = '" . $disposition . "' ,
			instrument = '" . $instrument . "' ,
			available_instrument = '" . $available_instrument . "' ,
			note = '" . $note . "' ,
			responsable = '" . $responsable . "'
			WHERE idClassroom = " . $idClassroom . '' . $tenant_query;

        $old_classroom = $this->getClassroomDetails($idClassroom);
        if (!sql_query($query_update)) {
            return false;
        }
        \Tangerine365\lib\Audit\AuditLog::record('Classroom Edit', [
            'summary' => 'Classroom updated',
            'event_type' => 'classroom.updated',
            'category' => 'course',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('classroom', $idClassroom, $name),
            'changes' => \Tangerine365\lib\Audit\AuditLog::diff(
                (array) $old_classroom,
                ['name' => $name, 'description' => $description, 'location_id' => $id_location, 'room' => $room, 'street' => $street, 'city' => $city, 'state' => $state, 'zip_code' => $zip_code, 'phone' => $phone, 'fax' => $fax, 'capacity' => $capacity, 'disposition' => $disposition, 'instrument' => $instrument, 'available_instrument' => $available_instrument, 'note' => $note, 'responsable' => $responsable],
                ['html' => ['description', 'disposition', 'instrument', 'available_instrument', 'note']]
            ),
        ]);
        Util::jump_to('index.php?r=alms/location/show_classroom&amp;id_location=' . $id_location . '');
    }

    public function InsertClassroomMod($name, $description, $id_location, $room, $street, $city, $state, $zip_code, $phone, $fax, $capacity, $disposition, $instrument, $available_instrument, $note, $responsable)
    {
        $query_insert = "
		INSERT INTO %lms_classroom
		(name, description , location_id , room , street, city, state , zip_code,
		phone,fax, capacity, disposition, instrument, available_instrument,note,responsable) VALUES
		( '" . $name . "' ,
			'" . $description . "',
			" . $id_location . ",
			'" . $room . "',
			'" . $street . "',
			'" . $city . "',
			'" . $state . "',
			'" . $zip_code . "',
			'" . $phone . "',
			'" . $fax . "',
			'" . $capacity . "',
			'" . $disposition . "',
			'" . $instrument . "',
			'" . $available_instrument . "',
			'" . $note . "',
			'" . $responsable . "'
			)";
        if (!sql_query($query_insert)) {
            return false;
        }
        updateTenantIdAfterInsert("%lms_classroom", null, "idClassroom");
        \Tangerine365\lib\Audit\AuditLog::record('Classroom Creation', [
            'summary' => 'Classroom created',
            'event_type' => 'classroom.created',
            'category' => 'course',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('classroom', null, $name),
            'context' => array_filter(['Location ID' => $id_location, 'Capacity' => $capacity]),
        ]);
        Util::jump_to('index.php?r=alms/location/show_classroom&amp;id_location=' . $id_location . '');
    }

    public function getClassroomDates($id_classroom)
    {
        if(isMssql()) {
            $dateExpr =  "substring(CONVERT(VARCHAR,lcdd.date_begin,120),1,10)";
        }else{
            $dateExpr = "DATE_FORMAT(lcdd.date_begin, '%Y-%m-%d')";
        }
        $query_dates =
            'SELECT  ' . $dateExpr . ' as date,' . (int) $id_classroom . ' as idClassroom
            FROM %lms_course_date as lcd JOIN %lms_course_date_day as lcdd ON lcd.id_date = lcdd.id_date AND lcdd.Classroom = ' . (int) $id_classroom . ' AND lcdd.deleted = 0';

        $rs = sql_query($query_dates);

        $classroom_num = $this->db->num_rows($rs);

        if ($classroom_num == 0) {
            return false;
        } else {
            while ($classroom = $this->db->fetch_obj($rs)) {
                $result[] = $classroom->date;
            }

            return $result;
        }
    }

    public function getClassroomDates2($id_classroom, $startIndex, $results, $sort = false, $dir = false, $filter = false)
    {
        // estrarre tutti i dettagli della classe che recupero tramite l'idclassroom
        $sort = $this->clean_sort($sort, ['date']);
        $dir = $this->clean_dir($dir);

        $query_dates =
            'SELECT substring(lcdd.date_begin,1,10) as date, lcd.name as name,' . (int) $id_classroom . ' as idClassroom
			FROM %lms_course_date as lcd JOIN %lms_course_date_day as lcdd ON lcd.id_date = lcdd.id_date AND lcdd.Classroom = ' . (int) $id_classroom . ' AND lcdd.deleted = 0';
        if ($sort && $dir) {
            $query_dates .= " ORDER BY $sort $dir ";
        }

        $rs = sql_query($query_dates);

        $classroom_num = $this->db->num_rows($rs);

        $result = [];
        while ($date = $this->db->fetch_obj($rs)) {
            $result[] = $date;
        }

        return ($classroom_num > 0) ? $result : false;
    }

    public function getClassroomDateTotal($id_classroom)
    {
        $query_total_dates =
            'SELECT count(lcdd.date_begin) as dates
			FROM %lms_course_date as lcd JOIN %lms_course_date_day as lcdd ON lcd.id_date = lcdd.id_date AND lcdd.Classroom = ' . (int) $id_classroom . ' AND lcdd.deleted = 0';
        if (!$rs = sql_query($query_total_dates)) {
            return 0;
        }
        list($tot) = $this->db->fetch_row($rs);

        return $tot;
    }

    public function getClassroomDates2Date($id_classroom, $date, $startIndex, $results, $sort = false, $dir = false, $filter = false)
    {
        $sort = $this->clean_sort($sort, ['date']);
        $dir = $this->clean_dir($dir);

        $position = stripos($date, '-');

        if ($position == 1) {
            $date_in = substr($date, 2, 5) . '-0' . substr($date, 0, 1);
        } else {
            $date_in = substr($date, 3, 5) . '-' . substr($date, 0, 2);
        }

        if ($position == 1) {
            $date1_month = substr($date, 0, 1);
        } else {
            $date1_month = substr($date, 0, 2);
        }
        if ($position == 1) {
            $date1_year = substr($date, 2, 5);
        } else {
            $date1_year = substr($date, 3, 5);
        }

        if (($date1_month > 0) && ($date1_month < 10)) {
            $date1_month = '0' . $date1_month;
        }

        if ($date1_month == '00') {
            $date1_month = 12;
            --$date1_year;
        }

        $date_in = $date1_year . '-' . $date1_month;

        if ($position == 1) {
            $date2_month = substr($date, 0, 1);
        } else {
            $date2_month = substr($date, 0, 2);
        }
        ++$date2_month;
        if ($position == 1) {
            $date2_year = substr($date, 2, 5);
        } else {
            $date2_year = substr($date, 3, 5);
        }
        if ($date2_month == 13) {
            $date2_month = 1;
            ++$date2_year;
        }
        if (($date2_month > 0) && ($date2_month < 10)) {
            $date2_month = '0' . $date2_month;
        }
        $date2_in = $date2_year . '-' . $date2_month;

        $date3_year = $date2_year;
        $date3_month = $date2_month;
        ++$date3_month;
        if ($date3_month == 13) {
            $date3_month = 1;
            ++$date3_year;
        }
        if (($date3_month > 0) && ($date3_month < 10)) {
            $date3_month = '0' . $date3_month;
        }
        $date3_in = $date3_year . '-' . $date3_month;
        if(isMssql()) {
            $dateExpr   = " FORMAT(lcdd.date_begin, 'yyyy-MM-dd')";
            $hourStart  = " FORMAT(lcdd.date_begin, 'HH:mm')";
            $hourEnd    = " FORMAT(lcdd.date_end, 'HH:mm')";
            $pauseBegin = " FORMAT(lcdd.pause_begin, 'HH:mm')";
            $pauseEnd   = " FORMAT(lcdd.pause_end, 'HH:mm')";
            $likeExpr =  " SUBSTRING(CONVERT(VARCHAR,lcdd.date_begin,120), 1, 7)";
            // substring(CONVERT(VARCHAR,lcdd.date_begin,120),1,10)
        }else{
            $dateExpr   = " DATE_FORMAT(lcdd.date_begin, '%Y-%m-%d')";
            $hourStart  = " DATE_FORMAT(lcdd.date_begin, '%H:%i')";
            $hourEnd    = " DATE_FORMAT(lcdd.date_end, '%H:%i')";
            $pauseBegin = " CASE WHEN DATE_FORMAT(lcdd.pause_begin, '%H:%i') = '00:00' THEN '-' ELSE DATE_FORMAT(lcdd.pause_begin, '%H:%i') END";
            $pauseEnd   = " CASE WHEN DATE_FORMAT(lcdd.pause_end, '%H:%i') = '00:00' THEN '-' ELSE DATE_FORMAT(lcdd.pause_end, '%H:%i') END";
            $likeExpr = " DATE_FORMAT(lcdd.date_begin, '%Y-%m')";
        }
        $query_dates =
                "SELECT
                $dateExpr as date,
                $hourStart as hour_start,
                CASE
                    WHEN $pauseBegin = '00:00' THEN '-'
                    ELSE $pauseBegin
                END as pause_begin,
                CASE
                    WHEN $pauseEnd = '00:00' THEN '-'
                    ELSE $pauseEnd
                END as pause_end,
                $hourEnd as hour_end,
                lcd.name as name,
                " . (int) $id_classroom . " as idClassroom
            FROM
                %lms_course_date as lcd
            JOIN
                %lms_course_date_day as lcdd ON lcd.id_date = lcdd.id_date
            WHERE
                lcdd.Classroom = " . (int) $id_classroom . "
                AND lcdd.deleted = 0
                AND (
                     $likeExpr LIKE '"  . $date_in . "%'
                    OR  $likeExpr  LIKE '" . $date2_in . "%'
                    OR  $likeExpr  LIKE '" . $date3_in . "%'
                )";

        if ($sort && $dir) {
            $query_dates .= " ORDER BY $sort $dir ";
        }

        $rs = sql_query($query_dates);
        $classroom_num = $this->db->num_rows($rs);

        $result = [];
        while ($date = $this->db->fetch_obj($rs)) {
            $date->date = Format::date($date->date, 'date');
            $result[] = $date;
        }

        return ($classroom_num > 0) ? $result : false;
    }

    public function getClassroomDateTotalDate($id_classroom, $date)
    {
        $position = stripos($date, '-');

        if ($position == 1) {
            $date_in = substr($date, 2, 5) . '-0' . substr($date, 0, 1);
        } else {
            $date_in = substr($date, 3, 5) . '-' . substr($date, 0, 2);
        }

        if ($position == 1) {
            $date1_month = substr($date, 0, 1);
        } else {
            $date1_month = substr($date, 0, 2);
        }
        if ($position == 1) {
            $date1_year = substr($date, 2, 5);
        } else {
            $date1_year = substr($date, 3, 5);
        }

        if (($date1_month > 0) && ($date1_month < 10)) {
            $date1_month = '0' . $date1_month;
        }

        if ($date1_month == '00') {
            $date1_month = 12;
            --$date1_year;
        }

        $date_in = $date1_year . '-' . $date1_month;

        if ($position == 1) {
            $date2_month = substr($date, 0, 1);
        } else {
            $date2_month = substr($date, 0, 2);
        }
        ++$date2_month;
        if ($position == 1) {
            $date2_year = substr($date, 2, 5);
        } else {
            $date2_year = substr($date, 3, 5);
        }
        if ($date2_month == 13) {
            $date2_month = 1;
            ++$date2_year;
        }
        if (($date2_month > 0) && ($date2_month < 10)) {
            $date2_month = '0' . $date2_month;
        }
        $date2_in = $date2_year . '-' . $date2_month;

        $date3_year = $date2_year;
        $date3_month = $date2_month;
        ++$date3_month;
        if ($date3_month == 13) {
            $date3_month = 1;
            ++$date3_year;
        }
        if (($date3_month > 0) && ($date3_month < 10)) {
            $date3_month = '0' . $date3_month;
        }
        $date3_in = $date3_year . '-' . $date3_month;
        if(isMssql()) {
           $likeExpr =  " SUBSTRING(CONVERT(VARCHAR, lcdd.date_begin, 120), 1, 7)";
        }else{
           $likeExpr = " DATE_FORMAT(lcdd.date_begin, '%Y-%m')";
        }
        $query_total_dates = "
        SELECT
            COUNT(lcdd.date_begin) as dates
        FROM
            %lms_course_date as lcd
        JOIN
            %lms_course_date_day as lcdd ON lcd.id_date = lcdd.id_date
        WHERE
            lcdd.Classroom = " . (int) $id_classroom . "
            AND lcdd.deleted = 0
            AND (
                $likeExpr LIKE '" . $date_in . "%'
                OR $likeExpr LIKE '" . $date2_in . "%'
                OR  $likeExpr LIKE '" . $date3_in . "%'
            )";

        if (!$rs = sql_query($query_total_dates)) {
            return 0;
        }
        list($tot) = $this->db->fetch_row($rs);

        return $tot;
    }
}
