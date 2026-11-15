<?php

declare(strict_types=1);

namespace App\Component\Recovery;

use App\Entity\Recovery;

final class RecoveryFactory
{
    public function create(): Recovery
    {
        return new Recovery();
    }
}

