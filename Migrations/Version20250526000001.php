<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250526000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'multi-tenancy ';
    }

    public function up(Schema $schema): void
    {
        $dbDriver = getDatabaseDriver();
        if($dbDriver == 'mssql'){
            $this->addSql("ALTER TABLE core_domain_configs ADD orgCode VARCHAR NULL");
            $this->addSql('ALTER TABLE core_user ADD email_verified SMALLINT NULL');

            $this->addSql(
                "IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'core_email_token')
                BEGIN
                    CREATE TABLE core_email_token (
                        id INT IDENTITY(1,1) PRIMARY KEY,
                        userid INT,
                        email VARCHAR(255) NOT NULL,
                        token INT NOT NULL,
                        created_at DATETIME2 DEFAULT GETDATE(),
                        updated_at DATETIME2 DEFAULT GETDATE()
                    )
                END"
            );
        }
        else if($dbDriver == 'mysqli'){
            $this->addSql("ALTER TABLE core_domain_configs ADD COLUMN orgCode VARCHAR NULL");
            $this->addSql("ALTER TABLE core_user ADD COLUMN email_verified TINYINT(1) NULL");

            $this->addSql("CREATE TABLE IF NOT EXISTS core_email_token (
                id INT(11) NOT NULL AUTO_INCREMENT,
                userid INT(11) NOT NULL,
                email VARCHAR(255) NOT NULL,
                token INT(11) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id))
                ENGINE = InnoDB DEFAULT CHARSET=utf8"
            );
        }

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
