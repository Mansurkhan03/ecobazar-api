<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261115000200 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shop_purchase MODIFY total BIGINT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM shop_purchase WHERE total > 2147483647') > 0, 'Existing orders require 64-bit totals.');
        $this->addSql('ALTER TABLE shop_purchase MODIFY total INT NOT NULL');
    }
}

