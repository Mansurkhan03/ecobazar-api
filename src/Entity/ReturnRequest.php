<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_return_request')]
class ReturnRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 128, unique: true, nullable: true, options: ['collation' => 'utf8mb4_bin'])]
    public ?string $idempotencyKey = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Purchase $purchase;

    #[ORM\Column(type: 'text')]
    public string $itemsJson;

    #[ORM\Column(type: 'string')]
    public string $status;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $customerNotes = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $inspectionNotes = null;

    #[ORM\Column(type: 'integer')]
    public int $requestedAt;

    #[ORM\Column(type: 'integer', nullable: true)]
    public ?int $approvedAt = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    public ?int $rejectedAt = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    public ?int $receivedAt = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    public ?int $completedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}

