<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * On a 1Gov instance, the mail template (PMS_COURSE_RECOMMENDATION) of the email Gov PMS sends a learner who is already on
 * the course a supervisor assigns. Like PMS_COURSE_ASSIGNMENT (Version20261208000002) it belongs to the platform only, and is
 * added here because the database layer rewrites square brackets at runtime. Without it the built-in wording is used.
 */
final class Version20261208000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'PMS_COURSE_RECOMMENDATION mail template';
    }

    public function up(Schema $schema): void
    {
        // the CLI may not have loaded is1Gov(): the same two .env keys are read
        $oneGov = function_exists('is1Gov') ? is1Gov()
            : in_array('1gov', [strtolower((string) \EnvUtil::getEnv('CLIENT_NAME')), strtolower((string) \EnvUtil::getEnv('APP_INSTANCE'))], true);
        if (!$oneGov) {
            return;
        }
        defined('IN_TANGERINE365') || define('IN_TANGERINE365', true);
        defined('_lms_') || define('_lms_', dirname(__DIR__) . '/appLms');
        require_once dirname(__DIR__) . '/appLms/lib/lib.pms_assignment.php';
        $esc = static function (string $text): string {
            return str_replace("'", "''", $text);
        };
        $code = \PmsAssignment::RECOMMENDATION_CODE;
        $template = \PmsAssignment::template($code);
        $this->addSql("INSERT INTO core_mail_templates (title, emailCode, subject, body, status) SELECT '" . $esc($template['title']) . "', '$code', '"
            . $esc($template['subject']) . "', '" . $esc($template['body']) . "', 1" . (getDatabaseDriver() != 'mysqli' ? '' : ' FROM DUAL')
            . " WHERE NOT EXISTS (SELECT 1 FROM core_mail_templates WHERE emailCode = '$code' AND tenant_id IS NULL)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM core_mail_templates WHERE emailCode = 'PMS_COURSE_RECOMMENDATION'");
    }
}
