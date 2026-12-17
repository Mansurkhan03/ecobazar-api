<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_cart_line')]
class CartLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'string')]
    public string $owner = '';

    #[ORM\Column(type: 'integer')]
    public int $productId = 0;

    #[ORM\Column(type: 'integer')]
    public int $variantId = 0;

    #[ORM\Column(type: 'integer')]
    public int $quantity = 0;

    public function getId(): ?int
    {
        return $this->id;
    }
}

