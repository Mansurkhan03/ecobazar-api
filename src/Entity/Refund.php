<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_refund')]
#[ORM\UniqueConstraint(name: 'refund_request', columns: ['purchase_id', 'request_key'])]
#[ORM\UniqueConstraint(name: 'refund_reference', columns: ['provider', 'provider_refund_id'])]
class Refund
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Purchase $purchase;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    public ?ReturnRequest $returnRequest = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    public ?PaymentTransaction $paymentTransaction = null;

    #[ORM\Column(type: 'bigint')]
    public int $amount;

    #[ORM\Column(type: 'string')]
    public string $currency;

    #[ORM\Column(type: 'string')]
    public string $provider;

    #[ORM\Column(type: 'string')]
    public string $status;

    #[ORM\Column(type: 'text')]
    public string $reason;

    #[ORM\Column(type: 'string', nullable: true)]
    public ?string $providerRefundId = null;

    #[ORM\Column(type: 'integer')]
    public int $createdBy;

    #[ORM\Column(type: 'integer')]
    public int $createdAt;

    #[ORM\Column(type: 'integer', nullable: true)]
    public ?int $completedAt = null;

    #[ORM\Column(type: 'string', options: ['collation' => 'utf8mb4_bin'])]
    public string $requestKey;

    #[ORM\Column(length: 128, unique: true, nullable: true, options: ['collation' => 'utf8mb4_bin'])]
    public ?string $idempotencyKey = null;

    #[ORM\Column(type: 'string')]
    public string $fingerprint;

    public function getId(): ?int
    {
        return $this->id;
    }
}

