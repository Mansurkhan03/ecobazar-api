<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_purchase')]
class Purchase
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'integer')]
    public int $owner = 0;

    #[ORM\Column(type: 'string')]
    public string $reference = '';

    #[ORM\Column(type: 'string')]
    public string $customerName = '';

    #[ORM\Column(type: 'string')]
    public string $customerEmail = '';

    #[ORM\Column(type: 'text')]
    public string $address = '';

    #[ORM\Column(type: 'string')]
    public string $deliveryMethod = '';

    #[ORM\Column(type: 'integer')]
    public int $deliveryFee = 0;

    #[ORM\Column(type: 'string')]
    public string $currency = '';

    #[ORM\Column(type: 'bigint')]
    public int $total = 0;

    #[ORM\Column(type: 'text')]
    public string $itemsJson = '';

    #[ORM\Column(type: 'string')]
    public string $status = '';

    #[ORM\Column(type: 'string')]
    public string $paymentStatus = '';

    #[ORM\Column(type: 'string')]
    public string $payment = '';

    #[ORM\Column(type: 'integer')]
    public int $version = 0;

    #[ORM\Column(type: 'integer')]
    public int $placed = 0;

    #[ORM\Column(type: 'integer')]
    public int $collected = 0;

    #[ORM\Column(type: 'integer')]
    public int $quoteId = 0;

    #[ORM\Column(type: 'string')]
    public string $requestKey = '';

    #[ORM\Column(nullable: true)]
    public ?string $carrier = null;

    #[ORM\Column(nullable: true)]
    public ?string $trackingNumber = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $trackingUrl = null;

    #[ORM\Column(nullable: true)]
    public ?int $shippedAt = null;

    #[ORM\Column(nullable: true)]
    public ?int $promoCodeId = null;

    #[ORM\Column(length: 64, nullable: true)]
    public ?string $promoCode = null;

    #[ORM\Column(type: 'bigint')]
    public int $subtotalBeforeDiscount = 0;

    #[ORM\Column(type: 'bigint')]
    public int $discountAmount = 0;

    #[ORM\Column(nullable: true)]
    public ?int $deliveryZoneId = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}

