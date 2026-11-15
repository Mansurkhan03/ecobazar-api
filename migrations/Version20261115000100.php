<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261115000100 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE user ADD name VARCHAR(120) NOT NULL DEFAULT '', ADD auth_version INT NOT NULL DEFAULT 0, ADD UNIQUE KEY uniq_user_email (email)");
        $this->addSql("CREATE TABLE shop_write_lock (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB");
        $this->addSql("INSERT INTO shop_write_lock VALUES (1)");
        $this->addSql("CREATE TABLE shop_address (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, owner INT NOT NULL, address LONGTEXT NOT NULL, INDEX (owner)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_cart_line (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, owner VARCHAR(255) NOT NULL, product_id INT NOT NULL, quantity INT NOT NULL, UNIQUE (owner,product_id), INDEX (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_category (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, name VARCHAR(255) NOT NULL, visible TINYINT(1) NOT NULL, UNIQUE (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_delivery (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, name VARCHAR(255) NOT NULL, fee INT NOT NULL, currency VARCHAR(255) NOT NULL, service_area VARCHAR(255) NOT NULL, enabled TINYINT(1) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_media (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, filename VARCHAR(255) NOT NULL, created INT NOT NULL, UNIQUE (filename)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_page (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, slug VARCHAR(255) NOT NULL, title VARCHAR(255) NOT NULL, body LONGTEXT NOT NULL, published TINYINT(1) NOT NULL, UNIQUE (slug)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_product (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, name VARCHAR(255) NOT NULL, category_id INT NOT NULL, description LONGTEXT NOT NULL, price INT NOT NULL, currency VARCHAR(255) NOT NULL, stock INT NOT NULL, unit VARCHAR(255) NOT NULL, published TINYINT(1) NOT NULL, image_ids JSON NOT NULL, INDEX (category_id,published)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_purchase (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, owner INT NOT NULL, reference VARCHAR(255) NOT NULL, customer_name VARCHAR(255) NOT NULL, customer_email VARCHAR(255) NOT NULL, address LONGTEXT NOT NULL, delivery_method VARCHAR(255) NOT NULL, delivery_fee INT NOT NULL, currency VARCHAR(255) NOT NULL, total INT NOT NULL, items_json LONGTEXT NOT NULL, status VARCHAR(255) NOT NULL, payment_status VARCHAR(255) NOT NULL, payment VARCHAR(255) NOT NULL, version INT NOT NULL, placed INT NOT NULL, collected INT NOT NULL, quote_id INT NOT NULL, request_key VARCHAR(255) NOT NULL, UNIQUE (reference), UNIQUE (quote_id), UNIQUE (owner,request_key), INDEX (currency,placed), INDEX (currency,collected)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_quote (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, owner INT NOT NULL, address LONGTEXT NOT NULL, delivery INT NOT NULL, payment VARCHAR(255) NOT NULL, fingerprint VARCHAR(255) NOT NULL, expires INT NOT NULL, INDEX (owner,expires)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_recovery (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, owner INT NOT NULL, digest VARCHAR(255) NOT NULL, expires INT NOT NULL, UNIQUE (digest), INDEX (owner)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_review (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, owner INT NOT NULL, product_id INT NOT NULL, author VARCHAR(255) NOT NULL, rating INT NOT NULL, comment LONGTEXT NOT NULL, status VARCHAR(255) NOT NULL, UNIQUE (owner,product_id), INDEX (product_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_store_settings (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, currency VARCHAR(255) NOT NULL, store_name VARCHAR(255) NOT NULL, contact_email VARCHAR(255) NOT NULL, contact_phone VARCHAR(255) NOT NULL, payment_methods JSON NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->addSql("CREATE TABLE shop_wish (id INT AUTO_INCREMENT NOT NULL PRIMARY KEY, owner INT NOT NULL, product_id INT NOT NULL, UNIQUE (owner,product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restore a tested backup to preserve orders.');
    }
}

