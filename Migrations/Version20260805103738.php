<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260805103738 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'tenant id column update';
    }

    public function up(Schema $schema): void
    {
        $tenantIdColumnQuery = getTenantIdColumnQuery();
        if(!empty($tenantIdColumnQuery)){
            foreach($tenantIdColumnQuery as $query){
                $this->addSql($query);
            }
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
    }
}
