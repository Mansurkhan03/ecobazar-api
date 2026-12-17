<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_product_variant')]
class ProductVariant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column()]
    public int $productId;

    #[ORM\Column(unique: true)]
    public string $sku;

    #[ORM\Column()]
    public string $label;

    #[ORM\Column()]
    public string $unit;

    #[ORM\Column()]
    public int $price;

    #[ORM\Column()]
    public int $stockQuantity;

    #[ORM\Column(nullable: true)]
    public ?int $lowStockThreshold;

    #[ORM\Column()]
    public bool $isDefault;

    #[ORM\Column()]
    public bool $isActive;

    #[ORM\Column()]
    public int $sortOrder;

    public function getId(): ?int
    {
        return $this->id;
    }
}

