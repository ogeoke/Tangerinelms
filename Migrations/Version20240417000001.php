<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240417000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE core_setting SET param_value='Tangerine365' WHERE param_name='title_organigram_chart'");

        // $this->addSql("IF NOT EXISTS (SELECT 1 FROM dashboard_blocks WHERE block_class = 'DashboardBlockGamificationLms')
        // BEGIN
        //     INSERT INTO dashboard_blocks (block_class, created_at)
        //     VALUES('DashboardBlockGamificationLms',CURRENT_TIMESTAMP)
        // END;");



    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

    }
}
