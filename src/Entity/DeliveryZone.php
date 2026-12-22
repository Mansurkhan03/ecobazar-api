<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_delivery_zone')]
class DeliveryZone
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'string')]
    public string $name = '';

    #[ORM\Column(length: 64, unique: true)]
    public string $code = '';

    #[ORM\Column]
    public bool $isActive = true;

    #[ORM\Column]
    public int $sortOrder = 0;

    public function getId(): ?int
    {
        return $this->id;
    }
}
