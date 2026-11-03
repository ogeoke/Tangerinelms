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

/*
 * Variable to read the array returned by the viewEvents() function
 */
define('EVENT_ID', 0);
define('EVENT_ID_LABORATORY', 1);
define('EVENT_ID_CATEGORY', 2);
define('EVENT_TITLE', 3);
define('EVENT_DESCRIPTION', 4);
define('EVENT_DATE', 5);
define('EVENT_MAX_USER', 6);
define('EVENT_DEADLINE', 7);
define('EVENT_FROM_TIME', 8);
define('EVENT_TO_TIME', 9);
define('EVENT_CATEGORY_NAME', 10);
define('EVENT_USER_SUBSCRIBED', 11);
define('EVENT_AVAILABLE_PLACES', 12);
define('EVENT_ID_COURSE', 13);
define('EVENT_LABORATORY_NAME', 14);

define('CATEGORY_ID', 0);
define('CATEGORY_NAME', 1);
define('CATEGORY_ID_COURSE', 2);
define('CATEGORY_MAX_SUBSCRIPTION', 3);

define('LABORATORY_ID', 0);
define('LABORATORY_NAME', 1);
define('LABORATORY_LOCATION', 2);
define('LABORATORY_DESCRIPTION', 3);
define('LABORATORY_ID_COURSE', 4);

require_once _lms_ . '/lib/lib.classroom.php';

/**
 * @author Marco Valloni
 */

/**
 * This class abstract the database structure of the reservation.
 */
class Man_Reservation
{
    /**
     * Class constructor, initialize the instance.
     */
    public function __construct()
    {
    }

    /**
     * @return string the events table of the reservation
     */
    public function getTableEvents()
    {
        return $GLOBALS['prefix_lms'] . '_reservation_events';
    }

    /**
     * @return string the laboratories table of the reservation
     */
    /*function getTableLaboratories()
    {

        return $GLOBALS['prefix_lms'].'_reservation_laboratories';
    }*/

    /**
     * @return string the subscribed table of the reservation
     */
    public function getTableSubscribed()
    {
        return $GLOBALS['prefix_lms'] . '_reservation_subscribed';
    }

    /**
     * @return string the category table of the reservation
     */
    public function getTableCategory()
    {
        return $GLOBALS['prefix_lms'] . '_reservation_category';
    }

    /**
     * @return string the classroom table of the lms
     */
    public function getTableClassroom()
    {
        return $GLOBALS['prefix_lms'] . '_classroom';
    }

    /**
     * Function that return the name of a category.
     *
     * @param int $id_category Id of the category
     *
     * @return string Tha name of the category
     */
    public function getCategoryName($id_category)
    {
        $lang = Tangerine365Language::createInstance('reservation');

        if ($id_category == 0) {
            return $lang->def('_UNDEFINITED');
        }

        $query = 'SELECT name' .
                ' FROM ' . $this->getTableCategory() . '' .
                " WHERE idCategory = '" . $id_category . "'";

        $result = sql_query($query);

        list($name_category) = sql_fetch_row($result);

        return $name_category;
    }

    /**
     * Return the idst of the user subscibed to an event.
     *
     * @param int $id_event The id of the event
     *
     * @return array Array with the id of the users
     */
    public function getSubscribedUserIdst($id_event)
    {
        $query = 'SELECT idstUser' .
                ' FROM ' . $this->getTableSubscribed() . '' .
                " WHERE idEvent = '" . $id_event . "'";

        $result = sql_query($query);

        $re = [];

        while (list($subscribed) = sql_fetch_row($result)) {
            $re[] = $subscribed;
        }

       return $re;
    }

    /**
     * Function that return the number of user subscribed to an event.
     *
     * @param int $id_event Id of the event
     *
     * @return int Number of subscribed user
     */
    public function getSubscribedUser($id_event)
    {
        $query = 'SELECT COUNT(*)' .
                ' FROM ' . $this->getTableSubscribed() . '' .
                " WHERE idEvent = '" . $id_event . "'";

        $result = sql_query($query);

        list($subscribed) = sql_fetch_row($result);

        return $subscribed;
    }

    /**
     * Function that return the category of the db.
     *
     * @return array Array with the category in that format $array[ID_CATEGORY] = CATEGORY_NAME
     */
    public function getCategory($id_course = false)
    {
        $lang = Tangerine365Language::createInstance('reservation');
        $tenant_query = getTenantQuery($this->getTableCategory());
        $query = 'SELECT idCategory, name' .
                ' FROM ' . $this->getTableCategory() . '';
        if ($id_course) {
            $query .= " WHERE idCourse = '" . $id_course . "'" . $tenant_query;
        }else {
            $query .= " WHERE 1 " . $tenant_query;
        }

        $result = sql_query($query);
        $num_rows = sql_num_rows($result);

        $re = [];
        $re[0] = $lang->def('_UNDEFINITED');

        if ($num_rows) {
            while (list($id_category, $name) = sql_fetch_row($result)) {
                $re[$id_category] = $name;
            }
        }

        return $re;
    }

    public function getEventCategory($id_event)
    {
        $query = 'SELECT idCategory' .
                ' FROM ' . $this->getTableEvents() . '' .
                " WHERE idEvent = '" . $id_event . "'";

        list($id_category) = sql_fetch_row(sql_query($query));

        return $id_category;
    }

    /**
     * Function that return the laoratorie of the db.
     *
     * @return array Array with the laboratories in that format $array[ID_LABORATORY] = LABORATORY_NAME
     */
    public function getLaboratories()
    {
        $lang = Tangerine365Language::createInstance('reservation');
        $tenant_query = getTenantQuery($this->getTableClassroom());
        $query = 'SELECT idClassroom, name' .
                ' FROM ' . $this->getTableClassroom() . ' WHERE 1 ' . $tenant_query;

        $result = sql_query($query);
        $num_rows = sql_num_rows($result);

        $re = [];
        $re[0] = $lang->def('_UNDEFINITED');

        if ($num_rows) {
            while (list($id_classroom, $name) = sql_fetch_row($result)) {
                $re[$id_classroom] = $name;
            }
        }

        return $re;
    }

    /**
     * Function that return the hours for the dropdown men�.
     *
     * @return array Array with the hours
     */
    public function getHours()
    {
        $re = [];

        $re['00'] = '00';
        $re['01'] = '01';
        $re['02'] = '02';
        $re['03'] = '03';
        $re['04'] = '04';
        $re['05'] = '05';
        $re['06'] = '06';
        $re['07'] = '07';
        $re['08'] = '08';
        $re['09'] = '09';
        $re['10'] = '10';
        $re['11'] = '11';
        $re['12'] = '12';
        $re['13'] = '13';
        $re['14'] = '14';
        $re['15'] = '15';
        $re['16'] = '16';
        $re['17'] = '17';
        $re['18'] = '18';
        $re['19'] = '19';
        $re['20'] = '20';
        $re['21'] = '21';
        $re['22'] = '22';
        $re['23'] = '23';

        return $re;
    }

    /**
     * Function that return the minutes for the dropdown men�.
     *
     * @return array Array with the minutes
     */
    public function getMinutes()
    {
        $re = [];

        $re['00'] = '00';
        $re['15'] = '15';
        $re['30'] = '30';
        $re['45'] = '45';

        return $re;
    }

    /**
     * Function that return the info of an event.
     *
     * @param int $id_event
     *
     * @return array Array with the info of the event in that format array[FIELD] = data
     */
    public function getEventInfo($id_event)
    {
        $query = 'SELECT idEvent, idCourse, idLaboratory, idCategory, title, description, date, maxUser, deadLine, fromTime, toTime' .
                ' FROM ' . $this->getTableEvents() . '' .
                " WHERE idEvent = '" . $id_event . "'";

        $result = sql_query($query);
        $num_rows = sql_num_rows($result);

        if ($num_rows) {
            $re = [];

            list($id_event, $id_course, $id_laboratory, $id_category, $title, $description, $date, $max_user, $deadline, $from_time, $to_time) = sql_fetch_row($result);

            $re[EVENT_ID] = $id_event;
            $re[EVENT_ID_LABORATORY] = $id_laboratory;
            $re[EVENT_ID_CATEGORY] = $id_category;
            $re[EVENT_TITLE] = $title;
            $re[EVENT_DESCRIPTION] = $description;
            $re[EVENT_DATE] = $date;
            $re[EVENT_MAX_USER] = $max_user;
            $re[EVENT_DEADLINE] = $deadline;
            $re[EVENT_FROM_TIME] = $from_time;
            $re[EVENT_TO_TIME] = $to_time;
            $re[EVENT_ID_COURSE] = $id_course;

            return $re;
        } else {
            return false;
        }
    }

    public function getEventUserMail($id_event)
    {
        $mail = [];

        $idst_user = [];
        $idst_user = $this->getSubscribedUserIdst($id_event);

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $user_info = [];
        $user_info = &$acl_man->getUsers($idst_user);

        if ($user_info) {
            foreach ($user_info as $info_user) {
                $mail[] = $info_user[ACL_INFO_EMAIL];
            }
        }

        return $mail;
    }

    public function getEventDropDown($id_course, $id_category, $id_user)
    {
        $query = 'SELECT idEvent, title' .
                ' FROM ' . $this->getTableEvents() . '' .
                " WHERE idCourse = '" . $id_course . "'" .
                " AND idCategory = '" . $id_category . "'" .
                " AND deadline >= '" . date('Y-m-d') . "'" .
                ' AND idEvent IN (' .
                    ' SELECT idEvent' .
                    ' FROM ' . $this->getTableSubscribed() . '' .
                    " WHERE idstUser = '" . $id_user . "'" .
                ')';

        $result = sql_query($query);

        $re = [];

        while (list($id_event, $title) = sql_fetch_row($result)) {
            $re[$id_event] = $title;
        }

        return $re;
    }

    /*function getLaboratoryInfo($id_laboratory)
    {
        $query = "SELECT idLaboratory, name, location, description" .
                " FROM ".$this->getTableLaboratories()."" .
                " WHERE idLaboratory = '".$id_laboratory."'";

        $result = sql_query($query);
        $num_rows = sql_num_rows($result);

        if ($num_rows)
        {
            $re = array();

            list($id_laboratory, $name, $location, $description) = sql_fetch_row($result);

            $re[LABORATORY_ID] = $id_laboratory;
            $re[LABORATORY_NAME] = $name;
            $re[LABORATORY_LOCATION] = $location;
            $re[LABORATORY_DESCRIPTION] = $description;

            return $re;
        }
        else
            return false;
    }*/

    public function getMaxSubscriptionForCategory($id_category)
    {
        $query = 'SELECT maxSubscription' .
                ' FROM ' . $this->getTableCategory() . '' .
                " WHERE idCategory = '" . $id_category . "'";

        list($re) = sql_fetch_row(sql_query($query));

        return $re;
    }

    public function controlMaxSubscriptionForCategory($id_category, $id_user)
    {
        $query = 'SELECT maxSubscription' .
                ' FROM ' . $this->getTableCategory() . '' .
                " WHERE idCategory = '" . $id_category . "'";

        list($max_subscription) = sql_fetch_row(sql_query($query));

        if ($max_subscription == 0) {
            return true;
        }

        $query_control = 'SELECT COUNT(*)' .
                        ' FROM ' . $this->getTableEvents() . '' .
                        " WHERE idCategory = '" . $id_category . "'" .
                        " AND date >= '" . date('Y-m-d') . "'" .
                        ' AND idEvent IN (' .
                        ' SELECT idEvent' .
                        ' FROM ' . $this->getTableSubscribed() . '' .
                        " WHERE idstUser = '" . $id_user . "'" .
                        ')';

        list($subscription) = sql_fetch_row(sql_query($query_control));

        if ($subscription < $max_subscription) {
            return true;
        }

        return false;
    }

    /**
     * Function that control if an user is subscribed to an event.
     *
     * @param int $id_user  The idst of the user
     * @param int $id_event The id of the event
     *
     * @return int 1 if is subscribed else 0
     */
    public function controlUserSubscription($id_user, $id_event)
    {
        $query = 'SELECT COUNT(*)' .
                ' FROM ' . $this->getTableSubscribed() . '' .
                " WHERE idstUser = '" . $id_user . "'" .
                " AND idEvent = '" . $id_event . "'";

        $result = sql_query($query);

        list($is_subscribed) = sql_fetch_row($result);

        return $is_subscribed;
    }

    /**
     * Function that control if an event is full.
     *
     * @param int $id_event The id of the event to control
     *
     * @return bool True if the event is full else false
     */
    public function controlEventFull($id_event)
    {
        $query = 'SELECT maxUser' .
                ' FROM ' . $this->getTableEvents() . '' .
                " WHERE idEvent = '" . $id_event . "'";

        $result = sql_query($query);

        list($max_user) = sql_fetch_row($result);

        if ($max_user == 0) {
            return false;
        }

        $subscription = $this->getSubscribedUser($id_event);

        if ($subscription < $max_user) {
            return false;
        }

        return true;
    }

    /**
     * Control if there's another events in the laboratory.
     *
     * @param int    $id_laboratory The of the event to control
     * @param string $from_time     The starting time of the event (time format hh:mm:ss)
     * @param string $to_time       The finish time of the event (time format hh:mm:ss)
     * @param string $date          The date of the event (date format YYYY-mm-dd)
     *
     * @return bool True if there'isnt another event in the same laboratory and in the same time else false
     */
    public function controlLaboratoryStatus($id_laboratory, $from_time, $to_time, $date, $id_event = false)
    {
        if ($id_laboratory == 0) {
            return true;
        }

        $date = $date[0] . $date[1] . $date[2] . $date[3] . $date[4] . $date[5] . $date[6] . $date[7] . $date[8] . $date[9];

        $query = 'SELECT COUNT(*)' .
                ' FROM ' . $this->getTableEvents() . '' .
                " WHERE idLaboratory = '" . $id_laboratory . "'" .
                " AND date = '" . $date . "'" .
                " AND fromTime <= '" . $from_time . "'" .
                " AND toTime > '" . $from_time . "'";
        if ($id_event) {
            $query .= " AND idEvent <> '" . $id_event . "'";
        }

        $result = sql_query($query);
        list($num) = sql_fetch_row($result);
        if ($num) {
            return false;
        }

        $query = 'SELECT COUNT(*)' .
                ' FROM ' . $this->getTableEvents() . '' .
                " WHERE idLaboratory = '" . $id_laboratory . "'" .
                " AND date = '" . $date . "'" .
                " AND fromTime < '" . $to_time . "'" .
                " AND toTime >= '" . $to_time . "'";
        if ($id_event) {
            $query .= " AND idEvent <> '" . $id_event . "'";
        }

        $result = sql_query($query);
        list($num) = sql_fetch_row($result);
        if ($num) {
            return false;
        }

        return true;
    }

    public function controlSwitchPossibility($id_course, $id_category, $id_user)
    {
        $query = 'SELECT COUNT(*)' .
                ' FROM ' . $this->getTableEvents() . '' .
                " WHERE idCourse = '" . $id_course . "'" .
                " AND idCategory = '" . $id_category . "'" .
                " AND deadline >= '" . date('Y-m-d') . "'" .
                ' AND idEvent NOT IN (' .
                    ' SELECT idEvent' .
                    ' FROM ' . $this->getTableSubscribed() . '' .
                    " WHERE idstUser = '" . $id_user . "'" .
                ')';

        $result = sql_query($query);
        list($number_of_events) = sql_fetch_row($result);

        if ($number_of_events >= 1) {
            return true;
        }

        return false;
    }

    /*function viewLaboratories($id_course = false)
    {
        $query = "SELECT idLaboratory, name, location, description, idCourse" .
                " FROM ".$this->getTableLaboratories()."";

        if ($id_course)
            $query .= " WHERE idCourse = '".$id_course."'" .
                    " OR idCourse = '0'";

        $result = sql_query($query);
        $num_rows = sql_num_rows($result);

        $re = array();

        if ($num_rows)
        {
            while (list($id_laboratory, $name, $location, $description, $id_course_2) = sql_fetch_row($result))
            {
                $re[$id_laboratory][LABORATORY_ID] = $id_laboratory;
                $re[$id_laboratory][LABORATORY_NAME] = $name;
                $re[$id_laboratory][LABORATORY_LOCATION] = $location;
                $re[$id_laboratory][LABORATORY_DESCRIPTION] = $description;
                $re[$id_laboratory][LABORATORY_ID_COURSE] = $id_course_2;
            }
        }

        return $re;
    }*/

    /**
     * Function that insert a new laboratory in the db.
     *
     * @param string $name        The name of the laboratory
     * @param string $location    The location of the laboratory
     * @param string $description The description of the laboratory
     *
     * @return bool True if done else false
     */
    /*function addLaboratory($name, $location, $description, $id_course = false)
    {
        $query = "INSERT INTO ".$this->getTableLaboratories()."" .
                " (name, location, description)" .
                " VALUES('".$name."', '".$location."', '".$description."')";

        if ($id_course)
            $query = "INSERT INTO ".$this->getTableLaboratories()."" .
                    " (idCourse, name, location, description)" .
                    " VALUES('".$id_course."', '".$name."', '".$location."', '".$description."')";

        return $result = sql_query($query);
    }*/

    /**
     * Function thet delete a laboratory from the db.
     *
     * @param int $id_laboratory The id of the laboratory to delete
     *
     * @return bool True if done else false
     */
    /*function delLaboratory($id_laboratory)
    {
        $query = "DELETE" .
                " FROM ".$this->getTableLaboratories()."" .
                " WHERE idLaboratory = '".$id_laboratory."'" .
                " LIMIT 1";

        return $result = sql_query($query);
    }*/

    /**
     * Function that modify a laboratory.
     *
     * @param int    $id_laboratory The id of the laboratory
     * @param string $name          New name
     * @param string $location      The location of the laboratory
     * @param string $description   The description of the laboratory
     *
     * @return bool True if done else false
     */
    /*function modLaboratory ($id_laboratory, $name, $location, $description)
    {
        $query = "UPDATE ".$this->getTableLaboratories()."" .
                " SET name = '".$name."'," .
                " location = '".$location."'," .
                " description = '".$description."'" .
                " WHERE idLaboratory = '".$id_laboratory."'" .
                " LIMIT 1";

        return $result = sql_query($query);
    }*/

    /**
     * Function that insert a new event in the db.
     *
     * @param int    $id_course     Id of the course
     * @param int    $id_laboratory Id of the laboratory
     * @param int    $id_category   Id of the category
     * @param string $title         Title
     * @param string $description   Description
     * @param string $date          Date of the event (date format YYYY-mm-dd)
     * @param int    $max_user      Max number of user
     * @param string $deadline      Last day for the subscription (date format YYYY-mm-dd)
     * @param string $from_time     Starting time (time format hh:mm:ss)
     * @param string $to_time       Finish time (time format hh:mm:ss))
     *
     * @return bool True if done else false
     */
    /**
     * Audit helper for reservation events, categories and subscriptions.
     */
    protected function auditReservation($action, $summary, $eventType, $resourceType, $id, $name = null, array $context = [], $ok = true, $idCourse = null, $idUser = null)
    {
        $event = [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'reservation',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource($resourceType, $id, $name !== null ? stripslashes((string) $name) : null),
            'context' => $context,
        ];
        $related = [];
        if ($idCourse) {
            $related[] = \Tangerine365\lib\Audit\AuditLog::course((int) $idCourse);
        } elseif ($course = \Tangerine365\lib\Audit\AuditLog::currentCourse()) {
            $related[] = $course;
        }
        if ($idUser) {
            $related[] = \Tangerine365\lib\Audit\AuditLog::user((int) $idUser);
        }
        if ($related) {
            $event['related'] = $related;
            $event['related_label'] = $idUser ? 'Course and user' : 'Course';
        }
        \Tangerine365\lib\Audit\AuditLog::record($action, $event);
    }

    public function addEvents($id_course, $id_laboratory, $id_category, $title, $description, $date, $max_user, $deadline, $from_time, $to_time)
    {
        $control = $this->controlLaboratoryStatus($id_laboratory, $from_time, $to_time, $date);
        $db =\Tangerine365\db\DbConn::getInstance();

        if (!$control) {
            return false;
        }
        $description = $db->real_escape_string(stripslashes($description));
        $query = 'INSERT INTO ' . $this->getTableEvents() . '' .
                ' (idCourse, idLaboratory, idCategory, title, description, date, maxUser, deadLine, fromTime, toTime)' .
                " VALUES ('" . $id_course . "', '" . $id_laboratory . "', '" . $id_category . "', '" . $title . "', '" . $description . "', '" . $date . "', '" . $max_user . "', '" . $deadline . "', '" . $from_time . "', '" . $to_time . "')";
        $result = sql_query($query);
        $auditNewId = $result ? sql_insert_id() : null;
        if($result){
            updateTenantIdAfterInsert($this->getTableEvents(), null, 'idEvent');    
        }
        $this->auditReservation('Reservation Event Creation', 'Reservation event created', 'reservation.event_created', 'reservation_event', $auditNewId, $title, ['Date' => $date, 'Max users' => $max_user, 'Subscription deadline' => $deadline], (bool) $result, $id_course);
        return $result;
    }

    /**
     * Function that delete an event from the db.
     *
     * @param int $id_event The id of the event to delete
     *
     * @return bool True if done else false
     */
    public function delEvent($id_event)
    {
        $query = 'DELETE' .
                ' FROM ' . $this->getTableEvents() . '' .
                " WHERE idEvent = '" . $id_event . "'";

        $auditInfo = $this->getEventInfo($id_event);
        $result = sql_query($query);

        if ($result) {
            $query_2 = 'DELETE' .
                    ' FROM ' . $this->getTableSubscribed() . '' .
                    " WHERE idEvent = '" . $id_event . "'";

            $result_2 = sql_query($query_2);
            $this->auditReservation('Reservation Event Deletion', 'Reservation event deleted', 'reservation.event_deleted', 'reservation_event', $id_event, is_array($auditInfo) && isset($auditInfo[EVENT_TITLE]) ? $auditInfo[EVENT_TITLE] : null, [], (bool) $result_2);

            return $result_2;
        } else {
            $this->auditReservation('Reservation Event Deletion', 'Reservation event deleted', 'reservation.event_deleted', 'reservation_event', $id_event, null, [], false);

            return false;
        }
    }

    /**
     * Function that modify an event.
     *
     * @param int    $id_event      Id of the event to modify
     * @param int    $id_course     Id of the course
     * @param int    $id_laboratory Id of the laboratory
     * @param int    $id_category   Id of the category
     * @param string $title         Title
     * @param string $description   Description
     * @param string $date          Date of the event (date format YYYY-mm-dd)
     * @param int    $max_user      Max number of user
     * @param string $deadline      Last day for the subscription (date format YYYY-mm-dd)
     * @param string $from_time     Starting time (time format hh:mm:ss)
     * @param string $to_time       Finish time (time format hh:mm:ss))
     *
     * @return bool True if done else false
     */
    public function modEvent($id_event, $id_course, $id_laboratory, $id_category, $title, $description, $date, $max_user, $deadline, $from_time, $to_time)
    {
        $control = $this->controlLaboratoryStatus($id_laboratory, $from_time, $to_time, $date, $id_event);

        if (!$control) {
            return false;
        }

        $query = 'UPDATE ' . $this->getTableEvents() . '' .
                " SET idCourse = '" . $id_course . "'," .
                " idLaboratory = '" . $id_laboratory . "'," .
                " idCategory = '" . $id_category . "'," .
                " title = '" . $title . "'," .
                " description = '" . $description . "'," .
                " date = '" . $date . "'," .
                " maxUser = '" . $max_user . "'," .
                " deadLine = '" . $deadline . "'," .
                " fromTime = '" . $from_time . "'," .
                " toTime = '" . $to_time . "'" .
                " WHERE idEvent = '" . $id_event . "'";

        $result = sql_query($query);
        $this->auditReservation('Reservation Event Update', 'Reservation event updated', 'reservation.event_updated', 'reservation_event', $id_event, $title, ['Date' => $date, 'Max users' => $max_user, 'Subscription deadline' => $deadline], (bool) $result, $id_course);

        return $result;
    }

    /**
     * Function that show the event.
     *
     * @param int $id_course The id of the course for show the event, if false show all events
     *
     * @return array Return an array with the data of the events in that format: $re['id_event']['data']
     */
    public function viewEvents($id_course = false, $order_by = false)
    {
        $lang = Tangerine365Language::createInstance('reservation');
        $tenant_query = getTenantQuery($this->getTableEvents(), 'e');

        if ($id_course) {
            $query = 'SELECT e.idEvent, e.idCourse, e.idLaboratory, e.idCategory, e.title, e.description, e.date, e.maxUser, e.deadLine, e.fromTime, e.toTime, c.name, l.name' .
                    ' FROM ' . $this->getTableEvents() . ' as e LEFT JOIN ' . $this->getTableCategory() . ' as c  ON ( e.idCategory = c.idCategory ) ' .
                    ' LEFT JOIN ' . $this->getTableClassroom() . ' as l ON l.idClassroom = e.idLaboratory' .
                    " WHERE e.idCourse = '" . $id_course . "'" .
                    " AND e.deadLine >= '" . date('Y-m-d') . "'" . $tenant_query;
            if ($order_by) {
                $query .= 'ORDER BY ' . $order_by;
            } else {
                $query .= ' ORDER BY c.name, e.title, e.date, e.deadLine';
            }
        } else {
            $query = 'SELECT e.idEvent, e.idCourse, e.idLaboratory, e.idCategory, e.title, e.description, e.date, e.maxUser, e.deadLine, e.fromTime, e.toTime, c.name, l.name' .
                    ' FROM ' . $this->getTableEvents() . ' as e LEFT JOIN ' . $this->getTableCategory() . ' as c  ON ( e.idCategory = c.idCategory ) ' .
                    ' LEFT JOIN ' . $this->getTableClassroom() . ' as l ON l.idClassroom = e.idLaboratory' .
                    ' WHERE 1 ' .
                    $tenant_query .
                    ' ORDER BY e.date DESC, e.deadLine DESC, e.title';
        }

        $result = sql_query($query);

        $num_rows = sql_num_rows($result);

        if ($num_rows) {
            $re = [];

            while (list($id_event, $id_course, $id_laboratory, $id_category, $title, $description, $date, $max_user, $deadline, $from_time, $to_time, $category_name, $laboratory_name) = sql_fetch_row($result)) {
                $user_subscribed = $this->getSubscribedUser($id_event);
                $available = $max_user - $user_subscribed;

                $re[$id_event][EVENT_ID] = $id_event;
                $re[$id_event][EVENT_ID_LABORATORY] = $id_laboratory;
                $re[$id_event][EVENT_ID_CATEGORY] = $id_category;
                $re[$id_event][EVENT_TITLE] = $title;
                $re[$id_event][EVENT_DESCRIPTION] = $description;
                $re[$id_event][EVENT_DATE] = $date;
                $re[$id_event][EVENT_MAX_USER] = $max_user;
                $re[$id_event][EVENT_DEADLINE] = $deadline;
                $re[$id_event][EVENT_FROM_TIME] = $from_time;
                $re[$id_event][EVENT_TO_TIME] = $to_time;
                if ($id_category) {
                    $re[$id_event][EVENT_CATEGORY_NAME] = $category_name;
                } else {
                    $re[$id_event][EVENT_CATEGORY_NAME] = $lang->def('_UNDEFINITED');
                }
                $re[$id_event][EVENT_USER_SUBSCRIBED] = $user_subscribed;
                $re[$id_event][EVENT_AVAILABLE_PLACES] = $available;
                $re[$id_event][EVENT_ID_COURSE] = $id_course;
                if ($id_laboratory) {
                    $re[$id_event][EVENT_LABORATORY_NAME] = $laboratory_name;
                } else {
                    $re[$id_event][EVENT_LABORATORY_NAME] = $lang->def('_UNDEFINITED');
                }
            }

            return $re;
        } else {
            return false;
        }
    }

    /**
     * Function that return the info for the events in the Subscribed user Tab.
     *
     * @param int $id_course the id of the course
     *
     * @return array Return an array with the data of the events in that format: $re['id_event']['data']
     */
    public function viewEventsForSubscribedTab($id_course = false, $order_by = false)
    {
        $lang = Tangerine365Language::createInstance('reservation');
        $tenant_query = getTenantQuery($this->getTableEvents(), 'e');
        if ($id_course) {
            $query = 'SELECT e.idEvent, e.idCourse, e.idLaboratory, e.idCategory, e.title, e.description, e.date, e.maxUser, e.deadLine, e.fromTime, e.toTime, c.name, l.name' .
                    ' FROM ' . $this->getTableEvents() . ' as e LEFT JOIN ' . $this->getTableCategory() . ' as c ON ( e.idCategory = c.idCategory ) ' .
                    ' LEFT JOIN ' . $this->getTableClassroom() . ' as l ON l.idClassroom = e.idLaboratory' .
                    " WHERE e.idCourse = '" . $id_course . "'" . $tenant_query;
            if ($order_by) {
                $query .= 'ORDER BY ' . $order_by;
            } else {
                $query .= ' ORDER BY c.name, e.title, e.date, e.deadLine';
            }
        } else {
            $query = 'SELECT e.idEvent, e.idCourse, e.idLaboratory, e.idCategory, e.title, e.description, e.date, e.maxUser, e.deadLine, e.fromTime, e.toTime, c.name, l.name' .
                    ' FROM ' . $this->getTableEvents() . ' as e LEFT JOIN ' . $this->getTableCategory() . ' as c ON ( e.idCategory = c.idCategory ) ' .
                    ' LEFT JOIN ' . $this->getTableClassroom() . ' as l ON l.idClassroom = e.idLaboratory' .
                    ' WHERE 1 ' . $tenant_query .
                    ' ORDER BY c.name, e.date DESC, e.deadLine DESC';
        }

        $result = sql_query($query);
        $num_rows = sql_num_rows($result);

        if ($num_rows) {
            $re = [];

            while (list($id_event, $id_course, $id_laboratory, $id_category, $title, $description, $date, $max_user, $deadline, $from_time, $to_time, $category_name, $laboratory_name) = sql_fetch_row($result)) {
                $user_subscribed = $this->getSubscribedUser($id_event);
                $available = $max_user - $user_subscribed;

                $re[$id_event][EVENT_ID] = $id_event;
                $re[$id_event][EVENT_ID_LABORATORY] = $id_laboratory;
                $re[$id_event][EVENT_ID_CATEGORY] = $id_category;
                $re[$id_event][EVENT_TITLE] = $title;
                $re[$id_event][EVENT_DESCRIPTION] = $description;
                $re[$id_event][EVENT_DATE] = $date;
                $re[$id_event][EVENT_MAX_USER] = $max_user;
                $re[$id_event][EVENT_DEADLINE] = $deadline;
                $re[$id_event][EVENT_FROM_TIME] = $from_time;
                $re[$id_event][EVENT_TO_TIME] = $to_time;
                if ($id_category) {
                    $re[$id_event][EVENT_CATEGORY_NAME] = $category_name;
                } else {
                    $re[$id_event][EVENT_CATEGORY_NAME] = $lang->def('_UNDEFINITED');
                }
                $re[$id_event][EVENT_USER_SUBSCRIBED] = $user_subscribed;
                $re[$id_event][EVENT_AVAILABLE_PLACES] = $available;
                $re[$id_event][EVENT_ID_COURSE] = $id_course;
                if ($id_laboratory) {
                    $re[$id_event][EVENT_LABORATORY_NAME] = $laboratory_name;
                } else {
                    $re[$id_event][EVENT_LABORATORY_NAME] = $lang->def('_UNDEFINITED');
                }
            }

            return $re;
        } else {
            return false;
        }
    }

    /**
     * Function that return the event maked in the past by the user.
     *
     * @param int $id_course The id of the course for show the event, if false show all events
     * @param int $id_user   The idst of the user
     *
     * @return array List of the id of the events that the user maked else return false
     */
    public function viewPastEvents($id_course = false, $id_user, $order_by = false)
    {
        $lang = Tangerine365Language::createInstance('reservation');
        $tenant_query = getTenantQuery($this->getTableEvents(), 'e');
        if ($id_course) {
            $query = 'SELECT e.idEvent, e.idCourse, e.idLaboratory, e.idCategory, e.title, e.description, e.date, e.maxUser, e.deadLine, e.fromTime, e.toTime, c.name' .
                    ' FROM ' . $this->getTableEvents() . ' as e LEFT JOIN  ' . $this->getTableCategory() . ' as c ON e.idCategory = c.idCategory' .
                    ' JOIN  ' . $this->getTableSubscribed() . ' as s' .
                    ' LEFT JOIN ' . $this->getTableClassroom() . ' as l ON l.idClassroom = e.idLaboratory' .
                    " WHERE e.idCourse = '" . $id_course . "'" .
                    " AND e.date < '" . date('Y-m-d') . "'" .
                    ' AND s.idEvent = e.idEvent' .
                    " AND s.idstUser = '" . $id_user . "' " . $tenant_query;
            if ($order_by) {
                $query .= 'ORDER BY ' . $order_by;
            } else {
                $query .= ' ORDER BY c.name, e.title, e.date, e.deadLine';
            }
        } else {
            $query = 'SELECT e.idEvent, e.idCourse, e.idLaboratory, e.idCategory, e.title, e.description, e.date, e.maxUser, e.deadLine, e.fromTime, e.toTime, c.name' .
                    ' FROM ' . $this->getTableEvents() . ' as e LEFT JOIN ' . $this->getTableCategory() . ' as c  ON e.idCategory = c.idCategory ' .
                    ' JOIN ' . $this->getTableSubscribed() . ' as s' .
                    ' LEFT JOIN ' . $this->getTableClassroom() . ' as l ON l.idClassroom = e.idLaboratory' .
                    " WHERE e.date < '" . date('Y-m-d') . "'" .
                    ' s.idEvent = e.idEvent' .
                    " AND s.idstUser = '" . $id_user . "' " . $tenant_query .
                    ' ORDER BY c.name, e.date, e.deadLine';
        }

        $result = sql_query($query);
        $num_rows = sql_num_rows($result);

        if ($num_rows) {
            $re = [];

            while (list($id_event, $id_course, $id_laboratory, $id_category, $title, $description, $date, $max_user, $deadline, $from_time, $to_time, $category_name, $laboratory_name) = sql_fetch_row($result)) {
                $user_subscribed = $this->getSubscribedUser($id_event);
                $available = $max_user - $user_subscribed;

                $re[$id_event][EVENT_ID] = $id_event;
                $re[$id_event][EVENT_ID_LABORATORY] = $id_laboratory;
                $re[$id_event][EVENT_ID_CATEGORY] = $id_category;
                $re[$id_event][EVENT_TITLE] = $title;
                $re[$id_event][EVENT_DESCRIPTION] = $description;
                $re[$id_event][EVENT_DATE] = $date;
                $re[$id_event][EVENT_MAX_USER] = $max_user;
                $re[$id_event][EVENT_DEADLINE] = $deadline;
                $re[$id_event][EVENT_FROM_TIME] = $from_time;
                $re[$id_event][EVENT_TO_TIME] = $to_time;
                if ($id_category) {
                    $re[$id_event][EVENT_CATEGORY_NAME] = $category_name;
                } else {
                    $re[$id_event][EVENT_CATEGORY_NAME] = $lang->def('_UNDEFINITED');
                }
                $re[$id_event][EVENT_USER_SUBSCRIBED] = $user_subscribed;
                $re[$id_event][EVENT_AVAILABLE_PLACES] = $available;
                $re[$id_event][EVENT_ID_COURSE] = $id_course;
                if ($id_laboratory) {
                    $re[$id_event][EVENT_LABORATORY_NAME] = $laboratory_name;
                } else {
                    $re[$id_event][EVENT_LABORATORY_NAME] = $lang->def('_UNDEFINITED');
                }
            }

            return $re;
        } else {
            return false;
        }
    }

    /**
     * Function that return the event where and user is subscribed, don't show the past events.
     *
     * @param int $id_course The id of the course for show the event, if false show all events
     * @param int $id_user   The idst of the user
     *
     * @return array List of the id of the events where the user is subscribed else return false
     */
    public function viewMyEvents($id_course = false, $id_user, $order_by = false)
    {
        $lang = Tangerine365Language::createInstance('reservation');

        if ($id_course) {
            $query = 'SELECT e.idEvent, e.idCourse, e.idLaboratory, e.idCategory, e.title, e.description, e.date, e.maxUser, e.deadLine, e.fromTime, e.toTime, c.name, l.name' .
                    ' FROM ' . $this->getTableEvents() . ' as e LEFT JOIN ' . $this->getTableCategory() . ' as c ON e.idCategory = c.idCategory' .
                    ' JOIN ' . $this->getTableSubscribed() . ' as s' .
                    ' LEFT JOIN ' . $this->getTableClassroom() . ' as l ON l.idClassroom = e.idLaboratory' .
                    " WHERE e.idCourse = '" . $id_course . "'" .
                    " AND e.date >= '" . date('Y-m-d') . "'" .
                    ' AND s.idEvent = e.idEvent' .
                    " AND s.idstUser = '" . $id_user . "'";
            if ($order_by) {
                $query .= 'ORDER BY ' . $order_by;
            } else {
                $query .= ' ORDER BY c.name, e.title, e.date, e.deadLine';
            }
        } else {
            $query = 'SELECT e.idEvent, e.idCourse, e.idLaboratory, e.idCategory, e.title, e.description, e.date, e.maxUser, e.deadLine, e.fromTime, e.toTime, c.name, l.name' .
                    ' FROM ' . $this->getTableEvents() . ' as e LEFT JOIN  ' . $this->getTableCategory() . ' as c ON e.idCategory = c.idCategory ' .
                    ' JOIN ' . $this->getTableSubscribed() . ' as s' .
                    ' LEFT JOIN ' . $this->getTableClassroom() . ' as l ON l.idClassroom = e.idLaboratory' .
                    " WHERE e.date >= '" . date('Y-m-d') . "'" .
                    ' AND s.idEvent = e.idEvent' .
                    " AND s.idstUser = '" . $id_user . "'" .
                    ' ORDER BY c.name, e.date, e.deadLine';
        }

        $result = sql_query($query);
        $num_rows = sql_num_rows($result);

        if ($num_rows) {
            $re = [];

            while (list($id_event, $id_course, $id_laboratory, $id_category, $title, $description, $date, $max_user, $deadline, $from_time, $to_time, $category_name, $laboratory_name) = sql_fetch_row($result)) {
                $user_subscribed = $this->getSubscribedUser($id_event);
                $available = $max_user - $user_subscribed;

                $re[$id_event][EVENT_ID] = $id_event;
                $re[$id_event][EVENT_ID_LABORATORY] = $id_laboratory;
                $re[$id_event][EVENT_ID_CATEGORY] = $id_category;
                $re[$id_event][EVENT_TITLE] = $title;
                $re[$id_event][EVENT_DESCRIPTION] = $description;
                $re[$id_event][EVENT_DATE] = $date;
                $re[$id_event][EVENT_MAX_USER] = $max_user;
                $re[$id_event][EVENT_DEADLINE] = $deadline;
                $re[$id_event][EVENT_FROM_TIME] = $from_time;
                $re[$id_event][EVENT_TO_TIME] = $to_time;
                if ($id_category) {
                    $re[$id_event][EVENT_CATEGORY_NAME] = $category_name;
                } else {
                    $re[$id_event][EVENT_CATEGORY_NAME] = $lang->def('_UNDEFINITED');
                }
                $re[$id_event][EVENT_USER_SUBSCRIBED] = $user_subscribed;
                $re[$id_event][EVENT_AVAILABLE_PLACES] = $available;
                $re[$id_event][EVENT_ID_COURSE] = $id_course;
                if ($id_laboratory) {
                    $re[$id_event][EVENT_LABORATORY_NAME] = $laboratory_name;
                } else {
                    $re[$id_event][EVENT_LABORATORY_NAME] = $lang->def('_UNDEFINITED');
                }
            }

            return $re;
        } else {
            return false;
        }
    }

    /**
     * Function that add a new subscription to an event.
     *
     * @param int $idst_user Idst of the user
     * @param int $id_event  Id of the event
     *
     * @return bool True if done else false
     */
    public function addSubscription($idst_user, $id_event)
    {
        if ($this->controlEventFull($id_event)) {
            $this->auditReservation('Reservation Subscription', 'User could not subscribe to reservation event (event full)', 'reservation.subscribed', 'reservation_event', $id_event, null, ['Reason' => 'Event full'], false, null, $idst_user);

            return false;
        }

        if ($this->controlUserSubscription($idst_user, $id_event)) {
            return true;
        }

        $query = 'INSERT INTO ' . $this->getTableSubscribed() . '' .
                ' (idstUser, idEvent)' .
                " VALUES ('" . $idst_user . "', '" . $id_event . "')";

        $result = sql_query($query);
        $this->auditReservation('Reservation Subscription', 'User subscribed to reservation event', 'reservation.subscribed', 'reservation_event', $id_event, null, [], (bool) $result, null, $idst_user);

        return $result;
    }

    /**
     * Function that delete a subscription to an event.
     *
     * @param int $idst_user Idst of the user
     * @param int $id_event  Id of the event
     *
     * @return bool True if done else false
     */
    public function delSubscription($idst_user, $id_event)
    {
        $query = 'DELETE' .
                ' FROM ' . $this->getTableSubscribed() . '' .
                " WHERE idstUser = '" . $idst_user . "'" .
                " AND idEvent = '" . $id_event . "'";

        $result = sql_query($query);
        $this->auditReservation('Reservation Unsubscription', 'User unsubscribed from reservation event', 'reservation.unsubscribed', 'reservation_event', $id_event, null, [], (bool) $result, null, $idst_user);

        return $result;
    }

    /**
     * Function that switch a subscription.
     *
     * @param int $idst_user    Idst of the user
     * @param int $id_old_event Id of the subscription event to delete
     * @param int $id_new_event Id of the subscription event to insert
     *
     * @return bool True if done else false
     */
    public function switchSubscription($idst_user, $id_old_event, $id_new_event)
    {
        if ($this->controlEventFull($id_new_event)) {
            return false;
        }

        $re = $this->addSubscription($idst_user, $id_new_event);

        if ($re) {
            $re = $this->delSubscription($idst_user, $id_old_event);

            return $re;
        } else {
            return false;
        }
    }

    /**
     * Function that return the idst of the user subscribed to an event.
     *
     * @param int $id_event The id of the event
     *
     * @return array $re[$id_event][] = $idst_user
     */
    public function viewSubscription($id_event)
    {
        $query = 'SELECT idstUser' .
                ' FROM ' . $this->getTableSubscribed() . '' .
                " WHERE idEvent = '" . $id_event . "'";

        $result = sql_query($query);

        $re = [];

        while ($row = sql_fetch_row) {
            $re[$id_event][] = $row[0];
        }
    }

    public function viewCategory($id_course = false)
    {
        $lang = Tangerine365Language::createInstance('reservation');
        $tenant_query = getTenantQuery($this->getTableCategory());
        $query = 'SELECT idCategory, name, idCourse, maxSubscription' .
                ' FROM ' . $this->getTableCategory() . '';

        if ($id_course) {
            $query .= " WHERE (idCourse = '" . $id_course . "'" .
                        " OR idCourse = '0')" . $tenant_query;
        }else {
            $query .= " WHERE 1 " . $tenant_query;
        }
        $result = sql_query($query);
        $num_rows = sql_num_rows($result);

        $re = [];
        // $re[0][CATEGORY_ID] = 0;
        // $re[0][CATEGORY_NAME] = $lang->def('_UNDEFINITED');
        // $re[0][CATEGORY_ID_COURSE] = 0;
        // $re[0][CATEGORY_MAX_SUBSCRIPTION] = 0;

        if ($num_rows) {
            while (list($id_category, $name, $id_course_2, $max_subscription) = sql_fetch_row($result)) {
                $re[$id_category][CATEGORY_ID] = $id_category;
                $re[$id_category][CATEGORY_NAME] = $name;
                $re[$id_category][CATEGORY_ID_COURSE] = $id_course_2;
                $re[$id_category][CATEGORY_MAX_SUBSCRIPTION] = $max_subscription;
            }
        }

        return $re;
    }

    public function getCategoryMaxSubscription($id_category)
    {
        $query = 'SELECT maxSubscription' .
                ' FROM ' . $this->getTableCategory() . '' .
                " WHERE idCategory = '" . $id_category . "'";

        $result = sql_query($query);

        list($re) = sql_fetch_row($result);

        return $re;
    }

    /**
     * Function that add a new category.
     *
     * @param string $name Name
     *
     * @return bool True if done else false
     */
    public function addCategory($name, $max_subscription, $id_course = false)
    {
        if ($id_course) {
            $query = 'INSERT INTO ' . $this->getTableCategory() . '' .
                    ' (name, idCourse, maxSubscription)' .
                    " VALUES ('" . $name . "', '" . $id_course . "', '" . $max_subscription . "')";
        } else {
            $query = 'INSERT INTO ' . $this->getTableCategory() . '' .
                    ' (name, maxSubscription)' .
                    " VALUES ('" . $name . "', '" . $max_subscription . "')";
        }
        $result = sql_query($query);
        $auditNewId = $result ? sql_insert_id() : null;
        if($result){
            updateTenantIdAfterInsert($this->getTableCategory(), null, 'idCategory');   
        } 
        $this->auditReservation('Reservation Category Creation', 'Reservation category created', 'reservation.category_created', 'reservation_category', $auditNewId, $name, ['Max subscriptions' => $max_subscription], (bool) $result, $id_course ?: null);
        return $result;
    }

    /**
     * Function that delete a category.
     *
     * @param int $id_category Id of the category
     *
     * @return bool True if done else false
     */
    public function delCategory($id_category)
    {
        $query = 'DELETE ' .
                ' FROM ' . $this->getTableCategory() . '' .
                " WHERE idCategory = '" . $id_category . "'";

        $result = sql_query($query);

        if ($result) {
            $query = 'UPDATE ' . $this->getTableEvents() . '' .
                    " SET idCategory = '0'" .
                    " WHERE idCategory = '" . $id_category . "'";

            $result = sql_query($query);
            $this->auditReservation('Reservation Category Deletion', 'Reservation category deleted', 'reservation.category_deleted', 'reservation_category', $id_category, null, [], (bool) $result);

            return $result;
        } else {
            $this->auditReservation('Reservation Category Deletion', 'Reservation category deleted', 'reservation.category_deleted', 'reservation_category', $id_category, null, [], false);

            return false;
        }
    }

    /**
     * Function that modify a category.
     *
     * @param int    $id_category Id of the category
     * @param string $name        New name
     *
     * @return bool True if done else false
     */
    public function modCategory($id_category, $name, $max_subscription)
    {
        $query = 'UPDATE ' . $this->getTableCategory() . '' .
                " SET name = '" . $name . "'," .
                " maxSubscription = '" . $max_subscription . "'" .
                " WHERE idCategory = '" . $id_category . "'";

        $result = sql_query($query);
        $this->auditReservation('Reservation Category Update', 'Reservation category updated', 'reservation.category_updated', 'reservation_category', $id_category, $name, ['Max subscriptions' => $max_subscription], (bool) $result);

        return $result;
    }
}
