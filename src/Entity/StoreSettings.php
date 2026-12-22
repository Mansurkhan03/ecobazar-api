<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_store_settings')]
class StoreSettings
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'string')]
    public string $currency = '';

    #[ORM\Column(type: 'string')]
    public string $storeName = '';

    #[ORM\Column(type: 'string')]
    public string $contactEmail = '';

    #[ORM\Column(type: 'string')]
    public string $contactPhone = '';

    #[ORM\Column(type: 'json')]
    public array $paymentMethods = [];

    #[ORM\Column]
    public string $storeAddress = '';

    public function getId(): ?int
    {
        return $this->id;
    }
}

