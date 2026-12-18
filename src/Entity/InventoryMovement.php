<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_inventory_movement')]
class InventoryMovement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 128, unique: true, nullable: true, options: ['collation' => 'utf8mb4_bin'])]
    public ?string $idempotencyKey = null;

    #[ORM\Column()]
    public int $productId;

    #[ORM\Column()]
    public int $variantId;

    #[ORM\Column()]
    public string $sku;

    #[ORM\Column()]
    public int $quantityDelta;

    #[ORM\Column()]
    public int $stockBefore;

    #[ORM\Column()]
    public int $stockAfter;

    #[ORM\Column()]
    public string $reason;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $note;

    #[ORM\Column()]
    public string $referenceType;

    #[ORM\Column()]
    public int $referenceId;

    #[ORM\Column(nullable: true)]
    public ?int $createdBy;

    #[ORM\Column()]
    public int $createdAt;

    public function getId(): ?int
    {
        return $this->id;
    }
}

