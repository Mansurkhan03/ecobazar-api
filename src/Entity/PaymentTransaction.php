<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_payment_transaction')]
#[ORM\UniqueConstraint(name: 'payment_identity', columns: ['provider', 'provider_transaction_id'])]
#[ORM\Index(name: 'payment_statement', columns: ['provider', 'provider_time_ms'])]
class PaymentTransaction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 32)]
    public string $provider = 'payme';

    #[ORM\Column(length: 24, options: ['collation' => 'utf8mb4_bin'])]
    public string $providerTransactionId;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Purchase $purchase;

    #[ORM\Column(type: 'bigint')]
    public int $amount;

    #[ORM\Column(length: 3)]
    public string $currency;

    #[ORM\Column]
    public int $state = 1;

    #[ORM\Column(type: 'bigint')]
    public int $providerTimeMs;

    #[ORM\Column(type: 'bigint')]
    public int $createTimeMs;

    #[ORM\Column(type: 'bigint')]
    public int $performTimeMs = 0;

    #[ORM\Column(type: 'bigint')]
    public int $cancelTimeMs = 0;

    #[ORM\Column(nullable: true)]
    public ?int $reason = null;

    #[ORM\Column(type: 'text')]
    public string $metadata;

    public function getId(): ?int
    {
        return $this->id;
    }
}

