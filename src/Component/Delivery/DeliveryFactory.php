<?php

declare(strict_types=1);

namespace App\Component\Delivery;

use App\Entity\Delivery;

final class DeliveryFactory
{
    public function create(): Delivery
    {
        return new Delivery();
    }
}

