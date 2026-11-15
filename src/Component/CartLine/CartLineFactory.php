<?php

declare(strict_types=1);

namespace App\Component\CartLine;

use App\Entity\CartLine;

final class CartLineFactory
{
    public function create(): CartLine
    {
        return new CartLine();
    }
}

