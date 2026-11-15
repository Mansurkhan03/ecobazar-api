<?php

declare(strict_types=1);

namespace App\Component\Wish;

use App\Entity\Wish;

final class WishFactory
{
    public function create(): Wish
    {
        return new Wish();
    }
}

