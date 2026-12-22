<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_address')]
class Address
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'integer')]
    public int $owner = 0;

    #[ORM\Column(type: 'text')]
    public string $address = '';

    #[ORM\Column(nullable: true)]
    public ?int $deliveryZoneId = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}

