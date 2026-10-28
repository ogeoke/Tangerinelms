<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Talent Marketplace 1.1.0: the tables for invitations, key roles and succession readiness, the three new notifications in the Event Manager (an employee is
 * invited, readiness changed, a key role has nobody ready), and the report type "Talent Marketplace" of the LMS Reports. Nothing is changed when it is already
 * there, and nothing is done where the plugin was never installed.
 */
final class Version20261028000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Talent Marketplace 1.1.0: invitations, key roles, succession readiness, notifications, report type';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() != 'mysqli';
        $installed = $mssql
            ? (int) $this->connection->fetchOne("SELECT COUNT(*) FROM sys.tables WHERE name = 'tm_opportunity'") > 0
            : (int) $this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'tm_opportunity'") > 0;
        if (!$installed) {
            return;
        }

        $file = dirname(__DIR__) . '/plugins/TalentMarketplace/db/' . ($mssql ? 'mssql' : 'mysqli') . '/update.sql';
        foreach ($this->statements((string) file_get_contents($file), $mssql) as $sql) {
            $this->addSql($sql);
        }

        require_once dirname(__DIR__) . '/lib/lib.plugineventnotifier.php';
        require_once dirname(__DIR__) . '/plugins/TalentMarketplace/src/Support/TalentEvents.php';
        foreach (\Plugin\TalentMarketplace\Support\TalentEvents::all() as $def) {
            foreach (\PluginEventNotifier::registrationSql($def, $mssql) as $sql) {
                $this->addSql($sql);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM learning_report WHERE class_name = 'TalentMarketplace'");
        require_once dirname(__DIR__) . '/plugins/TalentMarketplace/src/Support/TalentEvents.php';
        foreach ([\Plugin\TalentMarketplace\Support\TalentEvents::INVITED, \Plugin\TalentMarketplace\Support\TalentEvents::SUCCESSION_CHANGED, \Plugin\TalentMarketplace\Support\TalentEvents::NO_SUCCESSOR] as $class) {
            $def = \Plugin\TalentMarketplace\Support\TalentEvents::def($class);
            $this->addSql("DELETE FROM core_event_consumer_class WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '" . $def['class'] . "')");
            $this->addSql("DELETE FROM core_event_manager WHERE idClass IN (SELECT idClass FROM core_event_class WHERE class = '" . $def['class'] . "')");
            $this->addSql("DELETE FROM core_event_class WHERE class = '" . $def['class'] . "'");
            $this->addSql("DELETE FROM core_mail_templates WHERE emailCode = '" . $def['code'] . "'");
        }
    }

    /** the statements of a plugin SQL file: comment lines removed, split at the semicolons that end a statement */
    private function statements(string $sql, bool $mssql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);

        return array_values(array_filter(array_map('trim', explode(';', $sql))));
    }
}
