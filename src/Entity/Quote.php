<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_quote')]
class Quote
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'integer')]
    public int $owner = 0;

    #[ORM\Column(type: 'text')]
    public string $address = '';

    #[ORM\Column(type: 'integer')]
    public int $delivery = 0;

    #[ORM\Column(type: 'string')]
    public string $payment = '';

    #[ORM\Column(type: 'string')]
    public string $fingerprint = '';

    #[ORM\Column(type: 'integer')]
    public int $expires = 0;

    #[ORM\Column(nullable: true)]
    public ?int $promoCodeId = null;

    #[ORM\Column(length: 64, nullable: true)]
    public ?string $promoCode = null;

    #[ORM\Column(nullable: true)]
    public ?int $deliveryZoneId = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}

