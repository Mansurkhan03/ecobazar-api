<?php

declare(strict_types=1);

namespace App\Component\Product;

use App\Entity\Product;

final class ProductFactory
{
    public function create(): Product
    {
        return new Product();
    }
}

