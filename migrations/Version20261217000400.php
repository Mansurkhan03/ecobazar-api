<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217000400 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        foreach (['shop_category', 'shop_product', 'shop_product_variant'] as $table) {
            $this->addSql("ALTER TABLE $table ADD sitemap_updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['shop_category', 'shop_product', 'shop_product_variant'] as $table) {
            $this->addSql("ALTER TABLE $table DROP COLUMN sitemap_updated_at");
        }
    }
}

