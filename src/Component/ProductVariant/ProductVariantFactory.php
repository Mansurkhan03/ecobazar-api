<?php

declare(strict_types=1);

namespace App\Component\ProductVariant;

use App\Entity\ProductVariant;

final class ProductVariantFactory
{
    public function create(): ProductVariant
    {
        return new ProductVariant();
    }
}

