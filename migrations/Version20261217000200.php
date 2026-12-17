<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217000200 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shop_purchase ADD carrier VARCHAR(255) DEFAULT NULL,
            ADD tracking_number VARCHAR(255) DEFAULT NULL, ADD tracking_url LONGTEXT DEFAULT NULL,
            ADD shipped_at INT DEFAULT NULL');
        $this->addSql('CREATE TABLE shop_return_request (
            id INT AUTO_INCREMENT PRIMARY KEY, purchase_id INT NOT NULL,
            items_json LONGTEXT NOT NULL, status VARCHAR(255) NOT NULL,
            customer_notes LONGTEXT DEFAULT NULL, inspection_notes LONGTEXT DEFAULT NULL,
            requested_at INT NOT NULL, approved_at INT DEFAULT NULL, rejected_at INT DEFAULT NULL,
            received_at INT DEFAULT NULL, completed_at INT DEFAULT NULL,
            INDEX return_queue (status,id), FOREIGN KEY (purchase_id) REFERENCES shop_purchase(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->addSql('CREATE TABLE shop_refund (
            id INT AUTO_INCREMENT PRIMARY KEY, purchase_id INT NOT NULL, return_request_id INT DEFAULT NULL,
            payment_transaction_id INT DEFAULT NULL, amount BIGINT NOT NULL, currency VARCHAR(255) NOT NULL,
            provider VARCHAR(255) NOT NULL, status VARCHAR(255) NOT NULL, reason LONGTEXT NOT NULL,
            provider_refund_id VARCHAR(255) DEFAULT NULL, created_by INT NOT NULL, created_at INT NOT NULL,
            completed_at INT DEFAULT NULL, request_key VARCHAR(255) NOT NULL, fingerprint VARCHAR(255) NOT NULL,
            UNIQUE KEY refund_request (purchase_id,request_key), UNIQUE KEY refund_reference (provider,provider_refund_id),
            FOREIGN KEY (purchase_id) REFERENCES shop_purchase(id),
            FOREIGN KEY (return_request_id) REFERENCES shop_return_request(id),
            FOREIGN KEY (payment_transaction_id) REFERENCES shop_payment_transaction(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT (SELECT COUNT(*) FROM shop_return_request) + (SELECT COUNT(*) FROM shop_refund) + (SELECT COUNT(*) FROM shop_purchase WHERE shipped_at IS NOT NULL OR tracking_url IS NOT NULL OR tracking_number IS NOT NULL OR carrier IS NOT NULL)') > 0, 'Preserve fulfillment history.');
        $this->addSql('DROP TABLE shop_refund');
        $this->addSql('DROP TABLE shop_return_request');
        $this->addSql('ALTER TABLE shop_purchase DROP carrier, DROP tracking_number, DROP tracking_url, DROP shipped_at');
    }
}

