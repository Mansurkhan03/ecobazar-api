<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218000200 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shop_return_request
            ADD idempotency_key VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
            ADD UNIQUE INDEX uniq_return_idempotency_key (idempotency_key)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shop_return_request DROP INDEX uniq_return_idempotency_key, DROP COLUMN idempotency_key');
    }
}

