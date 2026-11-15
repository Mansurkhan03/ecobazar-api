<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_page')]
class Page
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'string')]
    public string $slug = '';

    #[ORM\Column(type: 'string')]
    public string $title = '';

    #[ORM\Column(type: 'text')]
    public string $body = '';

    #[ORM\Column(type: 'boolean')]
    public bool $published = false;

    public function getId(): ?int
    {
        return $this->id;
    }
}

