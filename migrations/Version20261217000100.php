<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217000100 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE shop_payment_transaction (
            id INT AUTO_INCREMENT PRIMARY KEY, purchase_id INT NOT NULL,
            provider VARCHAR(32) NOT NULL, provider_transaction_id VARCHAR(24) COLLATE utf8mb4_bin NOT NULL,
            amount BIGINT NOT NULL, currency VARCHAR(3) NOT NULL, state INT NOT NULL,
            provider_time_ms BIGINT NOT NULL, create_time_ms BIGINT NOT NULL,
            perform_time_ms BIGINT NOT NULL, cancel_time_ms BIGINT NOT NULL,
            reason INT DEFAULT NULL, metadata LONGTEXT NOT NULL,
            UNIQUE KEY payment_identity (provider, provider_transaction_id),
            INDEX payment_statement (provider, provider_time_ms),
            FOREIGN KEY (purchase_id) REFERENCES shop_purchase (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM shop_payment_transaction') > 0, 'Preserve payment history.');
        $this->addSql('DROP TABLE shop_payment_transaction');
    }
}

