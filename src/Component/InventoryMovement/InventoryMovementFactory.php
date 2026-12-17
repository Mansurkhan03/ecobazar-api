<?php

declare(strict_types=1);

namespace App\Component\InventoryMovement;

use App\Entity\InventoryMovement;

final class InventoryMovementFactory
{
    public function create(): InventoryMovement
    {
        return new InventoryMovement();
    }
}

