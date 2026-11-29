<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240807000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
      $this->addSql("UPDATE core_menu SET [image] = '<i class=\"fa fa-question-circle-o\"></i>' WHERE [name] = '_HELPDESK'");
    }


    public function down(Schema $schema): void
    {
      // this down() migration is auto-generated, please modify it to your needs
    }
}
