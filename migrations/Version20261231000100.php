<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231000100 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE shop_home_entry (
            id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(24) NOT NULL,
            title VARCHAR(255) NOT NULL, body TEXT NOT NULL, image VARCHAR(512) NOT NULL,
            target VARCHAR(512) NOT NULL, rating TINYINT NOT NULL, position INT NOT NULL,
            published TINYINT(1) NOT NULL, promo_id INT DEFAULT NULL,
            FOREIGN KEY (promo_id) REFERENCES shop_promo_code(id),
            INDEX home_order (published, position, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        // Sample percentages and quotations are editorial drafts, never redeemable codes.
        $rows = [
            ['hero', '70% OFF', '', '', '/shop', 0],
            ['side', '75% OFF', '', '', '/shop?inStock=1&sort=price', 0],
            ['season', '37% OFF', '', '', '/shop?inStock=1', 0],
            ['campaign', 'Deal of the Month', 'Best Deals', 'blue', '/shop?sort=price', 1],
            ['campaign', 'Our Special Products', 'Fresh market', 'butcher', '/shop?inStock=1', 1],
            ['campaign', 'Fresh fruit', '100% Organic', 'yellow', '/shop?category=Fruit', 0],
            ['news', 'Fresh from the orchard', '', 'citrus', '/shop?category=Fruit', 1],
            ['news', 'A guide to seasonal produce', '', 'breakfast', '/shop', 1],
            ['news', 'From the farm to your table', '', 'bowl', '/shop?category=Vegetables', 1],
            ['testimonial', 'Jenny Wilson', 'The apples were crisp and the fruit arrived carefully packed.', 'customer1', '', 0],
            ['testimonial', 'Guy Hawkins', 'I found the vegetables I needed for dinner in minutes.', 'customer2', '', 0],
            ['testimonial', 'Kathryn Murphy', 'The cabbage was fresh enough to use in a salad all week.', 'customer3', '', 0],
        ];

        foreach ($rows as $i => [$kind, $title, $body, $image, $target, $published]) {
            $this->addSql('INSERT INTO shop_home_entry (kind,title,body,image,target,published,position,rating) VALUES (?,?,?,?,?,?,?,5)', [
                $kind, $title, $body, $image ? "/home/$image.webp" : '', $target, $published, ($i + 1) * 10,
            ]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE shop_home_entry');
    }
}
