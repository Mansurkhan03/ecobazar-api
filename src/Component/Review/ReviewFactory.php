<?php

declare(strict_types=1);

namespace App\Component\Review;

use App\Entity\Review;

final class ReviewFactory
{
    public function create(): Review
    {
        return new Review();
    }
}

