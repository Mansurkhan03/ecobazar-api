<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217000600 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE shop_audit_log (
            id BIGINT AUTO_INCREMENT PRIMARY KEY, actor_id INT NOT NULL,actor_email VARCHAR(255) NOT NULL,
            actor_roles JSON NOT NULL, action VARCHAR(80) NOT NULL,entity_type VARCHAR(50) NOT NULL,
            entity_id INT NOT NULL, changes JSON NOT NULL, ip_address VARCHAR(45) DEFAULT NULL,
            created_at BIGINT NOT NULL, INDEX(actor_id),INDEX(actor_email),INDEX(action),
            INDEX(entity_type,entity_id),INDEX(created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        foreach (['UPDATE','DELETE'] as $verb) {
            $this->addSql("CREATE TRIGGER audit_block_$verb BEFORE $verb ON shop_audit_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit history is immutable'");
        }
    }
}
