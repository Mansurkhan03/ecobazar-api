<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000100 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shop_category ADD image_id INT DEFAULT NULL,
            ADD slug VARCHAR(128) DEFAULT NULL UNIQUE, ADD sort_order INT NOT NULL DEFAULT 0,
            ADD is_featured TINYINT(1) NOT NULL DEFAULT 1,
            ADD CONSTRAINT category_media FOREIGN KEY (image_id) REFERENCES shop_media(id)');
        $this->addSql("UPDATE shop_category SET slug = CONCAT('category-', id)");
        $this->addSql('ALTER TABLE shop_home_entry ADD image_id INT DEFAULT NULL,
            ADD CONSTRAINT home_media FOREIGN KEY (image_id) REFERENCES shop_media(id)');
        $this->addSql("UPDATE shop_home_entry h JOIN shop_media m ON BINARY h.image = CONCAT('/uploads/', m.filename) SET h.image_id = m.id, h.image = ''");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE shop_home_entry h JOIN shop_media m ON h.image_id=m.id SET h.image=CONCAT('/uploads/',m.filename)");
        $this->addSql('ALTER TABLE shop_home_entry DROP FOREIGN KEY home_media, DROP image_id');
        $this->addSql('ALTER TABLE shop_category DROP FOREIGN KEY category_media, DROP image_id, DROP slug, DROP sort_order, DROP is_featured');
    }
}
