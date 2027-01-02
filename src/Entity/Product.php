<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Controller\Shop\CustomerController;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    operations: [
        new GetCollection(uriTemplate: '/products', controller: CustomerController::class . '::listProducts', read: false, output: false),
        new Get(uriTemplate: '/products/{id}', requirements: ['id' => '\d+'], controller: CustomerController::class . '::readProduct', read: false, output: false),
    ],
    formats: ['json' => ['application/json']],
)]
#[ORM\Entity]
#[ORM\Table(name: 'shop_product')]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: 'string')]
    public string $name = '';

    #[ORM\Column(type: 'integer')]
    public int $categoryId = 0;

    #[ORM\Column(type: 'string')]
    public string $tags = '';

    #[ORM\Column(type: 'text')]
    public string $description = '';

    #[ORM\Column(type: 'integer')]
    public int $price = 0;

    #[ORM\Column(type: 'string')]
    public string $currency = '';

    #[ORM\Column(type: 'integer')]
    public int $stock = 0;

    #[ORM\Column(type: 'string')]
    public string $unit = '';

    #[ORM\Column(type: 'boolean')]
    public bool $published = false;

    #[ORM\Column(type: 'json')]
    public array $imageIds = [];

    public function getId(): ?int
    {
        return $this->id;
    }
}

