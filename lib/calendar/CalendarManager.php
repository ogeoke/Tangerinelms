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

use Eluceo\iCal\Domain\Enum\EventStatus;
use Eluceo\iCal\Domain\ValueObject\Timestamp;
use Tangerine365\lib\Domain\DomainHandler;
use Symfony\Component\Uid\Uuid;

class CalendarManager
{
    public static function generateUniqueCalendarId()
    {
        return Uuid::v4()->toRfc4122();
    }

    /**
     * @param int   $idUser
     * @param false $immediateOutput
     *
     * @return CalendarDataContainer
     */
    public static function getCalendarDataContainerForDateDays(int $idCourse, int $idDate, ?int $idUser = -1, bool $immediateOutput = false)
    {
        $dateManager = new DateManager();
        $dateManager->generateCalendarIdForDate($idDate);
        $timezoneString = Tangerine365\lib\Get::sett('timezone', 'Africa/Lagos');

        $classroomModel = new ClassroomAlms($idCourse, $idDate);

        $dateInfo = $classroomModel->getDateInfo();

        $calendar = new \Eluceo\iCal\Domain\Entity\Calendar([]);
        $datetimezone = new DateTimeZone($timezoneString);

        $date = $classroomModel->getDateInfo();

        $days = $classroomModel->getAllDateDay();

        $classrooms = $classroomModel->getClassroomForDropdown();

        $idOrganization = null;
        if ($idUser > 0) {
            $uma = new UsermanagementAdm();

            if ($nodes = $uma->getUserFolders($idUser)) {
                $idst_oc = array_keys($nodes)[0];

                if ($query = sql_query("SELECT idOrg FROM %adm_org_chart_tree WHERE idst_oc = $idst_oc LIMIT 1")) {
                    $idOrganization = sql_fetch_object($query)->idOrg;
                }
            }
        }

        foreach ($days as $row) {
            $row['date_begin'] = substr($row['date_begin'], 0, 19);
            $row['date_end'] = substr($row['date_end'], 0, 19);

            $startdatetime = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $row['date_begin'], $datetimezone);
            $enddatetime = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $row['date_end'], $datetimezone);

            if (empty($row['calendarId'])) {
                $row['calendarId'] = $dateManager->generateCalendarIdForDateDay($idDate, $row['id']);
            }

            // Create event with UniqueIdentifier in constructor
            $event = new \Eluceo\iCal\Domain\Entity\Event(
                new \Eluceo\iCal\Domain\ValueObject\UniqueIdentifier($row['calendarId'])
            );
            $event->setSummary($date['name']);

            $event->setDescription(strip_tags($date['description']));

            if ($row['deleted']) {
                $event->setStatus(EventStatus::CANCELLED());
            }

            $event->setOrganizer(new \Eluceo\iCal\Domain\ValueObject\Organizer(
                new \Eluceo\iCal\Domain\ValueObject\EmailAddress(DomainHandler::getMailerField('sender_mail_system')),
                DomainHandler::getMailerField('sender_name_system')
            ));

            if (array_key_exists((int) $row['classroom'], $classrooms)) {
                $classroomString = strip_tags($classrooms[(int) $row['classroom']]);
                $event->setLocation(
                    new \Eluceo\iCal\Domain\ValueObject\Location($classroomString)
                );
            }

            $event->setOccurrence(
                new \Eluceo\iCal\Domain\ValueObject\TimeSpan(
                    new \Eluceo\iCal\Domain\ValueObject\DateTime($startdatetime, true),
                    new \Eluceo\iCal\Domain\ValueObject\DateTime($enddatetime, true)
                )
            );

            // Update the timestamp - use touch() method
            $event->touch(new Timestamp(new DateTimeImmutable()));

            $calendarAlarmText = Lang::t('_COURSE_CALENDAR_ALARM_TEXT', 'course');
            $calendarAlarmText = str_replace('[name]', $date['name'], $calendarAlarmText);

            // Create alarm using ValueObject\Alarm (not Entity\Alarm)
            $alarm = new \Eluceo\iCal\Domain\ValueObject\Alarm(
                new \Eluceo\iCal\Domain\ValueObject\Alarm\DisplayAction($calendarAlarmText),
                new \Eluceo\iCal\Domain\ValueObject\Alarm\RelativeTrigger(
                    \DateInterval::createFromDateString('-15 minutes')
                )
            );

            $event->addAlarm($alarm);

            $calendar->addEvent($event);
        }

        $fileName = $date['name'] . '.ics';

        $calendarContainer = new CalendarDataContainer($fileName, $calendar);

        if ($immediateOutput) {
            $calendarContainer->download();
        }

        return $calendarContainer;
    }
}
