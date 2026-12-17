<?php

declare(strict_types=1);

namespace App\Component\Refund;

use App\Entity\Refund;

final class RefundFactory
{
    public function create(): Refund
    {
        return new Refund();
    }
}

