<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260421000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add tenant id to the following tables';
    }

    public function up(Schema $schema): void
    {
        if (isMssql()) {
            $this->addSql("ALTER TABLE learning_tiga_settings ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE learning_games ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  learning_quest_category ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  core_connection ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  learning_time_period ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  learning_label ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  core_customfield ADD tenant_id INT NULL");
            $this->addSql("ALTER TABLE  core_field ADD tenant_id INT NULL");
           
        } else {
            $this->addSql("ALTER TABLE learning_tiga_settings ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE learning_games ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE learning_quest_category ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  core_connection ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  learning_time_period ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  learning_label ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  core_customfield ADD COLUMN tenant_id INT UNSIGNED NULL");
            $this->addSql("ALTER TABLE  core_field ADD COLUMN tenant_id INT UNSIGNED NULL");

        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
