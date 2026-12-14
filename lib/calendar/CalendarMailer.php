<?php

namespace Tangerine365\lib\Calendar;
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
use CalendarDataContainer;
use Tangerine365\lib\Mailer\Tangerine365Mailer;
use Tangerine365\lib\Domain\DomainHandler;

class CalendarMailer extends Tangerine365Mailer
{
    /** @return bool whether the email was sent, or queued */
    public function sendCalendarToUser(CalendarDataContainer $calendar, $user)
    {
        $mail_text = \Lang::t('_COURSE_DATE_CALENDAR_MAILTEXT', 'course');
        $mail_text = str_replace(['[url]', '[userid]'], [\Tangerine365\lib\Get::site_url(), ltrim($user['username'], '/')], $mail_text);

        $subject = \Lang::t('_COURSE_DATE_CALENDAR_MAILTEXT_TITLE', 'course');
        $result = $this->SendMail(
            [$user['email']],
            $subject,
            $mail_text,
            DomainHandler::getInstance()->getMailerField('sender_mail_system'),
            [$calendar->getFile()],
            [
                MAIL_REPLYTO => DomainHandler::getInstance()->getMailerField('replyto_mail'),
                MAIL_SENDER_ACLNAME => DomainHandler::getInstance()->getMailerField('sender_name_system'),
            ]
        );

        // SendMail() gives true when queued, else the result of each recipient
        return is_array($result) ? (bool)($result[$user['email']] ?? false) : (bool)$result;
    }
}
