<?php

declare(strict_types=1);

namespace App\Component\Purchase;

use App\Entity\Purchase;

final class PurchaseFactory
{
    public function create(): Purchase
    {
        return new Purchase();
    }
}

