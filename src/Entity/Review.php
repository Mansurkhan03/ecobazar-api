<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_review')]
class Review
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'integer')]
    public int $owner = 0;

    #[ORM\Column(type: 'integer')]
    public int $productId = 0;

    #[ORM\Column(type: 'string')]
    public string $author = '';

    #[ORM\Column(type: 'integer')]
    public int $rating = 0;

    #[ORM\Column(type: 'text')]
    public string $comment = '';

    #[ORM\Column(type: 'string')]
    public string $status = '';

    public function getId(): ?int
    {
        return $this->id;
    }
}

