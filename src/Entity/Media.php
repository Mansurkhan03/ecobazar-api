<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_media')]
class Media
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'string')]
    public string $filename = '';

    #[ORM\Column(type: 'integer')]
    public int $created = 0;

    #[ORM\Column]
    public bool $inLibrary = false;

    public function getId(): ?int
    {
        return $this->id;
    }
}

