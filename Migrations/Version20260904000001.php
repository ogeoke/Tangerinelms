<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comprehensive mail-template seed for every email code referenced by
 * setBodyLangText('email', ...) in the codebase.
 *
 * Uses WHERE NOT EXISTS so already-seeded rows (from earlier migrations
 * or the original install) are never overwritten.
 */
final class Version20260904000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Seed all mail templates referenced by the email composer';
    }

    public function up(Schema $schema): void
    {
        $templates = [
            [
                'title' => 'New announcement',
                'emailCode' => '_ALERT_TEXT',
                'subject' => 'New announcement',
                'body' => 'A new announcement was published in the course &quot;[course]&quot;<br/>Title: &apos;[title]&apos;<br/>[text]<br/>You can read it on Tangerine365 at URL <a href="[url]">[url]</a>',
            ],
            [
                'title' => 'Course properties have been changed',
                'emailCode' => '_ALERT_TEXT_MODCOURSE_INFO',
                'subject' => 'Course properties have been changed',
                'body' => 'Course properties have been changed',
            ],
            [
                'title' => 'Subscription request approved',
                'emailCode' => '_APPROVED_SUBSCRIBED_TEXT',
                'subject' => 'Subscription request approved',
                'body' => 'Your course subscription request to [course] has been approved by the administrator. You can enter the course clicking the URL located in <a href="[url]">[url]</a>',
            ],
            [
                'title' => 'User accepted',
                'emailCode' => '_APPROVED_USER_TEXT',
                'subject' => 'User accepted',
                'body' => 'The administrator has confirmed your subscription request to <a href="[url]">[url]</a>',
            ],
            [
                'title' => 'Course schedule update',
                'emailCode' => '_COURSE_SCHEDULE_UPDATE_TEXT',
                'subject' => 'Course: [course] Schedule Updated',
                'body' => '&lt;p&gt; We would like to inform you that the schedule for the course: <strong>[course]</strong> has been updated. &lt;/p&gt;<br />&lt;ul&gt; Previous Timeline:<br />&lt;li&gt; <strong>Start Date:</strong> [old_date_begin]&lt;/li&gt;<br />&lt;li&gt; <strong>End Date:</strong> [old_date_end] &lt;/li&gt;<br />&lt;/ul&gt;<br />&lt;ul&gt; Revised Timeline:&nbsp;<br />&lt;li&gt; <strong>Start Date:&nbsp;</strong>[new_date_begin] &lt;/li&gt;<br />&lt;li&gt; <strong>End Date:&nbsp;</strong>[new_date_end] &lt;/li&gt;<br />&lt;/ul&gt;<br />&lt;p&gt; Please take note of the new dates and adjust your plans accordingly. &lt;/p&gt;<br />&lt;p&gt;If you have any questions, kindly contact the course administrator. &lt;/p&gt;<br />&lt;p&gt;Best regards &lt;/p&gt;',
            ],
            [
                'title' => 'User subscription deleted',
                'emailCode' => '_DEL_USER_SUBSCRIPTION_TEXT',
                'subject' => 'Your subscription has been deleted',
                'body' => 'Your subscription at the course [course] at the address <a href="[url]">[url]</a> has been deleted',
            ],
            [
                'title' => 'Subscription request refused',
                'emailCode' => '_DENY_SUBSCRIBED_TEXT',
                'subject' => 'Subscription request refused',
                'body' => 'Your subscription to the course [course] has been refused by the administrator at the address <a href="[url]">[url]</a>',
            ],
            [
                'title' => 'User account deleted',
                'emailCode' => '_DELETED_USER_TEXT',
                'subject' => 'Your account has been deleted',
                'body' => 'Your account at <a href="[url]">[url]</a> with the username [userid] has been deleted',
            ],
            [
                'title' => 'User node change (SBJ key used as body)',
                'emailCode' => '_EVENT_CHANGE_NODE_USER_SBJ',
                'subject' => 'User node change',
                'body' => '[url] [firstname] [lastname] [username]',
            ],
            [
                'title' => 'User org chart node changed',
                'emailCode' => '_EVENT_CHANGE_NODE_USER_TEXT',
                'subject' => 'User node change',
                'body' => '[url] [firstname] [lastname] [username]',
            ],
            [
                'title' => 'Unsubscribed from classroom course date event',
                'emailCode' => '_EVENT_CLASSROOM_COURSE_DATE_EVENT_UNSUBSCRIBE_USER_TEXT',
                'subject' => 'You have been unsubscribed from the course',
                'body' => 'Dear [firstname] [lastname],<br/>you have been unsubscribed from the classroom course ([classroom_code]) - [classroom_date]',
            ],
            [
                'title' => 'User suspended from course',
                'emailCode' => '_EVENT_COURSE_EVENT_SUSPENDED_USER_TEXT',
                'subject' => 'User suspended from course',
                'body' => '[url] [firstname] [lastname] [course] [username]',
            ],
            [
                'title' => 'Unsubscribed from course',
                'emailCode' => '_EVENT_COURSE_EVENT_UNSUBSCRIBE_USER_TEXT',
                'subject' => 'You have been unsubscribed from the course',
                'body' => 'Dear [firstname] [lastname],<br/>you have been unsubscribed from the course ([course_code]) - [course]',
            ],
            [
                'title' => 'Unsubscribed from edition course event',
                'emailCode' => '_EVENT_EDITION_COURSE_EVENT_UNSUBSCRIBE_USER_TEXT',
                'subject' => 'You have been unsubscribed from the course',
                'body' => 'Dear [firstname] [lastname],<br/>you have been unsubscribed from the edition ([edition_code]) - [edition]',
            ],
            [
                'title' => 'User modified (event)',
                'emailCode' => '_EVENT_MOD_USER_TEXT',
                'subject' => 'User has been modified',
                'body' => 'User with [firstname] [lastname] and userId : [username] has been modified in platform : [url]',
            ],
            [
                'title' => 'User suspended',
                'emailCode' => '_EVENT_SUSPENDED_USER_TEXT',
                'subject' => 'User suspended',
                'body' => '[url] [firstname] [lastname] [username]',
            ],
            [
                'title' => 'Subscription changed',
                'emailCode' => '_MOD_USER_SUBSCRIPTION_TEXT',
                'subject' => 'Your subscription has been changed',
                'body' => 'Your subscription at the course [course] at the address <a href="[url]">[url]</a> has been changed',
            ],
            [
                'title' => 'User account modified',
                'emailCode' => '_MODIFIED_USER_TEXT',
                'subject' => 'The user account has been modified',
                'body' => 'Your account at the site <a href="[url]">[url]</a> has been modified:<br/>Username: [userid]',
            ],
            [
                'title' => 'New forum',
                'emailCode' => '_NEW_FORUM_BODY',
                'subject' => 'New forum',
                'body' => 'New forum added to the course &apos;[course]&apos; at the address [url] Title: [title] [text]',
            ],
            [
                'title' => 'New message in thread',
                'emailCode' => '_NEW_MESSAGE_INSERT_IN_THREAD',
                'subject' => 'Alert: New message in a thread',
                'body' => 'There is a new message in a thread that you are following<br/>[url] &gt; [course] &gt; [forum_title] &gt; [thread_title]',
            ],
            [
                'title' => 'New thread in forum',
                'emailCode' => '_NEW_THREAD_INSERT_IN_FORUM',
                'subject' => 'Alert: new thread',
                'body' => 'There is a new thread in<br/><a href="[url]">[url]</a> &gt; [course] &gt; [forum_title]<br/>Title: [thread_title]',
            ],
            [
                'title' => 'Overbooking user enrolled',
                'emailCode' => '_NEW_USER_OVERBOOKING_SUBSCRIBED_TEXT',
                'subject' => 'User enrolled in overbooking',
                'body' => 'The user [firstname] [lastname], has been enrolled in course [course] with overbooking state on platform [url]',
            ],
            [
                'title' => 'User enrolled in course',
                'emailCode' => '_NEW_USER_SUBSCRIBED_TEXT',
                'subject' => 'You have been enrolled in course',
                'body' => 'You have been enrolled in the course : [course] at URL: <a href="[url]">[url]</a>',
            ],
            [
                'title' => 'New user enrolled (moderators)',
                'emailCode' => '_NEW_USER_SUBSCRIBED_TEXT_MODERATORS',
                'subject' => 'A new user has been enrolled in a course',
                'body' => 'A new user, [firstname] [lastname] [username] has been enrolled in course [course]',
            ],
            [
                'title' => 'User waiting course subscription approval',
                'emailCode' => '_NEW_USER_SUBS_WAITING_TEXT',
                'subject' => 'User is waiting for course subscription approval',
                'body' => 'New user subscribed to the &apos;[course]&apos; course and is waiting to be approved.<br/><br/><a href="[url]">[url]</a>',
            ],
            [
                'title' => 'User waiting course unsubscription approval',
                'emailCode' => '_NEW_USER_UNSUBS_WAITING_TEXT',
                'subject' => 'User is waiting for course unsubscription approval',
                'body' => 'New user unsubscribed to the &apos;[course]&apos; course and is waiting to be approved.<br/><br/><a href="[url]">[url]</a>',
            ],
            [
                'title' => 'Password changed',
                'emailCode' => '_PASSWORD_CHANGED',
                'subject' => 'Password changed',
                'body' => 'and your password has been changed to: [password]',
            ],
            [
                'title' => 'Course purchased',
                'emailCode' => '_PURCHASE_COURSE_MAIL_TEXT',
                'subject' => 'A user purchased a course',
                'body' => 'The user [firstname] [lastname] ([username] - [email])<br/>purchased the course [course] on platform [url]<br/><br/>[fields]<br/>ORDER #[id_transaction]<br/>on: [date_transaction]<br/>Total: [price] &euro;<br/>Method: [method]',
            ],
            [
                'title' => 'New user registered',
                'emailCode' => '_REGISTERED_USER_TEXT',
                'subject' => 'You are now registered in our system',
                'body' => 'You are now registered in our system at <a href="[url]">[url]</a> with this account:<br/>Username: [userid]<br/>Password: [password]',
            ],
            [
                'title' => 'User refused',
                'emailCode' => '_REFUSED_USER_TEXT',
                'subject' => 'User not approved',
                'body' => 'The administrator of [url] has not approved your subscription request',
            ],
            [
                'title' => 'New user group subscription waiting for approval',
                'emailCode' => '_TO_APPROVE_GROUP_USER_TEXT',
                'subject' => 'New user group subscription waiting for approval',
                'body' => 'There is a new user subscription to a moderated group waiting for approval at <a href="[url]">[url]</a>',
            ],
            [
                'title' => 'New user waiting for approval',
                'emailCode' => '_TO_APPROVE_USER_TEXT',
                'subject' => 'New user waiting for the approval',
                'body' => 'New user is registered at [url] and awaiting your approval',
            ],
            [
                'title' => 'New user welcome',
                'emailCode' => '_TO_NEW_USER_TEXT',
                'subject' => 'New user subscribed',
                'body' => 'New user subscribed',
            ],
            [
                'title' => 'User completed course',
                'emailCode' => '_USER_END_COURSE_TEXT',
                'subject' => 'A user has completed the course on forma.lms',
                'body' => 'The user [user] completed the course on Tangerine365',
            ],
            [
                'title' => 'User registered and waiting',
                'emailCode' => '_WAITING_USER_TEXT',
                'subject' => 'User is registered and waiting for your approval',
                'body' => 'There is a new user at <a href="[url]">[url]</a> waiting for the approval',
            ],
            [
                'title' => 'New message received',
                'emailCode' => '_YOU_RECIVE_MSG_TEXT',
                'subject' => 'You have received a new message',
                'body' => 'You have received a new message in the e-learning system at <a href="[url]">[url]</a> in the course [course] from the user [from]',
            ],
            [
                'title' => 'New message received (course)',
                'emailCode' => '_YOU_RECIVE_MSG_TEXT_COURSE',
                'subject' => 'You have received a new message',
                'body' => 'You received a new message from the e-learning system at <a href="[url]">[url]</a> in the course <b>[course]</b> from the user [from]',
            ],
        ];

        foreach ($templates as $tpl) {
            $this->addTemplateRow(
                $tpl['title'],
                $tpl['emailCode'],
                $tpl['subject'],
                $tpl['body']
            );
        }
    }

    private function addTemplateRow(
        string $title,
        string $emailCode,
        string $subject,
        string $body
    ): void {
        if (isMssql()) {
            $titleMs = str_replace("'", "''", $title);
            $codeMs  = str_replace("'", "''", $emailCode);
            $subjMs  = str_replace("'", "''", $subject);
            $bodyMs  = str_replace("'", "''", $body);
            $this->addSql(<<<SQL
                INSERT INTO core_mail_templates (title, emailCode, subject, body, status)
                SELECT '{$titleMs}', '{$codeMs}', '{$subjMs}', '{$bodyMs}', 1
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_mail_templates WHERE emailCode = '{$codeMs}'
                );
            SQL);
        } else {
            $titleMy = str_replace("'", "''", $title);
            $codeMy  = str_replace("'", "''", $emailCode);
            $subjMy  = str_replace("'", "''", $subject);
            $bodyMy  = str_replace("'", "''", $body);
            $this->addSql(<<<SQL
                INSERT INTO core_mail_templates (title, emailCode, subject, body, status)
                SELECT '{$titleMy}', '{$codeMy}', '{$subjMy}', '{$bodyMy}', 1
                WHERE NOT EXISTS (
                    SELECT 1 FROM core_mail_templates WHERE emailCode = '{$codeMy}'
                );
            SQL);
        }
    }

    public function down(Schema $schema): void
    {
        // Following the project convention: down() is intentionally empty.
        // Mail template data is user-customizable; removing it during rollback
        // would be destructive. Templates added by this migration can be
        // removed manually via the admin UI if needed.
    }
}
