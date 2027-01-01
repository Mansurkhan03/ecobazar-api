<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_category')]
class Category
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'string')]
    public string $name = '';

    #[ORM\Column(type: 'boolean')]
    public bool $visible = false;

    #[ORM\Column(nullable: true)]
    public ?int $imageId = null;

    #[ORM\Column(length: 128, unique: true, nullable: true)]
    public ?string $slug = null;

    #[ORM\Column]
    public int $sortOrder = 0;

    #[ORM\Column]
    public bool $isFeatured = true;

    public function getId(): ?int
    {
        return $this->id;
    }
}

