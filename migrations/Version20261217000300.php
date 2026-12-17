<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217000300 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE shop_product_variant (
            id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, sku VARCHAR(255) NOT NULL UNIQUE,
            label VARCHAR(255) NOT NULL, unit VARCHAR(255) NOT NULL, price INT NOT NULL,
            stock_quantity INT NOT NULL CHECK(stock_quantity >= 0), low_stock_threshold INT DEFAULT NULL,
            is_default TINYINT(1) NOT NULL, is_active TINYINT(1) NOT NULL, sort_order INT NOT NULL,
            FOREIGN KEY (product_id) REFERENCES shop_product(id), INDEX (is_active,stock_quantity)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $this->addSql('CREATE TABLE shop_inventory_movement (
            id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, variant_id INT NOT NULL,
            sku VARCHAR(255) NOT NULL, quantity_delta INT NOT NULL, stock_before INT NOT NULL,
            stock_after INT NOT NULL, reason VARCHAR(255) NOT NULL, note LONGTEXT DEFAULT NULL,
            reference_type VARCHAR(255) NOT NULL, reference_id INT NOT NULL, created_by INT DEFAULT NULL,
            created_at INT NOT NULL, FOREIGN KEY (variant_id) REFERENCES shop_product_variant(id),
            FOREIGN KEY (product_id) REFERENCES shop_product(id), INDEX (sku), INDEX (created_at), INDEX (reason)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->addSql("INSERT INTO shop_product_variant
            (product_id,sku,label,unit,price,stock_quantity,is_default,is_active,sort_order)
            SELECT id,CONCAT('ECO-',id),unit,unit,price,stock,1,1,0 FROM shop_product");
        $this->addSql("INSERT INTO shop_inventory_movement
            (product_id,variant_id,sku,quantity_delta,stock_before,stock_after,reason,reference_type,reference_id,created_at)
            SELECT product_id,id,sku,stock_quantity,0,stock_quantity,'initial_stock','product',product_id,UNIX_TIMESTAMP()
            FROM shop_product_variant");
        $this->addSql('ALTER TABLE shop_cart_line ADD variant_id INT DEFAULT NULL');
        $this->addSql('UPDATE shop_cart_line c JOIN shop_product_variant v ON c.product_id=v.product_id SET c.variant_id=v.id');
        $this->addSql('ALTER TABLE shop_cart_line DROP INDEX owner, MODIFY variant_id INT NOT NULL,
            ADD UNIQUE (owner,variant_id), ADD FOREIGN KEY (variant_id) REFERENCES shop_product_variant(id)');
    }
}

