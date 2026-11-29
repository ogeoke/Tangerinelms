<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240815000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
//        $this->addSql("
//            INSERT INTO core_mail_templates (title, emailCode, subject, body, status)
//            VALUES (
//                'Automated Course Subscription Request',
//                'AUTOMATIC_COURSE_SUBSCRIPTION_REQUEST',
//                'Automated Course Subscription Request',
//                '<p class=\"code-line\" dir=\"auto\" data-line=\"2\">Dear Admin,</p>
//                <p class=\"code-line\" dir=\"auto\" data-line=\"4\">This is an automated notification from [site_name].</p>
//                <p class=\"code-line\" dir=\"auto\" data-line=\"6\"><strong>[user_fullname] ([user_email])</strong> has expressed interest in subscribing to the following course:</p>
//                <p class=\"code-line\" dir=\"auto\" data-line=\"8\"><strong>Course Title:</strong> [course_name]<br /><strong>Course Code:</strong> [course_code]<br /><strong>Requested by:</strong> [user_fullname] &nbsp;<br /><strong>User Email:</strong> [user_email]&nbsp;<br /><strong>Request Date:</strong> [request_date]</p>
//                <p class=\"code-line\" dir=\"auto\" data-line=\"12\">Please review and process this request by subscribing him/her to the course at your earliest convenience.</p>
//                <p class=\"code-line\" dir=\"auto\" data-line=\"14\">If any additional information is needed, you may contact the user directly.</p>
//                <p class=\"code-line\" dir=\"auto\" data-line=\"16\">Thank you for your prompt attention to this request.</p>
//                <p class=\"code-line\" dir=\"auto\" data-line=\"18\">Best regards,</p>
//                &nbsp;',
//                '1'
//            )
//        ");
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
