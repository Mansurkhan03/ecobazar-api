<?php

declare(strict_types=1);

namespace App\Component\Category;

use App\Entity\Category;

final class CategoryFactory
{
    public function create(): Category
    {
        return new Category();
    }
}

