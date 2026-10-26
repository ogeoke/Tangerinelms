<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Every client (tenant) has its own copies of the platform mail templates (Manage Templates), made when the client was created. Clients created before some templates existed miss them, so the
 * notifications of the Event Manager (user created, modified, deleted, course events ...) could not be seen or reworded by their administrators. Each missing template is copied to each client;
 * the templates a client has are never touched.
 */
final class Version20261026000500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Copy the platform mail templates that a client misses to every client';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('INSERT INTO core_mail_templates (title, emailCode, subject, body, status, tenant_id) SELECT m.title, m.emailCode, m.subject, m.body, m.status, t.tenant_id FROM core_mail_templates m'
            . ' CROSS JOIN (SELECT DISTINCT tenant_id FROM core_mail_templates WHERE tenant_id IS NOT NULL) t'
            . ' WHERE m.tenant_id IS NULL AND NOT EXISTS (SELECT 1 FROM core_mail_templates e WHERE e.emailCode = m.emailCode AND e.tenant_id = t.tenant_id)');
    }

    public function down(Schema $schema): void
    {
        // the copies are the clients' own texts once made: nothing is removed
    }
}
