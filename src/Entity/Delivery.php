<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_delivery')]
class Delivery
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'string')]
    public string $name = '';

    #[ORM\Column(type: 'integer')]
    public int $fee = 0;

    #[ORM\Column(type: 'string')]
    public string $currency = '';

    #[ORM\Column(type: 'string')]
    public string $serviceArea = '';

    #[ORM\Column(type: 'boolean')]
    public bool $enabled = false;

    #[ORM\Column(nullable: true)]
    public ?int $deliveryZoneId = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}

