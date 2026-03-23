<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260306000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add tenant id to the following tables';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql("ALTER TABLE learning_reservation_events ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE learning_reservation_category ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  learning_course_reminders ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  learning_course_reminders_interval ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  learning_kb_res ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  core_rules ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  core_rules_log ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  core_privacypolicy ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  core_fncrole_lang ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  core_fncrole_group_lang ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  core_auditlogs ADD tenant_id INT NULL");
        } else {
            $this->addSql("ALTER TABLE learning_reservation_events ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE learning_reservation_category ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  learning_course_reminders ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  learning_course_reminders_interval ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  learning_kb_res ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  core_rules ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  core_privacypolicy ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  core_fncrole_lang ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  core_fncrole_group_lang ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  core_auditlogs ADD COLUMN tenant_id INT UNSIGNED NULL");
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
