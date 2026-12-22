<?php

declare(strict_types=1);

namespace App\Component\DeliveryZone;

use App\Entity\DeliveryZone;

final class DeliveryZoneFactory
{
    public function create(): DeliveryZone
    {
        return new DeliveryZone();
    }
}
