<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_promo_code')]
class PromoCode
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    public string $code;

    #[ORM\Column]
    public string $discountType;

    #[ORM\Column(type: 'bigint')]
    public int $discountValue;

    #[ORM\Column(type: 'bigint', nullable: true)]
    public ?int $maxDiscountAmount = null;

    #[ORM\Column(type: 'bigint', nullable: true)]
    public ?int $minCartTotal = null;

    #[ORM\Column(nullable: true)]
    public ?int $startsAt = null;

    #[ORM\Column(nullable: true)]
    public ?int $expiresAt = null;

    #[ORM\Column(nullable: true)]
    public ?int $usageLimit = null;

    #[ORM\Column(nullable: true)]
    public ?int $perCustomerLimit = null;

    #[ORM\Column]
    public int $usedCount = 0;

    #[ORM\Column]
    public bool $isActive = true;

    #[ORM\Column]
    public int $createdAt;

    #[ORM\Column]
    public int $updatedAt;

    #[ORM\Column(length: 3)]
    public string $currency = '';

    public function getId(): ?int
    {
        return $this->id;
    }
}

