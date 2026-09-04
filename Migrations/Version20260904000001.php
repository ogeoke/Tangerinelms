<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add missing mail templates referenced by the event system and notification code
 * but not yet seeded in core_mail_templates.
 */
final class Version20260904000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add missing mail templates for event-driven notifications';
    }

    public function up(Schema $schema): void
    {
        $templates = [
            [
                'title' => 'User refused',
                'emailCode' => '_REFUSED_USER_TEXT',
                'subject' => 'User not approved',
                'body' => 'The administrator of [url] has not approved your subscription request',
            ],
            [
                'title' => 'New user welcome',
                'emailCode' => '_TO_NEW_USER_TEXT',
                'subject' => 'New user subscribed',
                'body' => 'New user subscribed',
            ],
            [
                'title' => 'User modified (event)',
                'emailCode' => '_EVENT_MOD_USER_TEXT',
                'subject' => 'User has been modified',
                'body' => 'User with [firstname] [lastname] and userId : [username] has been modified in platform : [url]',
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
                'title' => 'Unsubscribed from edition course event',
                'emailCode' => '_EVENT_EDITION_COURSE_EVENT_UNSUBSCRIBE_USER_TEXT',
                'subject' => 'You have been unsubscribed from the course',
                'body' => 'Dear [firstname] [lastname],<br/>you have been unsubscribed from the edition ([edition_code]) - [edition]',
            ],
            [
                'title' => 'Password changed',
                'emailCode' => '_PASSWORD_CHANGED',
                'subject' => 'Password changed',
                'body' => 'and your password has been changed to: [password]',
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
