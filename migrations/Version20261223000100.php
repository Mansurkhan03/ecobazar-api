<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223000100 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE shop_alert_settings (id INT PRIMARY KEY, topics VARCHAR(255) NOT NULL) ENGINE=InnoDB');
        $this->addSql("INSERT INTO shop_alert_settings VALUES (1, '[]')");
        $this->addSql('CREATE TABLE shop_alert (
            event_key VARCHAR(100) PRIMARY KEY, topic VARCHAR(32) NOT NULL, destination VARCHAR(32) NOT NULL,
            message TEXT NOT NULL, attempts INT NOT NULL DEFAULT 0, due_at BIGINT NULL,
            sent_at BIGINT NULL, INDEX ready (due_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE shop_alert');
        $this->addSql('DROP TABLE shop_alert_settings');
    }
}
