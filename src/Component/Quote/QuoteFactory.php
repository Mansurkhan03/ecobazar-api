<?php

declare(strict_types=1);

namespace App\Component\Quote;

use App\Entity\Quote;

final class QuoteFactory
{
    public function create(): Quote
    {
        return new Quote();
    }
}

