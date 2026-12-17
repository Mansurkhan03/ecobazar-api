<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217000500 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE shop_promo_code (
            id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(64) NOT NULL UNIQUE,
            discount_type VARCHAR(255) NOT NULL, discount_value BIGINT NOT NULL,
            max_discount_amount BIGINT DEFAULT NULL, min_cart_total BIGINT DEFAULT NULL,
            starts_at INT DEFAULT NULL, expires_at INT DEFAULT NULL, usage_limit INT DEFAULT NULL,
            per_customer_limit INT DEFAULT NULL, used_count INT NOT NULL DEFAULT 0 CHECK (used_count >= 0),
            is_active TINYINT(1) NOT NULL, created_at INT NOT NULL, updated_at INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $this->addSql('ALTER TABLE shop_quote ADD promo_code VARCHAR(64) DEFAULT NULL,
            ADD promo_code_id INT DEFAULT NULL, ADD FOREIGN KEY (promo_code_id) REFERENCES shop_promo_code(id)');
        $this->addSql('ALTER TABLE shop_purchase ADD promo_code VARCHAR(64) DEFAULT NULL,
            ADD promo_code_id INT DEFAULT NULL, ADD subtotal_before_discount BIGINT NOT NULL DEFAULT 0,
            ADD discount_amount BIGINT NOT NULL DEFAULT 0, ADD INDEX (promo_code_id,owner),
            ADD FOREIGN KEY (promo_code_id) REFERENCES shop_promo_code(id)');
        $this->addSql('UPDATE shop_purchase SET subtotal_before_discount = total - delivery_fee');
    }
}

