<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222000100 extends AbstractMigration
{
    private const TABLES = ['delivery', 'address', 'quote', 'purchase'];

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE shop_delivery_zone (
            id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(64) NOT NULL UNIQUE,
            name VARCHAR(255) NOT NULL, is_active TINYINT(1) NOT NULL, sort_order INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $this->addSql("INSERT INTO shop_delivery_zone (code, name, is_active, sort_order)
            SELECT CONCAT('LEGACY-', MIN(id)), MIN(service_area), 1, MIN(id)
            FROM shop_delivery WHERE BINARY service_area <> '*' GROUP BY BINARY service_area");

        foreach (self::TABLES as $table) {
            $this->addSql("ALTER TABLE shop_$table ADD delivery_zone_id INT DEFAULT NULL,
                ADD CONSTRAINT fk_{$table}_zone FOREIGN KEY (delivery_zone_id) REFERENCES shop_delivery_zone(id)");
        }

        $this->addSql('UPDATE shop_delivery d JOIN shop_delivery_zone z ON BINARY z.name = BINARY d.service_area
            SET d.delivery_zone_id = z.id');
        $this->addSql("ALTER TABLE shop_store_settings ADD store_address VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addSql("ALTER TABLE shop_promo_code ADD currency VARCHAR(3) NOT NULL DEFAULT 'UZS'");
        $this->addSql(
            "UPDATE shop_promo_code SET currency = COALESCE(
            (SELECT NULLIF(currency, '') FROM shop_store_settings ORDER BY id LIMIT 1), ?)",
            [$_ENV['SHOP_CURRENCY'] ?? $_SERVER['SHOP_CURRENCY'] ?? 'UZS']
        );
    }

    public function down(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $this->addSql("ALTER TABLE shop_$table DROP FOREIGN KEY fk_{$table}_zone, DROP COLUMN delivery_zone_id");
        }

        $this->addSql('ALTER TABLE shop_store_settings DROP COLUMN store_address');
        $this->addSql('ALTER TABLE shop_promo_code DROP COLUMN currency');
        $this->addSql('DROP TABLE shop_delivery_zone');
    }
}
