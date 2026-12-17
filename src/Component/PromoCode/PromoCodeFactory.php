<?php

declare(strict_types=1);

namespace App\Component\PromoCode;

use App\Entity\PromoCode;

final class PromoCodeFactory
{
    public function create(): PromoCode
    {
        return new PromoCode();
    }
}

