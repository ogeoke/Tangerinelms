<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Subscription payments: a payment reference can be recorded only once, and on MySQL the billing cycle column takes
 * 'annual', the value the code stores (it was created with 'yearly', so an annual subscription was saved with an empty cycle).
 */
final class Version20261223000001 extends AbstractMigration
{
    private const INDEX = 'uq_subscription_payment_ref';

    public function getDescription(): string
    {
        return 'Subscription payments: unique payment reference, annual billing cycle on MySQL';
    }

    public function up(Schema $schema): void
    {
        $mssql = getDatabaseDriver() !== 'mysqli';

        if (!$mssql) {
            foreach (['core_tenant_subscriptions' => " DEFAULT 'monthly'", 'core_subscription_activation_logs' => ''] as $table => $default) {
                $this->addSql("ALTER TABLE $table MODIFY billing_cycle enum('monthly','yearly','annual') NOT NULL$default");
                // '' is what MySQL kept for the 'annual' it did not know
                $this->addSql("UPDATE $table SET billing_cycle = 'annual' WHERE billing_cycle IN ('yearly', '')");
                $this->addSql("ALTER TABLE $table MODIFY billing_cycle enum('monthly','annual') NOT NULL$default");
            }
        }

        $exists = $this->connection->fetchOne($mssql
            ? "SELECT COUNT(*) FROM sys.indexes WHERE name = '" . self::INDEX . "'"
            : "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND index_name = '" . self::INDEX . "'");
        if ((int) $exists > 0) {
            return;
        }
        $repeated = $this->connection->fetchOne('SELECT COUNT(*) FROM (SELECT trx_ref FROM core_subscription_payments GROUP BY trx_ref HAVING COUNT(*) > 1) d');
        $this->abortIf((int) $repeated > 0, "$repeated payment reference(s) are recorded more than once in core_subscription_payments: review them, then run the migration again.");

        $this->addSql('CREATE UNIQUE INDEX ' . self::INDEX . ' ON core_subscription_payments (trx_ref)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX ' . self::INDEX . ' ON core_subscription_payments');
    }
}
