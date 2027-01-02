<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102000100 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE shop_product ADD tags VARCHAR(255) NOT NULL DEFAULT '', ADD created_at BIGINT NOT NULL DEFAULT 0");
        $this->addSql('ALTER TABLE shop_product ALTER created_at SET DEFAULT (UNIX_TIMESTAMP())');
        $this->addSql('ALTER TABLE shop_media ADD in_library TINYINT(1) NOT NULL DEFAULT 0');
        $this->addSql("ALTER TABLE shop_home_entry
            ADD mobile_image_id INT DEFAULT NULL, ADD product_id INT DEFAULT NULL, ADD category_id INT DEFAULT NULL,
            ADD starts_at BIGINT DEFAULT NULL, ADD ends_at BIGINT DEFAULT NULL,
            ADD button_text VARCHAR(100) NOT NULL DEFAULT '', ADD translations JSON DEFAULT NULL,
            ADD FOREIGN KEY (mobile_image_id) REFERENCES shop_media(id),
            ADD FOREIGN KEY (product_id) REFERENCES shop_product(id) ON DELETE CASCADE,
            ADD FOREIGN KEY (category_id) REFERENCES shop_category(id) ON DELETE CASCADE");

        $entries = [
            ['slide','Fresh market','farmer','/shop'],
            ['slide','Affordable picks','fresh','/shop?sort=price'],
            ['slide','Featured Products','herbs','/shop?inStock=1'],
            ['banner','Lowest price','delivery','/shop?inStock=1&sort=price'],
            ['banner','Top rated','herbs','/shop?minRating=4'],
            ['seasonal','Fresh market','fresh','/shop?inStock=1'],
        ];

        foreach (['tomato','greens','cabbage','pepper','salad','orange'] as $name) {
            $entries[] = ['gallery', 'Shop produce', $name, '/shop'];
        }

        foreach ($entries as $i => [$kind,$title,$asset,$target]) {
            $this->addSql("INSERT INTO shop_home_entry(kind,title,body,image,target,rating,position,published) VALUES (?,?, '',?,?,5,?,1)", [$kind,$title,"/home/$asset.webp",$target,200 + $i * 10]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM shop_home_entry WHERE kind IN ('slide','banner','seasonal','gallery','category','featured','deal')");

        foreach (['mobile_image_id','product_id','category_id'] as $column) {
            $key = $this->connection->fetchOne("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='shop_home_entry' AND COLUMN_NAME=? AND REFERENCED_TABLE_NAME IS NOT NULL", [$column]);
            $this->addSql("ALTER TABLE shop_home_entry DROP FOREIGN KEY `$key`, DROP $column");
        }
        $this->addSql('ALTER TABLE shop_home_entry DROP starts_at, DROP ends_at, DROP button_text, DROP translations');
        $this->addSql('ALTER TABLE shop_media DROP in_library');
        $this->addSql('ALTER TABLE shop_product DROP tags, DROP created_at');
    }
}
