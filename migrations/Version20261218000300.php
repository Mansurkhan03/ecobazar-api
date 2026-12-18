<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218000300 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shop_refund
            MODIFY request_key VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            ADD idempotency_key VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
            ADD UNIQUE INDEX uniq_refund_idempotency_key (idempotency_key)');
        $this->addSql('UPDATE shop_refund r JOIN (
            SELECT MIN(id) AS first_id FROM shop_refund
            WHERE CHAR_LENGTH(request_key) BETWEEN 1 AND 128 GROUP BY request_key
        ) first_use ON first_use.first_id = r.id SET r.idempotency_key = r.request_key');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shop_refund DROP INDEX uniq_refund_idempotency_key, DROP COLUMN idempotency_key,
            MODIFY request_key VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL');
    }
}

